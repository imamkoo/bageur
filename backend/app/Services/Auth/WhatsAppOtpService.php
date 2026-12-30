<?php

namespace App\Services\Auth;

use App\Exceptions\WhatsAppOtpException;
use App\Models\Registration;
use App\Models\User;
use App\Models\WhatsAppOtpCode;
use App\Services\WhatsApp\WhatsAppSender;
use App\Support\IndonesianPhone;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class WhatsAppOtpService
{
    public const CODE_TTL_MINUTES = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly WhatsAppSender $sender,
    ) {}

    /**
     * @return array{phone: string}
     */
    public function requestOtp(string $rawPhone): array
    {
        $phone = $this->normalizePhone($rawPhone);

        $latest = WhatsAppOtpCode::query()
            ->where('phone_number', $phone)
            ->where('channel', 'otp')
            ->whereNull('consumed_at')
            ->orderByDesc('id')
            ->first();

        if ($latest !== null && $latest->created_at !== null
            && $latest->created_at->gt(now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))) {
            throw new WhatsAppOtpException('Tunggu 60 detik sebelum meminta kode baru.', 429);
        }

        WhatsAppOtpCode::query()
            ->where('phone_number', $phone)
            ->where('channel', 'otp')
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = (string) random_int(100000, 999999);

        WhatsAppOtpCode::query()->create([
            'phone_number' => $phone,
            'channel' => 'otp',
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
        ]);

        try {
            $this->sender->sendText($phone, $this->message($code));
        } catch (\Throwable $e) {
            // Jangan pernah mencatat kode OTP; cukup catat kegagalan pengiriman.
            logger()->warning('Gagal mengirim OTP WhatsApp.', ['error' => $e->getMessage()]);
        }

        return ['phone' => $phone];
    }

    /**
     * @return array{token: string, name: string, phone_number: string, is_mitra: bool}
     */
    public function verifyOtp(string $rawPhone, string $code): array
    {
        $phone = $this->normalizePhone($rawPhone);
        $code = trim($code);

        $otp = WhatsAppOtpCode::query()
            ->where('phone_number', $phone)
            ->where('channel', 'otp')
            ->whereNull('consumed_at')
            ->orderByDesc('id')
            ->first();

        if ($otp === null || $otp->expires_at === null || $otp->expires_at->isPast()) {
            throw new WhatsAppOtpException('Kode OTP tidak valid atau sudah kedaluwarsa.');
        }

        if ($otp->attempts >= self::MAX_ATTEMPTS) {
            throw new WhatsAppOtpException('Kode OTP tidak valid atau sudah kedaluwarsa.');
        }

        $otp->increment('attempts');

        if (preg_match('/^\d{6}$/', $code) !== 1 || ! Hash::check($code, $otp->code_hash)) {
            throw new WhatsAppOtpException('Kode OTP tidak valid atau sudah kedaluwarsa.');
        }

        $otp->forceFill(['consumed_at' => now()])->save();

        return $this->issueSession($phone);
    }

    /**
     * Terbitkan sesi Sanctum untuk nomor yang sudah terverifikasi.
     *
     * @return array{token: string, name: string, phone_number: string, is_mitra: bool}
     */
    public function issueSession(string $phone, string $tokenName = 'whatsapp-otp'): array
    {
        $user = $this->findOrCreateUser($phone);
        $isMitra = $user->isMitra();
        $abilities = $isMitra ? ['peserta', 'mitra'] : ['peserta'];

        $token = $user->createToken(
            $tokenName,
            $abilities,
            now()->addDays(max(1, (int) config('auth.tokens.ttl_days', 90))),
        )->plainTextToken;

        return [
            'token' => $token,
            'name' => (string) $user->name,
            'phone_number' => (string) $user->phone_number,
            'is_mitra' => $isMitra,
        ];
    }

    private function normalizePhone(string $rawPhone): string
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget($rawPhone);

        if (preg_match('/^62\d{8,13}$/', $phone) !== 1) {
            throw new WhatsAppOtpException('Nomor WhatsApp tidak valid.');
        }

        return $phone;
    }

    private function findOrCreateUser(string $phone): User
    {
        $user = User::query()->where('phone_number', $phone)->first();

        if ($user !== null) {
            return $user;
        }

        $registration = Registration::query()
            ->whereIn('phone_number', IndonesianPhone::variants($phone))
            ->orderByDesc('id')
            ->first();

        return User::query()->create([
            'name' => $registration?->name ?: 'Peserta',
            'email' => $phone.'@peserta.local',
            'phone_number' => $phone,
            'role' => 'buyer',
            'password' => Str::random(40),
        ]);
    }

    private function message(string $code): string
    {
        $program = strtoupper((string) config('services.hub.program'));

        return trim(implode("\n", [
            'Kode OTP '.$program.' Anda: '.$code,
            'Berlaku '.self::CODE_TTL_MINUTES.' menit.',
            'Jangan bagikan kode ini kepada siapa pun.',
        ]));
    }
}
