<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AppReleaseResolver;
use Illuminate\Http\JsonResponse;

class AppVersionController extends Controller
{
    public function __invoke(AppReleaseResolver $releases): JsonResponse
    {
        $release = $releases->latest();

        if ($release === null) {
            return response()->json([
                'success' => true,
                'message' => 'Belum ada informasi versi aplikasi.',
                'data' => null,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Informasi versi aplikasi.',
            'data' => [
                'latest_version' => $release['latest_version'],
                // Repo GitHub bersifat privat, jadi unduhan APK diproksi lewat
                // server agar pengguna tidak perlu login ke GitHub.
                'apk_url' => $releases->localApkUrl($release['latest_version'])
                    ?? ($release['source'] === 'github'
                        ? route('app.download')
                        : $release['fallback_apk_url']),
                'notes' => $release['notes'],
            ],
        ]);
    }
}
