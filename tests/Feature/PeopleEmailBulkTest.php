<?php

namespace Tests\Feature;

use App\Mail\LoginInviteMail;
use App\Models\Person;
use App\Support\CsvText;
use App\Support\PeopleEmailBulk;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * メールをまとめて付けて、ログイン案内をまとめて送る（2026-12-10 小沼さん）。
 * 迷ったら送らない（別人にログインの鍵を渡さない）ことを中心に見張る。
 */
class PeopleEmailBulkTest extends TestCase
{
    use RefreshDatabase;

    /** 実物の回答シートの見出し（左から6列）。 */
    private const HEAD = "Colum\tタイムスタンプ\tお名前（氏名）\tよみがな\tメールアドレス\t所属";

    private function manager(): Person
    {
        // 1つのテストで何度呼んでも同じ人（番号の重複で作れなくならないように）。
        if ($found = Person::find('E-001')) {
            return $found;
        }

        return PersonFactory::new()->create([
            'id' => 'E-001', 'name' => '管理 者', 'role' => 'employee', 'permission' => 'manager',
            'office' => '東京', 'must_onboard' => false, 'email' => 'mgr@ikusa.co.jp',
        ]);
    }

    private function staff(string $id, string $name, array $attrs = []): Person
    {
        return PersonFactory::new()->create(array_merge([
            'id' => $id, 'name' => $name, 'role' => 'staff', 'permission' => 'staff',
            'office' => '東京', 'email' => null, 'active' => true, 'is_spot' => false, 'must_onboard' => false,
        ], $attrs));
    }

    /** 貼り付け → 下見 → 判定を名前で引けるようにして返す。 */
    private function previewPaste(string $text): array
    {
        $res = $this->actingAsPerson($this->manager())->post('/people-email-bulk/preview', ['pasted' => $text]);
        $res->assertOk();
        $rows = $res->viewData('rows');

        return collect($rows)->keyBy('name')->all();
    }

    public function test_回答シートを見出しごと貼ると読める_チェックとタイムスタンプは無視(): void
    {
        $this->staff('S-001', '山田花子');
        $rows = $this->previewPaste(self::HEAD."\nFALSE\t2026/12/01 10:00:00\t山田 花子\tやまだ はなこ\thanako@example.jp\t東京\n");

        $this->assertSame('ok', $rows['山田 花子']['status']);
        $this->assertSame('hanako@example.jp', $rows['山田 花子']['email']);
        $this->assertSame('東京', $rows['山田 花子']['office']);
        $this->assertSame('S-001', $rows['山田 花子']['person']->id);
    }

    public function test_見出しなしの4列も6列も読める(): void
    {
        $this->staff('S-001', '山田花子');
        $this->staff('S-002', '鈴木一郎');
        $rows = $this->previewPaste("山田花子\tやまだはなこ\thanako@example.jp\t東京\nTRUE\t2026/12/01\t鈴木一郎\tすずき\tichiro@example.jp\t東京\n");

        $this->assertSame('ok', $rows['山田花子']['status']);
        $this->assertSame('ok', $rows['鈴木一郎']['status']);
        $this->assertSame('ichiro@example.jp', $rows['鈴木一郎']['email']);
    }

    public function test_BOM付きCSVのアップロードも読める(): void
    {
        $this->staff('S-001', '山田花子');
        $csv = "\xEF\xBB\xBFタイムスタンプ,お名前（氏名）,よみがな,メールアドレス,所属\n2026/12/01,山田花子,やまだはなこ,hanako@example.jp,東京\n";

        $res = $this->actingAsPerson($this->manager())->post('/people-email-bulk/preview', [
            'csv' => UploadedFile::fake()->createWithContent('form.csv', $csv),
        ]);
        $res->assertOk();
        $this->assertSame('ok', $res->viewData('rows')[0]['status']);
        $this->assertSame('hanako@example.jp', $res->viewData('rows')[0]['email']);
    }

    public function test_同じ人が2回回答したら後の回答を使う(): void
    {
        $table = CsvText::rowsPasted(self::HEAD
            ."\nFALSE\t2026/12/01\t山田花子\tやまだ\told@example.jp\t東京"
            ."\nFALSE\t2026/12/02\t山田 花子\tやまだ\tnew@example.jp\t東京\n");
        $rows = PeopleEmailBulk::parse($table);

        $this->assertCount(1, $rows);
        $this->assertSame('new@example.jp', $rows[0]['email']);
        $this->assertSame(1, $rows[0]['merged']);
    }

