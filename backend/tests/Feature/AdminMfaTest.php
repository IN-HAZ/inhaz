<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** US-701 — back-office MFA is mandatory. */
class AdminMfaTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email' => 'boss@inhaz.test', 'password' => bcrypt('secret-pass')]);
    }

    public function test_panel_requires_app_mfa(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertTrue($panel->isMultiFactorAuthenticationRequired());
        $this->assertNotEmpty($panel->getMultiFactorAuthenticationProviders());
    }

    public function test_admin_with_2fa_must_pass_challenge_after_password(): void
    {
        $admin = $this->admin();
        $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

        Livewire::test(Login::class)
            ->fillForm(['email' => 'boss@inhaz.test', 'password' => 'secret-pass'])
            ->call('authenticate')
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_totp_secret_is_encrypted_at_rest(): void
    {
        $admin = $this->admin();
        $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

        $this->assertSame('JBSWY3DPEHPK3PXP', $admin->fresh()->getAppAuthenticationSecret());
        $this->assertNotSame('JBSWY3DPEHPK3PXP', DB::table('users')->where('id', $admin->id)->value('app_authentication_secret'));
    }
}
