<?php

use App\Mail\SupportComplaintMail;
use App\Models\SupportComplaint;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config([
        'support.complaint_recipient' => 'support@followtheline.id',
    ]);
});

test('support complaint endpoint stores the complaint and emails the support address', function () {
    Mail::fake();

    $this->postJson('/api/support-complaints', [
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'category' => 'payment',
        'registration_code' => 'J500-AB123',
        'message' => 'Pembayaran saya sudah terkirim tetapi status masih pending.',
    ])
        ->assertCreated()
        ->assertJsonPath('success', true);

    expect(SupportComplaint::query()->count())->toBe(1);
    expect(SupportComplaint::query()->first()->category)->toBe('payment');

    Mail::assertSent(SupportComplaintMail::class, function (SupportComplaintMail $mail) {
        return collect($mail->envelope()->to)->contains(
            fn (Address $address) => $address->address === 'support@followtheline.id'
        );
    });
});

test('support complaint endpoint validates required fields and category', function () {
    Mail::fake();

    $this->postJson('/api/support-complaints', [
        'name' => '',
        'email' => 'bukan-email',
        'category' => 'kecurigaan',
        'message' => '',
    ])
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonStructure(['errors' => ['name', 'email', 'category', 'message']]);

    Mail::assertNothingSent();
});

test('support complaint endpoint accepts minimal payload without registration code', function () {
    Mail::fake();

    $this->postJson('/api/support-complaints', [
        'name' => 'Siti Aminah',
        'email' => 'siti@example.com',
        'category' => 'registration',
        'message' => 'Saya tidak menemukan kode pendaftaran di email saya.',
    ])
        ->assertCreated()
        ->assertJsonPath('success', true);

    $complaint = SupportComplaint::query()->firstOrFail();
    expect($complaint->registration_code)->toBeNull();
});

test('support complaint endpoint rejects payloads longer than allowed', function () {
    Mail::fake();

    $this->postJson('/api/support-complaints', [
        'name' => str_repeat('A', 101),
        'email' => 'a@example.com',
        'category' => 'other',
        'message' => str_repeat('B', 2001),
    ])
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

test('support complaint is still stored when email delivery fails', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP tidak tersedia'));

    $this->postJson('/api/support-complaints', [
        'name' => 'Rina',
        'email' => 'rina@example.com',
        'category' => 'data',
        'message' => 'Mohon perbarui data pribadi saya.',
    ])
        ->assertCreated()
        ->assertJsonPath('success', true);

    expect(SupportComplaint::query()->count())->toBe(1);
});

test('support complaint endpoint is rate limited per client', function () {
    Mail::fake();

    $payload = [
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'category' => 'other',
        'message' => 'Percobaan berulang.',
    ];

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/support-complaints', $payload)->assertCreated();
    }

    $this->postJson('/api/support-complaints', $payload)->assertStatus(429);
    expect(SupportComplaint::query()->count())->toBe(5);
});
