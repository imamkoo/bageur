<?php

use App\Filament\Pages\ManageInformationSettings;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

it('resolves uploaded writing guide image and video file in the API', function () {
    Storage::fake('public');
    Setting::putJson(Setting::KEY_SUPPORT_WRITING_GUIDE, [
        ['title' => 'Poin bergambar', 'body' => 'Isi.', 'image' => 'support/writing-guide/poin.webp'],
        ['title' => 'Poin tanpa gambar', 'body' => 'Isi.', 'image' => null],
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, [
        ['title' => 'Video file', 'video' => 'support/videos/panduan.mp4', 'url' => null],
        ['title' => 'Video YouTube', 'video' => null, 'url' => 'https://www.youtube.com/watch?v=abc123XYZ'],
    ]);

    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.writing_guide.0.image_url', Storage::disk('public')->url('support/writing-guide/poin.webp'))
        ->assertJsonPath('data.writing_guide.1.image_url', null)
        ->assertJsonPath('data.tutorial_videos.0.video_url', Storage::disk('public')->url('support/videos/panduan.mp4'))
        ->assertJsonPath('data.tutorial_videos.1.video_url', null);
});

it('resolves the uploaded writing technique video in the API', function () {
    Storage::fake('public');
    Setting::putJsonObject(Setting::KEY_SUPPORT_WRITING_TECHNIQUE, [
        'title' => 'Teknik khusus',
        'body' => 'Isi teknik khusus.',
        'video' => 'support/writing-technique/teknik.mp4',
    ]);

    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.writing_technique.title', 'Teknik khusus')
        ->assertJsonPath('data.writing_technique.video_url', Storage::disk('public')->url('support/writing-technique/teknik.mp4'));
});

it('resolves the uploaded writing technique image in the API', function () {
    Storage::fake('public');
    Setting::putJsonObject(Setting::KEY_SUPPORT_WRITING_TECHNIQUE, [
        'title' => 'Teknik khusus',
        'body' => 'Isi teknik khusus.',
        'image' => 'support/writing-technique/teknik.svg',
    ]);

    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.writing_technique.image_url', Storage::disk('public')->url('support/writing-technique/teknik.svg'));
});

it('resolves the uploaded stage videos in the API', function () {
    Storage::fake('public');
    Setting::putJson(Setting::KEY_SUPPORT_REGISTRATION_STAGES, [
        [
            'title' => 'Tahap pendaftaran',
            'body' => 'Isi.',
            'video_browser' => 'support/videos/registration/daftar.mp4',
            'video_hp' => 'support/videos/registration/daftar-hp.mp4',
        ],
        ['title' => 'Tahap tanpa video', 'body' => 'Isi.'],
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_MITRA_JOIN_STAGES, [
        ['title' => 'Tahap jadi mitra', 'body' => 'Isi.', 'video_browser' => 'support/videos/mitra-join/mitra.mp4'],
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_MITRA_VOUCHER_STAGES, [
        ['title' => 'Tahap kelola voucher', 'body' => 'Isi.', 'video_hp' => 'support/videos/mitra-voucher/voucher-hp.mp4'],
    ]);

    $mitra = User::factory()->create(['role' => 'mitra']);
    $token = $mitra->createToken('mitra-app', ['mitra'], now()->addDays(90));

    $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
        ->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.registration_stages.0.video_browser_url', Storage::disk('public')->url('support/videos/registration/daftar.mp4'))
        ->assertJsonPath('data.registration_stages.0.video_hp_url', Storage::disk('public')->url('support/videos/registration/daftar-hp.mp4'))
        ->assertJsonPath('data.registration_stages.1.video_browser_url', null)
        ->assertJsonPath('data.registration_stages.1.video_hp_url', null)
        ->assertJsonPath('data.mitra_join_stages.0.video_browser_url', Storage::disk('public')->url('support/videos/mitra-join/mitra.mp4'))
        ->assertJsonPath('data.mitra_voucher_stages.0.video_hp_url', Storage::disk('public')->url('support/videos/mitra-voucher/voucher-hp.mp4'));
});

it('keeps the default writing guide image null when no image is saved', function () {
    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.writing_guide.0.image_url', null);
});

it('rejects a tutorial video without either a youtube url or an uploaded file', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire\Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [],
            'registration_stages' => [],
            'mitra_join_stages' => [],
            'mitra_voucher_stages' => [],
            'tutorial_videos' => [['title' => 'Video kosong', 'url' => null, 'video' => null]],
        ])
        ->call('save')
        ->assertHasFormErrors(['tutorial_videos.0.url']);

    expect(Setting::tutorialVideos())->toBe([]);
});

it('replaces the youtube url with the uploaded video file', function () {
    Storage::fake('public');
    Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, [
        ['title' => 'Video', 'url' => 'https://www.youtube.com/watch?v=abc123XYZ', 'video' => null],
    ]);
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire\Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [],
            'registration_stages' => [],
            'mitra_join_stages' => [],
            'mitra_voucher_stages' => [],
            'tutorial_videos' => [[
                'title' => 'Video',
                'url' => 'https://www.youtube.com/watch?v=abc123XYZ',
                'video' => [UploadedFile::fake()->create('panduan.mp4', 100, 'video/mp4')],
            ]],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $saved = Setting::tutorialVideos()[0];

    expect($saved['video'] ?? null)->toBeString()
        ->and(Storage::disk('public')->exists($saved['video']))->toBeTrue()
        ->and($saved)->not->toHaveKey('url');
});

it('saves an uploaded video file and uploaded writing guide image from the admin form', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire\Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [[
                'title' => 'Poin baru',
                'body' => 'Isi poin.',
                'image' => [UploadedFile::fake()->create('panduan.webp', 50, 'image/webp')],
            ]],
            'registration_stages' => [],
            'mitra_join_stages' => [],
            'mitra_voucher_stages' => [],
            'tutorial_videos' => [[
                'title' => 'Video baru',
                'url' => null,
                'video' => [UploadedFile::fake()->create('panduan.mp4', 100, 'video/mp4')],
            ]],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $image = Setting::writingGuide()[0]['image'] ?? null;
    $video = Setting::tutorialVideos()[0]['video'] ?? null;

    expect($image)->toBeString()
        ->and(Storage::disk('public')->exists($image))->toBeTrue()
        ->and($video)->toBeString()
        ->and(Storage::disk('public')->exists($video))->toBeTrue()
        ->and(Setting::tutorialVideos()[0])->not->toHaveKey('url');
});

it('replaces the uploaded video with the youtube url when the url is filled', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire\Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [],
            'registration_stages' => [],
            'mitra_join_stages' => [],
            'mitra_voucher_stages' => [],
            'tutorial_videos' => [[
                'title' => 'Video',
                'url' => 'https://www.youtube.com/watch?v=abc123XYZ',
                'video' => null,
            ]],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::tutorialVideos()[0]['url'])->toBe('https://www.youtube.com/watch?v=abc123XYZ')
        ->and(Setting::tutorialVideos()[0])->not->toHaveKey('video');
});

it('allows livewire temporary uploads up to the video tutorial limit', function () {
    $rules = FileUploadConfiguration::rules();

    $max = collect($rules)->first(fn ($rule) => is_string($rule) && str_starts_with($rule, 'max:'));

    expect($rules)->toContain('required')
        ->and($rules)->toContain('file')
        ->and($max)->toBe('max:307200');
});
