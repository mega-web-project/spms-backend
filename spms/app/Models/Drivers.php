<?php

namespace App\Models;

use App\Support\PrivatePhoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Drivers extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'image',
        'full_name',
        'license_number',
        'phone',
        'id_number',
        'is_company_driver',
    ];

    protected $casts = ['is_company_driver' => 'boolean'];

    // Only append image_url
    protected $appends = ['image_url'];

    protected $hidden = ['image'];

    public function getImageUrlAttribute(): ?string
    {
        return PrivatePhoto::url($this->image);
    }

    /**
     * The same driver: same phone and same name. A phone alone is not enough, because
     * drivers from one company may give the same number.
     */
    public function scopeSamePerson(Builder $query, string $fullName, string $phone): Builder
    {
        return $query->where('phone', $phone)
            ->whereRaw('LOWER(full_name) = ?', [mb_strtolower($fullName)])
            ->orderByRaw('deleted_at IS NOT NULL'); // current records before deleted ones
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
