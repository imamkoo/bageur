<?php

namespace Database\Seeders;

use App\Services\SchoolCatalogSynchronizer;
use Illuminate\Database\Seeder;

class SchoolSuggestionSeeder extends Seeder
{
    /**
     * Isi katalog saran sekolah lewat sinkronisasi non-destruktif yang sama
     * dengan command `school:sync` (Open Data daerah + inventaris + API nasional).
     */
    public function run(): void
    {
        $stats = app(SchoolCatalogSynchronizer::class)->sync();

        $this->command?->info('SchoolSuggestionSeeder: '.json_encode($stats));
    }
}
