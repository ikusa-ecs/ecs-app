<?php

use App\Http\Controllers\Api\EventController;
use Illuminate\Support\Facades\Route;

/*
 * 外のシステム向けAPI（2026-12-02 API第一弾＝イベント情報を読むだけ）。
 * 入口は /api/v1/…。鍵の門＝App\Http\Middleware\ApiClientToken（鍵はAdministratorコンソールで発行）。
 * ⚠ 書き込み（POST/PUT/DELETE）はまだ作らない（小沼さん：慎重に計画してから）。
 */
Route::prefix('v1')->middleware(['api.client', 'throttle:60,1'])->group(function () {
    Route::get('/events', [EventController::class, 'index']);
    Route::get('/events/{id}', [EventController::class, 'show']);
    // エントリーした人の名前（大阪アサイン表のGASが「エントリー枠」に書くため・2026-12-17）
    Route::get('/entries', [\App\Http\Controllers\Api\EntryController::class, 'index']);
});
