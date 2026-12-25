<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;

class SupportInformationController extends Controller
{
    /**
     * Konten publik halaman Bantuan & Informasi: tata cara penulisan,
     * tahapan pelaksanaan, dan video tutorial yang diedit dari admin.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Informasi bantuan.',
            'data' => Setting::supportInformation(),
        ]);
    }
}
