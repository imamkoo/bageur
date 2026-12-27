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
    Setting::putJson(Setting::KEY_SUPPORT_PROGRAM_STAGES, [
        ['title' => 'Tahap tersimpan', 'body' => 'Isi tahap.'],
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, [
        ['title' => 'Video tersimpan', 'url' => 'https://youtu.be/abc123XYZ'],
    ]);

    $component = Livewire::test(ManageInformationSettings::class)->assertOk();

    $state = $component->get('data');

    expect(array_values($state['writing_guide'])[0])->toMatchArray(['title' => 'Langkah tersimpan', 'body' => 'Isi langkah.'])
        ->and(array_values($state['program_stages'])[0])->toBe(['title' => 'Tahap tersimpan', 'body' => 'Isi tahap.'])
        ->and(array_values($state['tutorial_videos'])[0])->toMatchArray(['title' => 'Video tersimpan', 'url' => 'https://youtu.be/abc123XYZ']);
});

it('saves the information content', function () {
    Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [['title' => 'Langkah baru', 'body' => 'Isi langkah baru.']],
            'program_stages' => [['title' => 'Tahap baru', 'body' => 'Isi tahap baru.']],
            'tutorial_videos' => [['title' => 'Video baru', 'url' => 'https://www.youtube.com/watch?v=abc123XYZ']],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::writingGuide())->toBe([['title' => 'Langkah baru', 'body' => 'Isi langkah baru.']])
        ->and(Setting::programStages())->toBe([['title' => 'Tahap baru', 'body' => 'Isi tahap baru.']])
        ->and(Setting::tutorialVideos())->toBe([['title' => 'Video baru', 'url' => 'https://www.youtube.com/watch?v=abc123XYZ']]);
});

it('rejects a tutorial url that is not youtube', function () {
    Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, [
        ['title' => 'Video lama', 'url' => 'https://youtu.be/lama123'],
    ]);

    Livewire::test(ManageInformationSettings::class)
        ->fillForm([
            'writing_guide' => [],
            'program_stages' => [],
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
            'program_stages' => [],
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
            'program_stages' => [],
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
            'program_stages' => [],
            'tutorial_videos' => [],
        ])
        ->assertOk();

    $component->assertSee('Dari unggahan Anda')
        ->assertDontSee('Gambar bawaan (belum diganti)');
});
