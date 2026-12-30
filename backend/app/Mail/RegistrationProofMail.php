<?php

namespace App\Mail;

use App\Models\Registration;
use App\Services\Registration\RegistrationProofQr;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tiket pendaftaran: kode pendaftaran + QR bukti (inline di body, dan
 * terlampir sebagai qr.png untuk klien email yang memblokir gambar).
 */
class RegistrationProofMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Registration $registration) {}

    public function envelope(): Envelope
    {
        $to = filled($this->registration->email) ? [(string) $this->registration->email] : [];

        return new Envelope(
            to: $to,
            subject: 'Tiket Pendaftaran '.$this->registration->registration_code,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.registration-proof',
            with: [
                'qrDataUrl' => 'data:image/png;base64,'.base64_encode($this->qrPng()),
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->qrPng(), 'qr.png')
                ->withMime('image/png'),
        ];
    }

    private function qrPng(): string
    {
        return app(RegistrationProofQr::class)->png((string) $this->registration->registration_code);
    }
}
