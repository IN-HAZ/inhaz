<?php

namespace Tests\Feature;

use App\Events\OfferChanged;
use App\Models\DeliveryRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** US-403 — multi-round counter-offers. */
class NegotiationTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $driver;

    private DeliveryRequest $request;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = User::factory()->create();
        $this->driver = User::factory()->approvedDriver()->create();
        $this->request = DeliveryRequest::factory()->create(['user_id' => $this->client->id, 'status' => 'OPEN']);
    }

    private function bid(int $price): int
    {
        return $this->actingAs($this->driver)->postJson("/api/v1/requests/{$this->request->id}/offers", ['price' => $price])
            ->assertCreated()->json('offer.id');
    }

    public function test_client_counter_then_driver_accepts_at_counter_price(): void
    {
        Event::fake([OfferChanged::class]);
        $offerId = $this->bid(90);

        $this->actingAs($this->client)->postJson("/api/v1/offers/{$offerId}/counter", ['price' => 80])
            ->assertOk()
            ->assertJsonPath('offer.awaiting', 'driver')
            ->assertJsonCount(2, 'offer.rounds')
            ->assertJsonPath('offer.rounds.1.proposed_by', 'client');
        Event::assertDispatched(OfferChanged::class, fn ($e) => $e->action === 'countered');

        // Client can't accept their own counter; driver can.
        $this->actingAs($this->client)->postJson("/api/v1/offers/{$offerId}/accept")->assertStatus(422);
        $tripId = $this->actingAs($this->driver)->postJson("/api/v1/offers/{$offerId}/accept")->assertOk()->json('trip_id');

        $this->assertDatabaseHas('trips', ['id' => $tripId, 'agreed_price' => 80, 'client_user_id' => $this->client->id, 'driver_user_id' => $this->driver->id]);
        $this->assertSame('MATCHED', $this->request->fresh()->status->value);
    }

    public function test_turns_alternate_and_driver_recounter_returns_turn_to_client(): void
    {
        $offerId = $this->bid(100);

        $this->actingAs($this->driver)->postJson("/api/v1/offers/{$offerId}/counter", ['price' => 95])->assertStatus(422);
        $this->actingAs($this->client)->postJson("/api/v1/offers/{$offerId}/counter", ['price' => 70])->assertOk();
        $this->actingAs($this->client)->postJson("/api/v1/offers/{$offerId}/counter", ['price' => 60])->assertStatus(422);
        $this->actingAs($this->driver)->postJson("/api/v1/offers/{$offerId}/counter", ['price' => 85])
            ->assertOk()->assertJsonPath('offer.awaiting', 'client');

        $this->actingAs($this->driver)->getJson("/api/v1/requests/{$this->request->id}/my-offer")
            ->assertOk()->assertJsonCount(3, 'offer.rounds')->assertJsonPath('offer.price', '85.00');
    }

    public function test_counter_below_minimum_and_by_outsider_is_rejected(): void
    {
        $offerId = $this->bid(100);

        $this->actingAs($this->client)->postJson("/api/v1/offers/{$offerId}/counter", ['price' => 15])
            ->assertStatus(422)->assertJsonPath('message', 'Le montant minimum est de 20 MAD');
        $this->actingAs(User::factory()->create())->postJson("/api/v1/offers/{$offerId}/counter", ['price' => 50])
            ->assertForbidden();
    }

    public function test_client_can_view_driver_public_profile(): void
    {
        $this->actingAs($this->client)->getJson("/api/v1/drivers/{$this->driver->id}/profile")
            ->assertOk()
            ->assertJsonPath('driver.verified', true)
            ->assertJsonStructure(['driver' => ['rating_avg', 'rating_count', 'rating_breakdown', 'completed_trips', 'vehicle']])
            ->assertJsonMissingPath('driver.phone');
    }
}
