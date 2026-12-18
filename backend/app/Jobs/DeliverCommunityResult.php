<?php

namespace App\Jobs;

use App\Models\CommunityDelivery;
use App\Services\WhatsApp\CommunityAllocationResultWhatsAppNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

#[UniqueFor(3600)]
class DeliverCommunityResult implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public int $deliveryId) {}

    public function uniqueId(): string
    {
        return (string) $this->deliveryId;
    }

    public function handle(CommunityAllocationResultWhatsAppNotifier $notifier): void
    {
        $delivery = CommunityDelivery::query()->with('allocation.registration')->findOrFail($this->deliveryId);
        if ($delivery->status === 'delivered') {
            return;
        }

        $attempts = $delivery->attempts + 1;

        try {
            $notifier->send($delivery);
            $delivery->update([
                'status' => 'delivered',
                'attempts' => $attempts,
                'last_error' => null,
                'delivered_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $delivery->update([
                'status' => $attempts >= $this->tries ? 'failed_permanent' : 'retryable',
                'attempts' => $attempts,
                'last_error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }
}
