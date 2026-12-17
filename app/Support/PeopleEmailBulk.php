<?php

namespace App\Support;

use App\Models\Person;
use Illuminate\Support\Collection;

/**
 * 「メールをまとめて付けて、ログイン案内をまとめて送る」の中身（2026-12-10 小沼さん）。
 *
 * 【なぜ要るか】
 * 過去のアサイン表の取込などで、メールアドレス無しで名簿に入っているスタッフが大勢いる。
 * その人たちには Googleフォームでメールを書いてもらうので、回答シートの行をそのまま貼り付けて、
 * 名簿の人に1人ずつ当てはめ、まとめて案内を送れるようにする（1人ずつ詳細を開いて送るのは大変なため）。
 *
 * 【方針＝迷ったら送らない】
 * 人の取り違えは「別人にログインの鍵を渡す」事故になり、あとから気づけない。
 * そこで、名簿に1人だけはっきり当たった行だけを「送れます」にする。
 * 同姓同名で決められない・名簿の拠点とちがう・すでに別のメールが入っている…などは送らずに理由を出す。
 *
 * ⚠ 名前の突き合わせは PersonLookup::normName（空白・★☆を落とす）をそのまま使う。
 *   取込ごとに規則が違うと、画面によって当たる／当たらないが変わるため。
 *   髙／高 のような字のちがいはそろえない（そろえる部品がまだ無い＝ここだけ独自に作らない）。
 * ⚠ 送る条件（退職・臨時・体験用は送らない）の正本は LoginInvite::send。ここでは下見で先に知らせるだけ。
 */
final class PeopleEmailBulk
{
    /** 判定の種類 → 画面に出す言葉・色の種類（ok＝送る／info＝送り直しできる／warn＝送らない）。 */
    public const STATUSES = [
        'ok' => ['label' => '✅ 送れます', 'kind' => 'ok'],
        'resend' => ['label' => 'ℹ 同じメールが登録ずみ（送り直しできます）', 'kind' => 'info'],
        'not_found' => ['label' => '⚠ 名簿にいません', 'kind' => 'warn'],
        'ambiguous' => ['label' => '⚠ 同姓同名が複数います（よみでも絞れません）', 'kind' => 'warn'],
        'office_mismatch' => ['label' => '⚠ 名簿の拠点とフォームの所属がちがいます', 'kind' => 'warn'],
        'other_email' => ['label' => '⚠ すでに別のメールが入っています（上書きしません）', 'kind' => 'warn'],
        'email_taken' => ['label' => '⚠ そのメールは別の人が使っています', 'kind' => 'warn'],
        'dup_email' => ['label' => '⚠ 同じメールが別の名前の行にもあります', 'kind' => 'warn'],
        'bad_email' => ['label' => '⚠ メールの形式が正しくありません', 'kind' => 'warn'],
        'no_email' => ['label' => '⚠ メールが空です', 'kind' => 'warn'],
        'no_name' => ['label' => '⚠ 名前が空です', 'kind' => 'warn'],
        'spot' => ['label' => '⚠ 臨時スタッフです（ログインしない決まり）', 'kind' => 'warn'],
        'retired' => ['label' => '⚠ 退職（在籍なし）です', 'kind' => 'warn'],
        'test' => ['label' => '⚠ 体験用のアカウントです', 'kind' => 'warn'],
    ];

    /** 一度に読む行の上限（貼り間違いで何万行も来たときに画面が固まらないように）。 */
    public const MAX_ROWS = 1000;

    /**
     * 貼り付け／CSVの中身を、フォームの1回答＝1行に直す。
     *
     * @param  list<list<string>>  $table  CsvText::rows / rowsPasted の結果
     * @return list<array{line: int, name: string, kana: string, email: string, office: string, merged: int}>
     */
    public static function parse(array $table): array
    {
        if ($table === []) {
            return [];
        }

        // 1行目が見出しなら、見出しの名前で列を探す（フォームの列の並びが変わっても読めるように）。
        $cols = self::headerColumns($table[0]);
        $start = 0;
        if ($cols !== null) {
            $start = 1;
        }

        $rows = [];
        for ($i = $start, $n = count($table); $i < $n; $i++) {
            $cells = array_map(fn ($v) => trim((string) $v), $table[$i]);
            if (implode('', $cells) === '') {
                continue;   // 空行は飛ばす
            }

            $c = $cols ?? self::guessColumns($cells);
            $pick = fn (?int $idx) => ($idx !== null && isset($cells[$idx])) ? $cells[$idx] : '';

            $row = [
                'line' => $i + 1,
                'name' => PersonLookup::displayName($pick($c['name'])),
                'kana' => $pick($c['kana']),
                'email' => self::cleanEmail($pick($c['email'])),
                'office' => $pick($c['office']),
                'merged' => 0,
            ];
            if ($row['name'] === '' && $row['email'] === '') {
                continue;   // 名前もメールも無い行（チェック列だけ等）は回答ではない
            }
            $rows[] = $row;

            if (count($rows) >= self::MAX_ROWS) {
                break;
            }
        }

        return self::mergeRepeats($rows);
    }

