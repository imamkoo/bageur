<?php

namespace App\Services\Mosques;

use App\Models\District;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Memetakan nama kecamatan dari sumber eksternal (DMI/SIMAS) ke nama
 * kecamatan kanonik di database.
 */
class MosqueDistrictMatcher
{
    /** @var array<string, string> compact => canonical district name */
    private array $names = [];

    /** @var array<int, array{name: string, pattern: string}> */
    private array $patterns = [];

    /** @var array<string, string> dmi code => canonical district name */
    private array $overrides = [];

    /**
     * @param  Collection<int, District>  $districts
     * @param  array<string, string>  $aliases  variasi nama => nama kecamatan kanonik
     * @param  array<string, string>  $overrides  kode DMI => nama kecamatan kanonik
     */
    public function __construct(Collection $districts, array $aliases = [], array $overrides = [])
    {
        foreach ($districts as $district) {
            $name = trim((string) $district->name);

            if ($name === '') {
                continue;
            }

            $this->names[$this->compact($name)] = $name;
            $this->addPattern($name, $name);
        }

        foreach ($aliases as $alias => $canonical) {
            $resolved = $this->requireDistrict((string) $canonical, "Alias kecamatan \"{$alias}\"");

            $this->names[$this->compact((string) $alias)] = $resolved;
            $this->addPattern((string) $alias, $resolved);
        }

        foreach ($overrides as $code => $canonical) {
            $resolved = $this->requireDistrict((string) $canonical, "Override DMI {$code}");

            $this->overrides[trim((string) $code)] = $resolved;
        }
    }

    public function compact(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $ascii = Str::lower(Str::ascii($value));

        return preg_replace('/[^a-z0-9]+/', '', $ascii) ?? '';
    }

    public function resolveName(?string $name): ?string
    {
        $key = $this->compact($name);

        if ($key === '') {
            return null;
        }

        return $this->names[$key] ?? null;
    }

    public function matchSimasDistrict(?string $name): ?string
    {
        return $this->resolveName($name);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function matchDmi(array $row): ?string
    {
        $code = trim((string) ($row['dmi_code'] ?? ''));

        if ($code !== '' && isset($this->overrides[$code])) {
            return $this->overrides[$code];
        }

        $explicit = $this->resolveName(isset($row['district_name']) ? (string) $row['district_name'] : null);

        if ($explicit !== null) {
            return $explicit;
        }

        $haystack = $this->normalizeText(
            trim((string) ($row['address'] ?? '').' '.(string) ($row['village'] ?? ''))
        );

        if ($haystack === '') {
            return null;
        }

        $matched = [];

        foreach ($this->patterns as $item) {
            if (preg_match('/(?<![a-z0-9])'.$item['pattern'].'(?![a-z0-9])/u', $haystack)) {
                $matched[$item['name']] = true;
            }
        }

        if (count($matched) === 1) {
            return array_key_first($matched);
        }

        if (count($matched) > 1) {
            $explicitContext = [];

            foreach ($this->patterns as $item) {
                if (! isset($matched[$item['name']])) {
                    continue;
                }

                if (preg_match('/(?<![a-z0-9])kec(?:amatan)?\s+'.$item['pattern'].'(?![a-z0-9])/u', $haystack)) {
                    $explicitContext[$item['name']] = true;
                }
            }

            if (count($explicitContext) === 1) {
                return array_key_first($explicitContext);
            }

            return null;
        }

        return null;
    }

    private function requireDistrict(string $name, string $context): string
    {
        $resolved = $this->resolveName($name);

        if ($resolved === null) {
            throw new InvalidArgumentException("{$context} merujuk kecamatan yang tidak ada: {$name}");
        }

        return $resolved;
    }

    private function addPattern(string $variant, string $canonical): void
    {
        $normalized = Str::lower(Str::ascii($variant));
        $words = preg_split('/[^a-z0-9]+/', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return;
        }

        $pattern = implode('\s*', array_map(
            fn (string $word): string => preg_quote($word, '/'),
            $words
        ));

        foreach ($this->patterns as $existing) {
            if ($existing['name'] === $canonical && $existing['pattern'] === $pattern) {
                return;
            }
        }

        $this->patterns[] = ['name' => $canonical, 'pattern' => $pattern];
    }

    private function normalizeText(string $value): string
    {
        $text = Str::lower(Str::ascii($value));
        $text = preg_replace('/[^a-z0-9]+/', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }
}
