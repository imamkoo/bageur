<?php

namespace App\Services\Hub;

use App\Jobs\DeliverHubOutboxEvent;
use App\Models\HubOutboxEvent;
use App\Models\Registration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

final class HubOutboxService
{
    /**
     * Record a registration.synced.v1 event.
     *
     * The payload contract is additive (hub spec §4): the legacy five keys
     * are always present; when a `$registration` is attached, the registrant
     * identity follows so the Hub can later match an OTP login to this order
     * without any reverse lookup. Identity keys are omitted (never sent as
     * null) when the program row has no phone/email/district.
     *
     * When a `$dedupeKey` is supplied, an existing event with the same key is
     * returned unchanged so retries never reset delivery metadata.
     *
     * @param  Registration|null  $registration  registrant row; when provided
     *                                           its identity is hashed on the
     *                                           Hub side, never stored raw
     */
    public function recordRegistrationSynced(string $registrationCode, string $paymentStatus, ?int $pageNumber, ?string $batchCode, ?Registration $registration = null, ?string $dedupeKey = null): HubOutboxEvent
    {
        if (! in_array($paymentStatus, ['pending', 'success', 'failed', 'payment_exception_needs_review'], true)) {
            throw new InvalidArgumentException('Unsupported Hub payment status.');
        }

        if ($dedupeKey !== null) {
            $existing = HubOutboxEvent::query()->where('dedupe_key', $dedupeKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $payload = [
            'program' => config('services.hub.program'),
            'registration_code' => $registrationCode,
            'payment_status' => $paymentStatus,
            'page_number' => $pageNumber,
            'batch_code' => $batchCode,
        ];

        if ($registration !== null) {
            $this->addIdentity($payload, $registration);
        }

        try {
            $event = HubOutboxEvent::create(['event_id' => (string) Str::uuid(), 'event_type' => 'registration.synced.v1', 'occurred_at' => now(), 'payload' => $payload, 'status' => 'pending', 'attempts' => 0, 'dedupe_key' => $dedupeKey]);
        } catch (QueryException $exception) {
            if ($dedupeKey !== null) {
                $existing = HubOutboxEvent::query()->where('dedupe_key', $dedupeKey)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $exception;
        }

        DB::afterCommit(function () use ($event): void {
            try {
                DeliverHubOutboxEvent::dispatch($event->event_id);
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return $event;
    }

    /**
     * Enrich the payload with additive v2 identity fields (hub spec §4).
     * Values are only added when present so payloads stay compact and the
     * legacy 5-key shape is preserved for bare rows.
     *
     * @param  array<string, mixed>  $payload
     */
    private function addIdentity(array &$payload, Registration $registration): void
    {
        if (is_string($registration->phone_number) && trim($registration->phone_number) !== '') {
            $payload['contact_phone'] = trim($registration->phone_number);
        }

        if (is_string($registration->email) && trim($registration->email) !== '') {
            $payload['contact_email'] = trim($registration->email);
        }

        $districtCode = $registration->district?->code;
        if (is_string($districtCode) && strlen($districtCode) >= 4) {
            $payload['city_bps_code'] = substr($districtCode, 0, 4);
            $payload['city_name'] = $registration->district->name;
        }

        if ($registration->batch?->batch_number !== null) {
            $payload['batch_number_label'] = (string) $registration->batch->batch_number;
        }
    }
}
