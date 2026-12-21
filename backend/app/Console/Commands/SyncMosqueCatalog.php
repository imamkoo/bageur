<?php

namespace App\Console\Commands;

use App\Services\MosqueCatalogSynchronizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncMosqueCatalog extends Command
{
    protected $signature = 'mosque:sync
        {--dry-run : Ambil dan hitung tanpa menulis ke database}
        {--prune : Hapus baris sumber yang tidak ada lagi di hasil}
        {--refresh : Timpa field sumber dengan nilai terbaru}';

    protected $description = 'Sinkronkan katalog masjid dari DMI dan sumber pelengkap SIMAS.';

    public function handle(MosqueCatalogSynchronizer $synchronizer): int
    {
        try {
            $stats = $synchronizer->sync(
                dryRun: (bool) $this->option('dry-run'),
                prune: (bool) $this->option('prune'),
                refresh: (bool) $this->option('refresh'),
            );
        } catch (Throwable $exception) {
            Log::error('mosque:sync gagal', ['error' => $exception->getMessage()]);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Metrik', 'Jumlah'],
            collect($stats)->map(fn (int $value, string $key): array => [$key, $value])->values()->all()
        );

        return self::SUCCESS;
    }
}
