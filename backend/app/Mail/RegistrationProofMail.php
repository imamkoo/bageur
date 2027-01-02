<?php

namespace App\Mail;

use App\Models\Registration;
use App\Services\Registration\RegistrationProofQr;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Mime\Email as SymfonyEmail;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Tiket pendaftaran: kode pendaftaran + QR bukti. QR ditanam sebagai inline
 * CID (Gmail memblokir data URI) dan tetap terlampir sebagai qr.png.
 */
class RegistrationProofMail extends Mailable
{
    use Queueable, SerializesModels;

    public const QR_CID = 'qr@followtheline.id';

    public function __construct(public Registration $registration)
    {
        $this->withSymfonyMessage(function (SymfonyEmail $message): void {
            $part = (new DataPart($this->qrPng(), 'qr-inline.png', 'image/png'))
                ->asInline()
                ->setContentId(self::QR_CID);

            $message->addPart($part);
        });
    }

    public function envelope(): Envelope
    {
        $to = filled($this->registration->email) ? [(string) $this->registration->email] : [];
        $support = (string) config('mail.proof.support_email', 'support@followtheline.id');

        return new Envelope(
            to: $to,
            replyTo: [new Address($support, 'Tim '.config('app.name'))],
            subject: 'Tiket Pendaftaran '.$this->registration->registration_code,
        );
    }

    public function headers(): Headers
    {
        return new Headers(
            text: [
                'Content-Language' => 'id',
            ],
        );
    }

    public function content(): Content
    {
        $detailsUrl = config('mail.proof.site_url')
            .'/booking/details?code='.rawurlencode((string) $this->registration->registration_code);

        return new Content(
            view: 'mail.registration-proof',
            text: 'mail.registration-proof-text',
            with: [
                'brand' => config('mail.proof'),
                'detailsUrl' => $detailsUrl,
                'qrCid' => self::QR_CID,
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
