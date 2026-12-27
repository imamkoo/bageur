<?php

use App\Models\Setting;
use App\Models\User;

it('returns the default information content when nothing is saved', function () {
    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(7, 'data.writing_guide')
        ->assertJsonCount(0, 'data.tutorial_videos')
        ->assertJsonPath('data.registration_stage.title', 'Tahapan pendaftaran')
        ->assertJsonPath('data.registration_stage.video_browser_url', null)
        ->assertJsonPath('data.registration_stage.video_hp_url', null)
        ->assertJsonPath('data.mitra_join_stage.title', 'Tahapan jadi Mitra')
        ->assertJsonPath('data.mitra_join_stage.video_browser_url', null)
        ->assertJsonMissingPath('data.mitra_voucher_stage')
        ->assertJsonStructure([
            'data' => [
                'writing_guide' => [['title', 'body']],
                'registration_stage' => ['title', 'video_browser_url', 'video_hp_url'],
                'mitra_join_stage' => ['title', 'video_browser_url', 'video_hp_url'],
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
    Setting::putJsonObject(Setting::KEY_SUPPORT_REGISTRATION_STAGE, [
        'title' => 'Pendaftaran khusus',
    ]);
    Setting::putJsonObject(Setting::KEY_SUPPORT_MITRA_JOIN_STAGE, [
        'title' => 'Mitra khusus',
    ]);
    Setting::putJson(Setting::KEY_SUPPORT_TUTORIAL_VIDEOS, [
        ['title' => 'Video panduan', 'url' => 'https://www.youtube.com/watch?v=abc123XYZ'],
    ]);

    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.writing_guide.0.title', 'Langkah khusus')
        ->assertJsonPath('data.registration_stage.title', 'Pendaftaran khusus')
        ->assertJsonPath('data.mitra_join_stage.title', 'Mitra khusus')
        ->assertJsonPath('data.tutorial_videos.0.url', 'https://www.youtube.com/watch?v=abc123XYZ');
});

it('hides the mitra voucher stage from the public', function () {
    Setting::putJsonObject(Setting::KEY_SUPPORT_MITRA_VOUCHER_STAGE, [
        'title' => 'Kelola voucher rahasia',
    ]);

    $this->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonMissingPath('data.mitra_voucher_stage');

    $this->withHeader('Authorization', 'Bearer token-tidak-valid')
        ->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonMissingPath('data.mitra_voucher_stage');
});

it('shows the mitra voucher stage to a logged-in mitra', function () {
    Setting::putJsonObject(Setting::KEY_SUPPORT_MITRA_VOUCHER_STAGE, [
        'title' => 'Kelola voucher khusus',
    ]);
    $mitra = User::factory()->create(['role' => 'mitra']);
    $token = $mitra->createToken('mitra-app', ['mitra'], now()->addDays(90));

    $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
        ->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonPath('data.mitra_voucher_stage.title', 'Kelola voucher khusus');
});

it('hides the mitra voucher stage when the mitra token is expired', function () {
    Setting::putJsonObject(Setting::KEY_SUPPORT_MITRA_VOUCHER_STAGE, [
        'title' => 'Kelola voucher khusus',
    ]);
    $mitra = User::factory()->create(['role' => 'mitra']);
    $token = $mitra->createToken('mitra-app', ['mitra'], now()->subMinute());

    $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
        ->getJson('/api/support-information')
        ->assertOk()
        ->assertJsonMissingPath('data.mitra_voucher_stage');
});
