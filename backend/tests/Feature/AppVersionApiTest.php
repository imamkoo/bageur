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
        'android-app.local_apk_url' => null,
        'android-app.local_apk_dir' => null,
    ]);
});

afterEach(function (): void {
    foreach (glob(sys_get_temp_dir().'/bageur-apk-test-*') ?: [] as $dir) {
        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }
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

it('memakai URL APK lokal untuk versi terbaru bila berkasnya ada di server', function (): void {
    $directory = sys_get_temp_dir().'/bageur-apk-test-'.bin2hex(random_bytes(4));
    mkdir($directory.'/downloads', 0o755, true);
    file_put_contents($directory.'/downloads/BAGEUR-1.0.620.apk', 'apk');

    config([
        'android-app.local_apk_url' => 'https://bageur.followtheline.id/downloads/BAGEUR-{version}.apk',
        'android-app.local_apk_dir' => $directory.'/downloads',
    ]);

    Http::fake([
        'api.github.com/repos/imamkoo/bageur/releases/latest' => Http::response([
            'tag_name' => 'v1.0.620',
            'assets' => [[
                'name' => 'BAGEUR-1.0.620.apk',
                'browser_download_url' => 'https://github.com/imamkoo/bageur/releases/download/v1.0.620/BAGEUR-1.0.620.apk',
                'url' => 'https://api.github.com/repos/imamkoo/bageur/releases/assets/1',
            ]],
        ]),
    ]);

    $this->getJson('/api/app-version')
        ->assertOk()
        ->assertJsonPath('data.latest_version', '1.0.620')
        ->assertJsonPath('data.apk_url', 'https://bageur.followtheline.id/downloads/BAGEUR-1.0.620.apk');

    $this->get('/api/app-download')
        ->assertRedirect('https://bageur.followtheline.id/downloads/BAGEUR-1.0.620.apk');
});

it('kembali ke unduhan GitHub selama APK lokal belum ada', function (): void {
    $directory = sys_get_temp_dir().'/bageur-apk-test-'.bin2hex(random_bytes(4));
    mkdir($directory.'/downloads', 0o755, true);

    config([
        'android-app.local_apk_url' => 'https://bageur.followtheline.id/downloads/BAGEUR-{version}.apk',
        'android-app.local_apk_dir' => $directory.'/downloads',
    ]);

    Http::fake([
        'api.github.com/repos/imamkoo/bageur/releases/latest' => Http::response([
            'tag_name' => 'v1.0.620',
            'assets' => [[
                'name' => 'BAGEUR-1.0.620.apk',
                'browser_download_url' => 'https://github.com/imamkoo/bageur/releases/download/v1.0.620/BAGEUR-1.0.620.apk',
                'url' => 'https://api.github.com/repos/imamkoo/bageur/releases/assets/1',
            ]],
        ]),
    ]);

    $this->getJson('/api/app-version')
        ->assertOk()
        ->assertJsonPath('data.apk_url', route('app.download'));
});
