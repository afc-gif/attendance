<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AttendanceSetting extends Model
{
    use HasFactory;

    public const DEFAULT_WORKING_DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

    protected $fillable = [
        'key',
        'value',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();
        if (!$setting || is_null($setting->value)) {
            return $default;
        }

        $decoded = json_decode($setting->value, true);
        return (json_last_error() === JSON_ERROR_NONE) ? $decoded : $setting->value;
    }

    public static function workingDays(): array
    {
        $workingDays = static::get('working_days', self::DEFAULT_WORKING_DAYS);

        if (! is_array($workingDays)) {
            throw new \UnexpectedValueException('The saved attendance working days setting is invalid.');
        }

        return array_values($workingDays);
    }

    public static function set(string $key, mixed $value): void
    {
        $encoded = is_array($value) || is_object($value) || is_bool($value) ? json_encode($value) : (string) $value;

        static::updateOrCreate(
            ['key' => $key],
            ['value' => $encoded]
        );
    }
}
