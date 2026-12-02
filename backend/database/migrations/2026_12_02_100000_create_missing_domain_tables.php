<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-802 — domain tables specified in tech-spects/ (02, 06, 07, 09) that had
 * no migration. Unblocks US-503 (chat), US-601/602 (COD + ledger),
 * US-603/702 (complaints), US-703 (settings), US-304 (address book),
 * EPIC-09 (legal pages / FAQ).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Spec 06 §3.2 — trip chat. Immutable (no updated_at).
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('content', 1000)->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['delivery_request_id', 'created_at']);
        });

        // Spec 07 §1.1 — COD audit record, one per trip.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->unique()->constrained()->restrictOnDelete();
            $table->string('method', 20)->default('cash');
            $table->decimal('amount', 10, 2);
            $table->string('status', 20)->default('completed');
            $table->string('transaction_ref')->unique();
            $table->timestamps();
        });

        // Spec 07 §2.4 — admin settlement trail (restrict: financial history).
        Schema::create('commission_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_profile_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('reference_number');
            $table->foreignId('settled_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('settled_at');
            $table->timestamps();

            $table->index(['driver_profile_id', 'settled_at']);
        });

        // Spec 07 §2.1/§2.3, US-703 — key/value platform settings.
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Spec 02 §2.3 / spec 07 §4 — disputes.
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->foreignId('complainant_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('against_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 30);
            $table->text('description');
            $table->json('photo_paths')->nullable();
            $table->string('status', 30)->default('open');
            $table->text('admin_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        // Append-only audit trail for admin / financial actions.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100);
            $table->nullableMorphs('auditable');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['action', 'created_at']);
        });

        // Spec 03 — client address book (US-304).
        Schema::create('saved_addresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 50);
            $table->text('address');
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        // Spec 09 — legal / about pages (US-901, US-902).
        Schema::create('content_pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug');
            $table->string('title');
            $table->text('body_md');
            $table->string('locale', 10)->default('fr');
            $table->timestamps();

            // One page per slug *per locale* (fr/ar/en, EPIC-10).
            $table->unique(['slug', 'locale']);
        });

        // Spec 09 — help centre (US-903).
        Schema::create('faq_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('category', 50);
            $table->text('question');
            $table->text('answer');
            $table->string('locale', 10)->default('fr');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['category', 'sort_order']);
        });
    }

    public function down(): void
    {
        foreach (['faq_items', 'content_pages', 'saved_addresses', 'audit_logs', 'complaints',
            'system_settings', 'commission_settlements', 'payments', 'messages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
