<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * スタッフの月のアサインから「請求書に出てくるはずの品目」を作る（2026-10-13 baba「請求書の作り方を見て要りそうな情報を載せて」）。
 *
 * 元＝ドライブ「【マニュアル】請求書作成（26年5月～）」（野口さん・INVOYへの入力方法）。書き方・単価はここに合わせる。
 *   基本報酬：オンライン 6,000／リアル 9,000（1日2案件＝×1.5・3案件＝×2）
 *   手当：MC・スライド 1,000/案件、ロング・宿泊（前泊）・運転・事前レクチャー/リハーサル 2,000/回、前日設営 4,000/回
 *   大型手当 3,000/回＝本番・規模「大型」の案件は自動で数える（2026-12-09 小沼さん）。日給は人ごとの金額があればそちら（$rates）
 *   交通費：往復3,000円まで（税区分は対象外）
 * ⚠ 金額は**標準単価での目安**。本当は人ごとに日当も交通費も違う（2026-08-17 baba）＝「合っているか」の判定には使わない。
 * ⚠ 運転・スライド・事前レクチャーは、社員が「手当の記録」（staff_allowances・単価の正本＝StaffAllowances）に入れたぶんを足す。
 *   交通費・キャンセル料はECSでは分からない＝「要確認」として出すだけ。
 * ⚠ 単価をここ以外に書かない（マニュアルが変わったらここ1か所を直す）。
 * ⚠ 手当の金額は請求書チェックの「⚙ 手当の種類と金額」タブで変えられる（2026-12-09 小沼さん）＝手当は必ず
 *   StaffAllowances::amountOn（その日の金額）で数える。下の MC・LONG などの定数は、DBが無いときの予備。
 */
final class StaffInvoiceDraft
{
    public const BASE = ['オンライン' => 6000, 'リアル' => 9000];

    public const MC = 1000;

    public const LONG = 2000;

    public const STAY = 2000;

    public const REHEARSAL = 2000;

    public const PREP = 4000;

    public const TRAVEL_CAP = 3000;

