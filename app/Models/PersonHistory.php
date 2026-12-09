<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 人の情報の編集履歴の1行（先人 #48／2026-12-09）。テーブルは person_histories。
 * 1行＝1項目の変更。書き込みは App\Support\PersonHistoryRecorder からのみ。
 */
class PersonHistory extends Model
{
    protected $table = 'person_histories';

    protected $guarded = [];
}
