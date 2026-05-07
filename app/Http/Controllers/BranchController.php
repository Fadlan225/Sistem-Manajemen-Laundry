<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\OngkirService;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    /**
     * GET /branches/nearest?lat=...&lng=...
     * Returns all active branches sorted by distance from user.
     */
    public function nearest(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        $userLat = (float) $request->lat;
        $userLng = (float) $request->lng;

        $branches = Branch::active()->get()->map(function ($branch) use ($userLat, $userLng) {
            $distanceMetres = ($branch->latitude && $branch->longitude)
                ? OngkirService::haversine($userLat, $userLng, $branch->latitude, $branch->longitude)
                : null;

            $ongkir = $distanceMetres !== null
                ? OngkirService::calculate($distanceMetres)
                : null;

            return [
                'id'               => $branch->id,
                'name'             => $branch->name,
                'address'          => $branch->address,
                'phone'            => $branch->phone,
                'latitude'         => $branch->latitude,
                'longitude'        => $branch->longitude,
                'distance_metres'  => $distanceMetres ? round($distanceMetres, 0) : null,
                'distance_label'   => $distanceMetres ? OngkirService::formatDistance($distanceMetres) : null,
                'ongkir'           => $ongkir,
            ];
        })->sortBy('distance_metres')->values();

        return response()->json([
            'nearest'  => $branches->first(),
            'branches' => $branches,
        ]);
    }

    /**
     * POST /ongkir/calculate
     * Calculate ongkir from OSRM distance for a given branch.
     */
    public function calculateOngkir(Request $request)
    {
        $request->validate([
            'distance_metres' => 'required|numeric|min:0',
        ]);

        $distance = (float) $request->distance_metres;
        $ongkir   = OngkirService::calculate($distance);

        return response()->json([
            'distance_metres' => $distance,
            'distance_label'  => OngkirService::formatDistance($distance),
            'ongkir'          => $ongkir,
        ]);
    }
}
