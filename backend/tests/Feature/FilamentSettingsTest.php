<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\PlatformSettings;
use App\Filament\Resources\ContentPageResource\Pages\CreateContentPage;
use App\Filament\Resources\FaqItemResource\Pages\ListFaqItems;
use App\Models\User;
use App\Services\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** US-704 — system settings & content management. */
class FilamentSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_updates_settings_and_they_take_effect(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        Livewire::actingAs($admin)->test(PlatformSettings::class)
            ->assertOk()
            ->set('data.commission_rate', 10)
            ->set('data.min_price', 25)
            ->set('data.pricing_grid.fourgonnette.per_km', 6)
            ->call('save')
            ->assertHasNoErrors();

        $s = app(SystemSettings::class);
        $this->assertSame(10.0, $s->float(SystemSettings::COMMISSION_RATE));
        $this->assertSame(25.0, $s->float(SystemSettings::MIN_PRICE));
        $this->assertEquals(6, $s->get(SystemSettings::PRICING_GRID)['fourgonnette']['per_km']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
    }

    public function test_admin_creates_content_page_and_lists_faq(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        Livewire::actingAs($admin)->test(CreateContentPage::class)
            ->fillForm(['slug' => 'terms', 'locale' => 'ar', 'title' => 'الشروط', 'body_md' => '# الشروط'])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('content_pages', ['slug' => 'terms', 'locale' => 'ar']);

        Livewire::actingAs($admin)->test(ListFaqItems::class)->assertOk();
    }
}
