<?php

use App\Services\AppReleaseResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Cache::flush();
    config([
        'android-app.github_repo' => 'imamkoo/bageur',
        'android-app.github_token' => null,
        'android-app.latest_version' => null,
        'android-app.apk_url' => null,
    ]);
});

it('membaca release GitHub publik tanpa token', function (): void {
    Http::fake([
        'api.github.com/repos/imamkoo/bageur/releases/latest' => Http::response([
            'tag_name' => 'v1.0.1',
            'assets' => [[
                'name' => 'BAGEUR-1.0.1.apk',
                'browser_download_url' => 'https://github.com/imamkoo/bageur/releases/download/v1.0.1/BAGEUR-1.0.1.apk',
                'url' => 'https://api.github.com/repos/imamkoo/bageur/releases/assets/1',
            ]],
        ]),
    ]);

    $this->getJson('/api/app-version')
        ->assertOk()
        ->assertJsonPath('data.latest_version', '1.0.1')
        ->assertJsonPath('data.apk_url', route('app.download'));
});

it('memilih APK BAGEUR walau ada aset APK lain', function (): void {
    Http::fake([
        'api.github.com/repos/imamkoo/bageur/releases/latest' => Http::response([
            'tag_name' => 'v1.0.1',
            'assets' => [
                [
                    'name' => 'JEJAKA500-1.0.1.apk',
                    'browser_download_url' => 'https://github.com/imamkoo/bageur/releases/download/v1.0.1/JEJAKA500-1.0.1.apk',
                    'url' => 'https://api.github.com/repos/imamkoo/bageur/releases/assets/1',
                ],
                [
                    'name' => 'BAGEUR-1.0.1.apk',
                    'browser_download_url' => 'https://github.com/imamkoo/bageur/releases/download/v1.0.1/BAGEUR-1.0.1.apk',
                    'url' => 'https://api.github.com/repos/imamkoo/bageur/releases/assets/2',
                ],
            ],
        ]),
    ]);

    $release = app(AppReleaseResolver::class)->latest();

    expect($release['fallback_apk_url'])->toEndWith('/BAGEUR-1.0.1.apk');
});
