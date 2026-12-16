<?php

namespace Tests;

use App\Models\Person;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // 取込の差分が覚えている名前（static）を毎回空にする。残ると別のテストの人の名前が出る（2026-12-16）。
        \App\Support\SheetDiff::forgetNames();
    }

    /**
     * 「この人でログイン中＋メール2段階認証（OTP）も確認済み」の状態を作る。
     *
     * 業務画面は auth → 2段階認証(EnsureTwoFactor) → 権限(tier) の順にガードされる。
     * 認証以外の機能を単体で試したいテストでは、ログインの流れそのものはテスト対象外なので、
     * ここで一気に「通過済み」の状態にしてから本題（案件・アサイン等）を検証する。
     *
     * ※ 認証の作り替え（Fortify/OTP）で通過条件が変わったら、直すのはこの1か所だけで済む。
     */
    protected function actingAsPerson(Person $user): static
    {
        return $this->actingAs($user)->withSession(['twofa_ok' => true]);
    }
}
