<?php

namespace App\Services\WhatsApp;

use App\Models\Registration;
use App\Services\Registration\RegistrationProofQr;

final class PaymentSuccessWhatsAppNotifier
{
    use ResolvesWhatsAppRecipient;

    public function __construct(
        private readonly GreenApiClient $greenApiClient,
        private readonly WhatsAppSender $sender,
        private readonly PaymentSuccessMessageBuilder $messageBuilder,
        private readonly RegistrationProofQr $proofQr,
    ) {}

    public function send(
        Registration $registration,
        ?string $forceRecipient = null,
        bool $ignoreAlreadyNotified = false,
    ): ?string {
        if (! $this->shouldSend() || ! $this->shouldSendForRegistration($registration, $ignoreAlreadyNotified)) {
            return null;
        }

        $recipient = $this->resolveRecipient($registration, $forceRecipient);
        if ($recipient === '') {
            return null;
        }

        $registration->loadMissing(['district', 'batch']);

        $message = $this->messageBuilder->build($registration);
        $code = (string) $registration->registration_code;

        try {
            $this->sender->sendImage($recipient, $this->proofQr->png($code), 'image/png', $message);
        } catch (\Throwable) {
            // Bila gambar QR gagal terkirim, bukti teks tetap dikirim.
            $this->sender->sendText($recipient, $message);
        }

        $registration->forceFill([
            'whatsapp_payment_notified_at' => now(),
        ])->saveQuietly();

        return $recipient;
    }

    public function shouldSend(): bool
    {
        return (bool) config('whatsapp.enabled')
            && (bool) config('whatsapp.payment_success.enabled')
            && $this->greenApiClient->isConfigured();
    }

    private function shouldSendForRegistration(Registration $registration, bool $ignoreAlreadyNotified): bool
    {
        if ($registration->registration_code === null || $registration->page_number === null) {
            return false;
        }

        if ($registration->payment_status !== 'success') {
            return false;
        }

        return $ignoreAlreadyNotified || $registration->whatsapp_payment_notified_at === null;
    }
}
