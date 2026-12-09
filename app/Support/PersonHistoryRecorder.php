<?php

namespace App\Support;

use App\Models\Person;
use App\Models\PersonHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * 人（社員・スタッフ）の情報の編集履歴を残す係（先人 #48／2026-12-09 小沼さん）。
 * **記録の入口はここ1か所だけ。** 案件の ProjectHistoryRecorder と同じ作り。
 *
 * なぜ Person モデルの保存イベントから呼ぶか：
 *   人の情報を書き換える入口は多い（スタッフ名簿・社員名簿・マイプロフィール・スタッフ画面・初期設定・
 *   アカウント発行・名簿CSV取込・請求書チェックの日給・サイズ一覧 など）。画面ごとに書くと必ず書き忘れる。
 *
 * 人の表の外にある「できるポジション」「NGペア」は、保存の処理（PersonController::staffUpdate）から
 * recordNote で前後をまとめて1行ずつ残す。
 */
class PersonHistoryRecorder
{
    private static bool $enabled = true;

    /** 履歴を残さずに処理する（見本データ・一括取込用）。 */
    public static function withoutRecording(callable $callback)
    {
        $previous = self::$enabled;
        self::$enabled = false;
        try {
            return $callback();
        } finally {
            self::$enabled = $previous;
        }
    }

    /**
     * いま残せるか。⚠ 保存先の表が無い（migrate 前の）サーバーでは黙って残さない＝人の保存は必ず通す。
     */
    public static function available(): bool
    {
        if (! self::$enabled) {
            return false;
        }
        try {
            return Schema::hasTable('person_histories');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function recordCreated(Person $person): void
    {
        if (self::available()) {
            self::write($person, 'created', null, null, null);
        }
    }

    public static function recordDeleted(Person $person): void
    {
        if (self::available()) {
            self::write($person, 'deleted', null, null, null);
        }
    }

    /** 変わった項目を1行ずつ残す（Person の updated イベントから）。 */
    public static function recordUpdated(Person $person): void
    {
        if (! self::available()) {
            return;
        }
        foreach (array_keys($person->getChanges()) as $field) {
            if (! PersonFieldLabels::isTracked($field)) {
                continue;
            }
            $old = PersonFieldLabels::display($field, $person->getOriginal($field));
            $new = PersonFieldLabels::display($field, $person->getAttribute($field));
            if ($old === $new) {
                continue;
            }
            // 個人情報（生年月日）は値を残さない。「変わった」ことだけ分かればよい。
            if (PersonFieldLabels::hidesValue($field)) {
                [$old, $new] = [null, '（変更あり・値は残していません）'];
            }
            self::write($person, 'updated', $field, $old, $new);
        }
    }

    /** 人の表の外の変更（できるポジション・NGペア）を1行残す。$label が「項目」欄に出る。 */
    public static function recordNote(Person $person, string $label, ?string $old, ?string $new): void
    {
        if (self::available()) {
            self::write($person, 'updated', null, $old, $new, $label);
        }
    }

    private static function write(Person $person, string $action, ?string $field, ?string $old, ?string $new, ?string $label = null): void
    {
        $me = Auth::user();

        PersonHistory::create([
            'target_id'   => (string) $person->id,
            'target_name' => $person->name,
            'action'      => $action,
            'field'       => $field,
            'field_label' => $label ?? ($field ? PersonFieldLabels::label($field) : null),
            'old_value'   => $old,
            'new_value'   => $new,
            'person_id'   => $me->id ?? null,
            'person_name' => $me->name ?? null,
            'source'      => HistorySource::current(),
        ]);
    }
}
