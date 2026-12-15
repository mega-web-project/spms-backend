<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Drivers extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'image',
        'full_name',
        'license_number',
        'phone',
        'id_number',
    ];

    // Only append image_url
    protected $appends = ['image_url'];

    protected $hidden = ['image'];

    public function getImageUrlAttribute()
    {
        if (!$this->image) {
            return null; // or return default avatar
        }

        // Generate proper S3 URL
        return Storage::disk('s3')->url($this->image);
    }

    public function vehicles()
    {
        return $this->hasMany(Vehicles::class, 'driver_id');
    }

    public function visits()
    {
        return $this->hasMany(Visit::class);
    }
}
