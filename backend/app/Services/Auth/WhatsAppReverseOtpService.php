<?php

namespace App\Services\Auth;

use App\Exceptions\WhatsAppOtpException;
use App\Models\WhatsAppOtpCode;
use App\Support\IndonesianPhone;
use App\Support\QrPng;
use Illuminate\Support\Facades\Hash;

/**
 * Reverse OTP WhatsApp: pengguna tidak mengetik kode. Aplikasi menampilkan
 * kode + tautan wa.me ke nomor resmi program; setelah pengguna mengirim pesan
 * berisi kode dari WhatsApp-nya sendiri, webhook Meta Cloud API mencocokkan
 * nomor pengirim + kode lalu sesi diterbitkan saat aplikasi melakukan polling.
 */
final class WhatsAppReverseOtpService
{
    public const CODE_LENGTH = 6;

    public const MAX_ATTEMPTS = 5;

    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly WhatsAppOtpService $otpService,
    ) {}

    /**
     * Reverse OTP siap dipakai bila nomor WhatsApp Business resmi terisi.
     */
    public function isConfigured(): bool
    {
        return $this->businessPhone() !== '';
    }

    /**
     * @return array{phone: string, code: string, wa_url: string, qr_data_url: string, token: string, expires_in: int, cooldown_seconds: int}
     */
    public function start(string $rawPhone): array
    {
        $phone = $this->normalizePhone($rawPhone);
        $businessPhone = $this->businessPhone();

        if ($businessPhone === '') {
            throw new WhatsAppOtpException('Login WhatsApp belum dikonfigurasi.', 503);
        }

        $cooldown = max(1, (int) config('whatsapp.reverse_otp.cooldown_seconds', 15));

        $latest = WhatsAppOtpCode::query()
            ->where('phone_number', $phone)
            ->where('channel', 'reverse')
            ->whereNull('consumed_at')
            ->orderByDesc('id')
            ->first();

        if ($latest !== null && $latest->created_at !== null
            && $latest->created_at->gt(now()->subSeconds($cooldown))) {
            throw new WhatsAppOtpException("Tunggu {$cooldown} detik sebelum meminta kode baru.", 429);
        }

        WhatsAppOtpCode::query()
            ->where('phone_number', $phone)
            ->where('channel', 'reverse')
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = $this->generateCode();
        $pollToken = bin2hex(random_bytes(32));
        $ttlMinutes = max(1, (int) config('whatsapp.reverse_otp.ttl_minutes', 10));

        WhatsAppOtpCode::query()->create([
            'phone_number' => $phone,
            'channel' => 'reverse',
            'code_hash' => Hash::make($code),
            'poll_token_hash' => hash('sha256', $pollToken),
            'attempts' => 0,
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        $waUrl = 'https://wa.me/'.$businessPhone.'?text='.rawurlencode('MASUK '.$code);

        return [
            'phone' => $phone,
            'code' => $code,
            'wa_url' => $waUrl,
            'qr_data_url' => 'data:image/png;base64,'.base64_encode(app(QrPng::class)->render($waUrl)),
            'token' => $pollToken,
            'expires_in' => $ttlMinutes * 60,
            'cooldown_seconds' => $cooldown,
        ];
    }

    /**
     * @return array{status: string, token?: string, name?: string, phone_number?: string, is_mitra?: bool}
     */
    public function status(string $pollToken): array
    {
        $pollToken = trim($pollToken);

        if ($pollToken === '') {
            throw new WhatsAppOtpException('Sesi login tidak ditemukan.', 404);
        }

        $challenge = WhatsAppOtpCode::query()
            ->where('channel', 'reverse')
            ->where('poll_token_hash', hash('sha256', $pollToken))
            ->orderByDesc('id')
            ->first();

        if ($challenge === null) {
            throw new WhatsAppOtpException('Sesi login tidak ditemukan.', 404);
        }

        if ($challenge->consumed_at !== null) {
            return ['status' => 'expired'];
        }

        if ($challenge->confirmed_at !== null) {
            $challenge->forceFill(['consumed_at' => now()])->save();
            $session = $this->otpService->issueSession($challenge->phone_number, 'whatsapp-reverse');

            return ['status' => 'confirmed'] + $session;
        }

        if ($challenge->expires_at === null || $challenge->expires_at->isPast()) {
            return ['status' => 'expired'];
        }

        return ['status' => 'pending'];
    }

    /**
     * Cocokkan pesan masuk WhatsApp (webhook Meta) dengan tantangan aktif.
     *
     * @return array{phone_number: string}|null
     */
    public function confirmFromInbound(string $fromPhone, string $messageText): ?array
    {
        $phone = $this->normalizeInboundPhone($fromPhone);
        $candidates = $this->extractCodes($messageText);

        if ($phone === '' || $candidates === []) {
            return null;
        }

        $challenges = WhatsAppOtpCode::query()
            ->where('channel', 'reverse')
            ->where('phone_number', $phone)
            ->whereNull('consumed_at')
            ->whereNull('confirmed_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        if ($challenges->isEmpty()) {
            return null;
        }

        foreach ($challenges as $challenge) {
            foreach ($candidates as $candidate) {
                if (Hash::check($candidate, $challenge->code_hash)) {
                    $challenge->forceFill(['confirmed_at' => now()])->save();

                    return ['phone_number' => $phone];
                }
            }
        }

        foreach ($challenges as $challenge) {
            $challenge->increment('attempts');

            if ($challenge->attempts >= self::MAX_ATTEMPTS) {
                $challenge->forceFill(['consumed_at' => now()])->save();
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function extractCodes(string $messageText): array
    {
        $text = strtoupper(trim($messageText));
        $candidates = [];

        if (preg_match_all('/\bMASUK\s+([A-Z0-9]{6})\b/', $text, $matches) > 0) {
            $candidates = $matches[1];
        }

        if (preg_match_all('/\b[A-Z0-9]{6}\b/', $text, $all) > 0) {
            $candidates = array_merge($candidates, $all[0]);
        }

        return array_values(array_unique($candidates));
    }

    private function normalizeInboundPhone(string $rawPhone): string
    {
        $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';

        if ($digits === '') {
            return '';
        }

        $phone = IndonesianPhone::normalizeWhatsAppTarget($digits);

        return preg_match('/^62\d{8,13}$/', $phone) === 1 ? $phone : '';
    }

    private function normalizePhone(string $rawPhone): string
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget($rawPhone);

        if (preg_match('/^62\d{8,13}$/', $phone) !== 1) {
            throw new WhatsAppOtpException('Nomor WhatsApp tidak valid.');
        }

        return $phone;
    }

    private function businessPhone(): string
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget((string) config('whatsapp.meta.business_phone'));

        return preg_match('/^62\d{8,13}$/', $phone) === 1 ? $phone : '';
    }

    private function generateCode(): string
    {
        $max = strlen(self::CODE_ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, $max)];
        }

        return $code;
    }
}
