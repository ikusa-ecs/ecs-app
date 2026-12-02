<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\MyMenu;
use App\Support\TestAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * 「マイメニュー」の並べ替え画面（2026-12-02）。左メニューのよく使う項目を本人が選んで並べる。
 *
 * ⚠ 変えられるのは**自分のぶんだけ**（人のIDを受け取らない）。画面の色（ThemeController）と同じ作り。
 * ⚠ どの項目が見えるか（権限）はここでは決めない。サイドバーが正本（くわしくは App\Support\MyMenu）。
 */
class MyMenuController extends Controller
{
    public function index()
    {
        return view('my_menu', ['savedKeys' => MyMenu::keysFor(Auth::user())]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'keys' => ['nullable', 'string', 'max:10000'],
        ]);

        $person = Auth::user();
        if (! $person instanceof Person) {
            return back();
        }

        $keys = MyMenu::withRequired(MyMenu::normalize(json_decode($data['keys'] ?? '[]', true)));
        // 空＝いままでどおりのメニューに戻す（列も空にしておく）。
        $json = $keys ? json_encode($keys, JSON_UNESCAPED_SLASHES) : null;
        if (TestAccounts::isMockOnly($person)) {
            // 見本専用のテストアカウントはDBに書かない（ログイン中のあいだだけ覚える）。
            session(["my_menu" => $json]);
        } else {
            $person->menu_prefs = $json;
            $person->save();
        }

        return redirect('/my-menu')->with('status', $keys
            ? 'マイメニューを保存しました（'.count($keys).'件）。左のメニューのいちばん上に出ます。'
            : 'マイメニューを空にしました。左のメニューは、いままでどおりの並びに戻ります。');
    }
}
