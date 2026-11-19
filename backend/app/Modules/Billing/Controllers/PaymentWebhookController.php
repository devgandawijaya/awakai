<?php

namespace App\Modules\Billing\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Billing\Adapters\PaymentGatewayFactory;
use App\Modules\Billing\Services\SubscriptionService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController
{
    public function __construct(
        protected SubscriptionService $subscriptionService
    ) {}

    /**
     * Endpoint publik penerima notifikasi webhook dari payment gateway resmi.
     */
    public function handle(string $gateway, Request $request): JsonResponse
    {
        Log::info("Incoming payment webhook for [{$gateway}]: " . json_encode($request->all()));

        try {
            $adapter = PaymentGatewayFactory::make($gateway);

            // Verifikasi tanda tangan kriptografis webhook
            if (!$adapter->verifyWebhookSignature($request)) {
                Log::warning("Invalid webhook signature from payment gateway: [{$gateway}]");
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid webhook signature.',
                ], 403);
            }

            // Parsing payload seragam
            $parsed = $adapter->parseWebhookPayload($request);

            if ($parsed['status'] === 'settlement' && !empty($parsed['invoice_number'])) {
                $this->subscriptionService->handlePaymentSuccess(
                    $parsed['invoice_number'],
                    $parsed['transaction_id'],
                    $gateway,
                    $parsed['payment_method'],
                    $parsed['amount'],
                    $parsed['raw']
                );
            }

            return response()->json([
                'success' => true,
                'message' => "Webhook for [{$gateway}] processed successfully.",
            ], 200);
        } catch (Exception $e) {
            Log::error("Error processing [{$gateway}] webhook: {$e->getMessage()}");
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
