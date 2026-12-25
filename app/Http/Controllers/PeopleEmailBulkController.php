<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\CsvText;
use App\Support\LoginInvite;
use App\Support\PeopleEmailBulk;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * メールをまとめて付けて、ログイン案内をまとめて送る画面（2026-12-10 小沼さん）。
 * GET /people-email-bulk → 貼り付け／CSV → POST preview（下見）→ POST run（保存＋送信）。
 *
 * 権限＝管理者以上（名簿CSV取込・1人ずつのログイン案内と同じ）。
 * 判定の中身は App\Support\PeopleEmailBulk が正本。
 *
 * ⚠ 下見の結果は信用しない。送るときにもう一度、名簿と突き合わせ直す
 *   （下見のあとで別の人が同じメールを登録した・退職にした、などがありうるため。
 *    画面の隠し項目を書き換えて、別の人に送らせることも防ぐ）。
 * ⚠ メールアドレスはログに書かない（個人情報）。
 */
class PeopleEmailBulkController extends Controller
{
    /** 「送らなかった人」のCSVの元（最後の下見／送信結果）をしまうセッションの名前。 */
    private const CSV_KEY = 'people_email_bulk_csv';

    public function show()
    {
        return view('people_email_bulk', ['rows' => null, 'pasted' => '']);
    }

