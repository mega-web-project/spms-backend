<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Visitors extends Model
{
    protected $fillable = [
        'full_name',
        'ID_number',
        'phone_number',
        'company',
        'image',
    ];

    protected $appends = ['image_url'];

    protected $hidden = ['image'];

    public function getImageUrlAttribute()
    {
        if (!$this->image) {
            return null;
        }

        return Storage::disk('s3')->url($this->image);
    }
}
