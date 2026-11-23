<?php

namespace App\Modules\Support\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantTicketController
{
    public function __construct(
        protected SupportTicketService $ticketService
    ) {}

    /**
     * Daftar tiket bantuan milik perusahaan aktif.
     */
    public function index(Request $request): JsonResponse
    {
        $companyId = app('current_company_id');
        $tickets = $this->ticketService->getTicketsForCompany($companyId, $request->all());

        return ApiResponse::paginate($tickets, 'Daftar tiket bantuan perusahaan berhasil dimuat.');
    }

    /**
     * Membuat tiket bantuan baru.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'subject' => 'required|string|max:255',
            'message' => 'required|string',
            'category' => 'nullable|string|in:general,billing,technical,social_integration,ai_studio',
            'priority' => 'nullable|string|in:low,medium,high,urgent',
            'attachments' => 'nullable|array',
        ]);

        $companyId = app('current_company_id');
        $userId = $request->user()->id;

        $ticket = $this->ticketService->createTicket($companyId, $userId, $request->all());

        return ApiResponse::created($ticket, 'Tiket bantuan berhasil dibuat. Tim support akan segera merespons.');
    }

    /**
     * Menampilkan detail tiket dan seluruh utas balasan.
     */
    public function show(string $id): JsonResponse
    {
        $companyId = app('current_company_id');
        $ticket = SupportTicket::where('company_id', $companyId)
            ->where('id', $id)
            ->with(['replies.user', 'user', 'company'])
            ->first();

        if (!$ticket) {
            return ApiResponse::notFound('Tiket tidak ditemukan atau Anda tidak memiliki akses.');
        }

        return ApiResponse::success($ticket, 'Detail tiket bantuan berhasil dimuat.');
    }

    /**
     * Mengirimkan balasan dari pihak tenant.
     */
    public function reply(string $id, Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'required|string',
            'attachments' => 'nullable|array',
        ]);

        $companyId = app('current_company_id');
        $ticket = SupportTicket::where('company_id', $companyId)->where('id', $id)->first();

        if (!$ticket) {
            return ApiResponse::notFound('Tiket tidak ditemukan.');
        }

        $reply = $this->ticketService->replyTicket(
            $id,
            $request->user()->id,
            $request->input('message'),
            false, // isStaff = false
            $request->input('attachments', [])
        );

        return ApiResponse::created($reply, 'Pesan balasan Anda berhasil dikirimkan.');
    }

    /**
     * Dapatkan daftar artikel pusat bantuan dan panduan integrasi.
     */
    public function knowledgeArticles(Request $request): JsonResponse
    {
        $query = \App\Modules\Support\Models\KnowledgeArticle::where('is_published', true);

        if ($request->has('category') && $request->input('category') !== 'all') {
            $query->where('category', $request->input('category'));
        }

        $articles = $query->orderBy('display_order', 'asc')
            ->orderBy('created_at', 'desc')
            ->get();

        return ApiResponse::success($articles, 'Daftar artikel pusat bantuan berhasil dimuat.');
    }

    /**
     * Dapatkan detail satu artikel pengetahuan berdasarkan slug.
     */
    public function showArticle(string $slug): JsonResponse
    {
        $article = \App\Modules\Support\Models\KnowledgeArticle::where('slug', $slug)
            ->where('is_published', true)
            ->first();

        if (!$article) {
            return ApiResponse::notFound('Artikel tidak ditemukan.');
        }

        return ApiResponse::success($article, 'Detail artikel berhasil dimuat.');
    }
}
