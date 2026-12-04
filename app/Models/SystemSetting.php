<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'label',
        'type',
        'description',
    ];

    protected static ?array $memoryCache = null;

    public static function get(string $key, $default = null)
    {
        if (self::$memoryCache === null) {
            self::$memoryCache = self::all()->keyBy('key')->all();
        }

        $setting = self::$memoryCache[$key] ?? null;
        if (! $setting) {
            return $default;
        }

        return match ($setting->type) {
            'number' => (float) $setting->value,
            'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
            default => $setting->value,
        };
    }

    public static function set(string $key, $value): void
    {
        self::updateOrCreate(
            ['key' => $key],
            ['value' => (string) $value]
        );
        self::$memoryCache = null;
    }
}
