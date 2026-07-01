<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EventTemplate extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'type', 'title_prefix', 'suggested_budget', 'suggested_location', 'suggested_guests', 'suggested_services'];

    protected $casts = [
        'suggested_services' => 'array',
    ];
}
