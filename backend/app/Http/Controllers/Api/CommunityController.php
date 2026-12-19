<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\CommunityPeriod;
use App\Models\District;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CommunityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(config('communities.enabled'), 404);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:'.config('communities.maximum_search_length')],
            'page' => ['nullable', 'integer', 'min:1'],
            'edition' => ['nullable', 'string', Rule::in(['reguler', 'kampung', 'vip'])],
        ]);
        $edition = $validated['edition'] ?? 'reguler';
        $groupSize = max(1, (int) config('communities.allocation_group_size', 603));
        $period = CommunityPeriod::query()->whereIn('status', ['open', 'closing', 'finalizing', 'finalized'])->orderByDesc('id')->first();
        $periodId = $period?->id;
        $communities = Community::query()->where('is_active', true)
            ->when($validated['search'] ?? null, fn ($query, $search) => $query->where('name', 'like', '%'.$search.'%'))
            ->with('baseDistrict')->withCount(['enrollments as success_count' => fn ($query) => $query->where('period_id', $periodId)
            ->whereHas('registration', fn ($registration) => $registration
                ->where('payment_status', 'success')
                ->where('edition', $edition))])
            ->orderByDesc('success_count')->orderBy('id')->paginate(config('communities.page_size'));
        $items = $communities->getCollection()->map(function (Community $community) use ($periodId, $period, $edition, $groupSize): array {
            return [
                'id' => $community->id,
                'name' => $community->name,
                'base_district' => ['id' => $community->baseDistrict->id, 'name' => $community->baseDistrict->name],
                'success_count' => (int) $community->success_count,
                'full_mushafs' => intdiv((int) $community->success_count, $groupSize),
                'remainder' => (int) $community->success_count % $groupSize,
                'edition' => $edition,
                'period_id' => $periodId,
                'period_state' => $period?->status ?? 'unavailable',
            ];
        })->values();

        return response()->json([
            'data' => $items,
            'meta' => ['current_page' => $communities->currentPage(), 'last_page' => $communities->lastPage(), 'per_page' => $communities->perPage(), 'total' => $communities->total()],
            'period' => $period ? ['id' => $period->id, 'name' => $period->name, 'status' => $period->status] : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(config('communities.enabled'), 404);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.config('communities.maximum_name_length')],
            'base_district_id' => ['required', 'integer', 'exists:districts,id'],
        ]);
        $name = preg_replace('/\s+/u', ' ', trim($validated['name']));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Nama komunitas wajib diisi.']);
        }
        $community = DB::transaction(function () use ($validated, $name): Community {
            if (CommunityPeriod::query()->where('status', 'open')->lockForUpdate()->first() === null) {
                throw ValidationException::withMessages(['period' => 'Pendaftaran komunitas sedang ditutup.']);
            }
            District::query()->findOrFail($validated['base_district_id']);
            $normalized = mb_strtolower($name);
            $community = Community::query()->where('normalized_name', $normalized)->where('base_district_id', $validated['base_district_id'])->lockForUpdate()->first();
            if ($community?->is_active) {
                return $community;
            }
            if ($community !== null) {
                throw ValidationException::withMessages(['name' => 'Nama komunitas ini perlu ditinjau admin sebelum digunakan kembali.']);
            }

            return Community::query()->create(['name' => $name, 'normalized_name' => $normalized, 'base_district_id' => $validated['base_district_id'], 'is_active' => true]);
        });

        return response()->json(['data' => ['id' => $community->id, 'name' => $community->name, 'base_district' => ['id' => $community->baseDistrict->id, 'name' => $community->baseDistrict->name]]], 201);
    }
}
