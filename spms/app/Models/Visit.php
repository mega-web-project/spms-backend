<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    protected $fillable = [
        'visit_type',

        'visitor_id',
        'vehicle_id',
        'driver_id',

        //vehicle info
        'assigned_bay',

        //visitor info
        'person_to_visit',
        'department',
        'additional_notes',
        'members',

        //common
        'purpose',
        'checked_in_at',
        'checked_in_by',
        'checked_out_at',
        'checked_out_by',
        'status',
        'has_discrepancies',

        // Check-out Verification
        'goods_verified',
        'weight_checked',
        'photo_documented',
        'notes',
    ];

    protected $casts=[
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
        'members' => 'array',
    ];

    public function visitor()
    {
        return $this->belongsTo(Visitors::class, 'visitor_id');
    }

    public function goods_items()
    {
        return $this->hasMany(GoodsItem::class, 'visit_id');
    }

    public function waybills()
    {
        return $this->hasMany(Waybill::class, 'visit_id');
    }

    public function vehicle()
    { 
        return $this->belongsTo(Vehicles::class, 'vehicle_id');
    }

    public function driver()
    {
        return $this->belongsTo(Drivers::class, 'driver_id');
    }

    public function checkedInBy()
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function checkedOutBy()
    {
        return $this->belongsTo(User::class, 'checked_out_by');
    }
    
}
