<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsItem extends Model
{
    protected $fillable = [
        'visit_id',
        'description',
        'quantity',
        'unit',
        'reference_doc',
        'company',
        'has_discrepancy',
        'discrepancy_note',

        // waybill fields
        'way_bill_number',
        'item',
        'remarks',
        'origin_location',
        'destination_location',
        'departure_date',
        'arrival_date',
        'waybill_flow',
    ];

    protected $casts = [
        'has_discrepancy' => 'boolean',
        'quantity' => 'integer',
        'departure_date' => 'date',
        'arrival_date' => 'date',
    ];

    public function visit()
    {
        return $this->belongsTo(Visit::class, 'visit_id');
    }
}
