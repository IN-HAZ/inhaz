<?php

namespace Tests\Feature;

use App\Enums\DriverProfileStatus;
use App\Models\DeliveryRequest;
use App\Models\DriverProfile;
use App\Models\Offer;
use App\Models\Trip;
use App\Models\User;
use App\Services\CommissionLedger;
use App\Services\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * US-803 acceptance criteria + US-601 COD payment record.
 */
class CommissionLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function acceptOffer(float $price): Trip
    {
        $client = User::factory()->create();
        $driver = User::factory()->approvedDriver()->create();
        $request = DeliveryRequest::factory()->create(['user_id' => $client->id, 'status' => 'OPEN']);
        $offer = Offer::factory()->create([
            'delivery_request_id' => $request->id,
            'user_id' => $driver->id,
            'status' => 'PENDING',
            'price' => $price,
        ]);

        $tripId = $this->actingAs($client)->postJson("/api/v1/offers/{$offer->id}/accept")->assertOk()->json('trip_id');

        return Trip::findOrFail($tripId);
    }

    private function deliver(Trip $trip): void
    {
        $driver = User::find($trip->driver_user_id);
        foreach (['DRIVER_EN_ROUTE', 'AT_PICKUP', 'PICKED_UP', 'IN_TRANSIT', 'AT_DESTINATION', 'DELIVERED'] as $status) {
            $this->actingAs($driver)->postJson("/api/v1/trips/{$trip->id}/transition", ['status' => $status, 'cash_collected' => $trip->agreed_price])->assertOk();
        }
    }

    public function test_commission_rate_is_snapshotted_at_trip_creation(): void
    {
        app(SystemSettings::class)->set(SystemSettings::COMMISSION_RATE, 12.50);

        $trip = $this->acceptOffer(80.00);

        $this->assertSame('12.50', $trip->commission_rate);
    }

    public function test_later_rate_change_does_not_alter_existing_trip(): void
    {
        app(SystemSettings::class)->set(SystemSettings::COMMISSION_RATE, 12.50);
        $trip = $this->acceptOffer(80.00);

        app(SystemSettings::class)->set(SystemSettings::COMMISSION_RATE, 20);
        $this->deliver($trip);

        $trip->refresh();
        $this->assertSame('12.50', $trip->commission_rate);
        $this->assertSame('10.00', $trip->commission_amount);
    }

    public function test_delivery_books_commission_and_cod_payment(): void
    {
        app(SystemSettings::class)->set(SystemSettings::COMMISSION_RATE, 12.50);
        $trip = $this->acceptOffer(80.00);

        $this->deliver($trip);

        $profile = DriverProfile::where('user_id', $trip->driver_user_id)->first();
        $this->assertSame('10.00', $profile->commission_balance);
        $this->assertDatabaseHas('payments', [
            'trip_id' => $trip->id,
            'method' => 'cash',
            'status' => 'completed',
            'transaction_ref' => 'COD-'.$trip->id,
        ]);
    }

    public function test_commission_snapshot_is_immutable(): void
    {
        $trip = $this->acceptOffer(80.00);

        $this->expectException(LogicException::class);
        $trip->update(['commission_rate' => 1]);
    }

    public function test_settlement_decrements_balance_atomically_and_is_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $driver = User::factory()->driver()->create();
        $profile = DriverProfile::create([
            'user_id' => $driver->id,
            'status' => DriverProfileStatus::Approved,
            'commission_balance' => 200.00,
        ]);

        $settlement = app(CommissionLedger::class)->settle($profile, 200.00, 'WAFA-123', $admin);

        $this->assertSame('0.00', $profile->fresh()->commission_balance);
        $this->assertDatabaseHas('commission_settlements', [
            'id' => $settlement->id,
            'driver_profile_id' => $profile->id,
            'reference_number' => 'WAFA-123',
            'settled_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'commission.settled', 'user_id' => $admin->id]);
    }

    public function test_settlement_is_capped_so_balance_never_goes_negative(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $driver = User::factory()->driver()->create();
        $profile = DriverProfile::create([
            'user_id' => $driver->id,
            'status' => DriverProfileStatus::Approved,
            'commission_balance' => 50.00,
        ]);

        $settlement = app(CommissionLedger::class)->settle($profile, 80.00, 'REF', $admin);

        $this->assertSame('50.00', $settlement->amount);
        $this->assertSame('0.00', $profile->fresh()->commission_balance);
    }

    public function test_driver_at_exact_limit_can_still_go_online(): void
    {
        $driver = User::factory()->driver()->create();
        DriverProfile::create([
            'user_id' => $driver->id,
            'status' => DriverProfileStatus::Approved,
            'commission_balance' => 200.00,
        ]);

        $this->actingAs($driver)->postJson('/api/v1/driver/toggle-online')->assertOk();
    }

    /** US-602 — driver ledger endpoint. */
    public function test_driver_ledger_lists_commissions_and_settlements(): void
    {
        $trip = $this->acceptOffer(170);
        $this->deliver($trip);
        $driver = User::find($trip->driver_user_id);
        $admin = User::factory()->admin()->create();
        app(CommissionLedger::class)->settle($driver->driverProfile, 10, 'CASH-1', $admin);

        $res = $this->actingAs($driver)->getJson('/api/v1/driver/ledger')->assertOk();

        $this->assertEquals(11.25, $res->json('balance_due'));
        $this->assertEquals(170, $res->json('gross_earnings'));
        $this->assertEqualsCanonicalizing(['commission', 'settlement'], collect($res->json('entries'))->pluck('type')->all());
        $this->assertFalse($res->json('blocked'));

        $this->actingAs(User::factory()->create())->getJson('/api/v1/driver/ledger')->assertForbidden();
    }
}
