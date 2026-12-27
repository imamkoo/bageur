<?php

use App\Models\Setting;
use App\Models\User;

it('returns the default information content when nothing is saved', function () {
    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(7, 'data.writing_guide')
        ->assertJsonCount(5, 'data.registration_stages')
        ->assertJsonCount(5, 'data.mitra_join_stages')
        ->assertJsonCount(0, 'data.tutorial_videos')
        ->assertJsonMissingPath('data.mitra_voucher_stages')
        ->assertJsonStructure([
            'data' => [
                'writing_guide' => [['title', 'body']],
                'registration_stages' => [['title', 'body']],
                'mitra_join_stages' => [['title', 'body']],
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
    Setting::putJson(Setting::KEY_SUPPORT_REGISTRATION_STAGES, [
        ['title' => 'Tahap khusus', 'body' => 'Isi tahap khusus.'],
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_MITRA_JOIN_STAGES, [
        ['title' => 'Mitra khusus', 'body' => 'Isi mitra khusus.'],
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, [
        ['title' => 'Video panduan', 'url' => 'https://www.youtube.com/watch?v=abc123XYZ'],
    ]);

    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.writing_guide.0.title', 'Langkah khusus')
        ->assertJsonPath('data.registration_stages.0.body', 'Isi tahap khusus.')
        ->assertJsonPath('data.mitra_join_stages.0.title', 'Mitra khusus')
        ->assertJsonPath('data.tutorial_videos.0.url', 'https://www.youtube.com/watch?v=abc123XYZ');
});

it('hides the mitra voucher stages from the public', function () {
    Setting::putJson(Setting::KEY_SUPPORT_MITRA_VOUCHER_STAGES, [
        ['title' => 'Tahap voucher rahasia', 'body' => 'Hanya untuk mitra.'],
    ]);

    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonMissingPath('data.mitra_voucher_stages');

    $this->withHeader('Authorization', 'Bearer token-tidak-valid')
        ->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonMissingPath('data.mitra_voucher_stages');
});

it('shows the mitra voucher stages to a logged-in mitra', function () {
    Setting::putJson(Setting::KEY_SUPPORT_MITRA_VOUCHER_STAGES, [
        ['title' => 'Tahap voucher khusus', 'body' => 'Hanya untuk mitra.'],
    ]);
    $mitra = User::factory()->create(['role' => 'mitra']);
    $token = $mitra->createToken('mitra-app', ['mitra'], now()->addDays(90));

    $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
        ->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.mitra_voucher_stages.0.title', 'Tahap voucher khusus')
        ->assertJsonPath('data.mitra_voucher_stages.0.body', 'Hanya untuk mitra.');
});

it('hides the mitra voucher stages when the mitra token is expired', function () {
    Setting::putJson(Setting::KEY_SUPPORT_MITRA_VOUCHER_STAGES, [
        ['title' => 'Tahap voucher khusus', 'body' => 'Hanya untuk mitra.'],
    ]);
    $mitra = User::factory()->create(['role' => 'mitra']);
    $token = $mitra->createToken('mitra-app', ['mitra'], now()->subMinute());

    $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
        ->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonMissingPath('data.mitra_voucher_stages');
});
