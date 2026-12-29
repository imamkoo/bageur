<?php

namespace App\Services\WhatsApp;

/**
 * Antarmuka pengirim WhatsApp agar penyedia (Green API, WhatsApp Cloud API,
 * atau fake di pengujian) bisa diganti tanpa mengubah alur pemanggil.
 */
interface WhatsAppSender
{
    public function sendText(string $phoneNumber, string $message): void;

    public function sendImage(string $phoneNumber, string $imageData, string $mimeType, string $caption): void;
}
