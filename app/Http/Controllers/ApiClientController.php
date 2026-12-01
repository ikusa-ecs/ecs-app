<?php

namespace App\Http\Controllers;

use App\Models\ApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * 外のシステムに渡す鍵の発行・停止（API第一弾・2026-12-02）。Administratorだけ（ルートで tier:admin）。
 * 鍵は発行したときに1回だけ画面に出す（session の api_new_token）。あとから見直す方法は作らない。
 */
class ApiClientController extends Controller
{
    public function store(Request $request)
    {
        $v = $request->validate(['name' => ['required', 'string', 'max:60']]);

        [$client, $token] = ApiClient::issue(trim($v['name']), Auth::id());
        Log::info('API鍵を発行', ['client_id' => $client->id, 'client' => $client->name, 'by' => Auth::id()]);

        return redirect('/admin-console')
            ->with('api_new_token', $token)
            ->with('api_new_name', $client->name);
    }

    public function revoke(ApiClient $client)
    {
        if (! $client->isRevoked()) {
            $client->update(['revoked_at' => now()]);
            Log::info('API鍵を停止', ['client_id' => $client->id, 'client' => $client->name, 'by' => Auth::id()]);
        }

        return redirect('/admin-console')->with('admin_status', '「'.$client->name.'」の鍵を止めました。');
    }
}