    /**
     * 見出し行なら「どの列が何か」を返す。見出しでなければ null。
     * 実物の回答シートの見出し＝「Colum」「タイムスタンプ」「お名前（氏名）」「よみがな」「メールアドレス」「所属」。
     * カッコ書き・空白は外して、言葉が含まれているかで見る（フォームの文言が少し変わっても読めるように）。
     *
     * @return array{name: ?int, kana: ?int, email: ?int, office: ?int}|null
     */
    private static function headerColumns(array $cells): ?array
    {
        $found = ['name' => null, 'kana' => null, 'email' => null, 'office' => null];
        foreach ($cells as $i => $cell) {
            $h = mb_strtolower((string) preg_replace('/[\s\x{3000}（）()]+/u', '', (string) $cell));
            if ($h === '' || str_contains($h, '@')) {
                continue;
            }
            // ⚠ よみ を名前より先に見る＝「お名前（よみがな）」のような見出しを名前と取り違えないため。
            if ($found['kana'] === null && preg_match('/よみ|読み|ふりがな|フリガナ|ヨミ/u', $h)) {
                $found['kana'] = $i;
            } elseif ($found['email'] === null && preg_match('/メール|mail/u', $h)) {
                $found['email'] = $i;
            } elseif ($found['office'] === null && preg_match('/所属|拠点|事務所/u', $h)) {
                $found['office'] = $i;
            } elseif ($found['name'] === null && preg_match('/名前|氏名/u', $h)) {
                $found['name'] = $i;
            }
        }

        // 名前とメールの両方の見出しがあるときだけ「見出し行」とみなす（データ行を見出しと誤解しないため）。
        return ($found['name'] !== null && $found['email'] !== null) ? $found : null;
    }

    /**
     * 見出しが無いときの列の並び。
     * 4列＝名前・よみ・メール・所属。回答シートを左端から6列コピーしたとき（チェック・タイムスタンプ付き）は2列ずらす。
     *
     * @return array{name: int, kana: int, email: int, office: int}
     */
    private static function guessColumns(array $cells): array
    {
        $first = mb_strtoupper($cells[0] ?? '');
        $base = (count($cells) >= 6 || in_array($first, ['TRUE', 'FALSE'], true)) ? 2 : 0;

        return ['name' => $base, 'kana' => $base + 1, 'email' => $base + 2, 'office' => $base + 3];
    }

    /** メールの書きぶれをそろえる（全角の英数字・記号→半角、空白を取る）。大文字小文字は書いたまま残す。 */
    public static function cleanEmail(string $email): string
    {
        $email = mb_convert_kana($email, 'as');

        return (string) preg_replace('/[\s\x{3000}]+/u', '', $email);
    }

    /**
     * 同じ人の回答が何回もある（フォームを2回送った）ときは、いちばん後の回答を使う。
     * 「同じ人」＝空白を落とした名前が同じで、さらにメールが同じか所属が同じ（どちらかが空も含む）。
     * ⚠ 名前が同じでも、所属もメールもちがう行は別人（同姓同名）として両方残す。
     */
    private static function mergeRepeats(array $rows): array
    {
        $kept = [];
        foreach ($rows as $row) {
            $key = PersonLookup::normName($row['name']);
            foreach ($kept as $k => $old) {
                if ($key === '' || PersonLookup::normName($old['name']) !== $key) {
                    continue;
                }
                $sameEmail = $row['email'] !== '' && mb_strtolower($row['email']) === mb_strtolower($old['email']);
                $oa = self::normOffice($old['office']);
                $na = self::normOffice($row['office']);
                $sameOffice = $oa === '' || $na === '' || $oa === $na;
                if ($sameEmail || $sameOffice) {
                    $row['merged'] = $old['merged'] + 1;
                    unset($kept[$k]);
                    break;
                }
            }
            $kept[] = $row;
        }

        return array_values($kept);
    }

