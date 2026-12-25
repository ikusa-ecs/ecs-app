<?php

namespace App\Support;

use App\Models\Office;
use App\Models\Person;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * アカウント発行依頼フォームの回答から、スタッフのアカウントを自動で用意して案内を送る（2026-12-25 小沼さん「確認なしでOK」）。
 *
 * 【流れ】フォームに回答 → シートの仕掛け（GAS）が、チェックの無い行を POST /sheet-sync（kind=accounts）で送る
 *   → ここで1人ずつ判定・登録・案内 → GASが、済んだ行にチェックを付ける → チャットワークに完了報告。
 *
 *  ・名簿にいない人            → スタッフとして新しく作って、案内を送る
 *  ・名簿にいてメールが無い人  → メールを登録して、案内を送る
 *  ・もう案内ずみの人          → 送らずにチェックだけ付ける（二重に送らない）
 *  ・だれか決められない人      → 何もしないで理由を返す（同姓同名・拠点ちがい・別のメール・漢字ちがい など）
 *
 * ⚠ 人の判定の正本は PeopleEmailBulk::judge。ここで別に決めない。
 * ⚠ 作るのはスタッフだけ。社員・管理者は作らない（この入口はログインの外にあるため）。
 * ⚠ フォームはリンクを知っていればだれでも送れる＝1日に作る人数に上限を付ける（いたずらで増え続けないように）。
 */
final class AccountRequestIntake
{
    /** 1日に新しく作る人数の上限。 */
    public const MAX_NEW_PER_DAY = 30;

    /**
     * 形がちがうだけかもしれない字（「齋藤」と「斎藤」）。当たったら**作らずに止める**ためだけに使う。
     * ⚠ 同じ人と決めてよい字（髙＝高 など）の正本は PersonLookup::SAME_CHARS。こちらは別人のこともある字。
     */
    private const SAME_KANJI = [
        '嵜' => '崎', '齋' => '斎', '齊' => '斎', '斉' => '斎',
        '澤' => '沢', '櫻' => '桜', '廣' => '広', '國' => '国', '德' => '徳', '眞' => '真', '瀨' => '瀬', '黑' => '黒', '龍' => '竜', '惠' => '恵',
        '嶋' => '島', '嶌' => '島', '冨' => '富', '條' => '条', '藏' => '蔵', '榮' => '栄', '晄' => '晃', '彌' => '弥', '與' => '与', '渕' => '淵',
    ];

    /**
     * @param  list<array{row:int, name:?string, kana:?string, email:?string, office:?string, note:?string}>  $rows
     * @return list<array{row:int, name:string, office:string, done:bool, sent:bool, message:string, note:string}>
     */
    public static function run(array $rows): array
    {
        // 同時に2回動いて、同じ人を2人作らないように1つずつ。
        return Cache::lock('account-request-intake', 120)->block(60, function () use ($rows) {
            $out = [];
            foreach (array_reverse($rows) as $r) {   // 同じ人が2回答えていたら、あとの回答を使う
                $row = [
                    'name' => PersonLookup::displayName((string) ($r['name'] ?? '')),
                    'kana' => trim((string) ($r['kana'] ?? '')),
                    'email' => PeopleEmailBulk::cleanEmail((string) ($r['email'] ?? '')),
                    'office' => PeopleEmailBulk::normOffice((string) ($r['office'] ?? '')),
                ];
                [$done, $sent, $message] = self::one($row);
                $out[] = ['row' => (int) $r['row'], 'name' => $row['name'], 'office' => $row['office'],
                    'done' => $done, 'sent' => $sent, 'message' => $message, 'note' => (string) ($r['note'] ?? '')];
            }

            return array_reverse($out);
        });
    }

