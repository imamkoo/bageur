<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\VoucherException;
use App\Http\Controllers\Controller;
use App\Services\Voucher\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    /**
     * Cek publik kode voucher: valid, belum dipakai, belum kedaluwarsa.
     * Tidak pernah membocorkan data peserta atau relawan.
     */
    public function verify(Request $request, VoucherService $service): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10'],
            'edition' => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);

        try {
            $voucher = $service->validateVoucher($validated['code'], $validated['edition'] ?? null);
        } catch (VoucherException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => ['code' => [$e->getMessage()]],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Voucher valid.',
            'data' => [
                'code' => $voucher->code,
                'status' => $voucher->status,
                'expired_at' => $voucher->expired_at?->toIso8601String(),
                'price_category_slug' => $voucher->price_category_slug,
            ],
        ]);
    }
}
