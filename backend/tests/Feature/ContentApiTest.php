<?php

namespace Tests\Feature;

use App\Models\ContentPage;
use App\Models\FaqItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** EPIC-09 — public legal pages and FAQ, per Accept-Language. */
class ContentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_page_is_localized_with_rtl_flag_and_fr_fallback(): void
    {
        ContentPage::create(['slug' => 'privacy', 'locale' => 'fr', 'title' => 'Confidentialité', 'body_md' => '# FR']);
        ContentPage::create(['slug' => 'privacy', 'locale' => 'ar', 'title' => 'الخصوصية', 'body_md' => '# AR']);

        $this->getJson('/api/v1/content/privacy')->assertOk()
            ->assertJsonPath('title', 'Confidentialité')->assertJsonPath('rtl', false)
            ->assertJsonStructure(['title', 'slug', 'body_markdown', 'updated_at']);
        $this->getJson('/api/v1/content/privacy', ['Accept-Language' => 'ar'])->assertOk()
            ->assertJsonPath('title', 'الخصوصية')->assertJsonPath('rtl', true)
            ->assertHeader('Content-Language', 'ar');
        $this->getJson('/api/v1/content/privacy', ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('locale', 'fr');
        $this->getJson('/api/v1/content/unknown')->assertNotFound();
    }

    public function test_admin_edit_invalidates_cache(): void
    {
        $page = ContentPage::create(['slug' => 'terms', 'locale' => 'fr', 'title' => 'V1', 'body_md' => 'x']);
        $this->getJson('/api/v1/content/terms')->assertJsonPath('title', 'V1');

        $page->update(['title' => 'V2']);
        $this->getJson('/api/v1/content/terms')->assertJsonPath('title', 'V2');
    }

    public function test_faq_is_grouped_and_ordered(): void
    {
        FaqItem::create(['category' => 'Paiement', 'question' => 'Q2', 'answer' => 'A', 'locale' => 'fr', 'sort_order' => 2]);
        FaqItem::create(['category' => 'Paiement', 'question' => 'Q1', 'answer' => 'A', 'locale' => 'fr', 'sort_order' => 1]);

        $this->getJson('/api/v1/faq')->assertOk()->assertJsonPath('items.0.question', 'Q1')->assertJsonCount(2, 'items');
    }
}
