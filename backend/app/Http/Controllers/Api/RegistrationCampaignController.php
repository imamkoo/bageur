<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Campaign\RegistrationCampaignService;
use Illuminate\Http\JsonResponse;
use Throwable;

class RegistrationCampaignController extends Controller
{
    public function status(RegistrationCampaignService $campaignService): JsonResponse
    {
        try {
            return response()->json($campaignService->status());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'is_open' => false,
                'message' => 'Status pendaftaran sedang tidak dapat diverifikasi. Pendaftaran ditutup sementara demi keamanan.',
            ], 503);
        }
    }
}
