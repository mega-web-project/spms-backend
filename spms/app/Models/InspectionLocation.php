<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InspectionLocation extends Model
{
    protected $fillable = [
        'name',
    ];

    public function inspections()
    {
        return $this->hasMany(Inspection::class, 'inspection_location_id');
    }
}
