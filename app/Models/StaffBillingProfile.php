<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * スタッフの「請求元・振込先」（1人1行・毎月の請求書で使い回す・2026-12-09 小沼さん）。
 *
 * ⚠ 個人情報＝セキュリティ厳しめ：
 *   ・中身は全部 encrypted（APP_KEY で暗号化してDBに入れる）。DBを直接見ても読めない。
 *   ・見せてよい人の判定は App\Support\StaffBillingAccess の1か所だけ（本人／管理者以上。社員は名前と番号の有無だけ）。
 *   ・ログ・画面に渡すJSON・チャットワークに値を入れない。口座番号は本人の入力欄以外は下4けただけ（maskedNumber）。
 *   ・⚠ APP_KEY を変えると読めなくなる（本番の APP_KEY は変えない）。
 */
class StaffBillingProfile extends Model
{
    protected $table = 'staff_billing_profiles';

    protected $primaryKey = 'staff_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** 暗号化する項目（＝入力欄の項目）と、画面に出す名前。 */
    public const FIELDS = [
        'name' => '氏名',
        'postal' => '郵便番号',
        'address' => '住所',
        'building' => 'ビル名・部屋番号など',
        'tel' => '電話番号',
        'email' => 'メールアドレス',
        'reg_no' => '登録番号（インボイス）',
        'bank_name' => '金融機関名',
        'bank_branch' => '支店名',
        'bank_type' => '預金種別',
        'bank_number' => '口座番号',
        'bank_holder' => '口座名義（カナ）',
    ];

    /** 提出に必ず要る項目（ビル名・登録番号は無くてよい）。 */
    public const REQUIRED = ['name', 'postal', 'address', 'tel', 'email', 'bank_name', 'bank_branch', 'bank_type', 'bank_number', 'bank_holder'];

    protected function casts(): array
    {
        return array_fill_keys(array_keys(self::FIELDS), 'encrypted') + ['has_reg_no' => 'boolean'];
    }

    /** 提出に必要な項目が全部入っているか。 */
    public function isComplete(): bool
    {
        foreach (self::REQUIRED as $f) {
            if (trim((string) $this->{$f}) === '') {
                return false;
            }
        }

        return true;
    }

    /** 口座番号の下4けただけ（例 ****1234）。 */
    public function maskedNumber(): string
    {
        $n = preg_replace('/\D/', '', (string) $this->bank_number);

        return $n === '' ? '' : str_repeat('*', max(0, strlen($n) - 4)).substr($n, -4);
    }
}
