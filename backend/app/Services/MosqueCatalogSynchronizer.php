<?php

namespace App\Services;

use App\Models\District;
use App\Models\Mosque;
use App\Services\Mosques\DmiMosqueSource;
use App\Services\Mosques\MosqueDistrictMatcher;
use App\Services\Mosques\SimasMosqueSource;
use App\Support\SchoolNameNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Menyelaraskan katalog masjid dari DMI (dan SIMAS untuk kecamatan yang tidak
 * tercakup DMI). Semua sumber diambil dan divalidasi lebih dulu sebelum satu
 * transaksi penulisan dijalankan.
 */
class MosqueCatalogSynchronizer
{
    /** @var array<string, mixed> */
    private array $config;

    /**
     * @param  array<string, mixed>|null  $config
     */
    public function __construct(?array $config = null)
    {
        $this->config = $config ?? (array) config('services.mosque_sources', []);
    }

    /**
     * @return array<string, int>
     */
    public function sync(bool $dryRun = false, bool $prune = false, bool $refresh = false): array
    {
        $stats = [
            'sources_ok' => 0,
            'sources_failed' => 0,
            'rows' => 0,
            'inserted' => 0,
            'updated' => 0,
            'restored' => 0,
            'unchanged' => 0,
            'unmapped_district' => 0,
            'out_of_scope' => 0,
            'merged_duplicates' => 0,
            'pruned' => 0,
            'simas_deactivated' => 0,
            'districts_covered' => 0,
            'districts_empty' => 0,
        ];

        $districts = District::query()->get(['id', 'code', 'name']);

        if ($districts->isEmpty()) {
            throw new RuntimeException('Belum ada kecamatan di database. Jalankan DistrictSeeder lebih dulu.');
        }

        $dmiConfig = $this->config['dmi'] ?? null;

        if (! is_array($dmiConfig) || $dmiConfig === []) {
            throw new RuntimeException('Konfigurasi sumber DMI belum tersedia.');
        }

        $matcher = new MosqueDistrictMatcher(
            $districts,
            (array) ($dmiConfig['district_aliases'] ?? []),
            (array) ($dmiConfig['district_overrides'] ?? []),
        );

        $dmiResult = $this->fetchDmi($dmiConfig, $matcher);

        $stats['sources_ok']++;
        $stats['rows'] += $dmiResult['stats']['rows'];
        $stats['out_of_scope'] += $dmiResult['stats']['out_of_scope'];
        $stats['unmapped_district'] += $dmiResult['stats']['unmapped_district'];
        $stats['merged_duplicates'] += $dmiResult['stats']['merged_duplicates'];
        $dmiRecords = $dmiResult['records'];

        $dmiCoveredNames = [];

        foreach ($dmiRecords as $record) {
            $dmiCoveredNames[$record['district_name']] = true;
        }

        $simasConfig = $this->config['simas'] ?? null;
        $simasConfigured = is_array($simasConfig) && $simasConfig !== [];
        $uncoveredNames = [];

        if ($simasConfigured) {
            foreach ($districts as $district) {
                if (! isset($dmiCoveredNames[$district->name])) {
                    $uncoveredNames[] = $district->name;
                }
            }
        }

        $simasRecords = [];

        if ($simasConfigured && $uncoveredNames !== []) {
            $simasResult = $this->fetchSimas((array) $simasConfig, $matcher, $uncoveredNames);

            $stats['sources_ok']++;
            $stats['rows'] += $simasResult['stats']['rows'];
            $stats['out_of_scope'] += $simasResult['stats']['out_of_scope'];
            $stats['unmapped_district'] += $simasResult['stats']['unmapped_district'];
            $stats['merged_duplicates'] += $simasResult['stats']['merged_duplicates'];
            $simasRecords = $simasResult['records'];
        }

        $coveredNames = $dmiCoveredNames;

        foreach ($simasRecords as $record) {
            $coveredNames[$record['district_name']] = true;
        }

        $stats['districts_covered'] = count($coveredNames);
        $stats['districts_empty'] = max(0, $districts->count() - count($coveredNames));

        $dmiPlan = $this->planDmi($dmiRecords, $refresh, $prune);
        $simasPlan = $simasConfigured
            ? $this->planSimas($simasRecords, $uncoveredNames, $matcher, $refresh, $prune)
            : ['stats' => [], 'operations' => []];

        foreach (['inserted', 'updated', 'restored', 'unchanged'] as $key) {
            $stats[$key] += ($dmiPlan['stats'][$key] ?? 0) + ($simasPlan['stats'][$key] ?? 0);
        }

        $stats['pruned'] += ($dmiPlan['stats']['pruned'] ?? 0) + ($simasPlan['stats']['pruned'] ?? 0);
        $stats['simas_deactivated'] += $simasPlan['stats']['deactivated'] ?? 0;

        if (! $dryRun) {
            DB::transaction(function () use ($dmiPlan, $simasPlan): void {
                foreach ([$dmiPlan['operations'], $simasPlan['operations']] as $operations) {
                    foreach ($operations as $operation) {
                        /** @var Mosque $model */
                        $model = $operation['model'];

                        match ($operation['type']) {
                            'create', 'update', 'touch' => $model->save(),
                            'restore' => $model->restore(),
                            'delete' => $model->delete(),
                        };
                    }
                }
            });
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{records: array<int, array<string, mixed>>, stats: array{rows: int, out_of_scope: int, unmapped_district: int, merged_duplicates: int, pages: int}}
     */
    private function fetchDmi(array $config, MosqueDistrictMatcher $matcher): array
    {
        try {
            return (new DmiMosqueSource($config, $matcher))->fetch();
        } catch (Throwable $exception) {
            throw new RuntimeException('Sumber DMI gagal: '.$exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<int, string>  $uncoveredNames
     * @return array{records: array<int, array<string, mixed>>, stats: array{rows: int, out_of_scope: int, unmapped_district: int, merged_duplicates: int, districts: int}}
     */
    private function fetchSimas(array $config, MosqueDistrictMatcher $matcher, array $uncoveredNames): array
    {
        try {
            return (new SimasMosqueSource($config, $matcher))->fetch($uncoveredNames);
        } catch (Throwable $exception) {
            throw new RuntimeException('Sumber SIMAS gagal: '.$exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @return array{stats: array<string, int>, operations: array<int, array{type: string, model: Mosque}>}
     */
    private function planDmi(array $records, bool $refresh, bool $prune): array
    {
        $stats = [
            'inserted' => 0,
            'updated' => 0,
            'restored' => 0,
            'unchanged' => 0,
            'pruned' => 0,
        ];
        $operations = [];

        $existing = Mosque::query()
            ->withTrashed()
            ->where(function ($query): void {
                $query->where('source', 'dmi')->orWhereNotNull('dmi_code');
            })
            ->get();

        $byCode = [];
        $fallbackByKey = [];

        foreach ($existing as $model) {
            $code = trim((string) $model->dmi_code);

            if ($code !== '') {
                $byCode[$code] = $model;
            }

            if ($model->source === 'dmi') {
                $key = $this->nameAddressKey($model->name, $model->address);

                if ($key !== null) {
                    $fallbackByKey[$key][] = $model;
                }
            }
        }

        $matchedIds = [];

        foreach ($records as $record) {
            $code = trim((string) ($record['dmi_code'] ?? ''));
            $name = $this->nullableString($record['name'] ?? null);
            $district = $this->nullableString($record['district_name'] ?? null);

            if ($code === '' || $name === null || $district === null) {
                continue;
            }

            $model = $byCode[$code] ?? null;
            $key = $this->nameAddressKey($name, $record['address'] ?? null);

            if ($model === null && $key !== null) {
                foreach ($fallbackByKey[$key] ?? [] as $candidate) {
                    if (! isset($matchedIds[$candidate->id])) {
                        $model = $candidate;

                        break;
                    }
                }
            }

            if ($model === null) {
                $new = new Mosque;
                $this->fillNewModel($new, $record, 'dmi');
                $new->dmi_code = $code;

                $operations[] = ['type' => 'create', 'model' => $new];
                $stats['inserted']++;

                continue;
            }

            if ($model->source === 'manual') {
                continue;
            }

            if (isset($matchedIds[$model->id])) {
                continue;
            }

            $matchedIds[$model->id] = true;
            $wasTrashed = $model->trashed();
            $changed = $this->applyRecord($model, $record, 'dmi', $refresh);
            $model->last_synced_at = now();

            if ($wasTrashed) {
                $operations[] = ['type' => 'restore', 'model' => $model];
                $stats['restored']++;
            } elseif ($changed['content_changed'] || $changed['any_changed']) {
                $operations[] = ['type' => 'update', 'model' => $model];
                $stats['updated']++;
            } else {
                $operations[] = ['type' => 'touch', 'model' => $model];
                $stats['unchanged']++;
            }
        }

        if ($prune) {
            foreach ($existing as $model) {
                if ($model->trashed() || $model->source !== 'dmi' || isset($matchedIds[$model->id])) {
                    continue;
                }

                $operations[] = ['type' => 'delete', 'model' => $model];
                $stats['pruned']++;
            }
        }

        return ['stats' => $stats, 'operations' => $operations];
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @param  array<int, string>  $eligibleNames
     * @return array{stats: array<string, int>, operations: array<int, array{type: string, model: Mosque}>}
     */
    private function planSimas(array $records, array $eligibleNames, MosqueDistrictMatcher $matcher, bool $refresh, bool $prune): array
    {
        $stats = [
            'inserted' => 0,
            'updated' => 0,
            'restored' => 0,
            'unchanged' => 0,
            'pruned' => 0,
            'deactivated' => 0,
        ];
        $operations = [];

        $existing = Mosque::query()->withTrashed()->where('source', 'simas')->get();
        $byCard = [];

        foreach ($existing as $model) {
            $externalIds = $model->external_ids;
            $card = is_array($externalIds) ? trim((string) ($externalIds['simas_card'] ?? '')) : '';

            if ($card !== '') {
                $byCard[$card] = $model;
            }
        }

        $eligibleKeys = [];

        foreach ($eligibleNames as $name) {
            $eligibleKeys[$matcher->compact($name)] = true;
        }

        $matchedIds = [];

        foreach ($records as $record) {
            $card = trim((string) ($record['external_card'] ?? ''));
            $name = $this->nullableString($record['name'] ?? null);
            $district = $this->nullableString($record['district_name'] ?? null);

            if ($card === '' || $name === null || $district === null) {
                continue;
            }

            $model = $byCard[$card] ?? null;

            if ($model === null) {
                $new = new Mosque;
                $this->fillNewModel($new, $record, 'simas');
                $new->dmi_code = null;
                $new->external_ids = array_filter([
                    'simas_card' => $card,
                    'simas_id' => $this->nullableString($record['external_id'] ?? null),
                ], fn ($value): bool => $value !== null);

                $operations[] = ['type' => 'create', 'model' => $new];
                $stats['inserted']++;

                continue;
            }

            if (isset($matchedIds[$model->id])) {
                continue;
            }

            $matchedIds[$model->id] = true;
            $wasTrashed = $model->trashed();
            $changed = $this->applyRecord($model, $record, 'simas', $refresh);

            $externalIds = is_array($model->external_ids) ? $model->external_ids : [];
            $updatedExternalIds = $externalIds;
            $updatedExternalIds['simas_card'] = $card;
            $externalId = $this->nullableString($record['external_id'] ?? null);

            if ($externalId !== null) {
                $updatedExternalIds['simas_id'] = $externalId;
            }

            if ($updatedExternalIds !== $externalIds) {
                $model->external_ids = $updatedExternalIds;
                $changed['any_changed'] = true;
            }

            if (! isset($eligibleKeys[$matcher->compact($model->district_name)])) {
                if (trim((string) $model->district_name) !== $district) {
                    $model->district_name = $district;
                    $changed['content_changed'] = true;
                    $changed['any_changed'] = true;

                    if ($refresh && $model->is_verified) {
                        $model->is_verified = false;
                    }
                }
            }

            $model->last_synced_at = now();

            if ($wasTrashed) {
                $operations[] = ['type' => 'restore', 'model' => $model];
                $stats['restored']++;
            } elseif ($changed['content_changed'] || $changed['any_changed']) {
                $operations[] = ['type' => 'update', 'model' => $model];
                $stats['updated']++;
            } else {
                $operations[] = ['type' => 'touch', 'model' => $model];
                $stats['unchanged']++;
            }
        }

        foreach ($existing as $model) {
            if ($model->trashed()) {
                continue;
            }

            $isEligible = isset($eligibleKeys[$matcher->compact($model->district_name)]);

            if (! $isEligible) {
                $operations[] = ['type' => 'delete', 'model' => $model];
                $stats['deactivated']++;

                continue;
            }

            if ($prune && ! isset($matchedIds[$model->id])) {
                $operations[] = ['type' => 'delete', 'model' => $model];
                $stats['pruned']++;
            }
        }

        return ['stats' => $stats, 'operations' => $operations];
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function fillNewModel(Mosque $model, array $record, string $source): void
    {
        $model->name = (string) $record['name'];
        $model->address = $this->nullableString($record['address'] ?? null);
        $model->village = $this->nullableString($record['village'] ?? null);
        $model->district_name = (string) $record['district_name'];
        $model->city = $this->nullableString($record['city'] ?? null);
        $model->province = $this->nullableString($record['province'] ?? null);
        $model->latitude = $this->coordinate($record['latitude'] ?? null);
        $model->longitude = $this->coordinate($record['longitude'] ?? null);
        $model->source = $source;
        $model->source_url = $this->nullableString($record['source_url'] ?? null);
        $model->is_verified = false;
        $model->is_active = true;
        $model->last_synced_at = now();
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array{content_changed: bool, any_changed: bool}
     */
    private function applyRecord(Mosque $model, array $record, string $source, bool $refresh): array
    {
        $contentChanged = false;
        $anyChanged = false;

        foreach (['name', 'address', 'village', 'district_name', 'city', 'province', 'source_url'] as $field) {
            $new = $this->nullableString($record[$field] ?? null);

            if ($new === null) {
                continue;
            }

            $currentRaw = $model->getAttribute($field);
            $current = $currentRaw === null ? null : trim((string) $currentRaw);
            $isBlank = $current === null || $current === '';

            if (! $isBlank && ! $refresh) {
                continue;
            }

            if ($current === $new) {
                continue;
            }

            $model->setAttribute($field, $new);
            $anyChanged = true;

            if ($field !== 'source_url') {
                $contentChanged = true;
            }
        }

        foreach (['latitude', 'longitude'] as $field) {
            $new = $this->coordinate($record[$field] ?? null);

            if ($new === null) {
                continue;
            }

            $currentRaw = $model->getAttribute($field);
            $isBlank = $currentRaw === null || $currentRaw === '';

            if (! $isBlank && ! $refresh) {
                continue;
            }

            if ($isBlank || abs((float) $currentRaw - $new) > 0.00000005) {
                $model->setAttribute($field, $new);
                $anyChanged = true;
                $contentChanged = true;
            }
        }

        if (trim((string) $model->source) === '') {
            $model->source = $source;
            $anyChanged = true;
        }

        if ($refresh && $contentChanged && $model->is_verified) {
            $model->is_verified = false;
        }

        return ['content_changed' => $contentChanged, 'any_changed' => $anyChanged];
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function coordinate(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function nameAddressKey(?string $name, ?string $address): ?string
    {
        $normalizedName = SchoolNameNormalizer::normalize($name);
        $compactAddress = $address === null
            ? null
            : preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($address)));

        if ($normalizedName === null || $compactAddress === null || $compactAddress === '') {
            return null;
        }

        return $normalizedName.'|'.$compactAddress;
    }
}
