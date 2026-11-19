<?php

namespace App\Modules\Billing\Adapters;

use App\Modules\Billing\Contracts\PaymentGatewayInterface;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MidtransGatewayAdapter implements PaymentGatewayInterface
{
    protected string $serverKey;
    protected string $clientKey;
    protected bool $isProduction;
    protected string $snapApiBase;

    public function __construct()
    {
        $this->serverKey = config('services.midtrans.server_key', env('MIDTRANS_SERVER_KEY', 'SB-Mid-server-demo-key-12345'));
        $this->clientKey = config('services.midtrans.client_key', env('MIDTRANS_CLIENT_KEY', 'SB-Mid-client-demo-key-12345'));
        $this->isProduction = (bool) env('MIDTRANS_IS_PRODUCTION', false);
        $this->snapApiBase = $this->isProduction
            ? 'https://app.midtrans.com/snap/v1'
            : 'https://app.sandbox.midtrans.com/snap/v1';
    }

    public function createCharge(Invoice $invoice, array $options = []): array
    {
        $payload = [
            'transaction_details' => [
                'order_id' => $invoice->invoice_number,
                'gross_amount' => (int) round($invoice->total_amount),
            ],
            'customer_details' => [
                'first_name' => $invoice->billing_name ?: 'AwakAi Subscriber',
                'email' => $invoice->billing_email ?: 'billing@awakai.test',
            ],
            'item_details' => [
                [
                    'id' => $invoice->subscription?->plan?->code ?? 'plan_subscription',
                    'price' => (int) round($invoice->subtotal),
                    'quantity' => 1,
                    'name' => 'Langganan ' . ($invoice->subscription?->plan?->name ?? 'AwakAi SaaS'),
                ],
            ],
        ];

        // Tambahkan PPN jika ada
        if ($invoice->tax_amount > 0) {
            $payload['item_details'][] = [
                'id' => 'tax_ppn_11',
                'price' => (int) round($invoice->tax_amount),
                'quantity' => 1,
                'name' => 'PPN 11%',
            ];
        }

        try {
            $authHeader = 'Basic ' . base64_encode($this->serverKey . ':');
            $response = Http::withHeaders([
                'Authorization' => $authHeader,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->post("{$this->snapApiBase}/transactions", $payload);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'gateway' => 'midtrans',
                    'snap_token' => $data['token'] ?? 'snap-token-' . uniqid(),
                    'redirect_url' => $data['redirect_url'] ?? "https://app.sandbox.midtrans.com/snap/v2/vtweb/{$invoice->invoice_number}",
                    'order_id' => $invoice->invoice_number,
                ];
            }
        } catch (\Exception $e) {
            Log::warning("Midtrans API call fallback to simulated token: {$e->getMessage()}");
        }

        // Fallback untuk local sandbox testing tanpa credential live
        $mockToken = 'midtrans_snap_token_' . md5($invoice->invoice_number);
        return [
            'gateway' => 'midtrans',
            'snap_token' => $mockToken,
            'redirect_url' => "https://app.sandbox.midtrans.com/snap/v2/vtweb/{$mockToken}",
            'order_id' => $invoice->invoice_number,
        ];
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $orderId = (string) $request->input('order_id');
        $statusCode = (string) $request->input('status_code');
        $grossAmount = (string) $request->input('gross_amount');
        $signatureKey = (string) $request->input('signature_key');

        if (empty($signatureKey)) {
            return false;
        }

        $expectedSignature = hash('sha512', $orderId . $statusCode . $grossAmount . $this->serverKey);

        return hash_equals($expectedSignature, $signatureKey);
    }

    public function parseWebhookPayload(Request $request): array
    {
        $status = strtolower($request->input('transaction_status', 'pending'));
        $fraud = strtolower($request->input('fraud_status', 'accept'));

        $mappedStatus = match ($status) {
            'capture' => ($fraud === 'challenge') ? 'pending' : 'settlement',
            'settlement' => 'settlement',
            'pending' => 'pending',
            'deny' => 'deny',
            'expire' => 'expire',
            'cancel' => 'cancel',
            default => 'pending',
        };

        return [
            'gateway' => 'midtrans',
            'invoice_number' => $request->input('order_id'),
            'transaction_id' => $request->input('transaction_id') ?? 'trx_' . uniqid(),
            'status' => $mappedStatus,
            'payment_method' => $request->input('payment_type', 'qris'),
            'amount' => (float) $request->input('gross_amount', 0),
            'raw' => $request->all(),
        ];
    }
}