    /**
     * 名簿と突き合わせて、1行ずつ判定する。
     *
     * @param  list<array>  $rows  parse() の結果
     * @return list<array>  各行に status・person（当たった人）を足したもの
     */
    public static function judgeAll(array $rows): array
    {
        $ctx = self::context();

        // 同じメールが「別の名前の行」に出ていたら、どちらが本当か分からないので両方止める。
        $emailNames = [];
        foreach ($rows as $row) {
            if ($row['email'] !== '') {
                $emailNames[mb_strtolower($row['email'])][PersonLookup::normName($row['name'])] = true;
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $dup = $row['email'] !== '' && count($emailNames[mb_strtolower($row['email'])]) > 1;
            $out[] = array_merge($row, self::judge($row, $ctx, $dup));
        }

        return $out;
    }

    /**
     * 判定に使う名簿の情報を1回だけ読む（行ごとにDBを引かない）。
     *
     * @return array{byName: array<string, list<Person>>, emailOwner: array<string, string>}
     */
    public static function context(): array
    {
        $byName = [];
        $emailOwner = [];
        foreach (Person::query()->get() as $p) {
            $key = PersonLookup::normName((string) $p->name);
            if ($key !== '') {
                $byName[$key][] = $p;
            }
            if (trim((string) $p->email) !== '') {
                $emailOwner[mb_strtolower(trim((string) $p->email))] = $p->id;
            }
        }

        return ['byName' => $byName, 'emailOwner' => $emailOwner];
    }

    /**
     * 1行の判定。
     *
     * @return array{status: string, person: ?Person}
     */
    public static function judge(array $row, array $ctx, bool $dupEmail = false): array
    {
        $none = fn (string $s, ?Person $p = null) => ['status' => $s, 'person' => $p];
        $email = $row['email'];

        if ($row['name'] === '') {
            return $none('no_name');
        }
        if ($email === '') {
            return $none('no_email');
        }
        // 見本のメール（@example.com）は本物の連絡先では使わないので、形式不正として止める（名簿CSV取込と同じ）。
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/@example\.(com|org|net)$/i', $email)) {
            return $none('bad_email');
        }
        if ($dupEmail) {
            return $none('dup_email');
        }

        // --- 名簿の人を探す ---
        $cands = $ctx['byName'][PersonLookup::normName($row['name'])] ?? [];
        if ($cands === []) {
            return $none('not_found');
        }
        $active = array_values(array_filter($cands, fn (Person $p) => (bool) $p->active));
        if ($active === []) {
            // 在籍している同名の人がいない＝退職した人の行。送らない。
            return $none('retired', count($cands) === 1 ? $cands[0] : null);
        }
        $cands = $active;

        // 所属で絞る。名簿の拠点が空の人は「ちがう」とは言えないので残す。
        $office = self::normOffice($row['office']);
        if ($office !== '') {
            $sameOffice = array_values(array_filter($cands, function (Person $p) use ($office) {
                $po = self::normOffice((string) $p->office);

                return $po === '' || $po === $office;
            }));
            if ($sameOffice === []) {
                // 同じ名前の人はいるが、拠点がちがう。別人かもしれないので送らない。
                return $none(count($cands) === 1 ? 'office_mismatch' : 'ambiguous', count($cands) === 1 ? $cands[0] : null);
            }
            $cands = $sameOffice;
        }

        // まだ複数なら、よみで絞る。
        if (count($cands) > 1 && trim($row['kana']) !== '') {
            $kana = self::normKana($row['kana']);
            $cands = array_values(array_filter($cands, fn (Person $p) => self::normKana((string) $p->name_kana) === $kana));
        }
        if (count($cands) !== 1) {
            return $none('ambiguous');
        }

        $person = $cands[0];

        // --- 送ってよい人か（LoginInvite::send と同じ条件を、先に見せる） ---
        // 🧪お試しスタッフ（2026-12-17）も体験用と同じ扱い。
        if (TestAccounts::isTest($person) || TrialStaff::isTrial($person)) {
            return $none('test', $person);
        }
        if ($person->is_spot) {
            return $none('spot', $person);
        }

        $lower = mb_strtolower($email);
        $current = mb_strtolower(trim((string) $person->email));
        if ($current !== '') {
            // すでに同じメール＝送り直しだけできる。別のメール＝勝手に上書きしない（本人が変えた可能性がある）。
            return $none($current === $lower ? 'resend' : 'other_email', $person);
        }
        $owner = $ctx['emailOwner'][$lower] ?? null;
        if ($owner !== null && $owner !== $person->id) {
            return $none('email_taken', $person);
        }

        return $none('ok', $person);
    }

    /** 拠点の書きぶれをそろえる（「東京事務所」「東京拠点」→「東京」）。 */
    public static function normOffice(string $office): string
    {
        $o = (string) preg_replace('/[\s\x{3000}]+/u', '', $office);

        return (string) preg_replace('/(事務所|拠点|支店|オフィス)$/u', '', $o);
    }

    /** よみをそろえる（カタカナ・半角カナ→ひらがな、空白を取る）。 */
    public static function normKana(string $kana): string
    {
        $k = mb_convert_kana($kana, 'KVc');

        return (string) preg_replace('/[\s\x{3000}]+/u', '', $k);
    }

    /** 判定の結果を人数で数える（画面の上に出す）。 */
    public static function counts(array $judged): array
    {
        return Collection::make($judged)->countBy(fn ($r) => self::STATUSES[$r['status']]['kind'])->all();
    }
}
