<?php

namespace App\Providers;

use App\Contracts\CreatesSnapPaymentToken;
use App\Services\Midtrans\SnapTokenService;
use App\Services\WhatsApp\GreenApiSender;
use App\Services\WhatsApp\MetaCloudApiSender;
use App\Services\WhatsApp\WhatsAppSender;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CreatesSnapPaymentToken::class, SnapTokenService::class);
        $this->app->singleton(WhatsAppSender::class, function (): WhatsAppSender {
            $driver = strtolower(trim((string) config('whatsapp.driver', 'green_api')));

            return $driver === 'meta'
                ? new MetaCloudApiSender
                : $this->app->make(GreenApiSender::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('registration-proof-email', fn () => Limit::perMinute(
            (int) config('whatsapp.proof_email.throttle_per_minute', 60)
        ));

        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
