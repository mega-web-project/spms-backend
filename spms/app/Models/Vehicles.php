<?php

namespace App\Models;

use App\Support\PrivatePhoto;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Drivers;

class Vehicles extends Model
{
    use HasFactory, SoftDeletes;
    
    protected $fillable = [
        'driver_id',
        'image',
        'plate_number',
        'vehicle_type',
        'make',
        'model',
        'color',
        'company',
        'is_company_vehicle',
    ];

    protected $casts = ['is_company_vehicle' => 'boolean'];

    protected $appends = ['image_url'];
    protected $hidden = ['image'];

    public function driver()
    {
        return $this->belongsTo(Drivers::class, 'driver_id');
    }

    public function visits()
    {
        return $this->hasMany(Visit::class, 'vehicle_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return PrivatePhoto::url($this->image);
    }
}
