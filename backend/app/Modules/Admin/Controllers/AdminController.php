<?php

namespace App\Modules\Admin\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Admin\Services\FeatureFlagService;
use App\Modules\Admin\Services\SuperAdminService;
use App\Modules\CMS\Services\CmsService;
use App\Modules\Support\Services\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController
{
    public function __construct(
        protected SuperAdminService $adminService,
        protected FeatureFlagService $flagService,
        protected SupportTicketService $ticketService,
        protected CmsService $cmsService
    ) {}

    /**
     * Metrik KPI Global Seluruh Sistem.
     */
    public function kpis(): JsonResponse
    {
        $kpis = $this->adminService->getGlobalKpis();
        return ApiResponse::success($kpis, 'Metrik KPI global berhasil dimuat.');
    }

    /**
     * Daftar seluruh perusahaan / tenant sistem.
     */
    public function companies(Request $request): JsonResponse
    {
        $companies = $this->adminService->getCompaniesList($request->all());
        return ApiResponse::paginate($companies, 'Daftar tenant berhasil dimuat.');
    }

    /**
     * Memperbarui status tenant (active, suspended).
     */
    public function updateCompanyStatus(string $id, Request $request): JsonResponse
    {
        $request->validate([
            'status' => 'required|string|in:active,suspended',
        ]);

        $company = $this->adminService->updateCompanyStatus($id, $request->input('status'));
        return ApiResponse::success($company, "Status tenant berhasil diperbarui ke [{$company->status}].");
    }

    /**
     * Override batas kuota tenant secara manual.
     */
    public function overrideCompanyQuota(string $id, Request $request): JsonResponse
    {
        $quota = $this->adminService->overrideCompanyQuota($id, $request->all());
        return ApiResponse::success($quota, 'Kuota penggunaan tenant berhasil diperbarui.');
    }

    /**
     * Monitor status kesehatan infrastruktur teknis (DB, Redis, Storage, Worker).
     */
    public function systemHealth(): JsonResponse
    {
        $health = $this->adminService->getSystemHealth();
        return ApiResponse::success($health, 'Pemeriksaan kesehatan sistem selesai.');
    }

    /**
     * Konfigurasi Client ID & Secret master platform sosial (terenkripsi AES-256).
     */
    public function updateMasterCredentials(string $platform, Request $request): JsonResponse
    {
        $request->validate([
            'client_id' => 'required|string',
            'client_secret' => 'required|string',
            'app_name' => 'nullable|string',
            'redirect_uri' => 'nullable|url',
        ]);

        $cred = $this->adminService->updateMasterCredentials($platform, $request->all());
        return ApiResponse::success([
            'platform' => $platform,
            'client_id' => $cred->client_id,
            'redirect_url' => $cred->redirect_url,
            'environment' => $cred->environment,
        ], "Kredensial master OAuth [{$platform}] berhasil diperbarui.");
    }

    /**
     * Daftar master AI Provider dan Model.
     */
    public function aiProviders(): JsonResponse
    {
        $providers = $this->adminService->getAiProviders();
        return ApiResponse::success($providers, 'Daftar master AI Provider berhasil dimuat.');
    }

    /**
     * Konfigurasi master AI Provider dan Model.
     */
    public function updateAiProvider(string $provider, Request $request): JsonResponse
    {
        $aiProvider = $this->adminService->updateAiProvider($provider, $request->all());
        return ApiResponse::success($aiProvider, "Konfigurasi AI Provider [{$provider}] berhasil diperbarui.");
    }

    /**
     * Daftar seluruh feature flags.
     */
    public function featureFlags(): JsonResponse
    {
        $flags = $this->flagService->getAllFlags();
        return ApiResponse::success($flags, 'Daftar feature flags berhasil dimuat.');
    }

    /**
     * Mengubah toggle feature flag.
     */
    public function toggleFeatureFlag(string $name, Request $request): JsonResponse
    {
        $request->validate([
            'is_globally_enabled' => 'required|boolean',
            'enabled_company_ids' => 'nullable|array',
        ]);

        $flag = $this->flagService->toggleFlag(
            $name,
            (bool) $request->input('is_globally_enabled'),
            $request->input('enabled_company_ids')
        );

        return ApiResponse::success($flag, "Status feature flag [{$name}] berhasil diperbarui.");
    }

    /**
     * Seluruh tiket bantuan lintas tenant (Helpdesk Admin Desk).
     */
    public function tickets(Request $request): JsonResponse
    {
        $tickets = $this->ticketService->getAllTickets($request->all());
        return ApiResponse::paginate($tickets, 'Daftar tiket bantuan berhasil dimuat.');
    }

    /**
     * Mengirimkan balasan staf dukungan atas tiket bantuan.
     */
    public function replyTicket(string $id, Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string',
            'attachments' => 'nullable|array',
        ]);

        $reply = $this->ticketService->replyTicket(
            $id,
            $request->user()->id,
            $request->input('message'),
            true, // isStaff = true
            $request->input('attachments', [])
        );

        return ApiResponse::created($reply, 'Balasan staf berhasil dikirimkan.');
    }

    /**
     * Mengubah status tiket (open, in_progress, resolved, closed).
     */
    public function updateTicketStatus(string $id, Request $request): JsonResponse
    {
        $request->validate([
            'status' => 'required|string|in:open,in_progress,waiting_customer,resolved,closed',
        ]);

        $ticket = $this->ticketService->updateStatus($id, $request->input('status'));
        return ApiResponse::success($ticket, "Status tiket diperbarui ke [{$ticket->status}].");
    }

    /**
     * Daftar seluruh section CMS Landing Page.
     */
    public function cmsSections(): JsonResponse
    {
        $sections = $this->cmsService->getAllSections();
        return ApiResponse::success($sections, 'Daftar section CMS berhasil dimuat.');
    }

    /**
     * Memperbarui konten section CMS Landing Page.
     */
    public function updateCmsSection(string $key, Request $request): JsonResponse
    {
        $request->validate([
            'title' => 'nullable|string',
            'content_payload' => 'required|array',
            'is_active' => 'nullable|boolean',
        ]);

        $section = $this->cmsService->updateSection($key, $request->all());
        return ApiResponse::success($section, "Section CMS [{$key}] berhasil diperbarui.");
    }

    /**
     * Platform-wide audit logs across tenants.
     */
    public function auditLogs(Request $request): JsonResponse
    {
        return ApiResponse::paginate(
            $this->adminService->getGlobalAuditLogs($request->all()),
            'Log audit global berhasil dimuat.'
        );
    }

    /**
     * Platform-wide queue and publishing job monitoring.
     */
    public function queueJobs(Request $request): JsonResponse
    {
        return ApiResponse::paginate(
            $this->adminService->getGlobalQueueJobs($request->all()),
            'Daftar antrean pekerjaan global berhasil dimuat.'
        );
    }

    /**
     * Retry a failed publishing queue job from Super Admin panel.
     */
    public function retryQueueJob(string $id): JsonResponse
    {
        $job = $this->adminService->retryQueueJob($id);
        return ApiResponse::success($job, 'Job publikasi berhasil dijadwalkan ulang.');
    }

    /**
     * Daftar konfigurasi sistem global.
     */
    public function systemSettings(): JsonResponse
    {
        return ApiResponse::success(
            $this->adminService->getSystemSettings(),
            'Pengaturan sistem global berhasil dimuat.'
        );
    }

    /**
     * Perbarui satu konfigurasi sistem global.
     */
    public function updateSystemSetting(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:128'],
            'value' => ['required'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $setting = $this->adminService->updateSystemSetting(
            $validated['key'],
            $validated['value'],
            $validated['description'] ?? null
        );

        return ApiResponse::success($setting, "Pengaturan [{$validated['key']}] berhasil diperbarui.");
    }
}
