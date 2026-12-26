<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreDiscoveryLocation extends Model
{
    protected $fillable = [
        'state', 'lga', 'ward', 'name', 'type', 'aliases',
        'latitude', 'longitude', 'is_featured', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
    ];
}
