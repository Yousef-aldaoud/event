<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    use HasFactory;

    protected $fillable = [
        'provider_id',
        'name',
        'description',
        'price',
        'category',
        'location',
        'status'
    ];

    public function provider()
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function events()
    {
        return $this->belongsToMany(Event::class)->withPivot('id', 'status', 'price_at_booking')->withTimestamps();
    }
    public function ratings()
    {
        return $this->hasMany(Rating::class);
    }

    public function averageRating()
    {
        return $this->ratings()->avg('rating');
    }
    public function availabilities()
    {
        return $this->hasMany(ServiceAvailability::class);
    }

    public function isAvailableOn($date)
    {
        $availability = $this->availabilities()->where('date', $date)->first();
        return $availability ? $availability->is_available : true; // افتراضي متاح
    }
    public function images()
    {
        return $this->hasMany(ServiceImage::class);
    }

    public function primaryImage()
    {
        return $this->hasOne(ServiceImage::class)->where('is_primary', true);
    }
}
