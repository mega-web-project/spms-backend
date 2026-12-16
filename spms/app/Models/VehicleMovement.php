<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A Vehicle Movement Authorisation Chit: permission for a company vehicle to leave,
 * and the record of it leaving and coming back.
 */
class VehicleMovement extends Model
{
    public const STATUSES = ['pending', 'approved', 'out', 'returned', 'declined', 'cancelled'];

    // The choices on the request form, as stored and as shown. The app has the same list in lib/tripRequest.ts.
    public const PURPOSES = [
        'customer_visit' => 'Customer / sales visit',
        'goods' => 'Delivery or collection of goods',
        'bank_government' => 'Bank or government agency',
        'meeting_training' => 'Meeting / training',
        'field_visit' => 'Field visit / demonstration',
        'supplier_visit' => 'Supplier visit',
        'other' => 'Other',
    ];

    public const TRIP_TYPES = [
        'local' => 'Local (within town)',
        'out_of_town' => 'Out of town, same day',
        'overnight' => 'Overnight',
    ];

    /** No vowels, so no words, and nothing that looks like something else: no 0, 1, I, L or O. */
    private const CHIT_CHARACTERS = 'BCDFGHJKMNPQRSTVWXYZ23456789';

    // vehicle_type_requested, driver_type, staff_driver_* and cost_centre are only on requests from
    // before 16 December 2026, when the form asked for them. driver_signature is only on trips that left up to
    // then, when the driver signed. Nothing writes any of them now.
    protected $fillable = [
        'status',
        'requested_by',
        'requester_name',
        'requester_email',
        'department',
        'destination',
        'purpose',
        'notes',
        'contact_phone',
        'purposes',
        'purpose_other',
        'trip_type',
        'goods_to_carry',
        'passengers',
        'planned_departure_at',
        'planned_return_at',
        'vehicle_id',
        'driver_id',
        'decided_by',
        'decided_at',
        'decision_note',
        'departed_at',
        'departure_verified_by',
        'carrying_goods',
        'waybill_details',
        'returned_at',
        'return_verified_by',
        'return_note',
    ];

    protected $attributes = ['status' => 'pending', 'carrying_goods' => false];

    protected $hidden = ['driver_signature'];

    protected $casts = [
        'planned_departure_at' => 'datetime',
        'planned_return_at' => 'datetime',
        'decided_at' => 'datetime',
        'departed_at' => 'datetime',
        'returned_at' => 'datetime',
        'carrying_goods' => 'boolean',
        'waybill_details' => 'array',
        'purposes' => 'array',
        'passengers' => 'array',
    ];

    /** Every new chit gets its own number. It is not fillable, so nothing sent to the server can choose or change it. */
    protected static function booted(): void
    {
        static::creating(function (VehicleMovement $movement) {
            do {
                $movement->chit_number = self::randomChitNumber();
            } while (self::where('chit_number', $movement->chit_number)->exists());
        });
    }

    /**
     * Such as "VM-K7PX-4RMD". Anyone with the number can follow the trip without signing in, so it
     * must stay random: about 378 billion are possible.
     */
    private static function randomChitNumber(): string
    {
        $pick = fn () => self::CHIT_CHARACTERS[random_int(0, strlen(self::CHIT_CHARACTERS) - 1)];

        return 'VM-'.implode('-', array_map(fn () => $pick().$pick().$pick().$pick(), range(1, 2)));
    }

    /** The chit number someone typed, as it is stored, or null if it can't be one. Takes "vm k7px 4rmd" or "K7PX4RMD". */
    public static function readChitNumber(string $typed): ?string
    {
        $code = preg_replace('/[^A-Z0-9]/', '', strtoupper($typed));

        if (preg_match('/^(?:VM)?(\d{1,7})$/', $code, $match)) {
            return 'VM-'.str_pad((string) (int) $match[1], 5, '0', STR_PAD_LEFT);
        }

        return preg_match('/^(?:VM)?(['.self::CHIT_CHARACTERS.']{4})(['.self::CHIT_CHARACTERS.']{4})$/', $code, $match)
            ? "VM-{$match[1]}-{$match[2]}"
            : null;
    }

    /** Numbers from before 16 December 2026 run in order, such as "VM-00012", so anyone can guess them. */
    public static function isGuessable(string $chitNumber): bool
    {
        return preg_match('/^VM-\d+$/', $chitNumber) === 1;
    }

    /** As typed on the request, or from the account when logistics issued the chit itself. */
    public function getRequesterNameAttribute(?string $value): ?string
    {
        return $value ?? $this->requester?->full_name;
    }

    public function getRequesterEmailAttribute(?string $value): ?string
    {
        return $value ?? $this->requester?->email;
    }

    /** Such as "Supplier visit, Other: collect spare keys". */
    public function getPurposeLabelsAttribute(): string
    {
        return collect($this->purposes)
            ->map(fn (string $purpose) => $purpose === 'other' ? "Other: {$this->purpose_other}" : (self::PURPOSES[$purpose] ?? $purpose))
            ->implode(', ');
    }

    public function scopeOut(Builder $query): Builder
    {
        return $query->where('status', 'out');
    }

    /**
     * Trips that keep a vehicle or driver busy between two times. One that should be
     * back by now but is not still counts as busy.
     */
    public function scopeBusyBetween(Builder $query, $from, $to): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $planned) => $planned
                ->whereIn('status', ['approved', 'out'])
                ->where('planned_departure_at', '<', $to)
                ->where('planned_return_at', '>', $from))
            ->when(now()->gte($from), fn (Builder $q) => $q->orWhere('status', 'out')));
    }

    /** The account that issued the chit. Empty on requests, which are sent without signing in. */
    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function departureVerifier()
    {
        return $this->belongsTo(User::class, 'departure_verified_by');
    }

    public function returnVerifier()
    {
        return $this->belongsTo(User::class, 'return_verified_by');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicles::class, 'vehicle_id')->withTrashed();
    }

    public function driver()
    {
        return $this->belongsTo(Drivers::class, 'driver_id')->withTrashed();
    }
}
