<?php

namespace Tests\Feature\Database;

use App\Models\AuditLog;
use App\Models\Message;
use App\Models\SystemSetting;
use App\Models\Trip;
use App\Services\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

/**
 * US-802 acceptance criteria.
 */
class DomainTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_specd_domain_tables_exist(): void
    {
        foreach (['messages', 'payments', 'commission_settlements', 'system_settings', 'complaints',
            'audit_logs', 'saved_addresses', 'content_pages', 'faq_items'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }

        $this->assertTrue(Schema::hasColumns('messages', ['delivery_request_id', 'trip_id', 'sender_id', 'content', 'photo_path', 'read_at', 'created_at']));
        $this->assertFalse(Schema::hasColumn('messages', 'updated_at'));
        $this->assertTrue(Schema::hasColumns('payments', ['trip_id', 'method', 'amount', 'status', 'transaction_ref']));
    }

    public function test_chat_message_content_is_immutable(): void
    {
        $trip = Trip::factory()->create();
        $message = Message::create([
            'delivery_request_id' => $trip->delivery_request_id,
            'trip_id' => $trip->id,
            'sender_id' => $trip->client_user_id,
            'content' => 'Bonjour',
        ]);

        $this->expectException(LogicException::class);
        $message->update(['content' => 'modifié']);
    }

    public function test_chat_message_cannot_be_deleted_but_read_receipt_can_be_set(): void
    {
        $trip = Trip::factory()->create();
        $message = Message::create([
            'delivery_request_id' => $trip->delivery_request_id,
            'sender_id' => $trip->client_user_id,
            'content' => 'Bonjour',
        ]);

        $message->update(['read_at' => now()]);
        $this->assertNotNull($message->fresh()->read_at);

        $this->expectException(LogicException::class);
        $message->delete();
    }

    public function test_audit_log_is_append_only(): void
    {
        $log = AuditLog::record('test.action', null, [], ['a' => 1]);

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_system_settings_fall_back_to_defaults_and_flush_cache_on_write(): void
    {
        $settings = app(SystemSettings::class);

        $this->assertSame(12.5, $settings->float(SystemSettings::COMMISSION_RATE));
        $this->assertSame(200.0, $settings->float(SystemSettings::MAX_DRIVER_DEBT));

        $settings->set(SystemSettings::COMMISSION_RATE, 15);

        $this->assertSame(15.0, $settings->float(SystemSettings::COMMISSION_RATE));
        $this->assertDatabaseHas('system_settings', ['key' => 'commission_rate']);
        $this->assertSame(1, SystemSetting::count());
    }
}
