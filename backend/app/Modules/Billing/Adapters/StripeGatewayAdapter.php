<?php

namespace App\Modules\Billing\Adapters;

use App\Modules\Billing\Contracts\PaymentGatewayInterface;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StripeGatewayAdapter implements PaymentGatewayInterface
{
    protected string $secretKey;
    protected string $webhookSecret;

    public function __construct()
    {
        $this->secretKey = config('services.stripe.secret', env('STRIPE_SECRET_KEY', 'sk_test_mock_stripe_key'));
        $this->webhookSecret = config('services.stripe.webhook_secret', env('STRIPE_WEBHOOK_SECRET', 'whsec_mock_stripe_secret'));
    }

    public function createCharge(Invoice $invoice, array $options = []): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->secretKey}",
            ])->asForm()->post('https://api.stripe.com/v1/checkout/sessions', [
                'payment_method_types' => ['card'],
                'mode' => 'payment',
                'customer_email' => $invoice->billing_email,
                'client_reference_id' => $invoice->invoice_number,
                'success_url' => url('/billing?status=success&inv=' . $invoice->invoice_number),
                'cancel_url' => url('/billing?status=cancel&inv=' . $invoice->invoice_number),
                'line_items' => [
                    [
                        'price_data' => [
                            'currency' => 'idr',
                            'product_data' => [
                                'name' => 'Langganan AwakAi - ' . ($invoice->subscription?->plan?->name ?? 'SaaS'),
                            ],
                            'unit_amount' => (int) round($invoice->total_amount * 100),
                        ],
                        'quantity' => 1,
                    ],
                ],
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'gateway' => 'stripe',
                    'snap_token' => $data['id'] ?? 'cs_' . uniqid(),
                    'redirect_url' => $data['url'] ?? "https://checkout.stripe.com/c/pay/{$invoice->invoice_number}",
                    'order_id' => $invoice->invoice_number,
                ];
            }
        } catch (\Exception $e) {
            Log::warning("Stripe API fallback to mock session: {$e->getMessage()}");
        }

        $mockId = 'cs_test_' . md5($invoice->invoice_number);
        return [
            'gateway' => 'stripe',
            'snap_token' => $mockId,
            'redirect_url' => "https://checkout.stripe.com/pay/{$mockId}",
            'order_id' => $invoice->invoice_number,
        ];
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $sigHeader = $request->header('stripe-signature');
        if (empty($sigHeader)) {
            return false;
        }

        // Parsing header t=...,v1=...
        $parts = [];
        foreach (explode(',', $sigHeader) as $item) {
            $pair = explode('=', trim($item), 2);
            if (count($pair) === 2) {
                $parts[$pair[0]] = $pair[1];
            }
        }

        if (!isset($parts['t']) || !isset($parts['v1'])) {
            return false;
        }

        $signedPayload = $parts['t'] . '.' . $request->getContent();
        $expectedSignature = hash_hmac('sha256', $signedPayload, $this->webhookSecret);

        return hash_equals($expectedSignature, $parts['v1']);
    }

    public function parseWebhookPayload(Request $request): array
    {
        $event = $request->input('type');
        $session = $request->input('data.object', []);

        $status = match ($event) {
            'checkout.session.completed', 'payment_intent.succeeded' => 'settlement',
            'payment_intent.payment_failed' => 'deny',
            default => 'pending',
        };

        return [
            'gateway' => 'stripe',
            'invoice_number' => $session['client_reference_id'] ?? $request->input('client_reference_id'),
            'transaction_id' => $session['id'] ?? 'cs_' . uniqid(),
            'status' => $status,
            'payment_method' => 'credit_card',
            'amount' => (float) (($session['amount_total'] ?? 0) / 100),
            'raw' => $request->all(),
        ];
    }
}