    public function test_OKの行はメールが保存され案内が送られる(): void
    {
        Mail::fake();
        $p = $this->staff('S-001', '山田花子');

        $this->actingAsPerson($this->manager())->post('/people-email-bulk', [
            'pick' => ['0'],
            'rows' => [['person_id' => 'S-001', 'name' => '山田 花子', 'kana' => '', 'email' => 'hanako@example.jp', 'office' => '東京']],
        ])->assertRedirect('/people-email-bulk')->assertSessionHas('bulk_result', fn ($r) => $r['sent'] === 1 && $r['failed'] === []);

        $this->assertSame('hanako@example.jp', $p->fresh()->email);
        $this->assertNotNull($p->fresh()->invited_at);
        Mail::assertSent(LoginInviteMail::class, fn ($m) => $m->hasTo('hanako@example.jp'));
    }

    public function test_同姓同名はよみで絞れなければ送らない_絞れれば送れる(): void
    {
        $this->staff('S-001', '佐藤 優', ['name_kana' => 'さとうゆう']);
        $this->staff('S-002', '佐藤優', ['name_kana' => 'さとうまさる']);

        $rows = $this->previewPaste("佐藤優\t\ta@example.jp\t東京\n");
        $this->assertSame('ambiguous', $rows['佐藤優']['status']);

        $rows = PeopleEmailBulk::judgeAll([['line' => 1, 'name' => '佐藤優', 'kana' => 'サトウ マサル', 'email' => 'a@example.jp', 'office' => '東京', 'merged' => 0]]);
        $this->assertSame('ok', $rows[0]['status']);
        $this->assertSame('S-002', $rows[0]['person']->id);
    }

    public function test_所属で絞る_名簿の拠点とちがえば送らない(): void
    {
        $this->staff('S-001', '佐藤優', ['office' => '東京']);
        $this->staff('S-002', '佐藤優', ['office' => '大阪']);
        $this->staff('S-003', '田中一', ['office' => '名古屋']);

        $rows = $this->previewPaste("佐藤優\t\ta@example.jp\t大阪\n田中一\t\tb@example.jp\t東京\n");
        $this->assertSame('ok', $rows['佐藤優']['status']);
        $this->assertSame('S-002', $rows['佐藤優']['person']->id);
        $this->assertSame('office_mismatch', $rows['田中一']['status']);
    }

    public function test_別の人が使っているメール_別のメールが入っている人_形式不正は送らない(): void
    {
        $this->staff('S-001', '山田花子');
        $this->staff('S-002', '鈴木一郎', ['email' => 'taken@example.jp']);
        $this->staff('S-003', '高橋次郎', ['email' => 'jiro-old@example.jp']);
        $this->staff('S-004', '伊藤三郎');

        $rows = $this->previewPaste(
            "山田花子\t\ttaken@example.jp\t東京\n"
            ."高橋次郎\t\tjiro-new@example.jp\t東京\n"
            ."伊藤三郎\t\tsaburo@@example\t東京\n"
            ."鈴木一郎\t\ttaken@example.jp\t東京\n"
        );
        // 同じメールが別の名前の行に出ているので、どちらも止まる
        $this->assertSame('dup_email', $rows['山田花子']['status']);
        $this->assertSame('other_email', $rows['高橋次郎']['status']);
        $this->assertSame('bad_email', $rows['伊藤三郎']['status']);

        $rows = $this->previewPaste("山田花子\t\ttaken@example.jp\t東京\n鈴木一郎\t\ttaken@example.jp\t東京\n名無し\t\tx@example.jp\t東京\n");
        $this->assertSame('dup_email', $rows['鈴木一郎']['status']);
        $this->assertSame('not_found', $rows['名無し']['status']);

        $one = PeopleEmailBulk::judgeAll([['line' => 1, 'name' => '山田花子', 'kana' => '', 'email' => 'taken@example.jp', 'office' => '', 'merged' => 0]]);
        $this->assertSame('email_taken', $one[0]['status']);
        $one = PeopleEmailBulk::judgeAll([['line' => 1, 'name' => '鈴木一郎', 'kana' => '', 'email' => 'TAKEN@example.jp', 'office' => '', 'merged' => 0]]);
        $this->assertSame('resend', $one[0]['status']);
    }

    public function test_臨時_退職_体験用は送らない(): void
    {
        config(['ecs.test_login' => true]);
        $this->staff('S-001', '臨時太郎', ['is_spot' => true]);
        $this->staff('S-002', '退職花子', ['active' => false]);
        $this->staff('TEST-STAFF', 'テストスタッフ');

        $rows = $this->previewPaste("臨時太郎\t\ta@example.jp\t東京\n退職花子\t\tb@example.jp\t東京\nテストスタッフ\t\tc@example.jp\t東京\n");
        $this->assertSame('spot', $rows['臨時太郎']['status']);
        $this->assertSame('retired', $rows['退職花子']['status']);
        $this->assertSame('test', $rows['テストスタッフ']['status']);
    }

