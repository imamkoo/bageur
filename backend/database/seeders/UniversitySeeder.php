<?php

namespace Database\Seeders;

use App\Models\University;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class UniversitySeeder extends Seeder
{
    /**
     * Sinkronisasi katalog kampus dari snapshot PDDikti (data/universities.json).
     */
    public function run(): void
    {
        $path = database_path('data/universities.json');

        if (! File::exists($path)) {
            $this->command?->error("❌ Snapshot kampus tidak ditemukan: {$path}");

            return;
        }

        /** @var array<int, array{name: string, type: string, city: string, province: string}> $campuses */
        $campuses = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        $existing = University::query()
            ->get(['id', 'name', 'type', 'city', 'province'])
            ->keyBy('name');

        $now = now();
        $inserts = [];
        $updates = 0;

        foreach ($campuses as $campus) {
            $current = $existing->get($campus['name']);

            if ($current === null) {
                $inserts[] = $campus + ['created_at' => $now, 'updated_at' => $now];

                continue;
            }

            $changes = array_filter(
                [
                    'type' => $campus['type'],
                    'city' => $campus['city'],
                    'province' => $campus['province'],
                ],
                fn ($value, string $column): bool => $current->{$column} !== $value,
                ARRAY_FILTER_USE_BOTH
            );

            if ($changes !== []) {
                University::query()->whereKey($current->id)->update($changes + ['updated_at' => $now]);
                $updates++;
            }
        }

        $inserted = count($inserts);

        foreach (array_chunk($inserts, 500) as $chunk) {
            University::query()->insert($chunk);
        }

        $this->command?->info("✅ Sinkronisasi kampus: {$inserted} baru, {$updates} diperbarui.");
    }
}
