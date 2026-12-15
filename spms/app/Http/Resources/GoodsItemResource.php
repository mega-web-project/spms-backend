<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Request;

class GoodsItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'visit_id' => $this->visit_id,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'reference_doc' => $this->reference_doc,
            'company' => $this->company,
            'way_bill_number' => $this->way_bill_number,
            'item' => $this->item,
            'remarks' => $this->remarks,
            'origin_location' => $this->origin_location,
            'destination_location' => $this->destination_location,
            'departure_date' => optional($this->departure_date)->toDateString(),
            'arrival_date' => optional($this->arrival_date)->toDateString(),
            'waybill_flow' => $this->waybill_flow,
            'has_discrepancy' => $this->has_discrepancy,
            'discrepancy_note' => $this->discrepancy_note,
            'created_at' => optional($this->created_at)->toDateTimeString(),
            'updated_at' => optional($this->updated_at)->toDateTimeString(),
        ];
    }
}
