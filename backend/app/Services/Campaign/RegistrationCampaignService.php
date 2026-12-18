<?php

namespace App\Services\Campaign;

use App\Exceptions\RegistrationCampaignClosedException;
use App\Models\PageReservation;
use App\Models\Registration;
use App\Models\RegistrationCampaignCloseOperation;
use App\Models\RegistrationCampaignNotification;
use App\Models\RegistrationCampaignState;
use App\Models\User;
use App\Services\Payments\PaymentTransitionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RegistrationCampaignService
{
    private const CLOSE_CHUNK_SIZE = 100;

    /**
     * @return array{is_open: bool, message: string}
     */
    public function status(): array
    {
        $isOpen = $this->isOpen();

        return [
            'is_open' => $isOpen,
            'message' => $isOpen
                ? 'Pendaftaran sedang dibuka.'
                : 'Pendaftaran telah ditutup. Silakan kembali saat pendaftaran dibuka.',
        ];
    }

    public function isOpen(): bool
    {
        return RegistrationCampaignState::current()->isOpen();
    }

    public function assertOpen(): void
    {
        RegistrationCampaignState::current();

        /*
         * Shared lock, bukan lockForUpdate: banyak pendaftaran boleh berjalan
         * paralel, tetapi `close()` tetap menunggu semua pendaftaran yang sedang
         * berjalan selesai sebelum mengunci gate secara eksklusif. Sebelumnya
         * lockForUpdate membuat seluruh pendaftaran diserialkan satu per satu
         * (antrean panjang saat pembukaan program baru).
         */
        $state = RegistrationCampaignState::query()
            ->where('key', RegistrationCampaignState::GLOBAL_KEY)
            ->sharedLock()
            ->firstOrFail();

        if (! $state->isOpen()) {
            throw RegistrationCampaignClosedException::make();
        }
    }

    public function close(?User $actor = null): RegistrationCampaignCloseOperation
    {
        $this->authorize($actor);

        // Persist the closed gate before touching any payment so a failed or
        // interrupted cancellation pass can never leave registration open.
        $operation = DB::transaction(function () use ($actor): RegistrationCampaignCloseOperation {
            $state = RegistrationCampaignState::query()
                ->where('key', RegistrationCampaignState::GLOBAL_KEY)
                ->lockForUpdate()
                ->first();

            if ($state === null) {
                $state = RegistrationCampaignState::query()->create([
                    'key' => RegistrationCampaignState::GLOBAL_KEY,
                    'is_open' => true,
                    'opened_at' => now(),
                ]);
            }

            $wasOpen = $state->isOpen();

            if ($wasOpen) {
                $state->update([
                    'is_open' => false,
                    'closed_at' => now(),
                    'closed_by' => $actor?->id,
                ]);
            }

            $existing = RegistrationCampaignCloseOperation::query()
                ->whereIn('status', ['pending', 'processing'])
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            if (! $wasOpen) {
                $failed = RegistrationCampaignCloseOperation::query()
                    ->where('status', 'failed')
                    ->latest('id')
                    ->first();

                if ($failed !== null) {
                    $failed->update([
                        'status' => 'processing',
                        'error_summary' => null,
                        'finished_at' => null,
                    ]);

                    return $failed;
                }

                $completed = RegistrationCampaignCloseOperation::query()
                    ->where('status', 'completed')
                    ->latest('id')
                    ->first();

                if ($completed !== null) {
                    return $completed;
                }
            }

            return RegistrationCampaignCloseOperation::query()->create([
                'status' => 'processing',
                'total_count' => Registration::query()->where('payment_status', 'pending')->count(),
                'started_at' => now(),
            ]);
        });

        $this->processCloseOperation($operation);

        return $operation->fresh();
    }

    public function retryClose(?User $actor = null): RegistrationCampaignCloseOperation
    {
        $this->authorize($actor);

        if ($this->isOpen()) {
            throw new AuthorizationException('Retry close hanya dapat dijalankan saat pendaftaran dalam status tertutup.');
        }

        $operation = RegistrationCampaignCloseOperation::query()
            ->whereIn('status', ['pending', 'processing', 'failed'])
            ->latest('id')
            ->first();

        if ($operation === null) {
            $completed = RegistrationCampaignCloseOperation::query()
                ->where('status', 'completed')
                ->latest('id')
                ->first();

            if ($completed !== null) {
                return $completed;
            }

            $operation = RegistrationCampaignCloseOperation::query()->create([
                'status' => 'processing',
                'total_count' => Registration::query()->where('payment_status', 'pending')->count(),
                'started_at' => now(),
            ]);
        }

        if ($operation->status === 'failed') {
            $operation->update([
                'status' => 'processing',
                'error_summary' => null,
                'finished_at' => null,
            ]);
        }

        $this->processCloseOperation($operation);

        return $operation->fresh();
    }

    public function reopen(?User $actor = null): RegistrationCampaignState
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor): RegistrationCampaignState {
            $state = RegistrationCampaignState::query()
                ->where('key', RegistrationCampaignState::GLOBAL_KEY)
                ->lockForUpdate()
                ->firstOrCreate(
                    ['key' => RegistrationCampaignState::GLOBAL_KEY],
                    ['is_open' => false],
                );

            RegistrationCampaignCloseOperation::query()
                ->whereIn('status', ['pending', 'processing'])
                ->update([
                    'status' => 'failed',
                    'error_summary' => 'Campaign was reopened before cancellation finished.',
                    'finished_at' => now(),
                ]);

            $state->update([
                'is_open' => true,
                'opened_at' => now(),
                'opened_by' => $actor?->id,
                'closed_at' => null,
                'closed_by' => null,
            ]);

            return $state;
        });
    }

    private function processCloseOperation(RegistrationCampaignCloseOperation $operation): void
    {
        try {
            $this->processCloseOperationChunks($operation);
        } catch (Throwable $exception) {
            RegistrationCampaignCloseOperation::query()
                ->whereKey($operation->id)
                ->update([
                    'status' => 'failed',
                    'error_summary' => mb_substr($exception->getMessage(), 0, 1000),
                    'finished_at' => now(),
                ]);

            throw $exception;
        }
    }

    private function processCloseOperationChunks(RegistrationCampaignCloseOperation $operation): void
    {
        while (true) {
            $hasMore = DB::transaction(function () use ($operation): bool {
                $locked = RegistrationCampaignCloseOperation::query()
                    ->whereKey($operation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->isFinished()) {
                    return false;
                }

                $campaignState = RegistrationCampaignState::query()
                    ->where('key', RegistrationCampaignState::GLOBAL_KEY)
                    ->lockForUpdate()
                    ->first();

                if ($campaignState?->isOpen()) {
                    $locked->update([
                        'status' => 'failed',
                        'error_summary' => 'Campaign was reopened before cancellation finished.',
                        'finished_at' => now(),
                    ]);

                    return false;
                }

                $registrations = Registration::query()
                    ->where('payment_status', 'pending')
                    ->where('id', '>', (int) $locked->cursor_registration_id)
                    ->orderBy('id')
                    ->limit(self::CLOSE_CHUNK_SIZE)
                    ->lockForUpdate()
                    ->get();

                if ($registrations->isEmpty()) {
                    $locked->update([
                        'status' => 'completed',
                        'finished_at' => now(),
                        'error_summary' => null,
                    ]);

                    return false;
                }

                $canceled = 0;

                foreach ($registrations as $registration) {
                    if ($this->cancelPendingRegistration($registration, $locked)) {
                        $canceled++;
                    }
                }

                $locked->update([
                    'processed_count' => $locked->processed_count + $registrations->count(),
                    'canceled_count' => $locked->canceled_count + $canceled,
                    'cursor_registration_id' => $registrations->last()->id,
                ]);

                return true;
            });

            if (! $hasMore) {
                return;
            }
        }
    }

    private function cancelPendingRegistration(Registration $registration, RegistrationCampaignCloseOperation $operation): bool
    {
        $result = app(PaymentTransitionService::class)->apply(
            registration: $registration,
            mappedStatus: 'canceled',
            raw: 'campaign_closed',
            fraud: null,
            source: 'campaign_close',
            order: $registration->paymentOrderId(),
            key: 'campaign-close:'.$operation->id.':'.$registration->id,
        );

        if ($result->to !== 'canceled') {
            return false;
        }

        $registration->update(['payment_exception_reason' => 'campaign_closed']);

        $now = now();

        PageReservation::query()
            ->where('registration_id', $registration->id)
            ->whereIn('status', ['held', 'paid'])
            ->update([
                'status' => 'released',
                'active_slot' => null,
                'released_at' => $now,
                'release_reason' => 'campaign_closed',
                'released_by' => 'system',
            ]);

        DB::table('registration_campaign_notifications')->insertOrIgnore([
            'operation_id' => $operation->id,
            'registration_id' => $registration->id,
            'event_type' => RegistrationCampaignNotification::EVENT_PAYMENT_CANCELED,
            'recipient' => $registration->phone_number,
            'phone_number' => $registration->phone_number,
            'status' => 'queued',
            'attempts' => 0,
            'queued_at' => $now,
            'message_payload' => json_encode([
                'template' => 'campaign_closed',
                'name' => $registration->name,
                'registration_code' => $registration->registration_code,
                'school_name' => $registration->school_name,
            ], JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return true;
    }

    private function authorize(?User $actor): void
    {
        if ($actor !== null && $actor->role !== 'admin') {
            throw new AuthorizationException('Only an admin can change the registration campaign state.');
        }
    }
}
