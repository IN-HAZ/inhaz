<?php

namespace Tests\Feature;

use App\Models\DeliveryRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * US-401 §4.1 — nearby feed.
 */
class NearbyRequestFeedTest extends TestCase
{
    use RefreshDatabase;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = User::factory()->approvedDriver()->create();
    }

    private function requestAt(float $lat, float $lng, array $attrs = []): DeliveryRequest
    {
        $request = DeliveryRequest::factory()->create(array_merge(['status' => 'OPEN', 'vehicle_type' => 'van'], $attrs));
        $request->stops()->create(['type' => 'PICKUP', 'order' => 0, 'address' => 'P', 'latitude' => $lat, 'longitude' => $lng]);
        $request->stops()->create(['type' => 'DESTINATION', 'order' => 1, 'address' => 'Dest', 'latitude' => $lat + 0.01, 'longitude' => $lng]);

        return $request;
    }

    public function test_returns_open_requests_within_radius_ordered_by_distance(): void
    {
        // Driver in central Casablanca.
        $near = $this->requestAt(33.5900, -7.6100);       // ~1.5 km
        $nearer = $this->requestAt(33.5895, -7.6040);     // ~0.1 km
        $far = $this->requestAt(34.0209, -6.8416);        // Rabat, ~85 km
        $closed = $this->requestAt(33.5890, -7.6035, ['status' => 'MATCHED']);

        $res = $this->actingAs($this->driver)->getJson('/api/v1/requests/nearby?latitude=33.5890&longitude=-7.6036');

        $res->assertOk();
        $ids = collect($res->json('requests'))->pluck('id')->all();
        $this->assertSame([$nearer->id, $near->id], $ids);
        $this->assertNotContains($far->id, $ids);
        $this->assertNotContains($closed->id, $ids);
        $res->assertJsonStructure(['requests' => [['id', 'pickup_address', 'destination_address', 'distance_m', 'position' => ['latitude', 'longitude'], 'proposed_price']]]);
        $this->assertSame('Dest', $res->json('requests.0.destination_address'));
    }

    public function test_excludes_drivers_own_requests_and_filters_vehicle_type(): void
    {
        $own = $this->requestAt(33.5891, -7.6037, ['user_id' => $this->driver->id]);
        $truck = $this->requestAt(33.5892, -7.6038, ['vehicle_type' => 'truck']);
        $van = $this->requestAt(33.5893, -7.6039, ['vehicle_type' => 'van']);

        $ids = collect($this->actingAs($this->driver)
            ->getJson('/api/v1/requests/nearby?latitude=33.5890&longitude=-7.6036&vehicle_type=van')
            ->assertOk()->json('requests'))->pluck('id')->all();

        $this->assertSame([$van->id], $ids);
        $this->assertNotContains($own->id, $ids);
        $this->assertNotContains($truck->id, $ids);
    }

    public function test_uses_driver_last_known_position_by_default(): void
    {
        $this->driver->driverProfile->update(['current_latitude' => 30.4202, 'current_longitude' => -9.5982]);
        $agadir = $this->requestAt(30.4210, -9.5990);

        $this->actingAs($this->driver)->getJson('/api/v1/requests/nearby')
            ->assertOk()
            ->assertJsonPath('requests.0.id', $agadir->id);
    }

    public function test_pending_driver_applicant_can_view_feed_read_only(): void
    {
        $applicant = User::factory()->create();
        $applicant->driverProfile()->create(['status' => 'PENDING']);
        $this->requestAt(33.5891, -7.6037);

        $this->actingAs($applicant)->getJson('/api/v1/requests/nearby?latitude=33.5890&longitude=-7.6036')
            ->assertOk()->assertJsonCount(1, 'requests');
    }

    public function test_clients_cannot_use_the_driver_feed(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/requests/nearby?latitude=33.5&longitude=-7.6')
            ->assertForbidden();
    }
}
