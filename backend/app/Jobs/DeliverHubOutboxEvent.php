<?php

namespace App\Jobs;

use App\Models\CommunityDelivery;
use App\Models\HubOutboxEvent;
use App\Services\Hub\HubSignatureService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class DeliverHubOutboxEvent implements ShouldQueue
{
    use Dispatchable,Queueable;

    public int $tries = 5;

    public function __construct(public string $eventId) {}

    public function handle(HubSignatureService $signer): void
    {
        $event = HubOutboxEvent::findOrFail($this->eventId);
        $body = json_encode(['event_id' => $event->event_id, 'event_type' => $event->event_type, 'occurred_at' => $event->occurred_at->toISOString(), 'payload' => $event->payload], JSON_UNESCAPED_SLASHES);
        $attempts = $event->attempts + 1;

        try {
            $path = '/functions/v1/sync-event';
            $response = Http::withHeaders($signer->generateHeaders('POST', $path, $body))->withBody($body, 'application/json')->timeout(15)->post(rtrim(config('services.hub.url'), '/').$path);
            $alreadyApplied = $response->status() === 409 && str_contains(strtolower($response->body()), 'already_applied');
            if ($response->status() === 200 || $alreadyApplied) {
                $event->update(['status' => 'delivered', 'attempts' => $attempts, 'last_error' => null]);
                $this->syncCommunityDelivery($event, 'delivered', $attempts, null);

                return;
            }
            if ($response->status() === 409) {
                $event->update(['status' => 'failed_permanent', 'attempts' => $attempts, 'last_error' => $response->body()]);
                $this->syncCommunityDelivery($event, 'failed_permanent', $attempts, $response->body());

                return;
            }
            throw new RuntimeException('Hub HTTP '.$response->status().': '.$response->body());
        } catch (Throwable $exception) {
            $status = $attempts >= $this->tries ? 'failed_permanent' : 'retryable';
            $event->update(['status' => $status, 'attempts' => $attempts, 'last_error' => $exception->getMessage()]);
            $this->syncCommunityDelivery($event, $status, $attempts, $exception->getMessage());
            throw $exception;
        }
    }

    private function syncCommunityDelivery(HubOutboxEvent $event, string $status, int $attempts, ?string $lastError): void
    {
        if ($event->dedupe_key === null) {
            return;
        }

        CommunityDelivery::query()
            ->where('channel', 'hub')
            ->where('dedupe_key', $event->dedupe_key)
            ->update([
                'status' => $status,
                'attempts' => $attempts,
                'last_error' => $lastError,
                'delivered_at' => $status === 'delivered' ? now() : null,
            ]);
    }

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }
}
