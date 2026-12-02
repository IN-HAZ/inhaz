<?php

namespace Tests\Feature;

use App\Models\DeliveryRequest;
use App\Models\User;
use App\Services\PriceEstimator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** US-303 — recommended price calculator. */
class PriceEstimateTest extends TestCase
{
    use RefreshDatabase;

    public function test_van_10km_gives_120_with_110_130_range(): void
    {
        $e = app(PriceEstimator::class)->estimate('fourgonnette', 10);
        $this->assertSame([120.0, 110.0, 130.0], [$e['recommended_price'], $e['min'], $e['max']]);
        $this->assertSame(120.0, app(PriceEstimator::class)->estimate('van', 10)['recommended_price'], 'legacy alias');
    }

    public function test_estimate_from_request_stops_and_floor(): void
    {
        $client = User::factory()->create();
        $req = DeliveryRequest::factory()->create(['user_id' => $client->id, 'status' => 'DRAFT', 'vehicle_type' => 'triporteur']);
        $req->stops()->delete();
        $req->stops()->create(['type' => 'PICKUP', 'order' => 0, 'address' => 'A', 'latitude' => 33.5731, 'longitude' => -7.5898]);
        $req->stops()->create(['type' => 'DESTINATION', 'order' => 1, 'address' => 'B', 'latitude' => 33.5731, 'longitude' => -7.5898]);

        $this->actingAs($client)->getJson("/api/v1/requests/{$req->id}/price-estimate")
            ->assertOk()->assertJsonPath('estimate.recommended_price', 25)->assertJsonPath('estimate.distance_km', 0);

        $this->actingAs(User::factory()->create())->getJson("/api/v1/requests/{$req->id}/price-estimate")->assertForbidden();
        $this->actingAs($client)->getJson("/api/v1/requests/{$req->id}/price-estimate?vehicle_type=fusee")->assertStatus(422);
    }
}
