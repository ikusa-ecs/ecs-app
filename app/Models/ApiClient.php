<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * 外のシステムに渡す鍵（API第一弾・2026-12-02）。システムごとに1本。
 *
 * ⚠ 鍵そのものはDBに入れない。sha256 にしたもの（token_hash）だけ持つ。
 *   鍵は issue() したときの返り値で1回だけ手に入る＝画面に1回だけ出す。
 */
class ApiClient extends Model
{
    /** 鍵の頭に付ける目印（どこの鍵か見て分かるように）。 */
    public const PREFIX = 'ecs_';

    protected $fillable = ['name', 'token_hash', 'created_by', 'last_used_at', 'revoked_at'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** 鍵を元に戻せない形にする（照合もこれで行う）。 */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * 新しい鍵を発行する。返り値＝[台帳の行, 鍵そのもの]。鍵はこのときしか分からない。
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(string $name, ?string $createdBy = null): array
    {
        $token = self::PREFIX.Str::random(48);
        $client = self::create([
            'name' => $name,
            'token_hash' => self::hashToken($token),
            'created_by' => $createdBy,
        ]);

        return [$client, $token];
    }

    /** 鍵から、使える（止めていない）行を探す。無ければ null。 */
    public static function findActiveByToken(?string $token): ?self
    {
        if (! $token || ! str_starts_with($token, self::PREFIX)) {
            return null;
        }

        return self::where('token_hash', self::hashToken($token))
            ->whereNull('revoked_at')
            ->first();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
