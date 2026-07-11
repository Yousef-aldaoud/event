<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'type',
        'budget',
        'event_date',
        'location',
        'guests_count',
        'image_path',
        'is_public',
        'status'
    ];

    protected $casts = [
        'event_date' => 'date',
        'budget' => 'decimal:2'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function services()
    {
        return $this->belongsToMany(Service::class)->withPivot('id', 'status', 'price_at_booking')->withTimestamps();
    }
    public function guests()
    {
        return $this->hasMany(Guest::class);
    }
    public function averageRating()
    {
        return $this->ratings()->avg('rating');
    }
}
