<?php

namespace App\Models;

use App\Support\PrivatePhoto;
use Illuminate\Database\Eloquent\Model;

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

    public function getImageUrlAttribute(): ?string
    {
        return PrivatePhoto::url($this->image);
    }
}
