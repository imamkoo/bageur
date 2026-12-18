<?php

namespace App\Console\Commands;

use App\Models\Registration;
use App\Services\Midtrans\MidtransReconciliationClient;
use App\Services\Midtrans\MidtransReconciliationResult;
use Illuminate\Console\Command;

class AuditLegacyQuotaCommand extends Command
{
    protected $signature = 'quota:audit-legacy {--batch= : Filter by batch id} {--format=table : Output format: table or json}';

    protected $description = 'Read-only audit of legacy page allocations against Midtrans payment status (no mutations)';

    public function handle(MidtransReconciliationClient $client): int
    {
        $format = (string) $this->option('format');
        if (! in_array($format, ['table', 'json'], true)) {
            $this->error('Format harus salah satu dari: table, json.');

            return self::FAILURE;
        }

        $query = Registration::query()
            ->with('batch')
            ->whereNotNull('page_number')
            ->where('payment_status', '!=', 'success')
            ->orderBy('batch_id')
            ->orderBy('page_number');

        $batchOption = $this->option('batch');
        if ($batchOption !== null && $batchOption !== '') {
            $query->where('batch_id', (int) $batchOption);
        }

        $rows = [];

        foreach ($query->lazy(100) as $registration) {
            $gateway = $client->checkStatus($registration->midtransOrderId());
            $recommendation = $this->recommend($registration, $gateway);

            $rows[] = [
                'registration_code' => $registration->registration_code,
                'batch_code' => (string) ($registration->batch?->batch_number ?? '-'),
                'page_number' => $registration->page_number,
                'local_status' => $registration->payment_status,
                'gateway_status' => $gateway->status,
                'observed_at' => $gateway->observedAt,
                'reason' => $recommendation['reason'],
                'recommendation' => $recommendation['recommendation'],
            ];
        }

        if ($format === 'json') {
            $this->line((string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        if ($rows === []) {
            $this->info('Tidak ada kandidat legacy yang perlu diaudit.');

            return self::SUCCESS;
        }

        $this->table(
            ['Kode', 'Batch', 'Halaman', 'Lokal', 'Gateway', 'Observed', 'Rekomendasi'],
            array_map(fn (array $row): array => [
                $row['registration_code'],
                $row['batch_code'],
                $row['page_number'],
                $row['local_status'],
                $row['gateway_status'],
                $row['observed_at'] ?? '-',
                $row['recommendation'],
            ], $rows)
        );

        return self::SUCCESS;
    }

    /**
     * @return array{recommendation: string, reason: string}
     */
    private function recommend(Registration $registration, MidtransReconciliationResult $gateway): array
    {
        if ($gateway->status === 'error') {
            return [
                'recommendation' => 'keep_slot_do_not_release',
                'reason' => 'gateway_lookup_error',
            ];
        }

        if ($gateway->grossAmount !== null
            && (int) round($gateway->grossAmount) !== (int) $registration->total_payment) {
            return [
                'recommendation' => 'keep_slot_do_not_release',
                'reason' => 'gateway_amount_mismatch',
            ];
        }

        if (in_array($gateway->status, ['expire', 'cancel', 'deny', 'failure'], true)) {
            return [
                'recommendation' => 'candidate_for_manual_release',
                'reason' => 'gateway_terminal_unpaid_confirmed',
            ];
        }

        if ($gateway->status === 'settlement') {
            return [
                'recommendation' => 'reconcile_to_paid_needed',
                'reason' => 'gateway_paid_local_unpaid',
            ];
        }

        if ($gateway->status === 'capture') {
            return match ($gateway->fraudStatus) {
                'accept' => [
                    'recommendation' => 'reconcile_to_paid_needed',
                    'reason' => 'gateway_paid_local_unpaid',
                ],
                'deny' => [
                    'recommendation' => 'candidate_for_manual_release',
                    'reason' => 'gateway_terminal_unpaid_confirmed',
                ],
                default => [
                    'recommendation' => 'keep_slot_do_not_release',
                    'reason' => 'gateway_fraud_challenge',
                ],
            };
        }

        return [
            'recommendation' => 'keep_slot_do_not_release',
            'reason' => match ($gateway->status) {
                'not_found' => 'gateway_transaction_not_found',
                'pending' => 'gateway_still_pending',
                default => 'gateway_state_unconfirmed',
            },
        ];
    }
}
