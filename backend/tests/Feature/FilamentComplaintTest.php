<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\ComplaintResource\Pages\ListComplaints;
use App\Filament\Resources\ComplaintResource\Pages\ViewComplaint;
use App\Models\Complaint;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** US-703 — admin complaint queue & resolution. */
class FilamentComplaintTest extends TestCase
{
    use RefreshDatabase;

    private function complaint(): Complaint
    {
        $trip = Trip::factory()->create(['status' => 'DELIVERED']);

        return Complaint::create([
            'trip_id' => $trip->id, 'complainant_id' => $trip->client_user_id, 'against_id' => $trip->driver_user_id,
            'category' => 'damage', 'description' => 'Carton écrasé', 'photo_paths' => [], 'status' => 'open',
        ]);
    }

    public function test_admin_lists_investigates_and_resolves_complaint_with_audit_trail(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $c = $this->complaint();

        Livewire::actingAs($admin)->test(ListComplaints::class)->assertOk()->assertCanSeeTableRecords([$c]);

        Livewire::actingAs($admin)->test(ViewComplaint::class, ['record' => $c->getKey()])
            ->assertOk()
            ->callAction('investigate', ['notes' => 'Appel client'])
            ->assertHasNoActionErrors()
            ->callAction('resolve', ['notes' => 'Remboursement 50 MAD par le chauffeur'])
            ->assertHasNoActionErrors();

        $c->refresh();
        $this->assertSame('resolved', $c->status->value);
        $this->assertStringContainsString('Appel client', $c->admin_notes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'complaint.resolved', 'user_id' => $admin->id]);
    }
}
