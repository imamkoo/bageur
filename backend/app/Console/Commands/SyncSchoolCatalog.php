<?php

namespace App\Console\Commands;

use App\Services\SchoolCatalogSynchronizer;
use Illuminate\Console\Command;

class SyncSchoolCatalog extends Command
{
    protected $signature = 'school:sync
        {--dry-run : Ambil dan hitung tanpa menulis ke database}
        {--prune : Hapus saran sekolah yang tidak ada di sumber}
        {--refresh : Timpa field dengan nilai sumber terbaru}';

    protected $description = 'Sinkronkan katalog saran sekolah dari semua sumber yang dikonfigurasi.';

    public function handle(SchoolCatalogSynchronizer $synchronizer): int
    {
        $stats = $synchronizer->sync(
            dryRun: (bool) $this->option('dry-run'),
            prune: (bool) $this->option('prune'),
            refresh: (bool) $this->option('refresh'),
        );

        $this->table(
            ['Metrik', 'Jumlah'],
            collect($stats)->map(fn (int $value, string $key): array => [$key, $value])->values()->all()
        );

        if ($stats['sources_ok'] === 0 && $stats['sources_failed'] > 0) {
            $this->error('Semua sumber gagal diambil.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
