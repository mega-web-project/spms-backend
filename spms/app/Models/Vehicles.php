<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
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
    ];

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

    // Accessor for image URL (S3)
    public function getImageUrlAttribute()
    {
        if (!$this->image) {
            return null; // or return default avatar
        }

        // Generate proper S3 URL
        return Storage::disk('s3')->url($this->image);
    }
}
