<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** US-304 — address book. */
class SavedAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_crud_is_owner_scoped(): void
    {
        $me = User::factory()->create();
        $id = $this->actingAs($me)->postJson('/api/v1/addresses', [
            'label' => 'Maison', 'address' => 'Bd Zerktouni, Casablanca', 'latitude' => 33.58, 'longitude' => -7.63,
        ])->assertCreated()->json('address.id');

        $this->actingAs($me)->putJson("/api/v1/addresses/{$id}", ['label' => 'Bureau'])->assertOk()->assertJsonPath('address.label', 'Bureau');
        $this->actingAs($me)->getJson('/api/v1/addresses')->assertJsonCount(1, 'addresses');

        $other = User::factory()->create();
        $this->actingAs($other)->getJson('/api/v1/addresses')->assertJsonCount(0, 'addresses');
        $this->actingAs($other)->deleteJson("/api/v1/addresses/{$id}")->assertNotFound();

        $this->actingAs($me)->deleteJson("/api/v1/addresses/{$id}")->assertNoContent();
    }

    public function test_limit_and_validation(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me)->postJson('/api/v1/addresses', ['label' => 'X'])->assertUnprocessable();
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($me)->postJson('/api/v1/addresses', ['label' => "A{$i}", 'address' => 'x', 'latitude' => 33, 'longitude' => -7])->assertCreated();
        }
        $this->actingAs($me)->postJson('/api/v1/addresses', ['label' => 'A21', 'address' => 'x', 'latitude' => 33, 'longitude' => -7])->assertStatus(422);
    }
}
