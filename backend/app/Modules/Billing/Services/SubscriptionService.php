<?php

namespace App\Modules\Billing\Services;

use App\Modules\AI\Models\AiCredit;
use App\Modules\AI\Services\AICreditMeteringService;
use App\Modules\Billing\Adapters\PaymentGatewayFactory;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Company\Models\Company;
use App\Modules\Notification\Services\NotificationDispatcherService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SubscriptionService
{
    public function __construct(
        protected QuotaEnforcementService $quotaService,
        protected InvoiceGeneratorService $invoiceService,
        protected NotificationDispatcherService $notificationService,
        protected AICreditMeteringService $aiCreditService
    ) {}

    /**
     * Mendapatkan informasi status langganan aktif, paket, dan utilisasi kuota.
     */
    public function getCompanySubscription(string $companyId): array
    {
        $company = Company::findOrFail($companyId);
        $plan = $this->quotaService->getActivePlan($companyId);
        $usage = $this->quotaService->getUsage($companyId);

        $subscription = Subscription::where('company_id', $companyId)
            ->whereIn('status', ['active', 'trialing'])
            ->latest()
            ->first();

        $aiStatus = $this->aiCreditService->getBalance($companyId);
        $aiBalance = $aiStatus['credit_balance'];

        return [
            'plan' => [
                'id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'price_monthly' => $plan->price_monthly,
                'price_yearly' => $plan->price_yearly,
                'features' => $plan->features,
                'is_free' => $plan->isFree(),
            ],
            'subscription' => $subscription ? [
                'id' => $subscription->id,
                'status' => $subscription->status,
                'billing_cycle' => $subscription->billing_cycle,
                'starts_at' => $subscription->current_period_starts_at->toIso8601String(),
                'ends_at' => $subscription->current_period_ends_at->toIso8601String(),
                'days_remaining' => max(0, Carbon::now()->diffInDays($subscription->current_period_ends_at, false)),
                'is_active' => $subscription->isActive(),
            ] : null,
            'quotas' => [
                'brands' => [
                    'used' => $usage->used_brands,
                    'limit' => $plan->max_brands,
                    'percentage' => $plan->max_brands > 0 ? min(100, round(($usage->used_brands / $plan->max_brands) * 100)) : 0,
                ],
                'social_accounts' => [
                    'used' => $usage->used_social_accounts,
                    'limit' => $plan->max_social_accounts,
                    'percentage' => $plan->max_social_accounts > 0 ? min(100, round(($usage->used_social_accounts / $plan->max_social_accounts) * 100)) : 0,
                ],
                'team_members' => [
                    'used' => $usage->used_team_members,
                    'limit' => $plan->max_team_members,
                    'percentage' => $plan->max_team_members > 0 ? min(100, round(($usage->used_team_members / $plan->max_team_members) * 100)) : 0,
                ],
                'monthly_posts' => [
                    'used' => $usage->used_monthly_posts,
                    'limit' => $plan->monthly_post_limit,
                    'percentage' => $plan->monthly_post_limit > 0 ? min(100, round(($usage->used_monthly_posts / $plan->monthly_post_limit) * 100)) : 0,
                ],
                'storage' => [
                    'used_bytes' => $usage->used_storage_bytes,
                    'limit_bytes' => $plan->storage_limit_bytes,
                    'percentage' => $plan->storage_limit_bytes > 0 ? min(100, round(($usage->used_storage_bytes / $plan->storage_limit_bytes) * 100)) : 0,
                ],
                'ai_credits' => [
                    'balance' => $aiBalance,
                    'monthly_allowance' => $aiStatus['monthly_allowance'],
                    'has_connected_ai' => $aiStatus['has_connected_ai'],
                    'mode' => $aiStatus['mode'],
                    'active_provider' => $aiStatus['active_provider'],
                    'total_estimated_cost_usd' => $aiStatus['total_estimated_cost_usd'],
                ],
            ],
        ];
    }

    /**
     * Memproses checkout upgrade / perubahan paket langganan.
     */
    public function checkout(string $companyId, array $data): array
    {
        $planCode = $data['plan_code'] ?? 'pro';
        $billingCycle = in_array($data['billing_cycle'] ?? '', ['monthly', 'yearly']) ? $data['billing_cycle'] : 'monthly';
        $gatewayName = $data['payment_gateway'] ?? 'midtrans';

        $plan = Plan::where('code', $planCode)->firstOrFail();
        $company = Company::findOrFail($companyId);

        // Jika memilih paket Free, langsung alihkan tanpa invoice bayar
        if ($plan->isFree()) {
            return $this->downgradeToFree($company, $plan);
        }

        return DB::transaction(function () use ($company, $plan, $billingCycle, $gatewayName, $data) {
            $startsAt = Carbon::now();
            $endsAt = $billingCycle === 'yearly' ? Carbon::now()->addYear() : Carbon::now()->addMonth();

            // Batalkan checkout trialing yang belum terbayar sebelumnya agar tidak menumpuk
            Subscription::where('company_id', $company->id)
                ->where('status', 'trialing')
                ->whereHas('invoices', fn($q) => $q->where('status', 'pending'))
                ->update([
                    'status' => 'cancelled',
                    'cancelled_at' => Carbon::now(),
                ]);

            // Buat entitas langganan baru
            $subscription = Subscription::create([
                'company_id' => $company->id,
                'plan_id' => $plan->id,
                'billing_cycle' => $billingCycle,
                'status' => 'trialing',
                'current_period_starts_at' => $startsAt,
                'current_period_ends_at' => $endsAt,
                'trial_ends_at' => Carbon::now()->addDays(3),
            ]);

            $billingName = $data['billing_name'] ?? $company->name;
            $billingEmail = $data['billing_email'] ?? 'billing@' . ($company->slug ?: 'awakai') . '.com';

            // Generate invoice resmi dengan PPN 11%
            $invoice = $this->invoiceService->createSubscriptionInvoice(
                $company,
                $subscription,
                $billingName,
                $billingEmail
            );

            // Hubungi Payment Gateway Adapter
            $gateway = PaymentGatewayFactory::make($gatewayName);
            $chargeResult = $gateway->createCharge($invoice, $data);

            // Buat record pembayaran draft
            Payment::create([
                'invoice_id' => $invoice->id,
                'company_id' => $company->id,
                'gateway_name' => $gatewayName,
                'payment_method' => $data['payment_method'] ?? 'qris',
                'external_transaction_id' => $chargeResult['order_id'] ?? null,
                'amount' => $invoice->total_amount,
                'status' => 'pending',
                'raw_gateway_response' => $chargeResult,
            ]);

            return [
                'invoice_number' => $invoice->invoice_number,
                'amount' => $invoice->total_amount,
                'subtotal' => $invoice->subtotal,
                'tax_amount' => $invoice->tax_amount,
                'snap_token' => $chargeResult['snap_token'] ?? null,
                'redirect_url' => $chargeResult['redirect_url'] ?? null,
                'payment_gateway' => $gatewayName,
            ];
        });
    }

    /**
     * Menangani konfirmasi pembayaran berhasil dari webhook payment gateway.
     */
    public function handlePaymentSuccess(
        string $invoiceNumber,
        string $gatewayTransactionId,
        string $gatewayName,
        ?string $paymentMethod,
        float $amount,
        array $raw
    ): Invoice {
        return DB::transaction(function () use (
            $invoiceNumber,
            $gatewayTransactionId,
            $gatewayName,
            $paymentMethod,
            $amount,
            $raw
        ) {
            $invoice = Invoice::where('invoice_number', $invoiceNumber)->firstOrFail();

            if ($invoice->isPaid()) {
                return $invoice; // Idempotency check
            }

            // Tandai invoice LUNAS & perbarui dokumen HTML invoice
            $invoice->update([
                'status' => 'paid',
                'paid_at' => Carbon::now(),
            ]);
            $this->invoiceService->refreshInvoiceDocument($invoice);

            // Simpan / update record pembayaran settlement
            Payment::updateOrCreate(
                [
                    'invoice_id' => $invoice->id,
                ],
                [
                    'company_id' => $invoice->company_id,
                    'gateway_name' => $gatewayName,
                    'payment_method' => $paymentMethod ?: 'online_payment',
                    'external_transaction_id' => $gatewayTransactionId,
                    'amount' => $amount > 0 ? $amount : $invoice->total_amount,
                    'status' => 'settlement',
                    'raw_gateway_response' => $raw,
                    'completed_at' => Carbon::now(),
                ]
            );

            // Aktifkan paket langganan
            $subscription = $invoice->subscription;
            if ($subscription) {
                $isYearly = $subscription->billing_cycle === 'yearly';
                $subscription->update([
                    'status' => 'active',
                    'current_period_starts_at' => Carbon::now(),
                    'current_period_ends_at' => $isYearly ? Carbon::now()->addYear() : Carbon::now()->addMonth(),
                    'trial_ends_at' => null,
                ]);

                // Tambahkan kuota kredit AI dari paket yang dibeli
                $plan = $subscription->plan;
                if ($plan && $plan->monthly_ai_credits > 0) {
                    $aiCredit = AiCredit::firstOrCreate(
                        ['company_id' => $invoice->company_id],
                        ['credit_balance' => 0]
                    );
                    $aiCredit->increment('credit_balance', $plan->monthly_ai_credits);
                }
            }

            // Beri notifikasi ke pemilik tenant
            $this->notificationService->notifyTeamByRole(
                $invoice->company_id,
                ['owner', 'admin', 'company_owner', 'company_admin'],
                'subscription_paid',
                'Pembayaran Berhasil! Paket Diaktifkan',
                "Tagihan {$invoice->invoice_number} senilai Rp " . number_format($invoice->total_amount, 0, ',', '.') . " telah lunas. Kuota paket dan AI Credits Anda kini aktif.",
                ['invoice_id' => $invoice->id, 'invoice_number' => $invoice->invoice_number]
            );

            Log::info("Payment settled for invoice {$invoiceNumber} via {$gatewayName}");

            return $invoice;
        });
    }

    /**
     * Membatalkan langganan berbayar dan mengembalikan status ke cancelled.
     */
    public function cancelSubscription(string $companyId): Subscription
    {
        $subscription = Subscription::where('company_id', $companyId)
            ->whereIn('status', ['active', 'trialing'])
            ->latest()
            ->firstOrFail();

        $subscription->update([
            'status' => 'cancelled',
            'cancelled_at' => Carbon::now(),
        ]);

        $this->notificationService->notifyTeamByRole(
            $companyId,
            ['owner', 'admin', 'company_owner'],
            'subscription_cancelled',
            'Langganan Dibatalkan',
            'Paket langganan berbayar Anda telah dibatalkan. Akses fitur lanjutan tetap aktif hingga akhir periode berjalan.',
            ['subscription_id' => $subscription->id]
        );

        return $subscription;
    }

    protected function downgradeToFree(Company $company, Plan $freePlan): array
    {
        Subscription::where('company_id', $company->id)->update(['status' => 'cancelled']);

        $sub = Subscription::create([
            'company_id' => $company->id,
            'plan_id' => $freePlan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'current_period_starts_at' => Carbon::now(),
            'current_period_ends_at' => Carbon::now()->addYears(10),
        ]);

        return [
            'invoice_number' => 'FREE-TIER',
            'amount' => 0,
            'subtotal' => 0,
            'tax_amount' => 0,
            'snap_token' => null,
            'redirect_url' => null,
            'payment_gateway' => 'none',
        ];
    }
}
