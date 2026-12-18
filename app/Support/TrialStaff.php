<?php

namespace App\Support;

use App\Models\Person;
use Illuminate\Support\Facades\Schema;

/**
 * 🧪お試しスタッフ（2026-12-17 小沼さん）。正本。
 *
 * ねらい：社員が、新しいアカウントを作らずに「スタッフの一連の動き」を試せるようにする
 *   （エントリー → 日別ボードに出る → 確定 → スタッフ画面の確定案件・カレンダー → 請求書 → 提出 → 請求書チェック）。
 *
 * 作り：名簿に本物のスタッフとして1人だけ置く（ID＝S-TRIAL・people.is_trial=true）。
 *   社員がスタッフ側の画面（/staff-portal・/staff/invoice）を開くと、いつもこの子になりかわって動く（門＝ActAsTrialStaff）。
 *   入口＝左メニューの「👁 スタッフ画面（お試し）」・公開ボードの「👁 スタッフ画面を見る」。
 *   中身は本物のスタッフなので、どの画面もそのまま動く。名前の頭の「🧪」で本物と見分ける。
 *   人数・集計・外への送信（チャットワーク・ドライブ・カレンダー）からは isTrial() で外す。
 *
 * 拠点：押した社員の拠点に合わせる（その拠点のスタッフと同じ案件が出るように）。1人だけなので、2人が同時に試すと混ざる（了承ずみ）。
 *   ほかの拠点で試したいときは、お試しの知らせの「拠点」欄で選べる（2026-12-18 小沼さん「東京の画面しか見れない」）。
 *   選んだ拠点はそのログインのあいだ覚える（セッション SESSION_OFFICE）。選んでいなければ自分の拠点。
 * ⚠ ID の数字部分が無いので、スタッフ番号の自動の振り方（数字の最大＋1）には影響しない。
 */
final class TrialStaff
{
    public const ID = 'S-TRIAL';

    public const NAME = '🧪お試しスタッフ';

    /** お試しで見る拠点を覚えておくセッションのキー（空＝自分の拠点）。 */
    public const SESSION_OFFICE = 'trial_staff_office';

    /**
     * お試しで使う拠点。知らせの欄で選んだ拠点（いまも使われている拠点のときだけ）、無ければ押した社員の拠点。
     */
    public static function officeFor(?string $myOffice): ?string
    {
        $picked = (string) session(self::SESSION_OFFICE, '');
        if ($picked !== '' && in_array($picked, OfficeScope::options(), true)) {
            return $picked;
        }

        return $myOffice;
    }

    /** その人（または people.id）がお試しスタッフか。 */
    public static function isTrial(mixed $person): bool
    {
        if ($person instanceof Person) {
            return (bool) ($person->is_trial ?? false) || $person->getKey() === self::ID;
        }

        return is_string($person) && $person === self::ID;
    }

    /** 列（people.is_trial）があるか。migrate 前のサーバーでも落ちないように。 */
    public static function available(): bool
    {
        try {
            return Schema::hasColumn('people', 'is_trial');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** お試しスタッフを用意する（無ければ作る）。拠点は押した社員に合わせる。 */
    public static function ensure(?string $office): Person
    {
        $p = Person::find(self::ID);
        $attrs = [
            'name' => self::NAME,
            'role' => 'staff',
            'permission' => 'staff',
            'office' => $office ?: OfficeScope::DEFAULT_OFFICE,
            'is_trial' => true,
            'active' => true,
            'must_onboard' => false,
            'in_assign_pool' => false,   // D・SDの候補に入れない（お試しはD・SDにしない）
        ];
        // 名簿の編集履歴には残さない（押すたびに拠点が変わるだけの行が増えるため）。
        return PersonHistoryRecorder::withoutRecording(function () use ($p, $attrs) {
            if ($p) {
                $p->fill($attrs);
                if ($p->isDirty()) {
                    $p->save();
                }

                return $p;
            }

            return Person::create(['id' => self::ID, 'email' => null, 'password' => null] + $attrs);
        });
    }
}
