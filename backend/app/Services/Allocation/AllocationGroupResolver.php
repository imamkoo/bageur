<?php

namespace App\Services\Allocation;

use App\Models\AllocationGroup;
use App\Models\Batch;
use App\Models\Community;
use App\Models\District;
use App\Models\Mosque;
use App\Models\SchoolSuggestion;
use App\Models\University;
use App\Support\BatchName;
use App\Support\SchoolNameNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class AllocationGroupResolver
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function resolve(array $validated): AllocationGroup
    {
        $edition = (string) ($validated['edition'] ?? 'reguler');
        $level = (string) $validated['education_level'];
        $institutionType = (string) ($validated['institution_type'] ?? ($level === 'UMUM' ? 'UMUM' : 'SEKOLAH'));
        $districtId = (int) $validated['district_id'];
        $district = District::query()->findOrFail($districtId);

        [$type, $key, $label, $groupDistrictId, $groupLevel] = match (true) {
            $edition === 'vip' => ['VIP', 'vip:jakarta', 'VIP Jakarta', null, null],
            $edition === 'kampung' => throw ValidationException::withMessages([
                'school_name' => 'Pendaftaran Mushaf Kampung memerlukan identitas kampung terverifikasi.',
            ]),
            $institutionType === 'SEKOLAH' && $level !== 'UMUM' => $this->schoolIdentity($validated, $district, $level),
            $institutionType === 'MASJID' => $this->mosqueIdentity($validated, $district),
            $institutionType === 'UNIVERSITAS' => $this->universityIdentity($validated, $district),
            $institutionType === 'SEKOLAH' && $level === 'UMUM' => ['GENERAL', 'general:'.$districtId, 'Umum '.$district->name, $districtId, 'UMUM'],
            $institutionType === 'UMUM' => ['GENERAL', 'general:'.$districtId, 'Umum '.$district->name, $districtId, 'UMUM'],
            $institutionType === 'KOMUNITAS' => $this->communityIdentity($validated, $district),
            default => ['GENERAL', 'general:'.$districtId, 'Umum '.$district->name, $districtId, 'UMUM'],
        };

        return AllocationGroup::query()->firstOrCreate(
            ['canonical_key' => $key],
            [
                'type' => $type,
                'display_name' => $label,
                'district_id' => $groupDistrictId,
                'education_level' => $groupLevel,
            ],
        );
    }

    public function resolveBatch(AllocationGroup $group, ?int $periodId = null): Batch
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('resolveBatch requires transaction');
        }

        $lockedGroup = AllocationGroup::query()->whereKey($group->id)->lockForUpdate()->firstOrFail();
        $isVip = $lockedGroup->type === 'VIP';
        $baseQuery = Batch::query()->where('allocation_group_id', $lockedGroup->id);
        if ($periodId !== null) {
            $baseQuery->where('community_period_id', $periodId);
        } else {
            $baseQuery->whereNull('community_period_id');
        }
        if (! $isVip) {
            $baseQuery->where('name', 'not like', 'Mushaf VIP%');
        }

        $batch = (clone $baseQuery)->whereFullByOccupancy(false)->orderBy('id')->lockForUpdate()->first();
        if ($batch !== null) {
            return $batch;
        }

        $castType = match (DB::connection()->getDriverName()) {
            'mysql', 'mariadb' => 'UNSIGNED',
            default => 'INTEGER',
        };
        $numberingQuery = Batch::withTrashed()
            ->where('name', 'not like', 'Mushaf VIP%');
        if ($lockedGroup->type === 'SCHOOL') {
            $numberingQuery->where(function ($query): void {
                $query->where('institution_type', 'SEKOLAH')->orWhereNull('institution_type');
            })->where('education_level', $lockedGroup->education_level);
        } else {
            $numberingQuery->where('institution_type', match ($lockedGroup->type) {
                'MOSQUE' => 'MASJID',
                'COMMUNITY' => 'KOMUNITAS',
                'UNIVERSITY' => 'UNIVERSITAS',
                default => 'UMUM',
            });
        }
        $lastNumber = $numberingQuery->max(DB::raw("CAST(batch_number AS {$castType})"));
        $batchNumber = (string) ((int) $lastNumber + 1);
        $isVip = $lockedGroup->type === 'VIP';
        if ($isVip) {
            $batchNumber = 'V'.((clone $baseQuery)->count() + 1);
        }
        $name = match ($lockedGroup->type) {
            'VIP' => BatchName::vip($batchNumber),
            'SCHOOL' => BatchName::school((string) $lockedGroup->education_level, (string) $lockedGroup->display_name, (string) $lockedGroup->district?->name, $batchNumber),
            'MOSQUE' => BatchName::mosque((string) $lockedGroup->display_name, $batchNumber),
            'COMMUNITY' => BatchName::community((string) $lockedGroup->display_name, $batchNumber),
            'UNIVERSITY' => BatchName::university((string) $lockedGroup->display_name, $batchNumber),
            'VILLAGE', 'KAMPUNG' => BatchName::kampung((string) ($lockedGroup->display_name ?: $lockedGroup->district?->name), $batchNumber),
            default => BatchName::umum((string) $lockedGroup->district?->name, $batchNumber),
        };
        $institutionType = match ($lockedGroup->type) {
            'SCHOOL' => 'SEKOLAH',
            'MOSQUE' => 'MASJID',
            'COMMUNITY' => 'KOMUNITAS',
            'UNIVERSITY' => 'UNIVERSITAS',
            'VILLAGE', 'KAMPUNG' => 'KAMPUNG',
            default => 'UMUM',
        };

        return Batch::query()->create([
            'allocation_group_id' => $lockedGroup->id,
            'community_period_id' => $periodId,
            'district_id' => $lockedGroup->district_id,
            'slug' => Str::slug($name.'-'.$lockedGroup->canonical_key),
            'name' => $name,
            'batch_number' => $batchNumber,
            'education_level' => $lockedGroup->education_level ?? ($isVip ? null : 'UMUM'),
            'institution_type' => $isVip ? null : $institutionType,
            'max_capacity' => 603,
            'is_full' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function normalizedInstitution(array $validated): string
    {
        return SchoolNameNormalizer::normalize($validated['school_name'] ?? null) ?? 'unknown';
    }

    /**
     * Canonical community identity is the catalog entry plus its period, never the
     * participant's district: members from different districts still form one
     * community mushaf, while only the Umum fallback is grouped per district.
     *
     * @param  array<string, mixed>  $validated
     * @return array{string, string, string, int, string}
     */
    private function communityIdentity(array $validated, District $district): array
    {
        $communityId = isset($validated['community_id']) && is_numeric($validated['community_id'])
            ? (int) $validated['community_id']
            : null;
        $community = $communityId !== null ? Community::query()->find($communityId) : null;

        if ($community !== null) {
            $periodId = isset($validated['period_id']) && is_numeric($validated['period_id'])
                ? (int) $validated['period_id']
                : 0;

            return ['COMMUNITY', "community:{$community->id}:{$periodId}", $community->name, (int) $community->base_district_id, 'UMUM'];
        }

        $institutionName = trim((string) ($validated['school_name'] ?? ''));

        return ['COMMUNITY', 'community:'.$district->id.':'.($this->normalizedInstitution($validated)), $institutionName !== '' ? $institutionName : 'Komunitas '.$district->name, $district->id, 'UMUM'];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function schoolIdentity(array $validated, District $district, string $level): array
    {
        $normalized = SchoolNameNormalizer::normalize($validated['school_name'] ?? null);
        if ($normalized === null) {
            throw ValidationException::withMessages(['school_name' => 'Identitas sekolah wajib diisi.']);
        }

        $identity = isset($validated['school_id']) && is_numeric($validated['school_id'])
            ? 'id:'.(int) $validated['school_id']
            : 'name:'.$normalized;
        if (SchoolSuggestion::query()->where('education_level', $level)->where('school_name_normalized', $normalized)->distinct()->count('district_id') > 1) {
            throw ValidationException::withMessages(['school_name' => 'Nama sekolah ini ambigu. Minta admin memilih identitas sekolah yang terverifikasi.']);
        }
        $key = "school:{$district->id}:{$level}:{$identity}";

        return ['SCHOOL', $key, trim((string) $validated['school_name']), $district->id, $level];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{string, string, string, int, string}
     */
    private function mosqueIdentity(array $validated, District $district): array
    {
        $mosqueId = (int) ($validated['mosque_id'] ?? 0);
        $mosque = Mosque::query()->active()->find($mosqueId);
        if ($mosque === null) {
            throw ValidationException::withMessages(['mosque_id' => 'Pilih masjid terdaftar untuk menentukan identitas mushaf.']);
        }

        return ['MOSQUE', "mosque:{$mosque->id}", $mosque->name, $district->id, 'UMUM'];
    }

    /**
     * Identitas mushaf universitas dikunci pada kampus terdaftar (bukan nama
     * ketikan) sehingga satu kampus selalu berbagi satu mushaf.
     *
     * @param  array<string, mixed>  $validated
     * @return array{string, string, string, int, string}
     */
    private function universityIdentity(array $validated, District $district): array
    {
        $universityId = isset($validated['university_id']) && is_numeric($validated['university_id'])
            ? (int) $validated['university_id']
            : null;
        $university = $universityId !== null ? University::query()->find($universityId) : null;

        if ($university === null) {
            throw ValidationException::withMessages(['university_id' => 'Pilih universitas/kampus terdaftar.']);
        }

        return ['UNIVERSITY', "university:{$university->id}", $university->name, $district->id, 'UMUM'];
    }
}
