<?php

namespace App\Modules\Analytics\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\AI\Services\AIRouterService;
use App\Modules\Analytics\Models\AnalyticsReport;
use App\Modules\Analytics\Services\AnalyticsQueryService;
use App\Modules\Analytics\Services\MetricsSyncService;
use App\Modules\Analytics\Services\ReportExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController
{
    public function __construct(
        protected AnalyticsQueryService $queryService,
        protected MetricsSyncService $syncService,
        protected ReportExportService $exportService
    ) {}

    /**
     * Ringkasan performa (KPI Overview) & persentase pertumbuhan.
     */
    public function overview(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $data = $this->queryService->getOverview($companyId, $request->all());

        return ApiResponse::success($data, 'Ringkasan metrik analitik berhasil dimuat.');
    }

    /**
     * Perbandingan performa antar platform media sosial.
     */
    public function platforms(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $data = $this->queryService->getPlatformComparison($companyId, $request->all());

        return ApiResponse::success($data, 'Data performa per-platform berhasil dimuat.');
    }

    /**
     * Deret tren metrik harian (Time-Series) untuk visual chart.
     */
    public function timeSeries(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $data = $this->queryService->getTimeSeries($companyId, $request->all());

        return ApiResponse::success($data, 'Data tren time-series analitik berhasil dimuat.');
    }

    /**
     * Daftar postingan performa terbaik (Top Performing Posts).
     */
    public function topPosts(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $limit = (int) $request->input('limit', 5);
        $data = $this->queryService->getTopPerformingPosts($companyId, $request->all(), $limit);

        return ApiResponse::success($data, 'Daftar konten performa terbaik berhasil dimuat.');
    }

    /**
     * Riwayat laporan analitik yang pernah di-generate.
     */
    public function reports(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $reports = AnalyticsReport::query()
            ->where('company_id', $companyId)
            ->with(['brand', 'user'])
            ->orderByDesc('created_at')
            ->paginate(15);

        return ApiResponse::paginate($reports, 'Riwayat laporan analitik berhasil dimuat.');
    }

    /**
     * Trigger pembuatan laporan analitik baru.
     */
    public function generateReport(Request $request): JsonResponse
    {
        $request->validate([
            'export_format' => 'nullable|string|in:pdf,xlsx,csv',
            'report_type' => 'nullable|string|in:daily,weekly,monthly,custom',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'brand_id' => 'nullable|uuid',
            'title' => 'nullable|string|max:255',
        ]);

        $companyId = app('current_company_id');
        $userId = $request->user()?->id;

        $report = $this->exportService->generateReport($companyId, $userId, $request->all());

        return ApiResponse::created($report, 'Laporan analitik berhasil dibuat.');
    }

    /**
     * Unduh file laporan yang sudah tersimpan.
     */
    public function downloadReport(string $id, Request $request): StreamedResponse|JsonResponse
    {
        $companyId = app('current_company_id');
        $report = AnalyticsReport::where('company_id', $companyId)->where('id', $id)->first();

        if (!$report) {
            return ApiResponse::notFound('Laporan tidak ditemukan atau Anda tidak memiliki akses.');
        }

        return $this->exportService->downloadReport($report);
    }

    /**
     * Direct streaming download laporan format PDF (HTML view).
     */
    public function exportPdf(Request $request): StreamedResponse
    {
        $companyId = app('current_company_id');
        $userId = $request->user()?->id;

        return $this->exportService->streamDirectPdf($companyId, $userId, $request->all());
    }

    /**
     * Direct streaming download laporan format Excel / CSV.
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $companyId = app('current_company_id');
        $userId = $request->user()?->id;

        return $this->exportService->streamDirectExcel($companyId, $userId, $request->all());
    }

    /**
     * Trigger manual sinkronisasi metrik dari API platform resmi.
     */
    public function syncNow(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $result = $this->syncService->syncRecentPosts($companyId);

        return ApiResponse::success($result, 'Sinkronisasi metrik dari platform resmi selesai.');
    }

    public function accounts(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        return ApiResponse::success(
            $this->queryService->getAccountComparison($companyId, $request->all()),
            'Perbandingan performa akun sosial berhasil dimuat.'
        );
    }

    public function aiInsights(Request $request, AIRouterService $aiRouter): JsonResponse
    {
        $companyId = app('current_company_id');
        $overview = $this->queryService->getOverview($companyId, $request->all());
        $platforms = $this->queryService->getPlatformComparison($companyId, $request->all());

        $payloadJson = json_encode(['overview' => $overview, 'platforms' => $platforms], JSON_UNESCAPED_UNICODE);
        $prompt = "Analisis data metrik aktual berikut tanpa mengarang angka baru. Pisahkan temuan berbasis data dan rekomendasi/asumsi. Data:\n{$payloadJson}\n\nKembalikan JSON: {\"summary\": \"...\", \"key_findings\": [\"...\"], \"recommendations\": [\"...\"], \"data_limitations\": \"...\"}";

        try {
            $exec = $aiRouter->execute(
                companyId: $companyId,
                userId: $request->user()->id,
                featureType: 'analytics_insights',
                systemInstruction: 'Anda adalah Senior Social Media Data Analyst yang jujur dan ketat terhadap validitas data.',
                userPrompt: $prompt,
                requireJson: true
            );

            return ApiResponse::success([
                'insights' => $exec['result']->structuredData ?? ['summary' => $exec['result']->rawText],
                'based_on_period' => $overview['period'],
                'has_real_data' => $overview['has_real_data'],
            ], 'Insight analitik AI berhasil dihasilkan.');
        } catch (\Exception $e) {
            return ApiResponse::error($e->getMessage(), null, 400);
        }
    }
}
