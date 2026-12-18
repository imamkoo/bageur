<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Percobaan membuat sesi pembayaran ditolak dengan alasan yang aman
 * ditampilkan ke pendaftar (status HTTP mengikuti jenis penolakan).
 */
final class PaymentAttemptBlockedException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $httpStatus = 422,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
