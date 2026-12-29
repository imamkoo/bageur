<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\WhatsAppOtpException;
use App\Http\Controllers\Controller;
use App\Services\Auth\WhatsAppOtpService;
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

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }
}
