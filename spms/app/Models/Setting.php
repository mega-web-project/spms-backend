<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A setting that people change in the app. While it has never been set, the one in config/ counts. */
class Setting extends Model
{
    public const LOGISTICS_WHATSAPP = 'logistics_whatsapp';

    public const LATE_RETURN_MINUTES = 'late_return_minutes';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    /** With its country code, digits only. Null when there is none. */
    public static function logisticsWhatsapp(): ?string
    {
        return self::find(self::LOGISTICS_WHATSAPP)?->value;
    }

    /** How long a vehicle may be late back before the gate gets an alert. */
    public static function lateReturnMinutes(): int
    {
        return (int) (self::find(self::LATE_RETURN_MINUTES)?->value ?? config('app.late_return_minutes'));
    }

    /** Null clears the setting. */
    public static function put(string $key, string|int|null $value): void
    {
        $value === null
            ? self::whereKey($key)->delete()
            : self::updateOrCreate(['key' => $key], ['value' => (string) $value]);
    }
}
