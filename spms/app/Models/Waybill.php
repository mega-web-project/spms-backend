<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Waybill extends Model
{
    protected $table = 'waybills';

    protected $fillable = [
        'visit_id',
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
        'departure_date' => 'date',
        'arrival_date' => 'date',
    ];

    public function visit()
    {
        return $this->belongsTo(Visit::class, 'visit_id');
    }
}
