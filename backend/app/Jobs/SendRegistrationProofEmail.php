<?php

namespace App\Jobs;

use App\Mail\RegistrationProofMail;
use App\Models\Registration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Kirim tiket pendaftaran (kode + QR) ke email peserta lewat queue agar
 * pendaftaran tetap cepat walau server email lambat, dan dibatasi rate
 * limiter supaya tidak menabrak kuota kirim SMTP hosting.
 */
class SendRegistrationProofEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Registration $registration) {}

    /**
     * @return array<int, RateLimited>
     */
    public function middleware(): array
    {
        return [new RateLimited('registration-proof-email')];
    }

    public function handle(): void
    {
        if (filled($this->registration->email)) {
            Mail::to($this->registration->email)->send(new RegistrationProofMail($this->registration));
        }
    }
}
