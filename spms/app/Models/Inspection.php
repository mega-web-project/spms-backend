<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Inspection extends Model
{
    protected $fillable = [
        'inspection_location_id',
        'inspected_at',
        'condition',
        'remarks',
        'image',
        'inspected_by',
    ];

    protected $appends = ['image_url'];

    protected $hidden = ['image'];

    protected $casts = [
        'inspected_at' => 'datetime',
    ];

    public function location()
    {
        return $this->belongsTo(InspectionLocation::class, 'inspection_location_id');
    }

    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function getImageUrlAttribute()
    {
        if (!$this->image) {
            return null;
        }

        return Storage::disk('s3')->url($this->image);
    }
}
