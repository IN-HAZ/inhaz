<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Cached read path for platform settings (US-802 §3.3).
 *
 * Values fall back to config/inhaz.php defaults when no row exists, so a
 * fresh database behaves sensibly before the seeder / admin sets anything.
 */
class SystemSettings
{
    public const COMMISSION_RATE = 'commission_rate';       // percent, e.g. 12.50

    public const MAX_DRIVER_DEBT = 'max_driver_debt';       // MAD

    public const MIN_PRICE = 'min_price';                   // MAD

    public const PRICING_GRID = 'pricing_grid';             // per vehicle type

    private const CACHE_KEY = 'system_settings:all';

    public static function defaults(): array
    {
        return [
            self::COMMISSION_RATE => (float) config('inhaz.commission_rate_percent', 12.50),
            self::MAX_DRIVER_DEBT => (float) config('inhaz.max_commission_debt_mad', 200.00),
            self::MIN_PRICE => (float) config('inhaz.min_price_mad', 20.00),
            self::PRICING_GRID => config('inhaz.pricing_grid', []),
        ];
    }

    public function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => SystemSetting::query()->pluck('value', 'key')->all());

        return array_merge(self::defaults(), $stored);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function float(string $key): float
    {
        return (float) $this->get($key, 0);
    }

    public function set(string $key, mixed $value, ?User $by = null): void
    {
        SystemSetting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by?->id]);
        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
