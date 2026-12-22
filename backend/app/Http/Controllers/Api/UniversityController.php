<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UniversityResource;
use App\Models\University;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UniversityController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->query('search', ''));
        $near = trim((string) $request->query('near', (string) config('services.hub.city')));
        $limit = (int) $request->query('limit', 0);

        $universities = University::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($near !== '', function ($query) use ($near): void {
                $nearProvince = University::query()
                    ->where('city', 'like', "%{$near}%")
                    ->whereNotNull('province')
                    ->value('province');

                $query->orderByRaw(
                    'CASE WHEN city LIKE ? THEN 0 WHEN province = ? THEN 1 ELSE 2 END',
                    ["%{$near}%", $nearProvince ?? '']
                );
            })
            ->orderBy('name')
            ->when($limit > 0, fn ($query) => $query->limit($limit))
            ->get();

        return UniversityResource::collection($universities);
    }

    /**
     * Display the specified resource.
     */
    public function show(University $university): UniversityResource
    {
        return UniversityResource::make($university);
    }
}
