<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SystemSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $cached = Cache::remember(
            self::cacheKey($key),
            now()->addMinutes(5),
            function () use ($key) {
                return self::query()->where('key', $key)->value('value');
            },
        );

        if ($cached === null) {
            return $default;
        }

        return $cached;
    }

    public static function setValue(string $key, ?string $value): void
    {
        self::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );

        Cache::forget(self::cacheKey($key));
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $value = self::getValue($key);

        if ($value === null) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function setBool(string $key, bool $value): void
    {
        self::setValue($key, $value ? '1' : '0');
    }

    private static function cacheKey(string $key): string
    {
        return 'system_setting:'.$key;
    }
}
