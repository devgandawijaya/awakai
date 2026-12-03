<?php

namespace App\Modules\Analytics\Services;

use App\Modules\Analytics\Models\AnalyticsReport;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Models\Company;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Exception;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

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
            // Render file sesuai format nyata (PDF biner, XLSX OOXML, atau CSV)
            $ext = match ($format) {
                'pdf' => 'pdf',
                'xlsx', 'excel' => 'xlsx',
                default => 'csv',
            };
            $filename = sprintf('reports/%s_%s_%s.%s', $companyId, Carbon::now()->format('Ymd_His'), $report->id, $ext);

            if ($ext === 'pdf') {
                $html = $this->renderHtmlReportContent($report, $company, $brand, $overview, $platforms, $topPosts);
                $content = $this->renderBinaryPdf($html);
                Storage::disk('local')->put($filename, $content);
            } elseif ($ext === 'xlsx') {
                $content = $this->renderXlsxReportContent($report, $company, $brand, $overview, $platforms, $topPosts);
                Storage::disk('local')->put($filename, $content);
            } else {
                $content = $this->renderCsvReportContent($report, $company, $brand, $overview, $platforms, $topPosts);
                Storage::disk('local')->put($filename, $content);
            }

            $report->update([
                'export_format' => $ext,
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
        $ext = strtolower($report->export_format ?: pathinfo((string) $report->file_path, PATHINFO_EXTENSION) ?: 'pdf');
        $filename = basename($report->file_path ?: "report_{$report->id}.{$ext}");
        $contentType = match ($ext) {
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'text/csv; charset=UTF-8',
        };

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
     * Direct streaming download untuk PDF biner asli.
     */
    public function streamDirectPdf(string $companyId, ?string $userId, array $params): StreamedResponse
    {
        $report = $this->generateReport($companyId, $userId, array_merge($params, ['export_format' => 'pdf']));
        $filename = sprintf('awakai_analytics_report_%s.pdf', Carbon::now()->format('Y_m_d'));

        return response()->streamDownload(function () use ($report) {
            echo Storage::disk('local')->get($report->file_path);
        }, $filename, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Direct streaming download untuk Excel (.xlsx) asli.
     */
    public function streamDirectExcel(string $companyId, ?string $userId, array $params): StreamedResponse
    {
        $report = $this->generateReport($companyId, $userId, array_merge($params, ['export_format' => 'xlsx']));
        $filename = sprintf('awakai_analytics_report_%s.xlsx', Carbon::now()->format('Y_m_d'));

        return response()->streamDownload(function () use ($report) {
            echo Storage::disk('local')->get($report->file_path);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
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
                    <td><strong>%s</strong><br><small style="color: #64748b;">%s &bull; %s</small></td>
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
        body { font-family: "DejaVu Sans", Helvetica, Arial, sans-serif; color: #1e293b; line-height: 1.45; margin: 0; padding: 24px; background: #fff; font-size: 12px; }
        .header-table { width: 100%; border-bottom: 2px solid #16a34a; margin-bottom: 18px; }
        .header-table td { border: none; padding: 0 0 12px 0; vertical-align: top; }
        .title { font-size: 20px; font-weight: bold; color: #0f172a; margin: 0; }
        .subtitle { font-size: 11px; color: #64748b; margin-top: 3px; }
        .badge { background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 12px; font-size: 10px; font-weight: bold; display: inline-block; }
        .kpi-table { width: 100%; border-collapse: separate; border-spacing: 8px; margin: 0 -8px 20px -8px; }
        .kpi-card { width: 25%; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px; text-align: left; vertical-align: top; }
        .kpi-label { font-size: 10px; text-transform: uppercase; color: #64748b; font-weight: bold; }
        .kpi-value { font-size: 18px; font-weight: bold; color: #0f172a; margin: 4px 0; }
        .kpi-trend { font-size: 10px; font-weight: bold; color: #16a34a; }
        table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 11px; }
        table.data-table th { background: #f1f5f9; text-align: left; padding: 8px 10px; font-weight: bold; color: #475569; border-bottom: 1px solid #cbd5e1; }
        table.data-table td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; }
        .text-right { text-align: right; }
        .font-bold { font-weight: bold; }
        .section-title { font-size: 13px; font-weight: bold; color: #0f172a; margin-bottom: 8px; }
        .footer { border-top: 1px solid #e2e8f0; padding-top: 12px; font-size: 10px; color: #94a3b8; text-align: center; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td>
                <h1 class="title">AwakAi Analytics &amp; Performance Report</h1>
                <div class="subtitle">Perusahaan: <strong>{$companyName}</strong> | Brand: <strong>{$brandName}</strong></div>
                <div class="subtitle">Periode Laporan: <strong>{$periodStart} s/d {$periodEnd}</strong></div>
            </td>
            <td style="text-align: right;">
                <span class="badge">RESMI &amp; TERVERIFIKASI</span>
                <div class="subtitle" style="margin-top: 6px;">Dibuat: {$generatedAt}</div>
            </td>
        </tr>
    </table>

    <div class="section-title">Ringkasan Eksekutif (KPI Overview)</div>
    <table class="kpi-table">
        <tr>
            <td class="kpi-card">
                <div class="kpi-label">Total Jangkauan (Reach)</div>
                <div class="kpi-value">{$this->formatNumber($totals['reach'])}</div>
                <div class="kpi-trend">Pertumbuhan {$growth['reach']}%</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Total Impresi</div>
                <div class="kpi-value">{$this->formatNumber($totals['impressions'])}</div>
                <div class="kpi-trend">Pertumbuhan {$growth['impressions']}%</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Rata-rata Engagement</div>
                <div class="kpi-value">{$totals['engagement_rate']}%</div>
                <div class="kpi-trend">Perubahan {$growth['engagement_rate']}%</div>
            </td>
            <td class="kpi-card">
                <div class="kpi-label">Total Interaksi</div>
                <div class="kpi-value">{$this->formatNumber($totals['interactions'])}</div>
                <div class="kpi-trend">Pertumbuhan {$growth['interactions']}%</div>
            </td>
        </tr>
    </table>

    <div class="section-title">Performa Berdasarkan Platform Media Sosial</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Platform</th>
                <th class="text-right">Post Terbit</th>
                <th class="text-right">Jangkauan (Reach)</th>
                <th class="text-right">Impresi</th>
                <th class="text-right">Interaksi</th>
                <th class="text-right">Engagement Rate</th>
                <th class="text-right">Share of Voice</th>
            </tr>
        </thead>
        <tbody>
            {$platformRowsHtml}
        </tbody>
    </table>

    <div class="section-title">Postingan Performa Terbaik (Top 10 Performing Posts)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 40px;">#</th>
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
        Laporan ini dihasilkan secara otomatis oleh <strong>AwakAi &mdash; AI-Powered Multi-Tenant Social Media Management Platform</strong>.<br>
        Data metrik bersumber langsung dari API resmi masing-masing platform media sosial.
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

    protected function renderBinaryPdf(string $html): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Bangun file XLSX (OOXML) biner valid menggunakan native PHP ZipArchive tanpa library ekstra.
     */
    protected function renderXlsxReportContent(AnalyticsReport $report, ?Company $company, ?Brand $brand, array $overview, array $platforms, array $topPosts): string
    {
        $totals = $overview['totals'];
        $growth = $overview['growth_percentage'];

        $rows = [
            ['Laporan Performa Media Sosial - AwakAi', '', ''],
            ['Perusahaan', $company?->name ?? 'Workspace', ''],
            ['Brand', $brand?->name ?? 'Semua Brand', ''],
            ['Periode', $report->date_start->format('Y-m-d') . ' s/d ' . $report->date_end->format('Y-m-d'), ''],
            ['Waktu Ekspor', Carbon::now()->toDateTimeString(), ''],
            [],
            ['METRIK UTAMA (KPI)', 'NILAI', 'PERTUMBUHAN (%)'],
            ['Total Jangkauan (Reach)', (int) $totals['reach'], $growth['reach'] . '%'],
            ['Total Impresi', (int) $totals['impressions'], $growth['impressions'] . '%'],
            ['Total Video Views', (int) $totals['views'], $growth['views'] . '%'],
            ['Total Interaksi', (int) $totals['interactions'], $growth['interactions'] . '%'],
            ['Rata-rata Engagement Rate (%)', (float) $totals['engagement_rate'], $growth['engagement_rate'] . '%'],
            ['Total Postingan Terbit', (int) $totals['published_posts'], '-'],
            [],
            ['REKAP PERFORMA PER PLATFORM', 'POST TERBIT', 'REACH', 'IMPRESI', 'VIEWS', 'INTERAKSI', 'ENGAGEMENT RATE (%)', 'SHARE OF VOICE (%)'],
        ];

        foreach ($platforms as $p) {
            $rows[] = [
                $p['name'],
                (int) $p['posts_count'],
                (int) $p['reach'],
                (int) $p['impressions'],
                (int) $p['views'],
                (int) $p['interactions'],
                round((float) $p['engagement_rate'], 2),
                round((float) $p['share_of_voice'], 1),
            ];
        }

        $rows[] = [];
        $rows[] = ['PERINGKAT', 'JUDUL KONTEN', 'PLATFORM', 'TANGGAL TERBIT', 'VIEWS', 'LIKES', 'COMMENTS', 'SHARES', 'REACH', 'ENGAGEMENT RATE (%)'];
        foreach ($topPosts as $idx => $post) {
            $rows[] = [
                '#' . ($idx + 1),
                $post['title'],
                ucfirst((string) $post['platform']),
                (string) $post['published_at'],
                (int) $post['views'],
                (int) $post['likes'],
                (int) $post['comments'],
                (int) $post['shares'],
                (int) $post['reach'],
                round((float) $post['engagement_rate'], 2),
            ];
        }

        $sheetRowsXml = '';
        foreach ($rows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $cellsXml = '';
            foreach (array_values($row) as $cIdx => $val) {
                $colLetter = $this->colIndexToLetter($cIdx);
                $cellRef = $colLetter . $rowNum;
                if (is_int($val) || is_float($val)) {
                    $cellsXml .= "<c r=\"{$cellRef}\"><v>{$val}</v></c>";
                } else {
                    $escaped = htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $cellsXml .= "<c r=\"{$cellRef}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
                }
            }
            $sheetRowsXml .= "<row r=\"{$rowNum}\">{$cellsXml}</row>";
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . $sheetRowsXml . '</sheetData>'
            . '</worksheet>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'awakai_xlsx_');
        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            throw new Exception('Gagal membuat arsip XLSX.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Analytics Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $binary;
    }

    protected function colIndexToLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(($index % 26) + 65) . $letter;
            $index = intdiv($index, 26) - 1;
        }
        return $letter;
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
