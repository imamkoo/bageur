<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Registration;
use App\Services\Registration\RegistrationProofQr;
use App\Support\IndonesianPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ParticipantController extends Controller
{
    public function registrations(Request $request, RegistrationProofQr $qr): JsonResponse
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget((string) $request->user()?->phone_number);
        $variants = IndonesianPhone::variants($phone);

        if ($variants === []) {
            return response()->json([
                'success' => true,
                'message' => 'Daftar pendaftaran ditemukan.',
                'data' => [],
            ]);
        }

        $schedule = config('whatsapp.event.schedule');
        $location = config('whatsapp.event.location');

        $rows = Registration::query()
            ->with(['district', 'batch'])
            ->whereIn('phone_number', $variants)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (Registration $registration) use ($qr, $schedule, $location): array {
                $code = $registration->registration_code;
                $isPaid = $registration->payment_status === 'success' && $code !== null;

                return [
                    'id' => $registration->id,
                    'registration_code' => $code,
                    'name' => $registration->name,
                    'education_level' => $registration->education_level,
                    'edition' => $registration->edition,
                    'batch' => $registration->batch?->name,
                    'district' => $registration->district?->name,
                    'payment_status' => $registration->payment_status,
                    'total_payment' => $registration->total_payment,
                    'page_number' => $registration->page_number,
                    'created_at' => $registration->created_at?->toDateTimeString(),
                    'schedule' => is_string($schedule) && trim($schedule) !== '' ? $schedule : null,
                    'location' => is_string($location) && trim($location) !== '' ? $location : null,
                    'qr_image' => $isPaid ? $qr->dataUrl($code) : null,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => 'Daftar pendaftaran ditemukan.',
            'data' => $rows,
        ]);
    }
}
