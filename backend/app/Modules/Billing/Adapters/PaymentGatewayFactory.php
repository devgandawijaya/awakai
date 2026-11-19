<?php

namespace App\Modules\Billing\Adapters;

use App\Modules\Billing\Contracts\PaymentGatewayInterface;
use InvalidArgumentException;

class PaymentGatewayFactory
{
    public static function make(?string $gatewayName = null): PaymentGatewayInterface
    {
        $name = strtolower(trim($gatewayName ?: env('DEFAULT_PAYMENT_GATEWAY', 'midtrans')));

        return match ($name) {
            'midtrans' => new MidtransGatewayAdapter(),
            'xendit' => new XenditGatewayAdapter(),
            'stripe' => new StripeGatewayAdapter(),
            default => throw new InvalidArgumentException("Unsupported payment gateway: [{$name}]"),
        };
    }
}
