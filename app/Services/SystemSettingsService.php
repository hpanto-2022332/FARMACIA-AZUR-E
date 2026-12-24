<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SystemSettingsService
{
    protected const CACHE_KEY = 'azur_system_settings_all';

    /** @var array<string, string|null>|null */
    private static ?array $memoryCache = null;

    /**
     * Valores predeterminados para que el sistema funcione incluso antes de configurar nada.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'default_units_per_blister' => 10,
            'default_blisters_per_box' => 10,
            'default_sobres_per_box' => 12,
            'default_alert_quantity' => 10,
            'default_alert_unit' => 'unidad',
            'default_opening_cash' => 500.00,
            'expiry_days_critical' => 30,
            'expiry_days_warning' => 60,
            'expiry_days_notice' => 90,
            'reorder_coverage_days' => 14,
            'stagnant_stock_days' => 60,
            'pos_cashier_notice' => '',
            'receipt_footer_message' => '¡Gracias por su preferencia! Tu salud, nuestra prioridad.',
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public function all(): array
    {
        if (self::$memoryCache !== null) {
            return self::$memoryCache;
        }

        try {
            return self::$memoryCache = Cache::remember(self::CACHE_KEY, 300, function (): array {
                return SystemSetting::query()->pluck('value', 'key')->all();
            });
        } catch (Throwable) {
            return [];
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        if (array_key_exists($key, $all) && $all[$key] !== null) {
            return $all[$key];
        }

        if ($default !== null) {
            return $default;
        }

        return self::defaults()[$key] ?? null;
    }

    public function getInt(string $key, int $default = 0): int
    {
        return (int) $this->get($key, $default);
    }

    public function getFloat(string $key, float $default = 0.0): float
    {
        return (float) $this->get($key, $default);
    }

    /**
     * @param  array<string, scalar|null>  $values
     */
    public function setMany(array $values, string $group = 'general'): void
    {
        foreach ($values as $key => $value) {
            SystemSetting::updateOrCreate(
                ['key' => (string) $key],
                [
                    'group' => $group,
                    'value' => $value === null ? null : (string) $value,
                ]
            );
        }

        $this->clearCache();
    }

    /**
     * @return array{title: string, summary: string, tips: array<int, string>}|null
     */
    public function getGuideOverride(string $routeName): ?array
    {
        $raw = $this->all()['guide:' . $routeName] ?? null;
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || empty($decoded['title'])) {
            return null;
        }

        return [
            'title' => (string) $decoded['title'],
            'summary' => (string) ($decoded['summary'] ?? ''),
            'tips' => array_values(array_filter(
                array_map('strval', is_array($decoded['tips'] ?? null) ? $decoded['tips'] : []),
                fn (string $tip): bool => trim($tip) !== ''
            )),
        ];
    }

    /**
     * @param  array<int, string>  $tips
     */
    public function saveGuideOverride(string $routeName, string $title, string $summary, array $tips): void
    {
        $payload = json_encode([
            'title' => trim($title),
            'summary' => trim($summary),
            'tips' => array_values(array_filter(array_map('trim', $tips), fn (string $t): bool => $t !== '')),
        ], JSON_UNESCAPED_UNICODE);

        SystemSetting::updateOrCreate(
            ['key' => 'guide:' . $routeName],
            ['group' => 'guides', 'value' => $payload]
        );

        $this->clearCache();
    }

    public function resetGuideOverride(string $routeName): void
    {
        SystemSetting::query()->where('key', 'guide:' . $routeName)->delete();
        $this->clearCache();
    }

    public function clearCache(): void
    {
        self::$memoryCache = null;
        Cache::forget(self::CACHE_KEY);
    }
}
