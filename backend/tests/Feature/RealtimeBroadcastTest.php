<?php

namespace Tests\Feature;

use App\Events\DriverFeedEvent;
use App\Events\DriverLocationUpdated;
use App\Events\OfferChanged;
use App\Events\TripStatusChanged;
use App\Models\DeliveryRequest;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Contracts\Broadcasting\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Realtime layer (spec 01 §2.2): events dispatched + private channel auth.
 */
class RealtimeBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_bidding_dispatches_offer_events_and_accept_claims_the_request(): void
    {
        Event::fake([OfferChanged::class, DriverFeedEvent::class]);

        $client = User::factory()->create();
        $d1 = User::factory()->approvedDriver()->create();
        $d2 = User::factory()->approvedDriver()->create();
        $request = DeliveryRequest::factory()->create(['user_id' => $client->id, 'status' => 'OPEN']);

        $o1 = $this->actingAs($d1)->postJson("/api/v1/requests/{$request->id}/offers", ['price' => 100])->json('offer.id');
        $this->actingAs($d2)->postJson("/api/v1/requests/{$request->id}/offers", ['price' => 90]);
        Event::assertDispatchedTimes(OfferChanged::class, 2);

        $this->actingAs($client)->postJson("/api/v1/offers/{$o1}/accept")->assertOk();

        Event::assertDispatched(OfferChanged::class, fn ($e) => $e->action === 'accepted' && $e->offer->id === $o1);
        Event::assertDispatched(OfferChanged::class, fn ($e) => $e->action === 'rejected' && $e->offer->user_id === $d2->id);
        Event::assertDispatched(DriverFeedEvent::class, fn ($e) => $e->type === 'request_claimed' && $e->requestId === $request->id);
    }

    public function test_publishing_pushes_new_request_to_driver_feed(): void
    {
        Event::fake([DriverFeedEvent::class]);
        $client = User::factory()->create();

        $this->actingAs($client)->postJson('/api/v1/requests', [
            'description' => 'Canapé', 'vehicle_type' => 'van', 'proposed_price' => 100,
            'stops' => [
                ['type' => 'PICKUP', 'order' => 0, 'address' => 'A', 'latitude' => 33.58, 'longitude' => -7.6],
                ['type' => 'DESTINATION', 'order' => 1, 'address' => 'B', 'latitude' => 33.59, 'longitude' => -7.61],
            ],
        ])->assertCreated();

        Event::assertDispatched(DriverFeedEvent::class, fn ($e) => $e->type === 'new_request'
            && $e->request['pickup_address'] === 'A' && $e->request['position']['latitude'] === 33.58);
    }

    public function test_trip_transition_and_driver_location_are_broadcast(): void
    {
        Event::fake([TripStatusChanged::class, DriverLocationUpdated::class]);
        $driver = User::factory()->approvedDriver()->create();
        $trip = Trip::factory()->create(['driver_user_id' => $driver->id, 'status' => 'ASSIGNED']);

        $this->actingAs($driver)->postJson("/api/v1/trips/{$trip->id}/transition", ['status' => 'DRIVER_EN_ROUTE'])->assertOk();
        Event::assertDispatched(TripStatusChanged::class, fn ($e) => $e->trip->status->value === 'DRIVER_EN_ROUTE');

        $this->actingAs($driver)->postJson('/api/v1/driver/location', ['latitude' => 33.5, 'longitude' => -7.6, 'heading' => 90])
            ->assertOk()->assertJsonPath('active_trip_id', $trip->id);
        Event::assertDispatched(DriverLocationUpdated::class, fn ($e) => $e->tripId === $trip->id && $e->heading === 90.0);
    }

    public function test_private_channel_authorization(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
        // Re-resolve the broadcaster with the new config.
        app()->forgetInstance(BroadcastManager::class);
        app()->forgetInstance(Factory::class);
        require base_path('routes/channels.php');

        $trip = Trip::factory()->create();
        $client = User::find($trip->client_user_id);
        $stranger = User::factory()->create();

        $auth = fn (User $u, string $channel) => $this->actingAs($u)->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1234.5678', 'channel_name' => $channel,
        ]);

        $auth($client, "private-trip.{$trip->id}")->assertOk()->assertJsonStructure(['auth']);
        $auth($stranger, "private-trip.{$trip->id}")->assertForbidden();
        $auth($stranger, "private-user.{$client->id}")->assertForbidden();
        $auth($client, "private-user.{$client->id}")->assertOk();
    }
}
