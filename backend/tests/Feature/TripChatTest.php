<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Models\DriverProfile;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** US-503 — trip chat, and the client-map nearby drivers endpoint. */
class TripChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_participants_exchange_text_messages_in_realtime(): void
    {
        Event::fake([MessageSent::class]);
        $trip = Trip::factory()->create();
        $client = User::find($trip->client_user_id);
        $driver = User::find($trip->driver_user_id);

        $this->actingAs($client)->postJson("/api/v1/trips/{$trip->id}/messages", ['content' => 'Bonjour, 3e étage'])
            ->assertCreated()->assertJsonPath('message.content', 'Bonjour, 3e étage');
        Event::assertDispatched(MessageSent::class);

        $res = $this->actingAs($driver)->getJson("/api/v1/trips/{$trip->id}/messages")->assertOk();
        $this->assertCount(1, $res->json('messages'));
        $this->assertNotNull($trip->messages()->first()->read_at, 'opened by the other party = read');
    }

    public function test_photo_message_is_stored_privately_and_viewable_by_participants_only(): void
    {
        Storage::fake('private');
        $trip = Trip::factory()->create();
        $client = User::find($trip->client_user_id);

        $url = $this->actingAs($client)->post("/api/v1/trips/{$trip->id}/messages", [
            'photo' => UploadedFile::fake()->image('colis.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('message.photo_url');

        $this->actingAs(User::find($trip->driver_user_id))->get($url)->assertOk();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_outsiders_and_empty_messages_are_rejected(): void
    {
        $trip = Trip::factory()->create();

        $this->actingAs(User::factory()->create())->postJson("/api/v1/trips/{$trip->id}/messages", ['content' => 'x'])->assertForbidden();
        $this->actingAs(User::find($trip->client_user_id))->postJson("/api/v1/trips/{$trip->id}/messages", [])->assertUnprocessable();
    }

    public function test_nearby_drivers_lists_only_recent_online_approved_drivers(): void
    {
        $make = function (array $attrs) {
            $u = User::factory()->driver()->create();
            DriverProfile::create(array_merge([
                'user_id' => $u->id, 'status' => 'APPROVED', 'is_online' => true,
                'last_online_at' => now(), 'current_latitude' => 33.59, 'current_longitude' => -7.61,
            ], $attrs));

            return $u;
        };
        $visible = $make([]);
        $make(['is_online' => false]);
        $make(['last_online_at' => now()->subHour()]);
        $make(['status' => 'PENDING']);
        $make(['current_latitude' => 34.02, 'current_longitude' => -6.84]); // Rabat

        $res = $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/drivers/nearby?latitude=33.589&longitude=-7.6036')->assertOk();

        $this->assertSame([$visible->id], collect($res->json('drivers'))->pluck('id')->all());
    }
}
