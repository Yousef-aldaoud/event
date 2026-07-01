<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'description', 'type', 'price', 'services', 'is_active'];

    protected $casts = [
        'services' => 'array',
        'is_active' => 'boolean',
    ];
}
