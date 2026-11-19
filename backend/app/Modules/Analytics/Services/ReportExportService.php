<?php

namespace App\Modules\Analytics\Services;

use App\Modules\Analytics\Models\AnalyticsReport;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\Company;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportService
{
    public function __construct(
        protected AnalyticsQueryService $queryService
    ) {}

    /**
     * Membuat rekap laporan dan menyimpannya ke database dan filesystem storage.
     */
    public function generateReport(string $companyId, ?string $userId, array $params): AnalyticsReport
    {
        $dates = $this->queryService->resolveDateRange($params);
        $format = strtolower($params['export_format'] ?? $params['format'] ?? 'pdf');
        $reportType = $params['report_type'] ?? 'monthly';
        $brandId = $params['brand_id'] ?? null;

        $company = Company::find($companyId);
        $brand = $brandId ? Brand::find($brandId) : null;

        $title = $params['title'] ?? sprintf(
            'Laporan Performa Konten %s (%s s/d %s)',
            $brand ? $brand->name : ($company ? $company->name : 'Workspace'),
            Carbon::parse($dates['start'])->format('d M Y'),
            Carbon::parse($dates['end'])->format('d M Y')
        );

        // Kumpulkan dataset lengkap
        $overview = $this->queryService->getOverview($companyId, $params);
        $platforms = $this->queryService->getPlatformComparison($companyId, $params);
        $topPosts = $this->queryService->getTopPerformingPosts($companyId, $params, 10);

        // Buat record draft laporan
        $report = AnalyticsReport::create([
            'company_id' => $companyId,
            'brand_id' => $brandId,
            'user_id' => $userId,
            'title' => $title,
            'report_type' => $reportType,
            'export_format' => $format,
            'date_start' => $dates['start'],
            'date_end' => $dates['end'],
            'status' => 'generating',
            'summary_metrics' => [
                'overview' => $overview['totals'],
                'growth' => $overview['growth_percentage'],
                'platforms_count' => count($platforms),
                'top_posts_count' => count($topPosts),
            ],
        ]);

        try {
            // Render file sesuai format
            $filename = sprintf('reports/%s_%s_%s.%s', $companyId, Carbon::now()->format('Ymd_His'), $report->id, $format === 'pdf' ? 'html' : 'csv');
            
            if ($format === 'pdf') {
                $content = $this->renderHtmlReportContent($report, $company, $brand, $overview, $platforms, $topPosts);
            } else {
                $content = $this->renderCsvReportContent($report, $company, $brand, $overview, $platforms, $topPosts);
            }

            Storage::disk('local')->put($filename, $content);

            $report->update([
                'status' => 'completed',
                'file_path' => $filename,
                'file_url' => "/api/v1/analytics/reports/{$report->id}/download",
            ]);
        } catch (Exception $e) {
            $report->update([
                'status' => 'failed',
                'summary_metrics' => array_merge($report->summary_metrics ?? [], ['error' => $e->getMessage()]),
            ]);
            throw $e;
        }

        return $report;
    }

    /**
     * Unduh file laporan yang sudah tersimpan.
     */
    public function downloadReport(AnalyticsReport $report): StreamedResponse
    {
        $filename = basename($report->file_path ?: "report_{$report->id}.{$report->export_format}");
        $contentType = $report->export_format === 'pdf' ? 'text/html; charset=UTF-8' : 'text/csv; charset=UTF-8';

        return response()->streamDownload(function () use ($report) {
            if ($report->file_path && Storage::disk('local')->exists($report->file_path)) {
                echo Storage::disk('local')->get($report->file_path);
            } else {
                echo "Laporan tidak ditemukan di penyimpanan server.";
            }
        }, $filename, [
            'Content-Type' => $contentType,
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Direct streaming download untuk PDF (HTML print-optimized view).
     */
    public function streamDirectPdf(string $companyId, ?string $userId, array $params): StreamedResponse
    {
        $report = $this->generateReport($companyId, $userId, array_merge($params, ['export_format' => 'pdf']));
        $filename = sprintf('awakai_analytics_report_%s.html', Carbon::now()->format('Y_m_d'));

        return response()->streamDownload(function () use ($report) {
            echo Storage::disk('local')->get($report->file_path);
        }, $filename, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Direct streaming download untuk Excel / CSV dengan UTF-8 BOM.
     */
    public function streamDirectExcel(string $companyId, ?string $userId, array $params): StreamedResponse
    {
        $report = $this->generateReport($companyId, $userId, array_merge($params, ['export_format' => 'xlsx']));
        $filename = sprintf('awakai_analytics_report_%s.csv', Carbon::now()->format('Y_m_d'));

        return response()->streamDownload(function () use ($report) {
            echo Storage::disk('local')->get($report->file_path);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Render dokumen HTML dengan styling siap cetak / simpan ke PDF.
     */
    protected function renderHtmlReportContent(AnalyticsReport $report, ?Company $company, ?Brand $brand, array $overview, array $platforms, array $topPosts): string
    {
        $totals = $overview['totals'];
        $growth = $overview['growth_percentage'];
        $companyName = htmlspecialchars($company?->name ?? 'AwakAi Workspace');
        $brandName = htmlspecialchars($brand?->name ?? 'Semua Brand');
        $reportTitle = htmlspecialchars($report->title);
        $periodStart = Carbon::parse($report->date_start)->format('d F Y');
        $periodEnd = Carbon::parse($report->date_end)->format('d F Y');
        $generatedAt = Carbon::now()->format('d M Y, H:i T');

        $platformRowsHtml = '';
        foreach ($platforms as $p) {
            $platformRowsHtml .= sprintf(
                '<tr>
                    <td><strong>%s</strong></td>
                    <td class="text-right">%s</td>
                    <td class="text-right">%s</td>
                    <td class="text-right">%s</td>
                    <td class="text-right">%s</td>
                    <td class="text-right">%s%%</td>
                    <td class="text-right">%s%%</td>
                </tr>',
                htmlspecialchars($p['name']),
                number_format($p['posts_count']),
                number_format($p['reach']),
                number_format($p['impressions']),
                number_format($p['interactions']),
                number_format($p['engagement_rate'], 2),
                number_format($p['share_of_voice'], 1)
            );
        }

        $topPostRowsHtml = '';
        foreach ($topPosts as $idx => $post) {
            $topPostRowsHtml .= sprintf(
                '<tr>
                    <td>#%d</td>
                    <td><strong>%s</strong><br><small style="color: #64748b;">%s â€¢ %s</small></td>
                    <td class="text-right">%s</td>
                    <td class="text-right">%s</td>
                    <td class="text-right">%s</td>
                    <td class="text-right">%s</td>
                    <td class="text-right font-bold">%s%%</td>
                </tr>',
                $idx + 1,
                htmlspecialchars($post['title']),
                ucfirst($post['platform']),
                Carbon::parse($post['published_at'])->format('d M Y'),
                number_format($post['views']),
                number_format($post['likes']),
                number_format($post['comments']),
                number_format($post['shares']),
                number_format($post['engagement_rate'], 2)
            );
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{$reportTitle}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #1e293b; line-height: 1.5; margin: 0; padding: 32px; background: #fff; }
        .header { border-bottom: 2px solid #6366f1; padding-bottom: 16px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: flex-start; }
        .title { font-size: 24px; font-weight: 800; color: #0f172a; margin: 0; }
        .subtitle { font-size: 13px; color: #64748b; margin-top: 4px; }
        .badge { background: #e0e7ff; color: #4338ca; padding: 4px 10px; border-radius: 9999px; font-size: 12px; font-weight: 600; display: inline-block; }
        .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 32px; }
        .kpi-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; text-align: left; }
        .kpi-label { font-size: 12px; text-transform: uppercase; color: #64748b; font-weight: 600; }
        .kpi-value { font-size: 26px; font-weight: 800; color: #0f172a; margin: 4px 0; }
        .kpi-trend { font-size: 12px; font-weight: 600; }
        .trend-up { color: #16a34a; }
        .trend-down { color: #dc2626; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 32px; font-size: 13px; }
        th { background: #f1f5f9; text-align: left; padding: 10px 12px; font-weight: 700; color: #475569; border-bottom: 1px solid #cbd5e1; }
        td { padding: 10px 12px; border-bottom: 1px solid #e2e8f0; }
        .text-right { text-align: right; }
        .font-bold { font-weight: 700; }
        .section-title { font-size: 16px; font-weight: 700; color: #0f172a; margin-bottom: 12px; }
        .footer { border-top: 1px solid #e2e8f0; padding-top: 16px; font-size: 11px; color: #94a3b8; text-align: center; }
        @media print { body { padding: 0; } .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1 class="title">AwakAi Analytics & Performance Report</h1>
            <div class="subtitle">Perusahaan: <strong>{$companyName}</strong> | Brand: <strong>{$brandName}</strong></div>
            <div class="subtitle">Periode Laporan: <strong>{$periodStart} s/d {$periodEnd}</strong></div>
        </div>
        <div style="text-align: right;">
            <div class="badge">RESMI & TERVERIFIKASI</div>
            <div class="subtitle" style="margin-top: 6px;">Dibuat: {$generatedAt}</div>
        </div>
    </div>

    <div class="section-title">Ringkasan Eksekutif (KPI Overview)</div>
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Total Jangkauan (Reach)</div>
            <div class="kpi-value">{$this->formatNumber($totals['reach'])}</div>
            <div class="kpi-trend trend-up">Pertumbuhan {$growth['reach']}% vs periode lalu</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Impresi</div>
            <div class="kpi-value">{$this->formatNumber($totals['impressions'])}</div>
            <div class="kpi-trend trend-up">Pertumbuhan {$growth['impressions']}% vs periode lalu</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Rata-rata Engagement</div>
            <div class="kpi-value">{$totals['engagement_rate']}%</div>
            <div class="kpi-trend trend-up">Perubahan {$growth['engagement_rate']}% vs periode lalu</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Interaksi</div>
            <div class="kpi-value">{$this->formatNumber($totals['interactions'])}</div>
            <div class="kpi-trend trend-up">Pertumbuhan {$growth['interactions']}% vs periode lalu</div>
        </div>
    </div>

    <div class="section-title">Performa Berdasarkan Platform Media Sosial</div>
    <table>
        <thead>
            <tr>
                <th>Platform</th>
                <th class="text-right">Post Terbit</th>
                <th class="text-right">Jangkauan (Reach)</th>
                <th class="text-right">Impresi</th>
                <th class="text-right">Interaksi (Likes/Komen/Share)</th>
                <th class="text-right">Engagement Rate</th>
                <th class="text-right">Share of Voice</th>
            </tr>
        </thead>
        <tbody>
            {$platformRowsHtml}
        </tbody>
    </table>

    <div class="section-title">Postingan Performa Terbaik (Top 10 Performing Posts)</div>
    <table>
        <thead>
            <tr>
                <th style="width: 40px;">Peringkat</th>
                <th>Judul Konten</th>
                <th class="text-right">Views</th>
                <th class="text-right">Likes</th>
                <th class="text-right">Komentar</th>
                <th class="text-right">Shares</th>
                <th class="text-right">Engagement Rate</th>
            </tr>
        </thead>
        <tbody>
            {$topPostRowsHtml}
        </tbody>
    </table>

    <div class="footer">
        Laporan ini dihasilkan secara otomatis oleh <strong>AwakAi â€” AI-Powered Multi-Tenant Social Media Management Platform</strong>.<br>
        Data metrik bersumber langsung dari API resmi Meta Graph, YouTube Data API v3, TikTok Posting API, dan LinkedIn API.
    </div>
</body>
</html>
HTML;
    }

    /**
     * Render dokumen CSV spreadsheet dengan UTF-8 BOM.
     */
    protected function renderCsvReportContent(AnalyticsReport $report, ?Company $company, ?Brand $brand, array $overview, array $platforms, array $topPosts): string
    {
        $totals = $overview['totals'];
        $growth = $overview['growth_percentage'];

        $csv = "\xEF\xBB\xBF"; // UTF-8 BOM for Excel

        // 1. Header Ringkasan
        $csv .= "\"Laporan Performa Media Sosial - AwakAi\"\n";
        $csv .= "\"Perusahaan:\",\"" . addslashes($company?->name ?? 'Workspace') . "\"\n";
        $csv .= "\"Brand:\",\"" . addslashes($brand?->name ?? 'Semua Brand') . "\"\n";
        $csv .= "\"Periode:\",\"" . $report->date_start->format('Y-m-d') . " s/d " . $report->date_end->format('Y-m-d') . "\"\n";
        $csv .= "\"Waktu Ekspor:\",\"" . Carbon::now()->toDateTimeString() . "\"\n\n";

        // 2. Metrik Utama
        $csv .= "\"METRIK UTAMA (KPI)\",\"NILAI\",\"PERTUMBUHAN (%)\"\n";
        $csv .= "\"Total Jangkauan (Reach)\",\"" . $totals['reach'] . "\",\"" . $growth['reach'] . "%\"\n";
        $csv .= "\"Total Impresi\",\"" . $totals['impressions'] . "\",\"" . $growth['impressions'] . "%\"\n";
        $csv .= "\"Total Video Views\",\"" . $totals['views'] . "\",\"" . $growth['views'] . "%\"\n";
        $csv .= "\"Total Interaksi (Likes+Comments+Shares)\",\"" . $totals['interactions'] . "\",\"" . $growth['interactions'] . "%\"\n";
        $csv .= "\"Rata-rata Engagement Rate\",\"" . $totals['engagement_rate'] . "%\",\"" . $growth['engagement_rate'] . "%\"\n";
        $csv .= "\"Total Postingan Terbit\",\"" . $totals['published_posts'] . "\",\"-\"\n\n";

        // 3. Rekap Platform
        $csv .= "\"REKAP PERFORMA PER PLATFORM\"\n";
        $csv .= "\"Platform\",\"Post Terbit\",\"Reach\",\"Impresi\",\"Views\",\"Interaksi\",\"Engagement Rate (%)\",\"Share of Voice (%)\"\n";
        foreach ($platforms as $p) {
            $csv .= sprintf(
                "\"%s\",\"%d\",\"%d\",\"%d\",\"%d\",\"%d\",\"%.2f\",\"%.1f\"\n",
                addslashes($p['name']),
                $p['posts_count'],
                $p['reach'],
                $p['impressions'],
                $p['views'],
                $p['interactions'],
                $p['engagement_rate'],
                $p['share_of_voice']
            );
        }
        $csv .= "\n";

        // 4. Top Performing Posts
        $csv .= "\"POSTINGAN PERFORMA TERBAIK\"\n";
        $csv .= "\"Peringkat\",\"Judul Konten\",\"Platform\",\"Tanggal Terbit\",\"Views\",\"Likes\",\"Comments\",\"Shares\",\"Reach\",\"Engagement Rate (%)\"\n";
        foreach ($topPosts as $idx => $post) {
            $csv .= sprintf(
                "\"#%d\",\"%s\",\"%s\",\"%s\",\"%d\",\"%d\",\"%d\",\"%d\",\"%d\",\"%.2f\"\n",
                $idx + 1,
                addslashes($post['title']),
                ucfirst($post['platform']),
                $post['published_at'],
                $post['views'],
                $post['likes'],
                $post['comments'],
                $post['shares'],
                $post['reach'],
                $post['engagement_rate']
            );
        }

        return $csv;
    }

    protected function formatNumber(int $num): string
    {
        if ($num >= 1000000) {
            return round($num / 1000000, 1) . 'M';
        }
        if ($num >= 1000) {
            return round($num / 1000, 1) . 'K';
        }
        return number_format($num);
    }
}
