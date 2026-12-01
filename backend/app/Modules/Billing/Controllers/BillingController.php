<?php

namespace App\Modules\Billing\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Services\InvoiceGeneratorService;
use App\Modules\Billing\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingController
{
    public function __construct(
        protected SubscriptionService $subscriptionService,
        protected InvoiceGeneratorService $invoiceService
    ) {}

    /**
     * Daftar seluruh paket langganan SaaS yang aktif.
     */
    public function plans(): JsonResponse
    {
        $plans = Plan::where('is_active', true)
            ->orderBy('display_order', 'asc')
            ->get();

        return ApiResponse::success($plans, 'Daftar paket langganan berhasil dimuat.');
    }

    /**
     * Informasi paket dan kuota pemakaian tenant saat ini.
     */
    public function subscription(): JsonResponse
    {
        $companyId = app('current_company_id');
        $data = $this->subscriptionService->getCompanySubscription($companyId);

        return ApiResponse::success($data, 'Status langganan dan utilisasi kuota berhasil dimuat.');
    }

    /**
     * Memproses checkout upgrade / perubahan siklus penagihan paket.
     */
    public function checkout(Request $request): JsonResponse
    {
        $request->validate([
            'plan_code' => 'required|string|exists:plans,code',
            'billing_cycle' => 'required|string|in:monthly,yearly',
            'payment_gateway' => 'nullable|string|in:midtrans,xendit,stripe',
            'billing_name' => 'nullable|string|max:255',
            'billing_email' => 'nullable|email|max:255',
        ]);

        $companyId = app('current_company_id');
        $result = $this->subscriptionService->checkout($companyId, $request->all());

        return ApiResponse::success($result, 'Tagihan checkout berhasil dibuat. Silakan lanjutkan pembayaran.');
    }

    /**
     * Membatalkan langganan berbayar aktif.
     */
    public function cancel(): JsonResponse
    {
        $companyId = app('current_company_id');
        $subscription = $this->subscriptionService->cancelSubscription($companyId);

        return ApiResponse::success($subscription, 'Langganan berbayar Anda telah berhasil dibatalkan.');
    }

    /**
     * Riwayat invoice & tagihan perusahaan.
     */
    public function invoices(): JsonResponse
    {
        $companyId = app('current_company_id');
        $invoices = Invoice::where('company_id', $companyId)
            ->with('subscription.plan')
            ->orderByDesc('created_at')
            ->paginate(15);

        return ApiResponse::paginate($invoices, 'Riwayat tagihan berhasil dimuat.');
    }

    /**
     * Unduh file dokumen resmi invoice.
     */
    public function downloadInvoice(string $id): StreamedResponse|JsonResponse
    {
        $companyId = app('current_company_id');
        $invoice = Invoice::where('company_id', $companyId)->where('id', $id)->first();

        if (!$invoice) {
            return ApiResponse::notFound('Invoice tidak ditemukan atau Anda tidak memiliki akses.');
        }

        return $this->invoiceService->downloadInvoice($invoice);
    }

    /**
     * Konfirmasi pembayaran sandbox khusus environment local/testing.
     */
    public function sandboxConfirm(Request $request): JsonResponse
    {
        if (!app()->environment('local', 'testing')) {
            return ApiResponse::forbidden('Endpoint simulasi sandbox hanya tersedia di environment pengembangan.');
        }

        $request->validate([
            'invoice_number' => 'required|string',
        ]);

        $companyId = app('current_company_id');
        $invoice = Invoice::where('company_id', $companyId)
            ->where('invoice_number', $request->input('invoice_number'))
            ->firstOrFail();

        $settled = $this->subscriptionService->handlePaymentSuccess(
            invoiceNumber: $invoice->invoice_number,
            gatewayTransactionId: 'sandbox_' . uniqid(),
            gatewayName: 'sandbox',
            paymentMethod: 'sandbox_qris',
            amount: (float) $invoice->total_amount,
            raw: ['mode' => 'sandbox_confirm']
        );

        return ApiResponse::success($settled, 'Simulasi pembayaran sandbox berhasil dikonfirmasi.');
    }
}
