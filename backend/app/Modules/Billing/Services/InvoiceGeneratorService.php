<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Company\Models\Company;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceGeneratorService
{
    /**
     * Menghasilkan nomor invoice berurutan (contoh: INV-202611-0001).
     */
    public function generateInvoiceNumber(): string
    {
        $prefix = 'INV-' . Carbon::now()->format('Ym');
        $lastNumber = Invoice::withoutGlobalScopes()
            ->where('invoice_number', 'LIKE', "{$prefix}-%")
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        $nextSeq = 1;
        if ($lastNumber && preg_match('/-(\d+)$/', $lastNumber, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        }
        $sequence = str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        return "{$prefix}-{$sequence}";
    }

    /**
     * Perbarui dokumen HTML invoice tersimpan setelah status berubah (mis. paid).
     */
    public function refreshInvoiceDocument(Invoice $invoice): void
    {
        $invoice->loadMissing(['company', 'subscription.plan']);
        if (!$invoice->company) {
            return;
        }

        $filename = $invoice->pdf_path ?: "invoices/{$invoice->company_id}_{$invoice->invoice_number}.html";
        $htmlContent = $this->renderInvoiceHtml($invoice, $invoice->company, $invoice->subscription);
        Storage::disk('local')->put($filename, $htmlContent);

        if ($invoice->pdf_path !== $filename) {
            $invoice->update(['pdf_path' => $filename]);
        }
    }

    /**
     * Membuat invoice baru untuk upgrade/perpanjangan langganan dengan kalkulasi PPN 11%.
     */
    public function createSubscriptionInvoice(
        Company $company,
        Subscription $subscription,
        string $billingName,
        string $billingEmail
    ): Invoice {
        $plan = $subscription->plan;
        $isYearly = $subscription->billing_cycle === 'yearly';

        $subtotal = $isYearly ? $plan->price_yearly : $plan->price_monthly;
        $taxAmount = round($subtotal * 0.11, 2); // PPN 11%
        $totalAmount = round($subtotal + $taxAmount, 2);

        $invoiceNumber = $this->generateInvoiceNumber();
        $dueDate = Carbon::now()->addDays(3);

        $lineItems = [
            [
                'description' => "Paket Langganan AwakAi - {$plan->name} (" . ($isYearly ? 'Tahunan' : 'Bulanan') . ')',
                'amount' => $subtotal,
                'quantity' => 1,
            ],
            [
                'description' => 'Pajak Pertambahan Nilai (PPN 11%)',
                'amount' => $taxAmount,
                'quantity' => 1,
            ],
        ];

        $invoice = Invoice::create([
            'company_id' => $company->id,
            'subscription_id' => $subscription->id,
            'invoice_number' => $invoiceNumber,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'currency' => 'IDR',
            'status' => 'pending',
            'billing_name' => $billingName,
            'billing_email' => $billingEmail,
            'due_date' => $dueDate,
            'items' => $lineItems,
        ]);

        // Simpan dokumen HTML invoice ke storage
        $filename = "invoices/{$company->id}_{$invoice->invoice_number}.html";
        $htmlContent = $this->renderInvoiceHtml($invoice, $company, $subscription);
        Storage::disk('local')->put($filename, $htmlContent);

        $invoice->update([
            'pdf_path' => $filename,
            'pdf_url' => "/api/v1/billing/invoices/{$invoice->id}/download",
        ]);

        return $invoice;
    }

    /**
     * Stream download file dokumen invoice.
     */
    public function downloadInvoice(Invoice $invoice): StreamedResponse
    {
        $filename = "{$invoice->invoice_number}.html";

        return response()->streamDownload(function () use ($invoice) {
            if ($invoice->pdf_path && Storage::disk('local')->exists($invoice->pdf_path)) {
                echo Storage::disk('local')->get($invoice->pdf_path);
            } else {
                echo "Dokumen invoice tidak ditemukan.";
            }
        }, $filename, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Render dokumen HTML invoice formal siap cetak.
     */
    public function renderInvoiceHtml(Invoice $invoice, Company $company, ?Subscription $subscription = null): string
    {
        $plan = $subscription?->plan;
        $itemsHtml = '';
        foreach ($invoice->items ?? [] as $item) {
            $itemsHtml .= sprintf(
                '<tr>
                    <td style="padding: 12px; border-bottom: 1px solid #e2e8f0;">%s</td>
                    <td style="padding: 12px; border-bottom: 1px solid #e2e8f0; text-align: center;">%d</td>
                    <td style="padding: 12px; border-bottom: 1px solid #e2e8f0; text-align: right;">Rp %s</td>
                </tr>',
                htmlspecialchars($item['description']),
                $item['quantity'] ?? 1,
                number_format($item['amount'], 0, ',', '.')
            );
        }

        $statusColor = $invoice->status === 'paid' ? '#16a34a' : '#d97706';
        $statusText = $invoice->status === 'paid' ? 'LUNAS (PAID)' : 'MENUNGGU PEMBAYARAN';
        $issuerName = htmlspecialchars((string) env('BILLING_COMPANY_NAME', config('app.name', 'AwakAi')));
        $issuerTaxId = env('BILLING_TAX_ID');
        $taxLineHtml = $issuerTaxId
            ? '<div style="font-size: 12px; color: #64748b;">NPWP: ' . htmlspecialchars((string) $issuerTaxId) . '</div>'
            : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Invoice {$invoice->invoice_number} - {$issuerName}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1e293b; line-height: 1.5; padding: 40px; margin: 0; background: #fff; }
        .invoice-box { max-width: 800px; margin: auto; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #4f46e5; padding-bottom: 20px; margin-bottom: 30px; }
        .logo { font-size: 26px; font-weight: 900; color: #0f172a; }
        .logo span { color: #4f46e5; }
        .invoice-title { font-size: 20px; font-weight: 800; color: #0f172a; text-align: right; }
        .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-bottom: 30px; font-size: 13px; }
        .badge { display: inline-block; padding: 6px 14px; border-radius: 9999px; font-size: 12px; font-weight: 800; color: #fff; background: {$statusColor}; margin-top: 6px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 30px; font-size: 13px; }
        th { background: #f8fafc; text-align: left; padding: 12px; border-bottom: 2px solid #cbd5e1; font-weight: 700; color: #475569; }
        .totals-table { width: 320px; margin-left: auto; margin-bottom: 40px; font-size: 13px; }
        .totals-table td { padding: 6px 12px; }
        .footer { font-size: 11px; color: #94a3b8; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 20px; }
    </style>
</head>
<body>
    <div class="invoice-box">
        <div class="header">
            <div>
                <div class="logo">Awak<span>Ai</span></div>
                <div style="font-size: 12px; color: #64748b; margin-top: 4px;">{$issuerName}</div>
                {$taxLineHtml}
            </div>
            <div>
                <div class="invoice-title">TAGIHAN RESMI</div>
                <div style="font-size: 13px; font-weight: 700; color: #334155; text-align: right;">{$invoice->invoice_number}</div>
                <div style="text-align: right;"><span class="badge">{$statusText}</span></div>
            </div>
        </div>

        <div class="meta-grid">
            <div>
                <strong style="color: #64748b; font-size: 11px; text-transform: uppercase;">Ditagihkan Kepada:</strong>
                <div style="font-size: 15px; font-weight: 800; color: #0f172a; margin-top: 4px;">{$company->name}</div>
                <div>{$invoice->billing_name}</div>
                <div style="color: #64748b;">{$invoice->billing_email}</div>
            </div>
            <div style="text-align: right;">
                <strong style="color: #64748b; font-size: 11px; text-transform: uppercase;">Detail Waktu:</strong>
                <div style="margin-top: 4px;">Tanggal Terbit: <strong>{$invoice->created_at->format('d M Y')}</strong></div>
                <div>Jatuh Tempo: <strong>{$invoice->due_date->format('d M Y')}</strong></div>
                <div>Status: <strong>{$statusText}</strong></div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Deskripsi Layanan</th>
                    <th style="text-align: center; width: 80px;">Qty</th>
                    <th style="text-align: right; width: 140px;">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                {$itemsHtml}
            </tbody>
        </table>

        <table class="totals-table">
            <tr>
                <td style="color: #64748b;">Subtotal:</td>
                <td style="text-align: right; font-weight: 600;">Rp {$this->formatMoney($invoice->subtotal)}</td>
            </tr>
            <tr>
                <td style="color: #64748b;">PPN (11%):</td>
                <td style="text-align: right; font-weight: 600;">Rp {$this->formatMoney($invoice->tax_amount)}</td>
            </tr>
            <tr style="border-top: 2px solid #e2e8f0; font-size: 15px;">
                <td style="font-weight: 800; color: #0f172a; padding-top: 10px;">Total Tagihan:</td>
                <td style="text-align: right; font-weight: 900; color: #4f46e5; padding-top: 10px;">Rp {$this->formatMoney($invoice->total_amount)}</td>
            </tr>
        </table>

        <div class="footer">
            Terima kasih atas kepercayaan Anda menggunakan <strong>AwakAi</strong>.<br>
            Invoice ini sah dan diproses secara elektronik oleh sistem penagihan resmi AwakAi.
        </div>
    </div>
</body>
</html>
HTML;
    }

    protected function formatMoney(float $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
