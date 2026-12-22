<?php

namespace App\Exceptions;

use App\Models\Registration;
use RuntimeException;

/**
 * Identitas peserta sudah terdaftar di database program ini.
 */
class DuplicateRegistrationException extends RuntimeException
{
    public function __construct(public readonly Registration $registration)
    {
        parent::__construct(self::messageFor($registration));
    }

    public static function messageFor(Registration $registration): string
    {
        $code = $registration->registration_code
            ?: ($registration->payment_order_id ?: '-');

        return match ($registration->payment_status) {
            'pending' => "Identitas ini masih terdaftar pada pendaftaran yang menunggu pembayaran (kode {$code}).",
            'success' => "Identitas ini sudah terdaftar dan lunas (kode {$code}). Satu peserta hanya boleh mendaftar satu kali.",
            default => "Identitas ini sudah terdaftar (kode {$code}, status {$registration->payment_status}). Hubungi panitia.",
        };
    }
}
