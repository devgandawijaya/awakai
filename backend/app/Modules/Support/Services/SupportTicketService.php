<?php

namespace App\Modules\Support\Services;

use App\Modules\Notification\Services\NotificationDispatcherService;
use App\Modules\Support\Models\SupportReply;
use App\Modules\Support\Models\SupportTicket;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

class SupportTicketService
{
    public function __construct(
        protected NotificationDispatcherService $notificationService
    ) {}

    /**
     * Menghasilkan nomor tiket unik (contoh: TCK-202611-0001).
     */
    public function generateTicketNumber(): string
    {
        $prefix = 'TCK-' . Carbon::now()->format('Ym');
        $lastNumber = SupportTicket::withoutGlobalScopes()
            ->where('ticket_number', 'LIKE', "{$prefix}-%")
            ->orderByDesc('ticket_number')
            ->value('ticket_number');

        $nextSeq = 1;
        if ($lastNumber && preg_match('/-(\d+)$/', $lastNumber, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        }
        $sequence = str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        return "{$prefix}-{$sequence}";
    }

    /**
     * Membuat tiket bantuan baru dari tenant.
     */
    public function createTicket(string $companyId, string $userId, array $data): SupportTicket
    {
        $ticket = SupportTicket::create([
            'company_id' => $companyId,
            'user_id' => $userId,
            'ticket_number' => $this->generateTicketNumber(),
            'subject' => $data['subject'],
            'category' => $data['category'] ?? 'general',
            'priority' => $data['priority'] ?? 'medium',
            'status' => 'open',
        ]);

        // Rekam pesan pembuka sebagai reply awal
        if (!empty($data['message'])) {
            SupportReply::create([
                'ticket_id' => $ticket->id,
                'user_id' => $userId,
                'is_staff_reply' => false,
                'message' => $data['message'],
                'attachment_urls' => $data['attachments'] ?? [],
            ]);
        }

        // Kirim notifikasi sistem
        $this->notificationService->notifyUser(
            $ticket->user,
            $companyId,
            'ticket_created',
            "Tiket Bantuan Dibuka ({$ticket->ticket_number})",
            "Tiket [{$ticket->subject}] telah diterima. Tim dukungan AwakAi akan segera merespons.",
            ['ticket_id' => $ticket->id]
        );

        return $ticket->load(['replies.user', 'company', 'user']);
    }

    /**
     * Mengirimkan balasan dalam utas tiket (baik dari tenant maupun staff).
     */
    public function replyTicket(
        string $ticketId,
        string $userId,
        string $message,
        bool $isStaff = false,
        array $attachments = []
    ): SupportReply {
        $ticket = SupportTicket::findOrFail($ticketId);

        $reply = SupportReply::create([
            'ticket_id' => $ticket->id,
            'user_id' => $userId,
            'is_staff_reply' => $isStaff,
            'message' => $message,
            'attachment_urls' => $attachments,
        ]);

        // Perbarui status tiket berdasarkan pihak yang membalas
        if ($isStaff) {
            $ticket->update(['status' => 'waiting_customer']);

            // Beri notifikasi kepada pembuat tiket (tenant)
            $this->notificationService->notifyUser(
                $ticket->user,
                $ticket->company_id,
                'ticket_replied',
                "Balasan Baru dari Tim AwakAi ({$ticket->ticket_number})",
                "Staf dukungan telah membalas tiket: {$ticket->subject}",
                ['ticket_id' => $ticket->id]
            );
        } else {
            $ticket->update(['status' => 'in_progress']);
        }

        return $reply->load('user');
    }

    /**
     * Memperbarui status penyelesaian tiket.
     */
    public function updateStatus(string $ticketId, string $status): SupportTicket
    {
        $ticket = SupportTicket::findOrFail($ticketId);
        $resolvedAt = in_array($status, ['resolved', 'closed']) ? Carbon::now() : null;

        $ticket->update([
            'status' => $status,
            'resolved_at' => $resolvedAt,
        ]);

        return $ticket;
    }

    /**
     * Daftar tiket milik perusahaan tertentu (Tenant Helpdesk).
     */
    public function getTicketsForCompany(string $companyId, array $filters): LengthAwarePaginator
    {
        $query = SupportTicket::where('company_id', $companyId)->with(['user', 'replies']);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty(trim((string) ($filters['search'] ?? '')))) {
            $term = '%' . mb_strtolower(trim((string) $filters['search'])) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(ticket_number) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(subject) LIKE ?', [$term]);
            });
        }

        return $query->orderByDesc('updated_at')->paginate($filters['per_page'] ?? 10);
    }

    /**
     * Daftar seluruh tiket di seluruh platform (Super Admin Helpdesk Desk).
     */
    public function getAllTickets(array $filters): LengthAwarePaginator
    {
        $query = SupportTicket::with(['company', 'user', 'replies']);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }
        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        if (!empty(trim((string) ($filters['search'] ?? '')))) {
            $term = '%' . mb_strtolower(trim((string) $filters['search'])) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(ticket_number) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(subject) LIKE ?', [$term]);
            });
        }

        return $query->orderByDesc('created_at')->paginate($filters['per_page'] ?? 15);
    }
}
