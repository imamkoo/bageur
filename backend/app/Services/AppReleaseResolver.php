<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class AppReleaseResolver
{
    // v2: bentuk cache menyimpan sumber release + URL asset API GitHub.
    public const CACHE_KEY = 'app-version:v2:latest';

    /**
     * Release APK terbaru, dari GitHub Releases atau konfigurasi fallback.
     *
     * @return array{
     *     latest_version: string,
     *     notes: string|null,
     *     source: 'github'|'config',
     *     asset_api_url: string|null,
     *     fallback_apk_url: string
     * }|null
     */
    public function latest(): ?array
    {
        $ttl = max(60, (int) config('android-app.cache_ttl', 600));
        $cached = Cache::get(self::CACHE_KEY);

        if (! is_array($cached)) {
            $release = $this->resolveRelease();
            $cached = $release ?? ['none' => true];
            Cache::put(self::CACHE_KEY, $cached, $release === null ? 60 : $ttl);
        }

        return isset($cached['none']) ? null : $cached;
    }

    /**
     * URL APK yang di-host di server sendiri, hanya bila berkasnya ada.
     *
     * Dengan begitu unduhan otomatis kembali ke GitHub selama APK versi baru
     * belum selesai diunggah ke server.
     */
    public function localApkUrl(string $version): ?string
    {
        $template = trim((string) config('android-app.local_apk_url'));

        if ($template === '' || $version === '') {
            return null;
        }

        $url = str_replace('{version}', rawurlencode($version), $template);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $filename = basename($path);

        if ($filename === '' || ! str_ends_with(strtolower($filename), '.apk')) {
            return null;
        }

        $directory = trim((string) config('android-app.local_apk_dir'));

        if ($directory === '') {
            return $url;
        }

        return is_file(rtrim($directory, '/').'/'.$filename) ? $url : null;
    }

    /**
     * @return array{
     *     latest_version: string,
     *     notes: string|null,
     *     source: 'github'|'config',
     *     asset_api_url: string|null,
     *     fallback_apk_url: string
     * }|null
     */
    private function resolveRelease(): ?array
    {
        return $this->fromGitHub() ?? $this->fromConfig();
    }

    /**
     * @return array{
     *     latest_version: string,
     *     notes: string|null,
     *     source: 'github',
     *     asset_api_url: string,
     *     fallback_apk_url: string
     * }|null
     */
    private function fromGitHub(): ?array
    {
        $repo = trim((string) config('android-app.github_repo'));

        if ($repo === '') {
            return null;
        }

        $token = trim((string) config('android-app.github_token'));
        $response = $this->githubRequest($repo, $token);

        // Repo publik tetap bisa dibaca tanpa token (mis. token belum di-set
        // atau kedaluwarsa) selama rate limit GitHub mencukupi.
        if (($response === null || ! $response->successful()) && $token !== '') {
            $response = $this->githubRequest($repo, '');
        }

        if ($response === null || ! $response->successful()) {
            return null;
        }

        $version = ltrim(trim((string) $response->json('tag_name')), 'vV');
        if ($version === '') {
            return null;
        }

        $asset = $this->apkAsset($response->json('assets', []), $version);
        if ($asset === null) {
            return null;
        }

        return [
            'latest_version' => $version,
            'notes' => $this->notes(),
            'source' => 'github',
            'asset_api_url' => $asset['api_url'],
            'fallback_apk_url' => $asset['browser_url'],
        ];
    }

    private function githubRequest(string $repo, string $token): ?Response
    {
        $request = Http::accept('application/vnd.github+json')
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->timeout(5);

        if ($token !== '') {
            $request = $request->withToken($token);
        }

        try {
            return $request->get("https://api.github.com/repos/{$repo}/releases/latest");
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{
     *     latest_version: string,
     *     notes: string|null,
     *     source: 'config',
     *     asset_api_url: null,
     *     fallback_apk_url: string
     * }|null
     */
    private function fromConfig(): ?array
    {
        $latestVersion = trim((string) config('android-app.latest_version'));
        $apkUrl = trim((string) config('android-app.apk_url'));

        if ($latestVersion === '' || $apkUrl === '') {
            return null;
        }

        return [
            'latest_version' => $latestVersion,
            'notes' => $this->notes(),
            'source' => 'config',
            'asset_api_url' => null,
            'fallback_apk_url' => $apkUrl,
        ];
    }

    /**
     * @return array{browser_url: string, api_url: string}|null
     */
    private function apkAsset(mixed $assets, string $version): ?array
    {
        $fallback = null;

        foreach ((array) $assets as $asset) {
            if (! is_array($asset)) {
                continue;
            }

            $name = (string) ($asset['name'] ?? '');
            $browserUrl = $asset['browser_download_url'] ?? null;
            $apiUrl = $asset['url'] ?? null;

            if (! is_string($browserUrl) || $browserUrl === '' || ! is_string($apiUrl) || $apiUrl === '') {
                continue;
            }

            $candidate = ['browser_url' => $browserUrl, 'api_url' => $apiUrl];

            if ($name === "BAGEUR-{$version}.apk") {
                return $candidate;
            }

            if ($fallback === null && str_ends_with($name, '.apk')) {
                $fallback = $candidate;
            }
        }

        return $fallback;
    }

    private function notes(): ?string
    {
        $notes = trim((string) config('android-app.notes'));

        return $notes === '' ? null : $notes;
    }
}
