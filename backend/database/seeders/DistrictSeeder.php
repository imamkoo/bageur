<?php

namespace Database\Seeders;

use App\Models\District;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class DistrictSeeder extends Seeder
{
    public function run(): void
    {
        // Utamakan snapshot lokal (database/data/*/districts.json) agar seed
        // deterministik dan tidak butuh jaringan.
        $files = glob(database_path('data/*/districts.json')) ?: [];

        if ($files !== []) {
            $total = 0;

            foreach ($files as $file) {
                $rows = json_decode((string) file_get_contents($file), true);

                foreach (is_array($rows) ? $rows : [] as $row) {
                    $code = trim((string) ($row['id'] ?? ''));
                    $name = trim((string) ($row['name'] ?? ''));

                    if ($code === '' || $name === '') {
                        continue;
                    }

                    District::firstOrCreate(
                        ['code' => $code], // ID BPS sebagai identifier unik (Smart Code)
                        [
                            'name' => ucwords(strtolower($name)),
                            'slug' => Str::slug($name),
                            'photo' => null,
                        ]
                    );
                    $total++;
                }
            }

            $this->command?->info("Kecamatan dari data lokal: {$total} baris.");

            return;
        }

        // Fallback lama: DKI Jakarta via API EMSIFA (program tanpa data lokal).
        $provinceId = '31';

        $this->command?->info('Mengambil data Kota/Kabupaten di DKI Jakarta...');

        // TAMBAHKAN withoutVerifying() di sini
        $regenciesResponse = Http::withoutVerifying()->get("https://emsifa.github.io/api-wilayah-indonesia/api/regencies/{$provinceId}.json");

        if ($regenciesResponse->successful()) {
            $regencies = $regenciesResponse->json();

            foreach ($regencies as $regency) {
                $this->command->info('Mengambil Kecamatan untuk: '.$regency['name']);

                // TAMBAHKAN withoutVerifying() di sini juga
                $districtsResponse = Http::withoutVerifying()->get("https://emsifa.github.io/api-wilayah-indonesia/api/districts/{$regency['id']}.json");

                if ($districtsResponse->successful()) {
                    $districts = $districtsResponse->json();

                    foreach ($districts as $apiDistrict) {
                        District::firstOrCreate(
                            ['code' => $apiDistrict['id']], // Menggunakan ID BPS sebagai identifier unik (Smart Code)
                            [
                                'name' => ucwords(strtolower($apiDistrict['name'])),
                                'slug' => Str::slug($apiDistrict['name']),
                                'photo' => null,
                            ]
                        );
                    }
                }
            }
            $this->command->info('Semua Kecamatan DKI Jakarta berhasil di-seed!');
        } else {
            $this->command->error('Gagal terhubung ke API Wilayah Indonesia.');
        }
    }
}
