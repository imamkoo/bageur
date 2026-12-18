<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\SupportComplaintResource;
use App\Mail\SupportComplaintMail;
use App\Models\SupportComplaint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class SupportComplaintController extends Controller
{
    /**
     * Menerima pengaduan dari form bantuan publik (/support).
     * Tanpa auth; dilindungi rate-limit per IP + validasi ketat.
     * Email notifikasi dikirim ke alamat kanal bantuan resmi.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'category' => ['required', 'string', 'in:'.implode(',', SupportComplaint::allowedCategories())],
            'registration_code' => ['nullable', 'string', 'max:60'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Ada isian yang perlu diperiksa.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $complaint = SupportComplaint::create($validator->validated());

        try {
            Mail::to(config('support.complaint_recipient'))
                ->send(new SupportComplaintMail($complaint));
        } catch (\Throwable $exception) {
            // Pengaduan tetap tersimpan; kegagalan pengiriman email dicatat untuk ditindaklanjuti operator.
            Log::error('Gagal mengirim email pengaduan bantuan.', [
                'complaint_id' => $complaint->id,
                'exception' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengaduan Anda sudah kami terima. Balasan akan dikirim ke email Anda.',
            'data' => new SupportComplaintResource($complaint),
        ], 201);
    }
}