    /**
     * @param  list<array{ymd:string, name:string, format:string, roleCode:string, dayType:string, lodging:string, cancelled:bool, status:string}>  $cases
     * @param  array{リアル?: int|null, オンライン?: int|null}  $rates  人ごとの日給（people.daily_rate_real／daily_rate_online・2026-12-09 小沼さん）。空・0＝標準（BASE）
     * @return array{items: list<array{label:string, qty:string, price:int, amount:int}>, total:int, checks: list<string>}
     */
    public static function build(array $cases, string $station = '', array $allowances = [], array $rates = []): array
    {
        $items = [];
        $checks = [];
        // 1日分の日給＝その人の日給が入っていればそれ、無ければ標準（BASE）。
        // ⚠ 1日分の金額は必ずここから取る（1日2・3案件の×1.5・×2、4時間以上のリハ＝1日分も同じ）。
        $hasOwn = fn (string $kind) => (int) ($rates[$kind] ?? 0) > 0;
        $base = fn (string $kind) => $hasOwn($kind) ? (int) $rates[$kind] : self::BASE[$kind];
        $md = fn (string $ymd) => Carbon::parse($ymd)->format('n/j');
        // 手当の1回の金額は「その日の金額」（2026-12-09 小沼さん「⚙ 手当の種類と金額」で変えられる＝変えた日より前は前の金額）。
        $priceOn = fn (string $kind, string $ymd, int $fallback) => StaffAllowances::amountOn($kind, $ymd) ?? $fallback;
        // 日付 => 回数 を、金額ごとに分ける（1か月の中で金額が変わったら、金額ごとに別の行にする）。日付の早い順。
        $splitByPrice = function (string $kind, array $perDay, int $fallback) use ($priceOn) {
            ksort($perDay);
            $groups = [];
            foreach ($perDay as $ymd => $n) {
                $groups[$priceOn($kind, (string) $ymd, $fallback)][$ymd] = $n;
            }

            return $groups;
        };
        // 「10/5、12、20」の書き方（マニュアルの例どおり＝同じ月は日だけ続ける）。
        $days = function (array $ymds) {
            sort($ymds);
            $out = [];
            $lastMonth = null;
            foreach ($ymds as $y) {
                $d = Carbon::parse($y);
                $out[] = $lastMonth === $d->month ? (string) $d->day : $d->format('n/j');
                $lastMonth = $d->month;
            }

            return implode('、', $out);
        };

        $live = array_values(array_filter($cases, fn ($c) => ! $c['cancelled']));
        $main = array_values(array_filter($live, fn ($c) => in_array($c['dayType'], ['', '本番'], true)));

        // ① 基本報酬（本番の日だけ）。同じ日・同じ種類の案件数で 1／2／3案件/日 に分ける。
        $byKindDay = [];
        foreach ($main as $c) {
            // ⚠ リアル／リアルロング／オンラインの見分けは正本 ProjectFormats::countCode だけ（手当が変わるところ）。
            $kind = ProjectFormats::countCode($c['format']) === 'online' ? 'オンライン' : 'リアル';
            $byKindDay[$kind][$c['ymd']] = ($byKindDay[$kind][$c['ymd']] ?? 0) + 1;
        }
        foreach (['オンライン', 'リアル'] as $kind) {
            $groups = [];
            foreach ($byKindDay[$kind] ?? [] as $ymd => $n) {
                $groups[min($n, 3)][] = $ymd;
            }
            ksort($groups);
            foreach ($groups as $n => $ymds) {
                $price = (int) ($base($kind) *[1 => 1, 2 => 1.5, 3 => 2][$n]);
                $items[] = ['label' => $kind.'イベント'.($n > 1 ? $n.'案件/日' : '').'：'.$days($ymds),
                    'qty' => count($ymds).'日', 'price' => $price, 'amount' => $price * count($ymds)];
            }
        }

        // 手で入れた手当（「手当の記録」・2026-10-13）。$allowances は StaffAllowances::row の形。
        // ⚠ MC・ロング・前日設営・事前リハーサル・宿泊はアサインから自動でも数える＝**自動で数えた日と同じ日の手入力は足さない**
        //   （二重に数えない）。重なったものは「要確認」で知らせる。自動で拾えない日（アサインに無い仕事）だけ足す。
        $byKind = [];
        foreach ($allowances as $a) {
            $byKind[$a['kind']][] = $a;
        }
        $overlap = [];
        $addManualDays = function (array &$perDay, string $kind) use ($byKind, &$overlap, $md) {
            foreach ($byKind[$kind] ?? [] as $a) {
                if (isset($perDay[$a['date']])) {
                    $overlap[] = $kind.' '.$md($a['date']);

                    continue;
                }
                $perDay[$a['date']] = $a['count'];
            }
        };

        // ② MC手当（案件ごと・同じ日に2案件なら「(2案件)」）。
        $mc = [];
        foreach ($main as $c) {
            if ($c['roleCode'] === AssignmentRole::MC) {
                $mc[$c['ymd']] = ($mc[$c['ymd']] ?? 0) + 1;
            }
        }
        $addManualDays($mc, 'MC手当');
        // 大型MC手当は通常のMC手当と併用不可（規定）＝大型MCを入れた日は、MC手当から外す。
        foreach ($byKind['大型MC手当'] ?? [] as $a) {
            if (isset($mc[$a['date']])) {
                unset($mc[$a['date']]);
                $overlap[] = 'MC手当 '.$md($a['date']).'（大型MC手当と併用不可）';
            }
        }
        foreach ($splitByPrice('MC手当', $mc, self::MC) as $unit => $g) {
            $label = implode('、', array_map(fn ($y, $n) => $md($y).($n > 1 ? '('.$n.'案件)' : ''), array_keys($g), $g));
            $n = array_sum($g);
            $items[] = ['label' => 'MC手当：'.$label, 'qty' => $n.'案件', 'price' => $unit, 'amount' => $unit * $n];
        }

        // ③ ロング手当（実施形態がリアルロング）。
        $long = array_fill_keys(array_unique(array_map(fn ($c) => $c['ymd'], array_filter($main, fn ($c) => ProjectFormats::countCode($c['format']) === 'long'))), 1);
        $addManualDays($long, 'ロング手当');
        foreach ($splitByPrice('ロング手当', $long, self::LONG) as $unit => $g) {
            $n = array_sum($g);
            $items[] = ['label' => 'ロング手当：'.$days(array_keys($g)), 'qty' => $n.'回', 'price' => $unit, 'amount' => $unit * $n];
        }

        // ④ 前日設営手当・⑤ 事前リハーサル手当・4時間以上のリハ＝1日分は、**手当の記録だけを見る**（2026-10-13 baba）。
        //   アサインの前日設営・リハ日は StaffAllowances::syncAuto が手当の記録へ自動で入れる＝ここで数え直さない
        //   （消した・種類を切り替えた、を正しく反映するため）。
        $prepRows = $byKind['前日設営手当'] ?? [];
        if ($prepRows) {
            $perDay = [];
            foreach ($prepRows as $a) {
                $perDay[$a['date']] = ($perDay[$a['date']] ?? 0) + $a['count'];
            }
            foreach ($splitByPrice('前日設営手当', $perDay, self::PREP) as $unit => $g) {
                $n = array_sum($g);
                $items[] = ['label' => '前日設営手当：'.$days(array_keys($g)), 'qty' => $n.'回', 'price' => $unit, 'amount' => $unit * $n];
            }
        }
        foreach ($byKind['事前リハーサル手当'] ?? [] as $a) {
            $what = $a['project'] !== '' ? $a['project'] : $a['note'];
            $items[] = ['label' => '事前リハーサル手当：'.$md($a['date']).($what !== '' ? '（'.$what.'リハーサル）' : ''), 'qty' => $a['count'].'回', 'price' => $a['unit'], 'amount' => $a['amount']];
        }
        foreach ($byKind[StaffAllowances::SIX_HOURS] ?? [] as $a) {
            $kindName = $a['unit'] === self::BASE['オンライン'] ? 'オンライン' : 'リアル';
            $what = $a['project'] !== '' ? $a['project'] : $a['note'];
            // 手当の記録には標準の金額で入っている＝その人の日給があればそちらで数える（2026-12-09 小沼さん）。
            $unit = $hasOwn($kindName) ? $base($kindName) : $a['unit'];
            $items[] = ['label' => $kindName.'イベント（4時間以上のリハ・設営＝1日分）：'.$md($a['date']).($what !== '' ? '（'.$what.'）' : ''),
                'qty' => $a['count'].'日', 'price' => $unit, 'amount' => $unit * $a['count']];
        }

        // ⑤' 大型手当（2026-12-09 小沼さん）。本番の日・規模が「大型」の案件ごとに自動で数える
        //   （規模の決め方の正本＝PositionTemplate::scaleOf＝参加人数が先）。手入力も同じ日なら足さない（MC・ロングと同じ）。
        //   ⚠ 下の「1件1行で出すもの」からは大型手当を外した（ここで手入力ぶんもまとめて数える＝二重にしない）。
        $big = [];
        foreach ($main as $c) {
            if (($c['scale'] ?? '') === '大型') {
                $big[$c['ymd']] = ($big[$c['ymd']] ?? 0) + 1;
            }
        }
        $addManualDays($big, '大型手当');
        foreach ($splitByPrice('大型手当', $big, (int) StaffAllowances::KINDS['大型手当']) as $unit => $g) {
            $n = array_sum($g);
            // 1日1回なら「11/5、12」、同じ日に2案件以上ある日は MC手当と同じく「11/5(2案件)」。
            $label = max($g) > 1
                ? implode('、', array_map(fn ($y, $c) => $md($y).($c > 1 ? '('.$c.'案件)' : ''), array_keys($g), $g))
                : $days(array_keys($g));
            $items[] = ['label' => '大型手当：'.$label, 'qty' => $n.'回', 'price' => $unit, 'amount' => $unit * $n];
        }

        // ⑥ 宿泊（前泊）手当（案件の宿泊が前泊あり）。前泊した日＝前日。＋手入力（後泊など）。
        $stayDays = [];
        foreach ($main as $c) {
            if (Lodging::hasPreStay($c['lodging'])) {
                $prev = Carbon::parse($c['ymd'])->subDay()->format('Y-m-d');
                $stayDays[$prev] = 1;
                $stay = $priceOn('宿泊手当', $prev, self::STAY);
                $items[] = ['label' => '前泊手当：'.$md($prev).'（'.$md($c['ymd']).'本番の'.$c['name'].'のため）'
                    .(str_contains($c['lodging'], '一部') ? '※一部前泊＝本人が泊まったか確認' : ''),
                    'qty' => '1回', 'price' => $stay, 'amount' => $stay];
            }
        }
        foreach ($byKind['宿泊手当'] ?? [] as $a) {
            if (isset($stayDays[$a['date']])) {
                $overlap[] = '宿泊手当 '.$md($a['date']);

                continue;
            }
            $what = $a['note'] !== '' ? $a['note'] : $a['project'];
            $items[] = ['label' => '宿泊手当：'.$md($a['date']).($what !== '' ? '（'.$what.'）' : ''), 'qty' => $a['count'].'回', 'price' => $a['unit'], 'amount' => $a['amount']];
        }

        // ⑦ 手で入れるだけの手当（運転・スライド・事前レクチャー・その他。大型は上の⑤'）。
        //   運転・スライドは日付を並べて1行、ほかは1件1行。
        foreach (['運転手当', 'スライド手当'] as $kind) {
            if (empty($byKind[$kind])) {
                continue;
            }
            // 1回の金額ごとに分ける（月の途中で金額を変えたとき・2026-12-09 小沼さん）。
            $byUnit = [];
            foreach ($byKind[$kind] as $a) {
                $byUnit[$a['unit']][$a['date']] = ($byUnit[$a['unit']][$a['date']] ?? 0) + $a['count'];
            }
            uasort($byUnit, fn ($x, $y) => strcmp((string) min(array_keys($x)), (string) min(array_keys($y))));
            foreach ($byUnit as $unit => $perDay) {
                ksort($perDay);
                $n = array_sum($perDay);
                $label = implode('、', array_map(fn ($y, $c) => $md($y).($c > 1 ? '('.$c.'回)' : ''), array_keys($perDay), $perDay));
                $items[] = ['label' => $kind.'：'.$label, 'qty' => $n.($kind === 'スライド手当' ? '案件' : '回'), 'price' => $unit, 'amount' => $unit * $n];
            }
        }
        // 1件1行で出すもの（報酬規定「■追加報酬（手当）」・2026-10-13）。キャンセル料・遅刻の減額もここ。
        $perRow = ['事前レクチャー手当', 'MC巡回手当', '大型MC手当', '英語手当', 'リーダー手当', 'ディレクター手当',
            '片付け手当', '深夜設営手当', 'キャンセル料', StaffAllowances::LATE, 'その他'];
        // 画面から足した種類（2026-12-09 小沼さん）も1件1行。止めた種類も、入っている行は数える。
        foreach (StaffAllowances::customKinds(true) as $kind) {
            $perRow[] = $kind;
        }
        foreach ($perRow as $kind) {
            foreach ($byKind[$kind] ?? [] as $a) {
                $what = $a['project'] !== '' ? $a['project'] : $a['note'];
                $name = $kind === 'その他' ? ($a['note'] !== '' ? $a['note'] : 'その他') : $kind;
                // 遅刻の減額は引く（マイナス）。
                $sign = $kind === StaffAllowances::LATE ? -1 : 1;
                $items[] = ['label' => $name.'：'.$md($a['date']).($kind !== 'その他' && $what !== '' ? '（'.$what.'）' : ''),
                    'qty' => $a['count'].'回', 'price' => $sign * $a['unit'], 'amount' => $sign * $a['amount']];
            }
        }

        // ECSでは分からないもの＝見る人が確かめる。
        $checks[] = '交通費：最寄り駅'.($station !== '' ? '「'.$station.'」' : '（名簿に未入力）').'から。往復'.number_format(self::TRAVEL_CAP).'円までに収まっているか（税区分は対象外）';
        $checks[] = $allowances
            ? '運転・スライド・事前レクチャー・リーダー・英語などの手当は「手当の記録」に入っているぶんだけ数えています'
            : '運転手当（20分以上運転）・スライド手当・事前レクチャー手当などは「手当の記録」にまだ入っていません（請求書にあれば確かめて入れてください）';
        // 前日設営・リハで集合・解散の時刻が無い日（2026-12-09 小沼さん：4時間以上なら1日分）。
        $noTime = array_values(array_filter($allowances, fn ($a) => ($a['note'] ?? '') === StaffAllowances::NO_TIME_NOTE));
        if ($noTime) {
            $checks[] = '前日設営・リハの時間が分かりません：'.implode('、', array_map(fn ($a) => $md($a['date']).' '.$a['kind'], $noTime))
                .'（案件に集合・解散の時刻がありません。4時間以上なら、手当の記録で「1日分として数える」に切り替えてください）';
        }
        if ($overlap) {
            $checks[] = '手当の記録のうち、アサインから自動で数えた日と同じ日のものは二重に数えていません：'.implode('、', $overlap);
        }
        $own = array_values(array_filter(['リアル', 'オンライン'], $hasOwn));
        if ($own) {
            $checks[] = '日給はこの人だけの金額で数えています：'.implode('・', array_map(fn ($k) => $k.' '.number_format($base($k)).'円', $own));
        }
        $cancelled = array_values(array_filter($cases, fn ($c) => $c['cancelled']));
        if ($cancelled) {
            $checks[] = 'キャンセル料の対象かも：'.implode('、', array_map(fn ($c) => $md($c['ymd']).' '.$c['name'], $cancelled))
                .'（前日＝1/3・当日（前日19時〜集合1時間前）＝1/2・集合1時間前を過ぎてから＝全額＋交通費／体調不良は対象外。あれば手当の記録に「キャンセル料」で入れてください）';
        }
        $spare = array_filter($live, fn ($c) => $c['dayType'] === '予備日');
        if ($spare) {
            $checks[] = '予備日のアサインが'.count($spare).'件あります（実施したかどうか確認）';
        }
        $tentative = array_filter($live, fn ($c) => $c['status'] === '仮');
        if ($tentative) {
            $checks[] = 'まだ「仮」のアサインが'.count($tentative).'件あります（本当に出たか確認）';
        }

        return ['items' => $items, 'total' => array_sum(array_column($items, 'amount')), 'checks' => $checks];
    }
}
