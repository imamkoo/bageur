<?php

use App\Services\WhatsApp\MetaCloudApiSender;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('whatsapp.meta.phone_number_id', '1234567890');
    config()->set('whatsapp.meta.access_token', 'token-abc');
    config()->set('whatsapp.meta.api_version', 'v21.0');
    config()->set('whatsapp.meta.timeout', 5);
});

it('sends a text message through Meta WhatsApp Cloud API', function () {
    Http::fake([
        'https://graph.facebook.com/v21.0/1234567890/messages' => Http::response([
            'messages' => [['id' => 'wamid.123']],
        ], 200),
    ]);

    (new MetaCloudApiSender)->sendText('0812-3456-7890', 'Halo peserta');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
            && $request->hasHeader('Authorization', 'Bearer token-abc')
            && $request['messaging_product'] === 'whatsapp'
            && $request['to'] === '6281234567890'
            && $request['type'] === 'text'
            && $request['text']['body'] === 'Halo peserta';
    });
});

it('uploads media then sends an image through Meta WhatsApp Cloud API', function () {
    Http::fake([
        'https://graph.facebook.com/v21.0/1234567890/media' => Http::response([
            'id' => 'media-999',
        ], 200),
        'https://graph.facebook.com/v21.0/1234567890/messages' => Http::response([
            'messages' => [['id' => 'wamid.456']],
        ], 200),
    ]);

    (new MetaCloudApiSender)->sendImage('081234567890', 'png-bytes', 'image/png', 'Bukti pendaftaran');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://graph.facebook.com/v21.0/1234567890/media'
            && str_contains($request->body(), 'messaging_product')
            && str_contains($request->body(), 'image/png');
    });

    Http::assertSent(function ($request) {
        return $request->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
            && $request['type'] === 'image'
            && $request['image']['id'] === 'media-999'
            && $request['image']['caption'] === 'Bukti pendaftaran';
    });
});

it('throws when Meta WhatsApp Cloud API is not configured', function () {
    config()->set('whatsapp.meta.access_token', '');

    expect(fn () => (new MetaCloudApiSender)->sendText('081234567890', 'Halo'))
        ->toThrow(RuntimeException::class);
});
