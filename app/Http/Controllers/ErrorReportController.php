<?php

namespace App\Http\Controllers;

use App\Models\ErrorReport;
use App\Support\ErrorWatch;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * エラーの見張り（2026-12-14 小沼さん）。正本＝App\Support\ErrorWatch。
 *  - POST /client-error … 画面のプログラムが止まった（partials/error_watch_js から自動で届く）
 *  - POST /bug-report   … 画面右下の「🐞 おかしい」ボタン
 *  - GET  /error-reports … 一覧（社員以上）／POST /error-reports/{id}/resolve … 「直した」の印
 */
class ErrorReportController extends Controller
{
    public function clientError(Request $request)
    {
        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'source' => ['nullable', 'string', 'max:500'],
            'line' => ['nullable', 'integer'],
            'col' => ['nullable', 'integer'],
            'stack' => ['nullable', 'string', 'max:6000'],
            'url' => ['nullable', 'string', 'max:1000'],
        ]);
        $where = ($data['source'] ?? '').':'.($data['line'] ?? '').':'.($data['col'] ?? '');
        $detail = '場所：'.$where."\n\n".($data['stack'] ?? '');
        ErrorWatch::record('js', (string) ($data['message'] ?? ''), $detail, $data['url'] ?? null,
            ($data['message'] ?? '').'|'.$where, $request->userAgent());

        return response()->json(['ok' => true]);
    }

    public function bugReport(Request $request)
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'url' => ['nullable', 'string', 'max:1000'],
            'title' => ['nullable', 'string', 'max:200'],
            'recent' => ['nullable', 'string', 'max:4000'],
            'screen' => ['nullable', 'string', 'max:100'],
        ]);
        $detail = trim(
            ($data['title'] ?? '' ? '画面名：'.$data['title']."\n" : '')
            .($data['screen'] ?? '' ? '画面の大きさ：'.$data['screen']."\n" : '')
            .(($data['recent'] ?? '') !== '' ? "直前に画面で起きたエラー：\n".$data['recent'] : '')
        );
        $row = ErrorWatch::record('report', $data['text'], $detail !== '' ? $detail : null, $data['url'] ?? null, '', $request->userAgent());

        return response()->json(['ok' => $row !== null, 'id' => $row?->id]);
    }

    public function index(Request $request)
    {
        $kind = (string) $request->query('kind', '');
        $showResolved = $request->boolean('resolved');
        $q = ErrorReport::query()->latest('id');
        if (isset(ErrorReport::KIND_LABELS[$kind])) {
            $q->where('kind', $kind);
        }
        if (! $showResolved) {
            $q->whereNull('resolved_at');
        }
        $rows = $q->limit(200)->get();
        $counts = ErrorReport::query()->whereNull('resolved_at')
            ->where('created_at', '>=', now()->subDay())
            ->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind');

        // Claude（朝チェック）が読む形（2026-12-16 小沼さん「ECSのエラーもClaude側でわかるように」）。
        // Accept: application/json のときだけ。画面の一覧と同じ並び・同じ絞り込み。
        // ⚠ 中身（detail）は長いことがあるので頭の500字だけ。
        if ($request->wantsJson()) {
            return response()->json([
                'counts24h' => $counts,
                'rows' => $rows->map(fn (ErrorReport $r) => [
                    'id' => $r->id,
                    'kind' => $r->kind,
                    'label' => ErrorReport::KIND_LABELS[$r->kind] ?? $r->kind,
                    'message' => $r->message,
                    'detail' => mb_substr((string) $r->detail, 0, 500),
                    'url' => $r->url,
                    'who' => $r->person_name,
                    'count' => $r->count,
                    'created_at' => $r->created_at?->toIso8601String(),
                    'last_seen_at' => $r->last_seen_at?->toIso8601String(),
                    'resolved_at' => $r->resolved_at?->toIso8601String(),
                ])->values(),
            ]);
        }

        return view('error_reports', [
            'rows' => $rows,
            'kind' => $kind,
            'showResolved' => $showResolved,
            'counts24h' => $counts,
        ]);
    }

    public function resolve(Request $request, int $id)
    {
        $row = ErrorReport::findOrFail($id);
        $row->resolved_at = $row->resolved_at ? null : now();
        $row->save();

        return back()->with('status', $row->resolved_at ? '「直した」にしました。' : '「直した」を外しました。');
    }

    /** 一覧に出すための短い説明（ブラウザ名だけ）。 */
    public static function browser(?string $ua): string
    {
        $ua = (string) $ua;
        $os = Str::contains($ua, 'iPhone') ? 'iPhone' : (Str::contains($ua, 'Android') ? 'Android' : (Str::contains($ua, 'Mac') ? 'Mac' : (Str::contains($ua, 'Windows') ? 'Windows' : '')));
        $br = Str::contains($ua, 'Edg/') ? 'Edge' : (Str::contains($ua, 'Chrome') ? 'Chrome' : (Str::contains($ua, 'Safari') ? 'Safari' : (Str::contains($ua, 'Firefox') ? 'Firefox' : '')));

        return trim($os.' '.$br);
    }
}
