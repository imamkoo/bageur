<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        if (empty(getenv('APP_KEY'))) {
            $_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
            putenv('APP_KEY='.$_ENV['APP_KEY']);
        }

        parent::setUp();

        // Jangan biarkan test melakukan HTTP nyata (mis. hub outbox sync).
        // Test yang memang perlu HTTP harus pasang Http::fake() sendiri;
        // bila ada yang lupa, bentrok langsung (bukan connection refused/502).
        Http::preventStrayRequests();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
