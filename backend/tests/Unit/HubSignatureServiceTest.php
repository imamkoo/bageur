<?php

use Tests\TestCase;

uses(TestCase::class);
use App\Services\Hub\HubSignatureService;

it('signs the exact request deterministically', function () {
    config(['services.hub.key_id' => 'test-key', 'services.hub.secret' => 'secret']);
    $headers = app(HubSignatureService::class)->generateHeaders('POST', '/functions/v1/sync-event', '{"x":1}', '1700000000', 'nonce');
    expect($headers['X-FTL-Key-ID'])->toBe('test-key')->and($headers['X-FTL-Timestamp'])->toBe('1700000000')->and($headers['X-FTL-Nonce'])->toBe('nonce')->and($headers['X-FTL-Signature'])->toBe(hash_hmac('sha256', "POST\n/functions/v1/sync-event\n1700000000\nnonce\n".hash('sha256', '{"x":1}'), 'secret'))->and(strlen($headers['X-FTL-Signature']))->toBe(64);
});
it('changes signature when path or body changes', function () {
    config(['services.hub.key_id' => 'k', 'services.hub.secret' => 's']);
    $service = app(HubSignatureService::class);
    expect($service->generateHeaders('POST', '/a', 'x', '1', 'n')['X-FTL-Signature'])->not->toBe($service->generateHeaders('POST', '/b', 'x', '1', 'n')['X-FTL-Signature']);
});
