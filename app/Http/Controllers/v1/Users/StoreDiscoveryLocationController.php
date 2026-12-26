<?php

namespace App\Http\Controllers\v1\Users;

use App\Http\Controllers\Controller;
use App\Models\StoreDiscoveryLocation;
use App\Responser\JsonResponser;
use Illuminate\Http\Request;

class StoreDiscoveryLocationController extends Controller
{
    public function index(Request $request)
    {
        $query = StoreDiscoveryLocation::query()->where('is_active', true);

        if ($request->filled('state')) {
            $query->where('state', $request->string('state')->trim());
        }

        if ($request->filled('lga')) {
            $query->where('lga', $request->string('lga')->trim());
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($builder) use ($term) {
                $builder->where('name', 'like', "%{$term}%")
                    ->orWhere('ward', 'like', "%{$term}%")
                    ->orWhere('lga', 'like', "%{$term}%")
                    ->orWhere('aliases', 'like', "%{$term}%");
            });
        }

        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        $locations = $query
            ->orderByDesc('is_featured')
            ->orderBy('state')
            ->orderBy('lga')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get([
                'id', 'state', 'lga', 'ward', 'name', 'type', 'aliases',
                'latitude', 'longitude', 'is_featured',
            ]);

        return JsonResponser::send(false, 'Discovery locations retrieved successfully.', [
            'locations' => $locations,
        ]);
    }
}
