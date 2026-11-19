<?php

namespace App\Modules\Billing\Contracts;

use App\Modules\Billing\Models\Invoice;
use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    /**
     * Membuat transaksi tagihan ke payment gateway resmi.
     */
    public function createCharge(Invoice $invoice, array $options = []): array;

    /**
     * Verifikasi cryptographic signature dari webhook payload payment gateway.
     */
    public function verifyWebhookSignature(Request $request): bool;

    /**
     * Mengurai payload webhook ke format status transaksi yang seragam.
     */
    public function parseWebhookPayload(Request $request): array;
}