    public function test_送るときに判定をやり直す_下見のあとで変わったら送らない(): void
    {
        Mail::fake();
        $this->staff('S-001', '山田花子');
        $other = $this->staff('S-002', '鈴木一郎');
        $mgr = $this->manager();

        // 下見のあとで、同じメールが別の人に登録された
        $other->email = 'hanako@example.jp';
        $other->save();
        // 隠し項目を書き換えて別の人に送らせようとした
        $this->actingAsPerson($mgr)->post('/people-email-bulk', [
            'pick' => ['0', '1'],
            'rows' => [
                ['person_id' => 'S-001', 'name' => '山田花子', 'email' => 'hanako@example.jp', 'office' => '東京'],
                ['person_id' => 'S-001', 'name' => '鈴木一郎', 'email' => 'other@example.jp', 'office' => '東京'],
            ],
        ])->assertSessionHas('bulk_result', fn ($r) => $r['sent'] === 0 && count($r['failed']) === 2);

        $this->assertNull(Person::find('S-001')->email);
        Mail::assertNothingSent();
    }

    public function test_チェックしていない行は送らない(): void
    {
        Mail::fake();
        $this->staff('S-001', '山田花子');
        $this->actingAsPerson($this->manager())->post('/people-email-bulk', [
            'rows' => [['person_id' => 'S-001', 'name' => '山田花子', 'email' => 'hanako@example.jp', 'office' => '']],
        ])->assertSessionHas('bulk_result', fn ($r) => $r['sent'] === 0);
        Mail::assertNothingSent();
    }

    public function test_管理者でない社員は使えない(): void
    {
        $emp = PersonFactory::new()->create(['id' => 'E-009', 'permission' => 'employee', 'must_onboard' => false]);
        $this->actingAsPerson($emp)->get('/people-email-bulk')->assertForbidden();
        $this->actingAsPerson($emp)->post('/people-email-bulk', ['pick' => []])->assertForbidden();
    }

    public function test_下見で送らない人を名前と理由で出し_CSVでも出せる(): void
    {
        $this->staff('S-001', '山田花子');
        $mgr = $this->manager();
        $paste = "お名前（氏名）\tよみがな\tメールアドレス\t所属\n"
            ."山田花子\tやまだはなこ\thanako@example.jp\t東京\n"
            ."架空太郎\tかくうたろう\tkakuu@example.jp\t大阪\n"
            ."佐藤次郎\tさとうじろう\tまちがい\t東京";

        $this->actingAsPerson($mgr)->post('/people-email-bulk/preview', ['pasted' => $paste])
            ->assertOk()->assertSee('送らない方（2人）')->assertSee('架空太郎 さん：名簿にいません', false);

        $res = $this->actingAsPerson($mgr)->get('/people-email-bulk/csv');
        $res->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('架空太郎,かくうたろう,kakuu@example.jp,大阪,名簿にいません', $csv);
        $this->assertStringContainsString('佐藤次郎', $csv);
        $this->assertStringNotContainsString('山田花子', $csv);
    }

    public function test_送ったあとも送らなかった人を名前と理由で出し_CSVでも出せる(): void
    {
        Mail::fake();
        $this->staff('S-001', '山田花子');
        $other = $this->staff('S-002', '鈴木一郎');
        $other->email = 'hanako@example.jp';
        $other->save();
        $mgr = $this->manager();

        $this->actingAsPerson($mgr)->post('/people-email-bulk', [
            'pick' => ['0'],
            'rows' => [['person_id' => 'S-001', 'name' => '山田花子', 'email' => 'hanako@example.jp', 'office' => '東京']],
        ])->assertSessionHas('bulk_result', fn ($r) => $r['failed'][0]['name'] === '山田花子' && $r['failed'][0]['reason'] !== '');

        $this->actingAsPerson($mgr)->get('/people-email-bulk')->assertSee('山田花子 さん：', false)->assertSee('理由をCSVで出す');
        $csv = $this->actingAsPerson($mgr)->get('/people-email-bulk/csv')->streamedContent();
        $this->assertStringContainsString('山田花子,,hanako@example.jp,東京,', $csv);
    }

    public function test_下見の前にCSVを押したら画面に戻る(): void
    {
        $this->actingAsPerson($this->manager())->get('/people-email-bulk/csv')->assertRedirect('/people-email-bulk');
    }

    public function test_画面が開く(): void
    {
        $this->actingAsPerson($this->manager())->get('/people-email-bulk')->assertOk()->assertSee('下見する');
    }
}
