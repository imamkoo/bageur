<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Kunci identitas tidak didapat dalam batas tunggu: kemungkinan besar ada
 * pendaftaran lain dengan identitas sama yang sedang diproses.
 */
class RegistrationIdentityBusyException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(
            'Pendaftaran dengan identitas ini sedang diproses. Coba lagi beberapa saat lagi.',
            previous: $previous,
        );
    }
}
