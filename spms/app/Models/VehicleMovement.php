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

    public const VEHICLE_TYPES = [
        'saloon' => 'Saloon car',
        'pickup' => 'Pickup',
        'suv' => 'SUV / 4×4',
        'cargo_truck' => 'Cargo truck',
        'motorbike' => 'Motorbike',
        'any' => 'No preference',
    ];

    /** A company driver, or a member of staff authorised to drive. */
    public const DRIVER_TYPES = ['company', 'staff'];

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
        'vehicle_type_requested',
        'goods_to_carry',
        'driver_type',
        'staff_driver_name',
        'staff_driver_license',
        'staff_driver_phone',
        'cost_centre',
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
        'driver_signature',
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

    public function getChitNumberAttribute(): string
    {
        return 'VM-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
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
