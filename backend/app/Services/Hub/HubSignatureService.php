<?php

namespace App\Services\Hub;

final class HubSignatureService
{
    public function generateHeaders(string $method, string $path, string $rawBody, ?string $timestamp = null, ?string $nonce = null): array
    {
        $timestamp ??= (string) time();
        $nonce ??= bin2hex(random_bytes(16));
        $message = strtoupper($method)."\n{$path}\n{$timestamp}\n{$nonce}\n".hash('sha256', $rawBody);

        return ['X-FTL-Key-ID' => (string) config('services.hub.key_id'), 'X-FTL-Timestamp' => $timestamp, 'X-FTL-Nonce' => $nonce, 'X-FTL-Signature' => hash_hmac('sha256', $message, (string) config('services.hub.secret'))];
    }
}
