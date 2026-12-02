<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** US-603 — dispute filing. */
class DisputeTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_files_dispute_with_photos_and_admin_is_notified(): void
    {
        Storage::fake('private');
        $admin = User::factory()->admin()->create();
        $trip = Trip::factory()->create(['status' => 'DELIVERED']);
        $client = User::find($trip->client_user_id);

        $this->actingAs($client)->post("/api/v1/trips/{$trip->id}/dispute", [
            'category' => 'damage',
            'description' => 'Le carton est arrivé écrasé.',
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('complaint.photos_count', 2);

        $this->assertDatabaseHas('complaints', ['trip_id' => $trip->id, 'against_id' => $trip->driver_user_id, 'status' => 'open']);
        $this->assertCount(2, Storage::disk('private')->files("disputes/{$trip->id}"));
        $this->assertSame(1, $admin->notifications()->count());

        // One open dispute per user per trip.
        $this->actingAs($client)->postJson("/api/v1/trips/{$trip->id}/dispute", ['category' => 'delay', 'description' => 'Encore un souci ici.'])
            ->assertStatus(422);
        $this->actingAs($client)->getJson('/api/v1/complaints')->assertOk()->assertJsonCount(1, 'complaints');
    }

    public function test_outsider_cannot_file_and_invalid_category_rejected(): void
    {
        $trip = Trip::factory()->create();
        $this->actingAs(User::factory()->create())->postJson("/api/v1/trips/{$trip->id}/dispute", ['category' => 'damage', 'description' => 'xxxxxxxxxxxx'])->assertForbidden();
        $this->actingAs(User::find($trip->client_user_id))->postJson("/api/v1/trips/{$trip->id}/dispute", ['category' => 'nope', 'description' => 'xxxxxxxxxxxx'])->assertUnprocessable();
    }
}
