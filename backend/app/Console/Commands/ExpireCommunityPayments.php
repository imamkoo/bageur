<?php

namespace App\Console\Commands;

use App\Models\Registration;
use App\Services\Payments\CommunityPaymentExpiryService;
use Illuminate\Console\Command;

class ExpireCommunityPayments extends Command
{
    protected $signature = 'communities:expire-payments';

    protected $description = 'Reconcile and expire overdue community payment orders.';

    public function handle(CommunityPaymentExpiryService $expiryService): int
    {
        Registration::query()
            ->whereNotNull('payment_order_id')
            ->where('payment_status', 'pending')
            ->where('payment_expires_at', '<=', now())
            ->whereHas('communityEnrollment')
            ->orderBy('id')
            ->chunkById(100, function ($registrations) use ($expiryService): void {
                foreach ($registrations as $registration) {
                    $expiryService->reconcile($registration);
                }
            });

        return self::SUCCESS;
    }
}
