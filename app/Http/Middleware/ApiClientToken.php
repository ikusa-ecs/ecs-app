<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * APIの門（2026-12-02 API第一弾）。
 *
 * 「Authorization: Bearer ecs_…」の鍵が台帳にあり、止めていなければ通す。
 * 鍵が無い・違う・止めた鍵は 401（何も返さない）。
 * 通したときは「いつ・どのシステムが・何を見たか」をログに残す（storage/logs）。
 */
class ApiClientToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $client = ApiClient::findActiveByToken($request->bearerToken());

        if (! $client) {
            return response()->json(['message' => '鍵がないか、使えない鍵です。'], 401);
        }

        // 最後に使った時刻（毎回書くとDBが忙しいので、1分以上あいたときだけ書く）
        if (! $client->last_used_at || $client->last_used_at->lt(now()->subMinute())) {
            $client->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        Log::info('API利用', [
            'client_id' => $client->id,
            'client' => $client->name,
            'path' => $request->path(),
            'query' => $request->query(),
            'ip' => $request->ip(),
        ]);

        $request->attributes->set('api_client', $client);

        return $next($request);
    }
}