    /** 下見：貼り付け／CSVを読んで、1行ずつ「送れるか」を判定して見せる。何も保存しない。 */
    public function preview(Request $request)
    {
        $request->validate([
            'pasted' => ['nullable', 'string', 'max:500000'],
            'csv' => ['nullable', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        // CSVのファイルが来ていればそちら、無ければ貼り付けを読む。
        // ⚠ 貼り付けはタブ区切り（スプレッドシートのコピー）、ファイルはカンマ区切り。読み方が違う。
        if ($request->hasFile('csv')) {
            $table = CsvText::rows((string) file_get_contents($request->file('csv')->getRealPath()));
        } else {
            $table = CsvText::rowsPasted((string) $request->input('pasted', ''));
        }

        $rows = PeopleEmailBulk::judgeAll(PeopleEmailBulk::parse($table));
        if ($rows === []) {
            return redirect('/people-email-bulk')
                ->with('bulk_error', '読める行がありませんでした。フォームの回答シートを見出しの行ごとコピーして貼り付けてください。');
        }

        // 送らない人（⚠）を名前と理由で並べる。CSVでも出せるように覚えておく（2026-12-10 小沼さん要望）。
        $notSent = [];
        foreach ($rows as $row) {
            if (PeopleEmailBulk::STATUSES[$row['status']]['kind'] === 'warn') {
                $notSent[] = self::notSentRow($row, PeopleEmailBulk::STATUSES[$row['status']]['label']);
            }
        }
        session()->put(self::CSV_KEY, ['kind' => '下見', 'rows' => $notSent]);

        return view('people_email_bulk', [
            'rows' => $rows,
            'notSent' => $notSent,
            'counts' => PeopleEmailBulk::counts($rows),
            'pasted' => $request->hasFile('csv') ? '' : (string) $request->input('pasted', ''),
        ]);
    }

    /** 送る：チェックした行だけ、判定をやり直してからメールを保存し、まとめて案内を送る。 */
    public function run(Request $request)
    {
        $request->validate([
            'pick' => ['array'],
            'rows' => ['array'],
            'rows.*.person_id' => ['nullable', 'string'],
            'rows.*.name' => ['nullable', 'string'],
            'rows.*.kana' => ['nullable', 'string'],
            'rows.*.email' => ['nullable', 'string'],
            'rows.*.office' => ['nullable', 'string'],
        ]);

        $picked = array_map('strval', (array) $request->input('pick', []));
        $posted = (array) $request->input('rows', []);
        $ctx = PeopleEmailBulk::context();

        $toSend = [];       // 案内を送る人
        $failed = [];       // 送らなかった行（理由つき）
        $seenPeople = [];
        $seenEmails = [];

        foreach ($picked as $idx) {
            $r = $posted[$idx] ?? null;
            if (! is_array($r)) {
                continue;
            }
            $row = [
                'name' => trim((string) ($r['name'] ?? '')),
                'kana' => trim((string) ($r['kana'] ?? '')),
                'email' => PeopleEmailBulk::cleanEmail((string) ($r['email'] ?? '')),
                'office' => trim((string) ($r['office'] ?? '')),
            ];

            // もう一度、名簿と突き合わせる。下見のときと同じ人に当たり、送れる判定のときだけ進む。
            $j = PeopleEmailBulk::judge($row, $ctx);
            $person = $j['person'];
            if (! in_array($j['status'], ['ok', 'resend'], true) || ! $person || $person->id !== (string) ($r['person_id'] ?? '')) {
                $why = $person && $person->id !== (string) ($r['person_id'] ?? '')
                    ? '下見のときと別の人に当たったため送りませんでした'
                    : PeopleEmailBulk::STATUSES[$j['status']]['label'];
                $failed[] = self::notSentRow($row, $why);

                continue;
            }

            // 同じ送信の中で、同じ人・同じメールが2回出たら2回目は止める。
            $lower = mb_strtolower($row['email']);
            if (isset($seenPeople[$person->id]) || isset($seenEmails[$lower])) {
                $failed[] = self::notSentRow($row, '同じ人またはメールがこの中で2回選ばれていたため、1回だけ送りました');

                continue;
            }
            $seenPeople[$person->id] = true;
            $seenEmails[$lower] = true;

            if ($j['status'] === 'ok') {
                // 自分より上の権限の人にメールを付けると、その人として入れてしまう（正本＝LoginEmailGate・2026-12-25）。
                if ($why = \App\Support\LoginEmailGate::deny($person, $request->user())) {
                    $failed[] = self::notSentRow($row, $why);

                    continue;
                }
                try {
                    $person->email = $row['email'];
                    $person->save();
                } catch (QueryException $e) {
                    // 同じメールが直前に別の人へ登録された（名簿のメールは重複できない）。
                    $failed[] = self::notSentRow($row, 'そのメールは別の人が使っています');

                    continue;
                }
                // 下見のあとの別の行が同じメールを使えないように、持ち主を覚えておく。
                $ctx['emailOwner'][$lower] = $person->id;
            }

            $toSend[] = ['person' => $person, 'row' => $row];
        }

        // 1人ずつ送る（sendMany と同じ中身）。だれが送れなかったかを理由つきで残すため。
        $sent = 0;
        foreach ($toSend as $t) {
            $res = LoginInvite::send($t['person']);
            if ($res['ok']) {
                $sent++;
            } else {
                $failed[] = self::notSentRow($t['row'], $res['message']);
            }
        }
        session()->put(self::CSV_KEY, ['kind' => '送信結果', 'rows' => $failed]);

        return redirect('/people-email-bulk')->with('bulk_result', [
            'sent' => $sent,
            'failed' => $failed,
        ]);
    }

    /**
     * 送らなかった人の一覧をCSVで出す（2026-12-10 小沼さん要望）。GET /people-email-bulk/csv
     * 中身＝いちばん最後の「下見」または「送信結果」で送らなかった人。Excelで化けないようにBOMを付ける。
     */
    public function csv()
    {
        $data = session(self::CSV_KEY);
        if (! is_array($data) || empty($data['rows'])) {
            return redirect('/people-email-bulk')->with('bulk_error', '出せる「送らなかった人」がありません。先に下見をしてください。');
        }

        $name = '案内を送らなかった人_'.$data['kind'].'_'.now()->format('Ymd_Hi').'.csv';

        return new StreamedResponse(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['お名前', 'よみがな', 'メールアドレス', '所属', '理由']);
            foreach ($data['rows'] as $r) {
                fputcsv($out, [$r['name'], $r['kana'], $r['email'], $r['office'], $r['reason']]);
            }
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename*=UTF-8''".rawurlencode($name),
        ]);
    }

    /** 送らなかった1行（画面とCSVで同じ形）。理由の頭の「⚠ 」は外す。 */
    private static function notSentRow(array $row, string $reason): array
    {
        return [
            'name' => (string) ($row['name'] ?? ''),
            'kana' => (string) ($row['kana'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'office' => (string) ($row['office'] ?? ''),
            'reason' => trim((string) preg_replace('/^⚠\s*/u', '', $reason)),
        ];
    }
}
