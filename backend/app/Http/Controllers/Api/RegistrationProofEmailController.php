<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendRegistrationProofEmail;
use App\Models\Registration;
use App\Support\IndonesianPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Kirim ulang tiket pendaftaran (kode + QR) ke email pemilik pendaftaran.
 * Kepemilikan dicek lewat nomor WhatsApp sesi, sama seperti daftar
 * pendaftaran peserta.
 */
class RegistrationProofEmailController extends Controller
{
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
