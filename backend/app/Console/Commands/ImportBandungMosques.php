<?php

namespace App\Console\Commands;

use App\Models\Mosque;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Sinkronisasi katalog masjid Kota Bandung.
 *
 * Database awal bageur terisi snapshot DMI DKI Jakarta (dari migrasi
 * `import_dmi_mosques_dki`). Command ini:
 *  1. Menonaktifkan/menghapus masjid yang bukan Kota Bandung (bukan 3273).
 *  2. Mengimpor masjid provinsi Jawa Barat (DMI province=9) yang menyebut
 *     "Bandung" — sesuai filter `--city=Bandung` pada `mosque:import`.
 */
class ImportBandungMosques extends Command
{
    protected $signature = 'mosque:import-bandung
        {--dry-run : Hanya tampilkan rencana tanpa menulis ke database}';

    protected $description = 'Bersihkan masjid non-Bandung lalu impor DMI Jawa Barat untuk Kota Bandung.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $removed = Mosque::query()
            ->where('city', 'not like', '%Bandung%')
            ->where('source', 'dmi')
            ->count();

        $this->info("Masjid non-Bandung (source=dmi) yang akan dibersihkan: {$removed}.");

        if (! $dryRun) {
            // Hapus masjid DKI/non-Bandung agar katalog hanya berisi Bandung.
            Mosque::query()
                ->where('city', 'not like', '%Bandung%')
                ->where('source', 'dmi')
                ->delete();
        }

        $this->info('Mengimpor masjid DMI Jawa Barat untuk Kota Bandung...');

        $exitCode = Artisan::call('mosque:import', [
            '--province' => '9', // Jawa Barat
            '--city' => 'Bandung',
            '--dry-run' => $dryRun,
        ]);

        $output = Artisan::output();
        $this->line($output);

        if ($exitCode !== self::SUCCESS) {
            $this->error('Impor masjid gagal.');

            return $exitCode;
        }

        $total = Mosque::query()->where('city', 'like', '%Bandung%')->count();
        $this->info("Total masjid Bandung di database: {$total}.");

        return self::SUCCESS;
    }
}
