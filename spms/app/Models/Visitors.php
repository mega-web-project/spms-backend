<?php

namespace App\Models;

use App\Support\PrivatePhoto;
use Illuminate\Database\Eloquent\Model;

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

    public function getImageUrlAttribute(): ?string
    {
        return PrivatePhoto::url($this->image);
    }
}
