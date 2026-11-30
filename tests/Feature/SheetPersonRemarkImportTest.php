<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Person;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * アサイン表の「人ごとの備考」を取り込む（2026-11-30 小沼さん）。
 *
 *  ・シートのメンバーの見出し（NO／名前／P／巡回／備考）の「備考」を、assignments.remark（アサイン表の「備考」列）に入れる。
 *  ・シートの備考が空なら、ECSにもとからあった備考を残す（それまでは取込のたびに消えていた）。
 *  ・備考だけ違うときも下見で「変わります」にする（「変化なし」は取り込まれないので、出さないと永久に入らない）。
 *  ⚠ 案件そのものの「備考」（上の項目）とは取り違えない。
 */
class SheetPersonRemarkImportTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): Person
    {
        return Person::find('E-001') ?? PersonFactory::new()->create([
            'id' => 'E-001', 'name' => '取込担当', 'permission' => 'manager',
            'office' => '東京', 'must_onboard' => false,
        ]);
    }

    private function staff(string $id, string $name): Person
    {
        return PersonFactory::new()->create([
            'id' => $id, 'name' => $name, 'role' => 'staff', 'permission' => 'staff',
            'office' => '東京', 'must_onboard' => false,
        ]);
    }

    /**
     * 東京の形の月シート（1案件＝横10列のブロック）。メンバーの見出し＝NO／名前／P／巡回／備考。
     *
     * @param  list<array{0:string, 1:string, 2?:string}>  $people  [名前, P, 備考]
     */
    private function sheet(array $people): UploadedFile
    {
        $c = 13;
        $rows = array_fill(0, 12 + count($people), array_fill(0, 24, ''));
        $rows[0][$c] = '1';
        $rows[2][$c] = 'イベント東(リアル)';
        $rows[3][$c] = '日程';
        $rows[3][$c + 3] = '9月1日(火)';
        $rows[4][$c] = 'コンテンツ';
        $rows[4][$c + 3] = '会議室';
        $rows[5][$c] = '顧客名（代理店名）';
        $rows[5][$c + 3] = '株式会社とうきょう';
        $rows[6][$c] = '集合/解散/拘束時間';
        $rows[6][$c + 3] = '8:00';
        $rows[7][$c] = '運営人数 / 形式';
        $rows[7][$c + 3] = '5名';
        // 案件そのものの「備考」（人の備考と取り違えないことを見るため）
        $rows[8][$c] = '備考';
        $rows[8][$c + 3] = '案件のメモ';
        $rows[9][$c] = 'NO';
        $rows[9][$c + 1] = '名前';
        $rows[9][$c + 2] = 'P';
        $rows[9][$c + 3] = '巡回';
        $rows[9][$c + 4] = '備考';
        foreach ($people as $i => $p) {
            $rows[10 + $i][$c] = (string) ($i + 1);
            $rows[10 + $i][$c + 1] = $p[0];
            $rows[10 + $i][$c + 2] = $p[1];
            $rows[10 + $i][$c + 4] = $p[2] ?? '';
        }
        $line = fn (array $r) => implode(',', array_map(
            fn ($v) => str_contains((string) $v, ',') ? '"'.str_replace('"', '""', (string) $v).'"' : (string) $v, $r));

        return UploadedFile::fake()->createWithContent('2026年東京アサイン表9月～10月 - 202609.csv',
            implode("\n", array_map($line, $rows))."\n");
    }

    private function import(array $people): void
    {
        $this->actingAsPerson($this->manager())->post('/past-import', [
            'office' => '東京', 'csv' => $this->sheet($people),
        ])->assertRedirect('/past-import');
    }

    private function preview(array $people): array
    {
        return $this->actingAsPerson($this->manager())->post('/past-import/preview', [
            'office' => '東京', 'csv' => $this->sheet($people),
        ])->assertOk()->json('rows.0.diff');
    }

    private function remark(string $staffId): string
    {
        return (string) Assignment::where('staff_id', $staffId)->value('remark');
    }

    public function test_シートの備考が人ごとにassignmentsのremarkに入る(): void
    {
        $this->staff('S-001', '山田 太郎');
        $this->staff('S-002', '鈴木 花子');

        $this->import([
            ['山田 太郎', 'OP', '13時入り'],
            ['鈴木 花子', 'MC', ''],
        ]);

        $this->assertSame('13時入り', $this->remark('S-001'));
        $this->assertSame('', $this->remark('S-002'), '備考が空の人には何も入れない');
        $this->assertNotSame('案件のメモ', $this->remark('S-002'), '案件の備考を人の備考と取り違えている');
    }

    public function test_シートの備考が空ならECSで書いた備考が取込し直しても残る(): void
    {
        $this->staff('S-001', '山田 太郎');
        $this->staff('S-002', '鈴木 花子');

        $this->import([['山田 太郎', 'OP', ''], ['鈴木 花子', 'MC', '']]);
        // ECSのアサイン表で備考を書いた
        Assignment::where('staff_id', 'S-001')->update(['remark' => 'ECSで書いた']);
        Assignment::where('staff_id', 'S-002')->update(['remark' => 'ECSで書いた2', 'status' => '確定']);

        // 下見：シートが空の人は差分にしない
        $diff = $this->preview([['山田 太郎', 'OP', ''], ['鈴木 花子', 'MC', '']]);
        $this->assertSame('same', $diff['kind']);
        $this->assertSame([], $diff['people']['remark']);

        // 取込し直しても消えない（確定の人＝作り直して確定を引き継ぐ枝も）
        $this->import([['山田 太郎', 'OP', ''], ['鈴木 花子', 'MC', '']]);
        $this->assertSame('ECSで書いた', $this->remark('S-001'));
        $this->assertSame('ECSで書いた2', $this->remark('S-002'));
        $this->assertSame('確定', Assignment::where('staff_id', 'S-002')->value('status'));

        // ポジションが変わっても（行を作り直す）残る
        $this->import([['山田 太郎', 'MC', ''], ['鈴木 花子', 'OP', '']]);
        $this->assertSame('ECSで書いた', $this->remark('S-001'));
        $this->assertSame('ECSで書いた2', $this->remark('S-002'));

        // シートに書いたらシートのとおりになる
        $this->import([['山田 太郎', 'MC', 'シートの備考'], ['鈴木 花子', 'OP', '']]);
        $this->assertSame('シートの備考', $this->remark('S-001'));
        $this->assertSame('ECSで書いた2', $this->remark('S-002'));
    }

    public function test_備考だけ違うと下見でchanged_同じならsame(): void
    {
        $this->staff('S-001', '山田 太郎');

        $this->import([['山田 太郎', 'OP', '13時入り']]);

        $same = $this->preview([['山田 太郎', 'OP', '13時入り']]);
        $this->assertSame('same', $same['kind']);
        $this->assertSame([], $same['people']['remark']);

        $diff = $this->preview([['山田 太郎', 'OP', '14時入り']]);
        $this->assertSame('changed', $diff['kind']);
        $this->assertSame([], $diff['changes'], '案件の項目は変わっていない');
        $this->assertCount(1, $diff['people']['remark']);
        $this->assertStringContainsString('山田', $diff['people']['remark'][0]);
        $this->assertStringContainsString('13時入り → 14時入り', $diff['people']['remark'][0]);
    }
}
