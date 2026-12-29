<?php

namespace App\Services\WhatsApp;

final class GreenApiSender implements WhatsAppSender
{
    public function __construct(
        private readonly GreenApiClient $client,
    ) {}

    public function sendText(string $phoneNumber, string $message): void
    {
        $this->client->sendText($phoneNumber, $message);
    }

    public function sendImage(string $phoneNumber, string $imageData, string $mimeType, string $caption): void
    {
        $this->client->sendImage($phoneNumber, $imageData, $mimeType, $caption);
    }
}
