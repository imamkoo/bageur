<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Samakan format nama batch JEJAKA500 dengan GEMMA449:
 *   "Mushaf SMA 2 G3"            -> "Mushaf SMPN 1 Cilandak II"
 *   "Mushaf UMUM 1 G2"           -> "Mushaf UMUM Cilandak I"
 *   "Mushaf Masjid Al-Akhlas 1 G5" -> "Mushaf MASJID Al-Akhlas I"
 *
 * Identitas batch diambil dari allocation group (sekolah/masjid/komunitas),
 * atau dari kecamatan untuk UMUM/Kampung. Nomor gelombang memakai angka Romawi.
 * `slug` sengaja tidak diubah agar tautan lama tetap berfungsi.
 */
return new class extends Migration
{
    private const MAX_ROMAN = 3999;

    public function up(): void
    {
        $now = now();

        foreach ($this->rows() as $row) {
            $name = $this->newName($row);

            if ($name === null || $name === $row->name) {
                continue;
            }

            DB::table('batches')->where('id', $row->id)->update([
                'name' => $name,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $now = now();

        foreach ($this->rows() as $row) {
            $name = $this->oldName($row);

            if ($name === null || $name === $row->name) {
                continue;
            }

            DB::table('batches')->where('id', $row->id)->update([
                'name' => $name,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @return Collection<int, object>
     */
    private function rows(): Collection
    {
        return DB::table('batches as b')
            ->leftJoin('allocation_groups as g', 'g.id', '=', 'b.allocation_group_id')
            ->leftJoin('districts as d', 'd.id', '=', 'b.district_id')
            ->get([
                'b.id',
                'b.name',
                'b.batch_number',
                'b.education_level',
                'b.institution_type',
                'b.allocation_group_id',
                'g.type as group_type',
                'g.display_name as group_name',
                'g.education_level as group_level',
                'd.name as district_name',
            ]);
    }

    private function newName(object $row): ?string
    {
        $name = (string) $row->name;
        $district = trim((string) ($row->district_name ?? ''));
        $wave = $this->wave((string) $row->batch_number);

        if ($row->allocation_group_id !== null && Str::startsWith($name, 'Mushaf ')) {
            $groupName = trim((string) $row->group_name);
            $groupLevel = (string) ($row->group_level ?? $row->education_level ?? '');

            return match ($row->group_type) {
                'VIP' => $this->join('Mushaf', 'VIP', $wave),
                'SCHOOL' => $this->join('Mushaf', $this->schoolIdentity($groupLevel, $groupName, $district), $wave),
                'MOSQUE' => $this->join('Mushaf', 'MASJID', $this->withoutPrefix($groupName, 'Masjid'), $wave),
                'COMMUNITY' => $this->join('Mushaf', 'Komunitas', $this->withoutPrefix($groupName, 'Komunitas'), $wave),
                'VILLAGE', 'KAMPUNG' => $this->join('Mushaf', 'Kampung', $groupName !== '' ? $groupName : $district, $wave),
                default => $this->join('Mushaf', 'UMUM', $district !== '' ? $district : $this->withoutPrefix($groupName, 'Umum'), $wave),
            };
        }

        if (Str::startsWith($name, 'Mushaf VIP')) {
            return null;
        }

        if ($row->institution_type === 'KAMPUNG' || Str::startsWith($name, 'Mushaf Kampung ')) {
            return $district !== '' ? $this->join('Mushaf', 'Kampung', $district, $wave) : null;
        }

        if (! preg_match('/^Mushaf (SD|SMP|SMA|MASJID|UMUM|KOMUNITAS|Komunitas|Kampung) (.+?) (\d+)(?: G\d+)?$/', $name, $matches)) {
            return null;
        }

        $identity = trim($matches[2]);

        // Hanya sentuh nama yang identitasnya sama dengan kecamatan batch agar
        // nama batch buatan admin tidak ikut berubah.
        if ($district === '' || strcasecmp($identity, $district) !== 0) {
            return null;
        }

        return $this->join('Mushaf', $matches[1] === 'KOMUNITAS' ? 'Komunitas' : $matches[1], $identity, $wave);
    }

    private function oldName(object $row): ?string
    {
        $name = (string) $row->name;
        $batchNumber = (string) $row->batch_number;

        if ($row->allocation_group_id !== null && Str::startsWith($name, 'Mushaf ')) {
            $groupName = trim((string) $row->group_name);
            $groupLevel = (string) ($row->group_level ?? $row->education_level ?? '');

            return match ($row->group_type) {
                'VIP' => null,
                'SCHOOL' => $this->join('Mushaf', $groupLevel, $batchNumber, 'G'.$row->allocation_group_id),
                'GENERAL' => $this->join('Mushaf', 'UMUM', $batchNumber, 'G'.$row->allocation_group_id),
                'MOSQUE', 'COMMUNITY', 'VILLAGE', 'KAMPUNG' => $this->join('Mushaf', $groupName, $batchNumber, 'G'.$row->allocation_group_id),
                default => null,
            };
        }

        if (! preg_match('/^Mushaf (SD|SMP|SMA|MASJID|UMUM|Komunitas|Kampung) (.+) ([IVXLCDM]+)$/', $name, $matches)) {
            return null;
        }

        $district = trim((string) ($row->district_name ?? ''));

        if ($district === '' || strcasecmp(trim($matches[2]), $district) !== 0) {
            return null;
        }

        $number = $this->fromRoman($matches[3]);

        if ($number === null) {
            return null;
        }

        return $this->join(
            'Mushaf',
            $matches[1] === 'Komunitas' ? 'KOMUNITAS' : $matches[1],
            trim($matches[2]),
            (string) $number,
        );
    }

    private function schoolIdentity(string $level, string $schoolName, string $districtName): string
    {
        $school = trim($schoolName);
        $district = trim($districtName);

        if ($school === '') {
            return $level;
        }

        $identity = $this->schoolHasLevelPrefix($level, $school) ? $school : trim($level.' '.$school);

        if ($district !== '' && ! $this->containsPlace($identity, $district)) {
            $identity = trim($identity.' '.$district);
        }

        return $identity;
    }

    private function containsPlace(string $identity, string $districtName): bool
    {
        $identity = Str::lower(Str::ascii($identity));
        $district = Str::lower(Str::ascii($districtName));

        if (Str::contains($identity, $district)) {
            return true;
        }

        $firstToken = Str::before($district, ' ');

        return $firstToken !== ''
            && preg_match('/\b'.preg_quote($firstToken, '/').'\b/', $identity) === 1;
    }

    private function schoolHasLevelPrefix(string $level, string $schoolName): bool
    {
        $normalized = Str::lower(Str::ascii($schoolName));
        $normalized = preg_replace('/[^a-z0-9]+/', ' ', $normalized) ?? $normalized;
        $normalized = trim($normalized);

        $pattern = match ($level) {
            'SD' => '/^(sd|mi)[ns]?\b/',
            'SMP' => '/^(smp|mts)[ns]?\b/',
            'SMA' => '/^(sma|smk|ma)[ns]?\b/',
            default => null,
        };

        return $pattern !== null && preg_match($pattern, $normalized) === 1;
    }

    private function withoutPrefix(string $value, string $prefix): string
    {
        $trimmed = trim($value);
        $stripped = preg_replace('/^'.preg_quote($prefix, '/').'\s+/i', '', $trimmed);

        return ($stripped === null || $stripped === '') ? $trimmed : $stripped;
    }

    private function join(string ...$parts): string
    {
        $parts = array_filter(array_map('trim', $parts), fn (string $part): bool => $part !== '');

        return implode(' ', $parts);
    }

    private function wave(string $batchNumber): string
    {
        $digits = preg_replace('/\D+/', '', $batchNumber) ?? '';
        $number = max(1, (int) $digits);

        return $number > self::MAX_ROMAN ? (string) $number : $this->roman($number);
    }

    private function fromRoman(string $roman): ?int
    {
        for ($number = 1; $number <= 100; $number++) {
            if ($this->roman($number) === $roman) {
                return $number;
            }
        }

        return null;
    }

    private function roman(int $number): string
    {
        $map = [
            1000 => 'M', 900 => 'CM', 500 => 'D', 400 => 'CD',
            100 => 'C', 90 => 'XC', 50 => 'L', 40 => 'XL',
            10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I',
        ];

        $result = '';

        foreach ($map as $value => $symbol) {
            while ($number >= $value) {
                $result .= $symbol;
                $number -= $value;
            }
        }

        return $result;
    }
};
