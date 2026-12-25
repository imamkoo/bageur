<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AppReleaseResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Throwable;

class AppDownloadController extends Controller
{
    public function __invoke(AppReleaseResolver $releases): RedirectResponse|JsonResponse
    {
        $release = $releases->latest();

        if ($release === null) {
            return response()->json([
                'success' => false,
                'message' => 'Belum ada aplikasi yang bisa diunduh.',
            ], 404);
        }

        $localUrl = $releases->localApkUrl($release['latest_version']);

        if ($localUrl !== null) {
            return redirect()->away($localUrl);
        }

        $signedUrl = $release['asset_api_url'] === null
            ? null
            : $this->signedAssetUrl($release['asset_api_url']);

        if ($signedUrl !== null) {
            return redirect()->away($signedUrl);
        }

        // Fallback: URL langsung dari release GitHub (repo publik) atau URL
        // APK yang dikonfigurasi lewat ANDROID_APP_APK_URL.
        return redirect()->away($release['fallback_apk_url']);
    }

    /**
     * GitHub mengembalikan redirect ke URL CDN bertanda tangan yang bisa
     * diunduh tanpa login. Token hanya dipakai di server.
     */
    private function signedAssetUrl(string $assetApiUrl): ?string
    {
        $token = trim((string) config('android-app.github_token'));

        if ($token === '') {
            return null;
        }

        try {
            $response = Http::withToken($token)
                ->withHeaders([
                    'Accept' => 'application/octet-stream',
                    'X-GitHub-Api-Version' => '2022-11-28',
                ])
                ->timeout(10)
                ->withoutRedirecting()
                ->get($assetApiUrl);
        } catch (Throwable) {
            return null;
        }

        if ($response->status() < 300 || $response->status() >= 400) {
            return null;
        }

        $location = (string) $response->header('Location');

        if ($location === '' || ! $this->isTrustedDownloadHost($location)) {
            return null;
        }

        return $location;
    }

    private function isTrustedDownloadHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower($host);

        return $host === 'github.com'
            || str_ends_with($host, '.github.com')
            || $host === 'githubusercontent.com'
            || str_ends_with($host, '.githubusercontent.com');
    }
}
