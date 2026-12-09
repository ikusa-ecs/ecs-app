<?php

namespace App\Support;

use App\Models\Person;
use App\Models\StaffBillingProfileLog;

/**
 * 請求元・振込先（個人情報）を「だれが、どこまで見てよいか」の正本（2026-12-09 小沼さん「セキュリティ厳しめ」）。
 *
 *   本人（スタッフ）              … 全部見る・直す（口座番号を全部出すのは本人の入力欄だけ）
 *   管理者以上（manager／admin）  … 全部見られる（口座番号は下4けた）。見たら記録に残す
 *   社員（employee）              … 名前と「登録番号が有るか」だけ。住所・振込先は見せない（PDFも伏せた版）
 *   見るだけ専用の共有アカウント  … 何も見せない（ReadOnlyAccounts）
 *
 * ⚠ 画面・PDF・ドライブへの格納で、個人情報を出す前に必ずここを通す。判定をほかに書かない。
 */
final class StaffBillingAccess
{
    /** 住所・振込先まで見てよいか。 */
    public static function canViewFull(?Person $viewer, string $staffId): bool
    {
        if (! $viewer || ReadOnlyAccounts::isReadOnly($viewer)) {
            return false;
        }
        if ((string) $viewer->id === $staffId) {
            return true;
        }

        return in_array($viewer->permission ?? '', ['manager', 'admin'], true);
    }

    /** 名前と「登録番号が有るか」だけを見てよいか（社員以上）。 */
    public static function canViewBasic(?Person $viewer): bool
    {
        return $viewer && ! ReadOnlyAccounts::isReadOnly($viewer)
            && in_array($viewer->permission ?? '', ['employee', 'manager', 'admin'], true);
    }

    /**
     * 記録を1行残す。action＝edit（直した）／view（本人以外が中身を見た）／pdf（本人以外が伏せていないPDFを開いた）／store（ドライブに格納した）。
     * ⚠ $fields は項目の名前だけ（値を渡さない）。
     *
     * @param  list<string>  $fields
     */
    public static function log(?Person $actor, string $staffId, string $action, array $fields = []): void
    {
        StaffBillingProfileLog::create([
            'staff_id' => $staffId,
            'actor_id' => $actor ? (string) $actor->id : null,
            'actor_name' => $actor ? mb_substr((string) $actor->name, 0, 100) : null,
            'action' => $action,
            'fields' => $fields ? mb_substr(implode(',', $fields), 0, 300) : null,
        ]);
    }
}
