<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleMovementResource extends JsonResource
{
    private bool $withSignature = false;

    /** Only for a single opened chit: the signature is personal and adds weight to lists. */
    public function withSignature(): static
    {
        $this->withSignature = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'chit_number' => $this->chit_number,
            'status' => $this->status,

            'requested_by' => $this->requested_by,
            'requested_by_name' => $this->requester_name,
            'requested_by_email' => $this->requester_email,
            'contact_phone' => $this->contact_phone,
            'department' => $this->department,
            'destination' => $this->destination,
            'purpose' => $this->purpose,
            'notes' => $this->notes,
            'purposes' => $this->purposes ?? [],
            'purpose_other' => $this->purpose_other,
            'trip_type' => $this->trip_type,
            'vehicle_type_requested' => $this->vehicle_type_requested,
            'goods_to_carry' => $this->goods_to_carry,
            'driver_type' => $this->driver_type,
            'staff_driver_name' => $this->staff_driver_name,
            'staff_driver_license' => $this->staff_driver_license,
            'staff_driver_phone' => $this->staff_driver_phone,
            'cost_centre' => $this->cost_centre,
            'passengers' => $this->passengers, // null on chits made before passengers were recorded
            'planned_departure_at' => $this->planned_departure_at,
            'planned_return_at' => $this->planned_return_at,
            'created_at' => $this->created_at,

            'vehicle' => $this->vehicle?->only(['id', 'plate_number', 'vehicle_type', 'make', 'model']),
            'driver' => $this->driver?->only(['id', 'full_name', 'phone']),
            'decided_by_name' => $this->decider?->full_name,
            'decided_at' => $this->decided_at,
            'decision_note' => $this->decision_note,

            'departed_at' => $this->departed_at,
            'departure_verified_by_name' => $this->departureVerifier?->full_name,
            'carrying_goods' => $this->carrying_goods,
            'waybill_details' => $this->waybill_details,
            'driver_signature' => $this->when($this->withSignature, fn () => $this->driver_signature),

            'returned_at' => $this->returned_at,
            'return_verified_by_name' => $this->returnVerifier?->full_name,
            'return_note' => $this->return_note,
        ];
    }
}
