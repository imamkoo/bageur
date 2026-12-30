<?php

namespace App\Services\WhatsApp;

use App\Support\IndonesianPhone;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pengirim WhatsApp resmi Meta (WhatsApp Cloud API / Graph API).
 */
final class MetaCloudApiSender implements WhatsAppSender
{
    public function isConfigured(): bool
    {
        return $this->phoneNumberId() !== '' && $this->accessToken() !== '';
    }

    public function sendText(string $phoneNumber, string $message): void
    {
        $this->postMessage([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizePhone($phoneNumber),
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $message,
            ],
        ]);
    }

    public function sendImage(string $phoneNumber, string $imageData, string $mimeType, string $caption): void
    {
        $mediaId = $this->uploadMedia($imageData, $mimeType);

        $this->postMessage([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizePhone($phoneNumber),
            'type' => 'image',
            'image' => [
                'id' => $mediaId,
                'caption' => $caption,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postMessage(array $payload): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('WhatsApp Cloud API Meta belum dikonfigurasi lengkap di .env.');
        }

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout($this->timeoutSeconds())
            ->post($this->endpoint('/messages'), $payload);

        if (! $response->successful()) {
            throw new RuntimeException(
                'WhatsApp Cloud API HTTP '.$response->status().': '.$response->body()
            );
        }
    }

    private function uploadMedia(string $imageData, string $mimeType): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('WhatsApp Cloud API Meta belum dikonfigurasi lengkap di .env.');
        }

        $extension = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout($this->timeoutSeconds())
            ->attach('file', $imageData, 'qr.'.$extension, ['Content-Type' => $mimeType])
            ->post($this->endpoint('/media'), [
                'messaging_product' => 'whatsapp',
                'type' => $mimeType,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'WhatsApp Cloud API media HTTP '.$response->status().': '.$response->body()
            );
        }

        $mediaId = $response->json('id');

        if (! is_string($mediaId) || $mediaId === '') {
            throw new RuntimeException('WhatsApp Cloud API tidak mengembalikan media id.');
        }

        return $mediaId;
    }

    private function normalizePhone(string $phoneNumber): string
    {
        $normalizedPhone = IndonesianPhone::normalizeWhatsAppTarget($phoneNumber);

        if ($normalizedPhone === '') {
            throw new RuntimeException('Nomor tujuan WhatsApp tidak valid.');
        }

        return $normalizedPhone;
    }

    private function endpoint(string $suffix): string
    {
        $version = trim((string) config('whatsapp.meta.api_version', 'v21.0')) ?: 'v21.0';

        return 'https://graph.facebook.com/'.$version.'/'.$this->phoneNumberId().$suffix;
    }

    private function phoneNumberId(): string
    {
        return trim((string) config('whatsapp.meta.phone_number_id'));
    }

    private function accessToken(): string
    {
        return trim((string) config('whatsapp.meta.access_token'));
    }

    private function timeoutSeconds(): int
    {
        return max(1, (int) config('whatsapp.meta.timeout', 20));
    }
}
