<?php

namespace App\Contracts;

use App\Models\Registration;
use App\Models\VoucherOrder;

interface CreatesSnapPaymentToken
{
    public function createTokenForRegistration(Registration $registration): string;

    public function createTokenForVoucherOrder(VoucherOrder $order): string;
}
