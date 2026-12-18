<?php

namespace App\Console\Commands;

use App\Models\Registration;
use App\Services\Payments\UnpaidRegistrationExpiryService;
use App\Support\OpsLog;
use Illuminate\Console\Command;
use Throwable;

class ExpireUnpaidRegistrations extends Command
{
    protected $signature = 'registrations:expire-unpaid
        {--minutes= : Umur minimal (menit) sebelum kursi boleh dilepas}
        {--limit= : Batas jumlah registrasi yang diperiksa pada putaran ini}
        {--dry-run : Hanya tampilkan jumlah kandidat tanpa mengubah data}';

    protected $description = 'Lepas kursi pendaftaran yang tidak dibayar setelah gateway memastikan order tidak bisa dibayar lagi.';

    public function handle(UnpaidRegistrationExpiryService $expiryService): int
    {
        $minutes = max(5, (int) ($this->option('minutes') ?: $expiryService->windowMinutes()));
        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;
        $cutoff = now()->subMinutes($minutes);

        $query = Registration::query()
            ->where('payment_status', 'pending')
            ->where('created_at', '<=', $cutoff)
            // Komunitas punya jendela pembayaran sendiri lewat communities:expire-payments.
            ->whereDoesntHave('communityEnrollment');

        if ($this->option('dry-run')) {
            $this->info('Kandidat kedaluwarsa: '.$query->count());

            return self::SUCCESS;
        }

        $counts = [
            UnpaidRegistrationExpiryService::RESULT_CANCELED => 0,
            UnpaidRegistrationExpiryService::RESULT_PAID => 0,
            UnpaidRegistrationExpiryService::RESULT_SKIPPED => 0,
            UnpaidRegistrationExpiryService::RESULT_UNCERTAIN => 0,
            UnpaidRegistrationExpiryService::RESULT_ERROR => 0,
        ];

        $expire = function (Registration $registration) use ($expiryService, &$counts): void {
            try {
                $counts[$expiryService->expire($registration)]++;
            } catch (Throwable $exception) {
                $counts[UnpaidRegistrationExpiryService::RESULT_ERROR]++;
                report($exception);
                OpsLog::info('ops.unpaid_expiry.error', [
                    'registration_id' => $registration->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        };

        if ($limit !== null) {
            $query->orderBy('id')->take($limit)->get()->each($expire);
        } else {
            $query->chunkById(
                max(1, (int) config('registration.unpaid_expiry_chunk', 50)),
                fn ($registrations) => $registrations->each($expire),
            );
        }

        $this->table(
            ['Hasil', 'Jumlah'],
            collect($counts)->map(fn (int $count, string $result): array => [$result, $count])->values()->all(),
        );

        OpsLog::info('ops.unpaid_expiry.run', $counts + ['minutes' => $minutes, 'limit' => $limit]);

        return self::SUCCESS;
    }
}
