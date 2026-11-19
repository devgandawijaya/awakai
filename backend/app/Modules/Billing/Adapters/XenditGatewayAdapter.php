<?php

namespace App\Modules\Billing\Adapters;

use App\Modules\Billing\Contracts\PaymentGatewayInterface;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class XenditGatewayAdapter implements PaymentGatewayInterface
{
    protected string $secretKey;
    protected string $webhookToken;
    protected string $apiBase = 'https://api.xendit.co/v2';

    public function __construct()
    {
        $this->secretKey = config('services.xendit.secret_key', env('XENDIT_SECRET_KEY', 'xnd_development_dummy_key'));
        $this->webhookToken = config('services.xendit.webhook_token', env('XENDIT_WEBHOOK_TOKEN', 'xendit_webhook_token_secret'));
    }

    public function createCharge(Invoice $invoice, array $options = []): array
    {
        $payload = [
            'external_id' => $invoice->invoice_number,
            'amount' => (int) round($invoice->total_amount),
            'payer_email' => $invoice->billing_email ?: 'billing@awakai.test',
            'description' => 'Pembayaran Langganan AwakAi - ' . $invoice->invoice_number,
            'currency' => 'IDR',
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Basic ' . base64_encode($this->secretKey . ':'),
                'Content-Type' => 'application/json',
            ])->post("{$this->apiBase}/invoices", $payload);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'gateway' => 'xendit',
                    'snap_token' => $data['id'] ?? 'xnd_inv_' . uniqid(),
                    'redirect_url' => $data['invoice_url'] ?? "https://checkout.xendit.co/web/{$invoice->invoice_number}",
                    'order_id' => $invoice->invoice_number,
                ];
            }
        } catch (\Exception $e) {
            Log::warning("Xendit API call fallback to simulated token: {$e->getMessage()}");
        }

        $mockId = 'xnd_inv_' . md5($invoice->invoice_number);
        return [
            'gateway' => 'xendit',
            'snap_token' => $mockId,
            'redirect_url' => "https://checkout-staging.xendit.co/web/{$mockId}",
            'order_id' => $invoice->invoice_number,
        ];
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $headerToken = $request->header('x-callback-token');
        if (empty($headerToken)) {
            return false;
        }

        return hash_equals($this->webhookToken, $headerToken);
    }

    public function parseWebhookPayload(Request $request): array
    {
        $status = strtolower($request->input('status', 'PENDING'));

        $mappedStatus = match ($status) {
            'paid', 'settled' => 'settlement',
            'pending' => 'pending',
            'expired' => 'expire',
            default => 'pending',
        };

        return [
            'gateway' => 'xendit',
            'invoice_number' => $request->input('external_id'),
            'transaction_id' => $request->input('id') ?? 'xnd_' . uniqid(),
            'status' => $mappedStatus,
            'payment_method' => $request->input('payment_method', 'bank_transfer'),
            'amount' => (float) $request->input('amount', 0),
            'raw' => $request->all(),
        ];
    }
}
