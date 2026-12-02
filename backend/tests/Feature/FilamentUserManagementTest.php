<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Resources\UserResource\Pages\ViewUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** US-702 — block / unblock accounts. */
class FilamentUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocking_revokes_tokens_and_unblocking_restores_access(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $driver = User::factory()->approvedDriver()->create();
        $driver->driverProfile->update(['is_online' => true]);
        $token = $driver->createToken('mobile-app')->plainTextToken;

        Livewire::actingAs($admin)->test(ListUsers::class)->assertOk()->assertCanSeeTableRecords([$driver]);

        Livewire::actingAs($admin)->test(ViewUser::class, ['record' => $driver->getKey()])
            ->assertOk()
            ->callAction('block', ['reason' => 'Fraude au paiement'])
            ->assertHasNoActionErrors();

        $driver->refresh();
        $this->assertFalse($driver->is_active);
        $this->assertSame(0, $driver->tokens()->count());
        $this->assertFalse($driver->driverProfile->is_online);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.blocked']);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        Livewire::actingAs($admin)->test(ViewUser::class, ['record' => $driver->getKey()])
            ->callAction('unblock')->assertHasNoActionErrors();
        $this->assertTrue($driver->fresh()->is_active);
    }
}
