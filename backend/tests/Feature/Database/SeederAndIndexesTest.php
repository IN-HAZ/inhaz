<?php

namespace Tests\Feature\Database;

use App\Enums\UserRole;
use App\Models\ContentPage;
use App\Models\DeliveryRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\DeliveryRequestService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * US-804 acceptance criteria.
 */
class SeederAndIndexesTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_install_is_demo_ready_after_seeding(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // idempotent

        $this->assertSame(1, User::where('role', UserRole::Admin)->count());
        $this->assertTrue(SystemSetting::where('key', 'commission_rate')->exists());
        $this->assertTrue(SystemSetting::where('key', 'max_driver_debt')->exists());
        $this->assertGreaterThanOrEqual(2, User::where('role', UserRole::Driver)->count());
        $this->assertTrue(ContentPage::where('slug', 'privacy')->exists());

        // Every seeded OPEN request satisfies the publish invariants.
        $service = app(DeliveryRequestService::class);
        DeliveryRequest::open()->get()->each(
            fn ($r) => $this->assertNull($service->publishabilityError($r), "Seeded request {$r->id} is not publishable")
        );
        $this->assertGreaterThanOrEqual(3, DeliveryRequest::open()->count());
    }

    public function test_spec_indexes_exist(): void
    {
        $indexes = collect(DB::select('select indexname from pg_indexes where schemaname = current_schema()'))
            ->pluck('indexname');

        foreach ([
            'driver_profiles_geo_index',
            'delivery_requests_status_created_index',
            'request_stops_type_geo_index',
            'offers_request_status_index',
            'messages_delivery_request_id_created_at_index',
            'trips_delivery_request_id_unique',
            'vehicles_registration_number_unique',
        ] as $index) {
            $this->assertContains($index, $indexes, "Missing index {$index}");
        }
    }
}
