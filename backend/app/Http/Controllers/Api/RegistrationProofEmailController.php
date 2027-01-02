<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendRegistrationProofEmail;
use App\Models\Registration;
use App\Services\Registration\RegistrationProofQr;
use App\Support\IndonesianPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Kirim ulang tiket pendaftaran (kode + QR) ke email pemilik pendaftaran.
 * Kepemilikan dicek lewat nomor WhatsApp sesi, sama seperti daftar
 * pendaftaran peserta.
 */
class RegistrationProofEmailController extends Controller
{
    public function qr(string $registrationCode, RegistrationProofQr $qr): Response
    {
        $code = strtoupper(trim($registrationCode));

        abort_unless(
            Registration::query()->whereRaw('UPPER(registration_code) = ?', [$code])->exists(),
            404,
        );

        return response($qr->png($code), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function resend(Request $request, Registration $registration): JsonResponse
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget((string) $request->user()?->phone_number);

        abort_unless(
            in_array($registration->phone_number, IndonesianPhone::variants($phone), true),
            404,
        );

        SendRegistrationProofEmail::dispatch($registration);

        return response()->json([
            'success' => true,
            'message' => 'Tiket akan dikirim ulang ke email.',
        ], 202);
    }
}
