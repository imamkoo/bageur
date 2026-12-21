<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PriceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PriceCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = PriceCategory::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['slug', 'name', 'amount', 'description', 'benefits', 'invitation', 'requires_pin']);

        return response()->json([
            'success' => true,
            'message' => 'Daftar kategori harga.',
            'data' => $rows,
        ]);
    }

    /**
     * Cek PIN sebelum katalog mengizinkan kategori terbatas dipilih. PIN yang
     * sama tetap divalidasi ulang saat pendaftaran, jadi endpoint ini hanya
     * untuk pengalaman pengguna dan tidak bisa dijadikan satu-satunya gerbang.
     */
    public function verifyPin(Request $request, string $slug): JsonResponse
    {
        $category = PriceCategory::query()
            ->where('slug', $slug)
            ->active()
            ->first();

        if ($category === null) {
            return response()->json([
                'success' => false,
                'message' => 'Kategori tidak ditemukan.',
            ], 404);
        }

        if (! $category->requires_pin) {
            return response()->json([
                'success' => true,
                'message' => 'Kategori tidak memerlukan PIN.',
                'data' => null,
            ]);
        }

        $validated = $request->validate([
            'pin' => ['required', 'string', 'max:64'],
        ]);

        if (! $category->pinIsConfigured()) {
            return $this->pinError('PIN belum diatur panitia.');
        }

        if (! $category->verifyPin($validated['pin'])) {
            return $this->pinError('PIN salah.');
        }

        return response()->json([
            'success' => true,
            'message' => 'PIN benar.',
            'data' => null,
        ]);
    }

    private function pinError(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => ['pin' => [$message]],
        ], 422);
    }
}
