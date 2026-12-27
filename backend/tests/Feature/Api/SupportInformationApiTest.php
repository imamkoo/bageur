<?php

use App\Models\Setting;

it('returns the default information content when nothing is saved', function () {
    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(7, 'data.writing_guide')
        ->assertJsonCount(5, 'data.program_stages')
        ->assertJsonCount(0, 'data.tutorial_videos')
        ->assertJsonStructure([
            'data' => [
                'writing_guide' => [['title', 'body']],
                'program_stages' => [['title', 'body']],
                'tutorial_videos' => [],
            ],
        ]);
});

it('returns the default writing technique content', function () {
    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.writing_technique.title', 'Teknik penulisan')
        ->assertJsonPath('data.writing_technique.body', 'Mulai dari tubuh huruf, lanjut titik terakhir kharakat')
        ->assertJsonPath('data.writing_technique.video_url', null);
});

it('returns the information content saved from the admin dashboard', function () {
    Setting::putJson(Setting::KEY_SUPPORT_WRITING_GUIDE, [
        ['title' => 'Langkah khusus', 'body' => 'Isi langkah khusus.'],
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_PROGRAM_STAGES, [
        ['title' => 'Tahap khusus', 'body' => 'Isi tahap khusus.'],
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, [
        ['title' => 'Video panduan', 'url' => 'https://www.youtube.com/watch?v=abc123XYZ'],
    ]);

    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.writing_guide.0.title', 'Langkah khusus')
        ->assertJsonPath('data.program_stages.0.body', 'Isi tahap khusus.')
        ->assertJsonPath('data.tutorial_videos.0.url', 'https://www.youtube.com/watch?v=abc123XYZ');
});
