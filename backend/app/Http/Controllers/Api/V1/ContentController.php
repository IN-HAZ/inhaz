<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContentPage;
use App\Models\FaqItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * EPIC-09 — public legal pages (privacy/terms/about) and FAQ, per locale
 * (resolved by SetLocale from Accept-Language), cached until an admin edit.
 */
class ContentController extends Controller
{
    public const CACHE_PREFIX = 'content:';

    private const LOCALES = ['fr', 'ar', 'en'];

    private function locale(): string
    {
        $l = app()->getLocale();

        return in_array($l, self::LOCALES, true) ? $l : 'fr';
    }

    public function page(string $slug): JsonResponse
    {
        $locale = $this->locale();
        $data = Cache::rememberForever(self::CACHE_PREFIX."page:{$slug}:{$locale}", function () use ($slug, $locale) {
            $page = ContentPage::where('slug', $slug)->where('locale', $locale)->first()
                ?? ContentPage::where('slug', $slug)->where('locale', 'fr')->first();

            return $page ? [
                'slug' => $page->slug,
                'title' => $page->title,
                'body_markdown' => $page->body_md,
                'locale' => $page->locale,
                'rtl' => $page->locale === 'ar',
                'updated_at' => $page->updated_at?->toIso8601String(),
            ] : null;
        });

        abort_unless($data, 404);

        return response()->json($data);
    }

    public function faq(): JsonResponse
    {
        $locale = $this->locale();
        $items = Cache::rememberForever(self::CACHE_PREFIX."faq:{$locale}", function () use ($locale) {
            $q = FaqItem::where('locale', $locale);
            if (! (clone $q)->exists()) {
                $q = FaqItem::where('locale', 'fr');
            }

            return $q->orderBy('category')->orderBy('sort_order')->get(['id', 'category', 'question', 'answer'])->toArray();
        });

        return response()->json(['locale' => $locale, 'rtl' => $locale === 'ar', 'items' => $items]);
    }

    public static function flush(): void
    {
        foreach (['privacy', 'terms', 'about'] as $slug) {
            foreach (self::LOCALES as $l) {
                Cache::forget(self::CACHE_PREFIX."page:{$slug}:{$l}");
            }
        }
        foreach (self::LOCALES as $l) {
            Cache::forget(self::CACHE_PREFIX."faq:{$l}");
        }
    }
}
