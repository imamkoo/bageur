<?php

use App\Filament\Pages\ManageInformationSettings;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('fills the information form with the stored values', function () {
    Setting::putJson(Setting::KEY_SUPPORT_WRITING_GUIDE, [
        ['title' => 'Langkah tersimpan', 'body' => 'Isi langkah.'],
    ]);
    Setting::putJsonObject(Setting::KEY_SUPPORT_REGISTRATION_STAGE, [
        'title' => 'Tahap tersimpan',
    ]);
    Setting::putJsonObject(Setting::KEY_SUPPORT_MITRA_JOIN_STAGE, [
        'title' => 'Jadi mitra tersimpan',
    ]);
    Setting::putJsonObject(Setting::KEY_SUPPORT_MITRA_VOUCHER_STAGE, [
        'title' => 'Voucher tersimpan',
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, [
        ['title' => 'Video tersimpan', 'url' => 'https://youtu.be/abc123XYZ'],
    ]);

    $component = Livewire::test(ManageInformationSettings::class)->assertOk();

    $state = $component->get('data');

    expect(array_values($state['writing_guide'])[0])->toMatchArray(['title' => 'Langkah tersimpan', 'body' => 'Isi langkah.'])
        ->and($state['registration_stage'])->toMatchArray(['title' => 'Tahap tersimpan'])
        ->and($state['mitra_join_stage'])->toMatchArray(['title' => 'Jadi mitra tersimpan'])
        ->and($state['mitra_voucher_stage'])->toMatchArray(['title' => 'Voucher tersimpan'])
        ->and(array_values($state['tutorial_videos'])[0])->toMatchArray(['title' => 'Video tersimpan', 'url' => 'https://youtu.be/abc123XYZ']);
});

it('saves the information content', function () {
    Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [['title' => 'Langkah baru', 'body' => 'Isi langkah baru.']],
            'registration_stage' => ['title' => 'Pendaftaran baru'],
            'mitra_join_stage' => ['title' => 'Mitra baru'],
            'mitra_voucher_stage' => ['title' => 'Voucher baru'],
            'tutorial_videos' => [['title' => 'Video baru', 'url' => 'https://www.youtube.com/watch?v=abc123XYZ']],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::writingGuide())->toBe([['title' => 'Langkah baru', 'body' => 'Isi langkah baru.']])
        ->and(Setting::registrationStage())->toMatchArray(['title' => 'Pendaftaran baru'])
        ->and(Setting::mitraJoinStage())->toMatchArray(['title' => 'Mitra baru'])
        ->and(Setting::mitraVoucherStage())->toMatchArray(['title' => 'Voucher baru'])
        ->and(Setting::tutorialVideos())->toBe([['title' => 'Video baru', 'url' => 'https://www.youtube.com/watch?v=abc123XYZ']]);
});

it('rejects a tutorial url that is not youtube', function () {
    Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, [
        ['title' => 'Video lama', 'url' => 'https://youtu.be/lama123'],
    ]);

    Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [],
            'tutorial_videos' => [['title' => 'Video salah', 'url' => 'https://example.com/video']],
        ])
        ->call('save')
        ->assertHasFormErrors(['tutorial_videos.0.url']);

    expect(Setting::tutorialVideos())->toBe([['title' => 'Video lama', 'url' => 'https://youtu.be/lama123']]);
});

it('fills and saves the writing technique section', function () {
    Setting::putJsonObject(Setting::KEY_SUPPORT_WRITING_TECHNIQUE, [
        'title' => 'Teknik tersimpan',
        'body' => 'Isi teknik tersimpan.',
        'url' => 'https://youtu.be/abc123XYZ',
    ]);

    $component = Livewire::test(ManageInformationSettings::class)->assertOk();

    expect($component->get('data')['writing_technique'])->toMatchArray([
        'title' => 'Teknik tersimpan',
        'body' => 'Isi teknik tersimpan.',
        'url' => 'https://youtu.be/abc123XYZ',
    ]);

    $component
        ->fillForm([
            'writing_technique' => [
                'title' => 'Teknik baru',
                'body' => 'Isi teknik baru.',
                'url' => null,
                'video' => null,
            ],
            'writing_guide' => [],
            'tutorial_videos' => [],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::writingTechnique())->toMatchArray([
        'title' => 'Teknik baru',
        'body' => 'Isi teknik baru.',
    ]);
});

it('saves an uploaded writing technique image', function () {
    Storage::fake('public');

    Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_technique' => [
                'title' => 'Teknik',
                'body' => 'Isi teknik.',
                'image' => [UploadedFile::fake()->create('teknik.png', 20, 'image/png')],
            ],
            'writing_guide' => [],
            'tutorial_videos' => [],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $image = Setting::writingTechnique()['image'] ?? null;

    expect($image)->toBeString()
        ->and(Storage::disk('public')->exists($image))->toBeTrue();
});

