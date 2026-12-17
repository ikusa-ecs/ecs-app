<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\PersonHistory;
use App\Support\OfficeScope;
use App\Support\PersonHistoryRecorder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * 人の情報の編集履歴（/person-history）。2026-12-17 小沼さん
 * 「スタッフさんや社員さんがプロフィールを編集してくれたら、1枚のページでわかるように」。
 *
 * 記録そのものは PersonHistoryRecorder（人の保存のたびに自動）が残している。
 * これまでは名簿の詳細で1人ずつしか見られなかったので、全員ぶんを1枚に並べる。
 * 「編集履歴」の3つめのタブ（案件の情報／アサイン／人の情報）。メニューは増やさない。
 *
 * はじめは「本人が自分で直したもの」だけ（＝プロフィールの更新に気づくための画面）。切り替えれば全部。
 * 見える範囲は拠点で絞る（案件の編集履歴と同じ）。見るだけ・消せない。
 * 生年月日の値は記録の時点で残していない（「変更あり」だけ）。
 */
class PersonHistoryController extends Controller
{
    private const PER_PAGE = 100;

    private const PERIODS = [
        '7'   => '直近7日',
        '30'  => '直近30日',
        '90'  => '直近90日',
        'all' => 'すべて',
    ];

    /** だれが直したか：self＝本人が自分で／others＝本人以外（社員・管理者・自動）／all＝すべて。 */
    private const BY = [
        'self'   => '本人が自分で直したもの',
        'others' => '本人以外が直したもの',
        'all'    => 'すべて',
    ];

    public function index(Request $request)
    {
        $period = (string) $request->query('period', '30');
        if (! isset(self::PERIODS[$period])) {
            $period = '30';
        }
        $by = (string) $request->query('by', 'self');
        if (! isset(self::BY[$by])) {
            $by = 'self';
        }
        $target = trim((string) $request->query('target', ''));

        $base = [
            'period' => $period, 'periods' => self::PERIODS,
            'by' => $by, 'byOptions' => self::BY,
            'target' => $target, 'targetOptions' => collect(),
        ];

        if (! PersonHistoryRecorder::available()) {
            return view('person_history', $base + [
                'histories' => new LengthAwarePaginator([], 0, self::PER_PAGE),
                'needsSetup' => true,
            ]);
        }

        // 見てよい人（拠点で絞る）。全拠点なら null＝絞らない。
        $office = OfficeScope::filter($request);
        $visibleIds = $office === null
            ? null
            : OfficeScope::applyToPeople(Person::query(), $office)->pluck('id')->all();

        $scope = fn () => PersonHistory::query()
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('target_id', $visibleIds));

        $query = $scope()->orderByDesc('id');
        if ($target !== '') {
            $query->where('target_id', $target);
        }
        if ($period !== 'all') {
            $query->where('created_at', '>=', Carbon::today()->subDays((int) $period));
        }
        if ($by === 'self') {
            $query->whereColumn('person_id', 'target_id');
        } elseif ($by === 'others') {
            // 変えた人が空（自動の処理）も「本人以外」に入れる。`!=` だけだと空の行が落ちる。
            $query->where(fn ($q) => $q->whereNull('person_id')->orWhereColumn('person_id', '!=', 'target_id'));
        }

        // 人のプルダウンは「履歴に出てくる人」だけ（groupBy＋max＝MySQLでも通る書き方・案件の履歴と同じ）。
        $targetOptions = $scope()
            ->selectRaw('target_id, max(target_name) as target_name')
            ->groupBy('target_id')
            ->orderBy('target_name')
            ->get();

        return view('person_history', array_merge($base, [
            'histories' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'targetOptions' => $targetOptions,
            'needsSetup' => false,
        ]));
    }
}
