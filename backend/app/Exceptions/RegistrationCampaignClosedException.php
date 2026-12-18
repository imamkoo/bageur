<?php

namespace App\Exceptions;

use InvalidArgumentException;

class RegistrationCampaignClosedException extends InvalidArgumentException
{
    public static function make(): self
    {
        return new self('Pendaftaran telah ditutup. Silakan kembali saat pendaftaran dibuka.');
    }
}