it('rejects a writing technique url that is not youtube', function () {
    Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_technique' => [
                'title' => 'Teknik salah',
                'body' => 'Isi.',
                'url' => 'https://example.com/video',
                'video' => null,
            ],
        ])
        ->call('save')
        ->assertHasFormErrors(['writing_technique.url']);
});

it('saves the uploaded stage videos from the admin form', function () {
    Storage::fake('public');

    Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [],
            'registration_stage' => [
                'title' => 'Tahapan pendaftaran',
                'video_browser' => [UploadedFile::fake()->create('daftar-browser.mp4', 100, 'video/mp4')],
                'video_hp' => [UploadedFile::fake()->create('daftar-hp.mp4', 100, 'video/mp4')],
            ],
            'mitra_join_stage' => [
                'title' => 'Tahapan jadi Mitra',
                'video_browser' => [UploadedFile::fake()->create('mitra-browser.mp4', 100, 'video/mp4')],
            ],
            'mitra_voucher_stage' => [
                'title' => 'Tahapan kelola voucher',
                'video_hp' => [UploadedFile::fake()->create('voucher-hp.mp4', 100, 'video/mp4')],
            ],
            'tutorial_videos' => [],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $registration = Setting::registrationStage();
    $join = Setting::mitraJoinStage();
    $voucher = Setting::mitraVoucherStage();

    expect(Storage::disk('public')->exists($registration['video_browser']))->toBeTrue()
        ->and(Storage::disk('public')->exists($registration['video_hp']))->toBeTrue()
        ->and(Storage::disk('public')->exists($join['video_browser']))->toBeTrue()
        ->and(Storage::disk('public')->exists($voucher['video_hp']))->toBeTrue();
});

it('shows the default writing guide image when no upload is saved', function () {
    Setting::putJson(Setting::KEY_SUPPORT_WRITING_GUIDE, [
        ['title' => 'Gunakan pensil 2B', 'body' => 'Isi langkah.'],
    ]);

    $component = Livewire::test(ManageInformationSettings::class)->assertOk();

    $component->assertSee('Gambar saat ini')
        ->assertSee('images/panduan/pensil-2b.webp', escape: false)
        ->assertSee('Gambar bawaan (belum diganti)');
});

it('shows the uploaded writing guide image in place of the default one', function () {
    Storage::fake('public');
    Storage::disk('public')->put('support/writing-guide/baru.webp', 'x');
    Setting::putJson(Setting::KEY_SUPPORT_WRITING_GUIDE, [
        ['title' => 'Gunakan pensil 2B', 'body' => 'Isi langkah.', 'image' => 'support/writing-guide/baru.webp'],
    ]);

    $component = Livewire::test(ManageInformationSettings::class)->assertOk();

    $component->assertSee('support/writing-guide/baru.webp', escape: false)
        ->assertSee('Dari unggahan Anda')
        ->assertDontSee('images/panduan/pensil-2b.webp', escape: false)
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::writingGuide()[0])->not->toHaveKey('image_preview')
        ->and(Setting::writingGuide()[0]['image'])->toBe('support/writing-guide/baru.webp');
});

it('replaces the preview with the newly uploaded image before saving', function () {
    Storage::fake('public');
    Setting::putJson(Setting::KEY_SUPPORT_WRITING_GUIDE, [
        ['title' => 'Gunakan pensil 2B', 'body' => 'Isi langkah.'],
    ]);

    $component = Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [[
                'title' => 'Gunakan pensil 2B',
                'body' => 'Isi langkah.',
                'image' => [UploadedFile::fake()->create('baru.webp', 50, 'image/webp')],
            ]],
            'tutorial_videos' => [],
        ])
        ->assertOk();

    $component->assertSee('Dari unggahan Anda')
        ->assertDontSee('Gambar bawaan (belum diganti)');
});
