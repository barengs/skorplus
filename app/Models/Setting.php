<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = ['key', 'value', 'type'];

    protected $casts = [
        'value' => 'array', // Allow storing arrays/json in value
    ];

    /**
     * Increment the total site visitor counter safely and return the updated count.
     */
    public static function incrementVisitors(): int
    {
        try {
            return (int) DB::transaction(function (): int {
                $setting = self::query()
                    ->where('key', 'total_visitors')
                    ->lockForUpdate()
                    ->first();

                if (! $setting) {
                    $setting = self::create([
                        'key' => 'total_visitors',
                        'value' => 1,
                        'type' => 'integer',
                    ]);

                    return 1;
                }

                $nextCount = ((int) $setting->value) + 1;
                $setting->value = $nextCount;
                $setting->save();

                return $nextCount;
            });
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Get the total site visitor count.
     */
    public static function getTotalVisitors(): int
    {
        try {
            $value = self::query()->where('key', 'total_visitors')->value('value');

            return (int) ($value ?? 0);
        } catch (\Throwable) {
            return 0;
        }
    }
}
