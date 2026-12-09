<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Support\BirthDate;
use App\Support\TestAccounts;

/**
 * 初回ログインの初期設定ページ。
 *
 * 管理者が発行したてのアカウント（people.must_onboard = true）が初めてログインしたとき、
 * ここで「パスワードの設定」と「本人情報（身長・靴/衣装サイズ・都道府県・最寄り駅など）」を
 * まとめて入力してもらう。もともと自己登録(/register)で集めていた項目を、
 * 発行済みアカウントの本人が初回ログイン時に入れる運用に置き換えるためのもの。
 *
 * 設定が終わると must_onboard を false にして、通常画面（社員＝ダッシュボード／スタッフ＝ポータル）へ進む。
 */
class OnboardingController extends Controller
{
    /** 初期設定フォームを表示。 */
    public function show()
    {
        return view('onboarding', ['me' => Auth::user()]);
    }

    /** 入力を保存して初期設定を完了する。 */
    public function complete(Request $request)
    {
        $user = Auth::user();

        // 入力チェック（氏名必須・新パスワードは8文字以上＋確認一致）
        // 入社年月日は本人に入れてもらう（発行する管理者には分からないため・2026-08-24 baba）。
        // 社員は必須（名簿を社歴順に並べるため）。スタッフは分からないこともあるので任意。
        $request->validate([
            'name'      => ['required'],
            'name_kana' => ['required', 'string', 'max:255'],
            'email'     => ['nullable', 'email'],
            // パスワードは、まだ本人が決めていない人だけ必須。
            // ログイン案内メールのリンクから既に決めた人には画面にも出さない（2026-08-25）。
            'password'  => $user->password_set_at
                ? ['nullable', 'min:8', 'confirmed']
                : ['required', 'min:8', 'confirmed'],
            'hire_date' => [$user->role === 'employee' ? 'required' : 'nullable', 'date'],
            // 生年月日＝スタッフだけ必須（2026-12-09 小沼さん・飛行機や宿の手配に要る）。
            // ⚠ 社員はECSでは持たない（管理部門だけが把握）＝欄も出さず、送られても保存しない（下の apply もスタッフだけ）。
            // 決まり（未来日・15歳未満・1920年より前・無い日はエラー）の正本＝BirthDate::RULE。
            'birth_date' => $user->role === 'staff' ? array_merge(['required'], BirthDate::RULE) : ['nullable'],
        ], BirthDate::MESSAGES, [
            'name'      => '氏名',
            'name_kana' => 'ふりがな',
            'email'     => 'メールアドレス',
            'password'  => '新しいパスワード',
            'hire_date' => $user->role === 'staff' ? 'IKUSAで働き始めた年月' : '入社年月日',
        ] + BirthDate::LABELS);

        // テスト用アカウントはDBに実体が無い → セッションで「設定済み」にしてデモを先へ進める。
        if (TestAccounts::isTest($user)) {
            session(['ecs_onboarded' => true]);

            return redirect($this->homeFor($user))
                ->with('status', 'デモ用アカウントのため保存はされませんが、実際のスタッフはここで入力した内容が登録されます。設定完了として先へ進みます。');
        }

        // パスワード（モデルのキャストで自動ハッシュ化される）。
        // 入力があるときだけ更新する＝既に自分で決めている人は、その内容を消さない。
        if ($request->filled('password')) {
            $user->password = $request->input('password');
            $user->password_set_at = \Illuminate\Support\Carbon::now();
        }

        // 基本情報（旧・新規登録の項目）
        $user->name            = $request->input('name');
        $user->name_kana       = $request->input('name_kana');   // 五十音順の並びに使う
        $user->email           = $request->input('email') ?: $user->email;
        $user->office          = $request->input('office');
        $user->height          = $request->input('height');
        $user->shoe_size       = $request->input('shoe_size');
        $user->shirt_size      = $request->input('shirt_size');
        $user->prefecture      = $request->input('prefecture');
        $user->nearest_station = $request->input('nearest_station');
        // 入社年月日（未入力なら今まで入っていた値をそのまま残す）。
        $user->hire_date       = $request->input('hire_date') ?: $user->hire_date;
        // 生年月日（スタッフだけ。上で必須にしてあるので、ここに来るときは必ず入っている）。
        if ($user->role === 'staff') {
            BirthDate::apply($user, $request->all());
        }

        // スタッフの一言アピール（任意）
        if ($user->role === 'staff') {
            $user->appeal = $request->input('appeal');
        }

        // 初回設定 完了
        $user->must_onboard = false;
        $user->save();

        session(['ecs_onboarded' => true]);

        return redirect($this->homeFor($user))
            ->with('status', '初期設定が完了しました。ようこそ！ プロフィールはいつでも「マイプロフィール」から直せます。');
    }

    /** ログイン後の入口（スタッフ＝ポータル／社員＝ダッシュボード）。 */
    private function homeFor($user): string
    {
        return ($user->role === 'staff') ? '/staff-portal' : '/dashboard';
    }
}