    /** 1人ぶん。@return array{0:bool,1:bool,2:string} [チェックしてよいか, 案内を送ったか, 結果] */
    private static function one(array $row): array
    {
        $stop = fn (string $why) => [false, false, '止めました：'.$why];
        $j = PeopleEmailBulk::judge($row, PeopleEmailBulk::context());   // 1人ごとに読み直す（直前に作った人も見る）
        $person = $j['person'];
        if ($person && $person->role !== 'staff') {
            return $stop('同じ名前の社員がいます');
        }

        if ($j['status'] === 'resend') {
            if ($person->invited_at || $person->password_set_at) {
                return [true, false, 'もう案内ずみです（送っていません）'];
            }

            return self::invite($person, '案内を送りました');   // 前に作れたのに、メールだけ失敗していた人
        }
        if ($j['status'] === 'ok') {
            $person->email = $row['email'];
            $person->save();

            return self::invite($person, 'メールを登録して、案内を送りました');
        }
        if ($j['status'] !== 'not_found') {
            return $stop(trim((string) preg_replace('/^⚠\s*/u', '', PeopleEmailBulk::STATUSES[$j['status']]['label'])));
        }

        // ── 名簿にいない人＝新しく作る ──
        if (Person::whereRaw('LOWER(email) = ?', [mb_strtolower($row['email'])])->exists()) {
            return $stop('そのメールは、別の名前の人が使っています');
        }
        if (! Office::where('active', true)->where('name', $row['office'])->exists()) {
            return $stop('所属の拠点がECSにありません');
        }
        if ($like = self::looksSame($row)) {
            return $stop("名簿の「{$like->name}」さん（{$like->id}）と同じ人かもしれません");
        }
        if (mb_strlen($row['name']) > 50 || preg_match('/https?:|[<>@\[\]]/u', $row['name'].$row['kana'])) {
            return $stop('名前として読めません');
        }
        $today = Person::where('role', 'staff')->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= self::MAX_NEW_PER_DAY) {
            return $stop('今日はもう'.self::MAX_NEW_PER_DAY.'人作ったので、明日の回に回します');
        }

        $person = DB::transaction(function () use ($row) {
            $max = Person::where('id', 'like', 'S-%')->pluck('id')->map(fn ($id) => (int) preg_replace('/\D/', '', $id))->max() ?? 0;

            return Person::create([
                'id' => 'S-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT),
                'role' => 'staff',
                'permission' => 'staff',
                'name' => $row['name'],
                'name_kana' => mb_substr($row['kana'], 0, 100) ?: null,
                'email' => $row['email'],
                'office' => $row['office'],
                'password' => TempPassword::make(20),   // だれにも見せない。本人が案内のリンクから決める
                'must_onboard' => true,
                'active' => true,
            ]);
        });

        return self::invite($person, '新しく作って、案内を送りました');
    }

    private static function invite(Person $person, string $ok): array
    {
        // ⚠ LoginInvite の文にはメールアドレスが入る＝そのまま報告に出さない。
        return LoginInvite::send($person)['ok']
            ? [true, true, $ok]
            : [false, false, '止めました：案内メールを送れませんでした（次の回にもう一度送ります）'];
    }

    /** 名簿に「たぶん同じ人」がいるか（漢字の形ちがい・同じ拠点でよみが同じ）。 */
    private static function looksSame(array $row): ?Person
    {
        $flat = fn (string $n) => strtr(PersonLookup::normName($n), self::SAME_KANJI);
        $kana = PeopleEmailBulk::normKana($row['kana']);

        return Person::where('active', true)->get()->first(fn (Person $p) => $flat((string) $p->name) === $flat($row['name'])
            || ($kana !== '' && PeopleEmailBulk::normKana((string) $p->name_kana) === $kana
                && PeopleEmailBulk::normOffice((string) $p->office) === $row['office']));
    }

    /** 完了報告の文。知らせることが無ければ null（前と同じ理由で止まっている人は、毎回は知らせない）。 */
    public static function report(array $results): ?string
    {
        $line = fn (array $r) => '・'.str_replace(['[', ']'], ['［', '］'], $r['name'] ?: '（名前なし）').'さん（'.str_replace(['[', ']'], ['［', '］'], $r['office'] ?: '拠点なし').'）';
        $sent = array_filter($results, fn ($r) => $r['sent']);
        $stopped = array_filter($results, fn ($r) => ! $r['done'] && $r['message'] !== $r['note']);
        if (! $sent && ! $stopped) {
            return null;
        }
        $body = [];
        if ($sent) {
            $body[] = '■ 案内を送った人（'.count($sent).'人・シートにチェックを付けます）';
            foreach ($sent as $r) {
                $body[] = $line($r).'：'.$r['message'];
            }
        }
        if ($stopped) {
            $body[] = '■ 送っていない人（'.count($stopped).'人・見てください）';
            foreach ($stopped as $r) {
                $body[] = $line($r).'：'.preg_replace('/^止めました：/u', '', $r['message']);
            }
        }

        return '[info][title]'.($sent ? '✅ スタッフのアカウントを用意しました' : '⚠ アカウントを用意できない人がいます').'[/title]'.implode("\n", $body).'[/info]';
    }
}
