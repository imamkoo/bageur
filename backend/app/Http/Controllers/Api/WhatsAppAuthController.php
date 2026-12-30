<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\WhatsAppOtpException;
use App\Http\Controllers\Controller;
use App\Services\Auth\WhatsAppOtpService;
use App\Services\Auth\WhatsAppReverseOtpService;
use App\Services\WhatsApp\GreenApiClient;
use App\Services\WhatsApp\MetaCloudApiSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsAppAuthController extends Controller
{
    public function requestOtp(Request $request, WhatsAppOtpService $service): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
        ]);

        try {
            $service->requestOtp($validated['phone']);
        } catch (WhatsAppOtpException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->status);
        }

        return response()->json([
            'success' => true,
            'message' => 'Jika nomor WhatsApp valid, kode OTP telah dikirim.',
            'data' => null,
        ]);
    }

    public function verifyOtp(Request $request, WhatsAppOtpService $service): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:10'],
        ]);

        try {
            $data = $service->verifyOtp($validated['phone'], $validated['code']);
        } catch (WhatsAppOtpException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->status);
        }

        return response()->json([
            'success' => true,
            'message' => 'Login WhatsApp berhasil.',
            'data' => $data,
        ]);
    }

    public function startReverse(Request $request, WhatsAppReverseOtpService $service): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
        ]);

        try {
            $data = $service->start($validated['phone']);
        } catch (WhatsAppOtpException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->status);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kirim pesan WhatsApp yang sudah terisi untuk masuk.',
            'data' => $data,
        ]);
    }

    public function reverseStatus(Request $request, WhatsAppReverseOtpService $service): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:128'],
        ]);

        try {
            $data = $service->status($validated['token']);
        } catch (WhatsAppOtpException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->status);
        }

        return response()->json([
            'success' => true,
            'message' => ($data['status'] ?? null) === 'confirmed'
                ? 'Login WhatsApp berhasil.'
                : 'Status login WhatsApp.',
            'data' => $data,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'message' => 'Sesi aktif.',
            'data' => [
                'name' => (string) $user->name,
                'phone_number' => (string) $user->phone_number,
                'is_mitra' => $user->isMitra(),
            ],
        ]);
    }

    /**
     * Apakah login WhatsApp bisa dipakai, tanpa membocorkan detail config.
     * Dipakai frontend untuk menampilkan bypass sementara selama belum diisi.
     */
    public function whatsappStatus(WhatsAppReverseOtpService $reverseOtpService): JsonResponse
    {
        $driver = strtolower(trim((string) config('whatsapp.driver', 'green_api')));
        $textOtpReady = $driver === 'meta'
            ? app(MetaCloudApiSender::class)->isConfigured()
            : app(GreenApiClient::class)->isConfigured();

        return response()->json([
            'success' => true,
            'message' => 'Status login WhatsApp.',
            'data' => [
                'configured' => $reverseOtpService->isConfigured() || $textOtpReady,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }
}
