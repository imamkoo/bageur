<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class SupportInformationController extends Controller
{
    /**
     * Konten publik halaman Bantuan & Informasi: tata cara penulisan,
     * tahapan pendaftaran, tahapan Mitra, dan video tutorial yang diedit dari
     * admin. Tahapan kelola voucher hanya dikirim untuk sesi Mitra yang valid.
     */
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Informasi bantuan.',
            'data' => Setting::supportInformation($this->hasValidMitraToken($request)),
        ]);
    }

    private function hasValidMitraToken(Request $request): bool
    {
        $bearer = $request->bearerToken();

        if ($bearer === null) {
            return false;
        }

        $token = PersonalAccessToken::findToken($bearer);
        $user = $token?->tokenable;

        return $user instanceof User
            && $user->isMitra()
            && ($token->expires_at === null || $token->expires_at->isFuture());
    }
}
