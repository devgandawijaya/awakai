<?php

namespace App\Modules\Approval\Services;

use App\Modules\Approval\Models\ApprovalHistory;
use App\Modules\Approval\Models\ApprovalStep;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ContentApproval;
use App\Modules\Auth\Models\User;
use App\Modules\Company\Services\CompanyService;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Notification\Services\NotificationDispatcherService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class ApprovalWorkflowService
{
    public function __construct(
        protected NotificationDispatcherService $notificationDispatcher
    ) {}

    /**
     * Submit a draft content post for review and approval.
     */
    public function submitForApproval(ContentPost $post, User $creator, ?string $comments = null): ContentApproval
    {
        if (in_array($post->status, ['approved', 'publishing', 'published'])) {
            throw new Exception("Konten berstatus [{$post->status}] tidak dapat diajukan persetujuan ulang.");
        }

        $post->update(['status' => 'pending_approval']);

        // Resolve or create default approval workflow for company/brand
        $workflow = ApprovalWorkflow::firstOrCreate(
            ['company_id' => $post->company_id, 'brand_id' => $post->brand_id],
            ['name' => 'Alur Persetujuan Standar', 'is_active' => true]
        );

        $firstStep = ApprovalStep::firstOrCreate(
            ['workflow_id' => $workflow->id, 'step_order' => 1],
            ['step_name' => 'Manager Review', 'required_role' => 'manager']
        );

        $approval = ContentApproval::updateOrCreate(
            ['post_id' => $post->id],
            [
                'current_step_id' => $firstStep->id,
                'approval_status' => 'pending',
                'revision_notes' => null,
                'reviewed_at' => null,
            ]
        );

        ApprovalHistory::create([
            'content_approval_id' => $approval->id,
            'actor_user_id' => $creator->id,
            'action' => 'submitted',
            'comments' => $comments ?: 'Konten diajukan untuk proses peninjauan.',
        ]);

        // Send notifications to Managers/Admins/Owners
        $this->notificationDispatcher->notifyTeamByRole(
            companyId: $post->company_id,
            roles: ['company_owner', 'company_admin', 'manager'],
            type: 'post_submitted',
            title: 'Persetujuan Konten Baru Diminta',
            message: "Kreator {$creator->name} telah mengajukan konten [{$post->title}] untuk ditinjau.",
            actionData: ['post_id' => $post->id, 'url' => "/dashboard?tab=approvals"]
        );

        return $approval->load(['post.variants', 'currentStep', 'histories.actor']);
    }

    /**
     * Review decision by an authorized reviewer (approve, request_revision, reject).
     */
    public function reviewPost(ContentPost $post, User $reviewer, string $action, ?string $notes = null): ContentApproval
    {
        if (!in_array($action, ['approved', 'revision_requested', 'rejected'])) {
            throw new Exception("Aksi review tidak valid: [{$action}].");
        }

        $approval = ContentApproval::where('post_id', $post->id)->firstOrFail();

        if (in_array($approval->approval_status, ['approved', 'rejected'])) {
            throw new Exception("Konten sudah berstatus [{$approval->approval_status}] dan tidak dapat ditinjau ulang.");
        }

        // Pastikan reviewer memiliki peran yang berwenang (atau super admin)
        if (!$reviewer->isSuperAdmin()) {
            $requiredRole = $approval->currentStep?->required_role;
            $allowedRoles = array_values(array_unique(array_filter([
                'company_owner',
                'company_admin',
                'manager',
                $requiredRole,
            ])));

            $hasAuthorizedRole = false;
            foreach ($allowedRoles as $roleName) {
                if ($reviewer->hasRole($roleName, $post->company_id)) {
                    $hasAuthorizedRole = true;
                    break;
                }
            }

            // Fallback: bila tenant tidak memiliki record user_roles sama sekali, cek izin via hasPermissionOrRole
            if (!$hasAuthorizedRole && !$reviewer->hasPermissionOrRole('approval.action', $post->company_id)) {
                throw new Exception('Anda tidak memiliki wewenang untuk meninjau persetujuan konten ini.');
            }
        }

        return DB::transaction(function () use ($post, $reviewer, $approval, $action, $notes) {
            $creator = $post->author;

            if ($action === 'approved') {
                // Check if there is a next approval step in workflow
                $currentStep = $approval->currentStep;
                $nextStep = null;

                if ($currentStep) {
                    $nextStep = ApprovalStep::where('workflow_id', $currentStep->workflow_id)
                        ->where('step_order', '>', $currentStep->step_order)
                        ->orderBy('step_order', 'asc')
                        ->first();
                }

                if ($nextStep) {
                    // Advance to next approval level
                    $approval->update([
                        'current_step_id' => $nextStep->id,
                        'approval_status' => 'pending',
                        'reviewed_at' => Carbon::now(),
                        'reviewer_user_id' => $reviewer->id,
                        'revision_notes' => $notes,
                    ]);

                    $this->notificationDispatcher->notifyTeamByRole(
                        companyId: $post->company_id,
                        roles: array_values(array_unique(array_filter([$nextStep->required_role, 'company_owner', 'company_admin']))),
                        type: 'post_submitted',
                        title: "Level 2: {$nextStep->step_name}",
                        message: "Konten [{$post->title}] telah disetujui tahap 1 oleh {$reviewer->name} dan menunggu persetujuan tingkat lanjut.",
                        actionData: ['post_id' => $post->id, 'url' => "/dashboard?tab=approvals"]
                    );
                } else {
                    // Final Approval reached!
                    $targetPostStatus = ($post->scheduled_at && Carbon::parse($post->scheduled_at)->isFuture())
                        ? 'scheduled'
                        : 'approved';

                    $post->update(['status' => $targetPostStatus]);

                    $approval->update([
                        'approval_status' => 'approved',
                        'reviewed_at' => Carbon::now(),
                        'reviewer_user_id' => $reviewer->id,
                        'revision_notes' => $notes,
                    ]);

                    if ($creator) {
                        $this->notificationDispatcher->notifyUser(
                            user: $creator,
                            companyId: $post->company_id,
                            type: 'post_approved',
                            title: 'Konten Anda Telah Disetujui! 🎉',
                            message: "Postingan [{$post->title}] telah disetujui penuh oleh {$reviewer->name}. Konten siap dipublikasikan.",
                            actionData: ['post_id' => $post->id, 'url' => "/dashboard?tab=calendar"]
                        );
                    }
                }
            } elseif ($action === 'revision_requested') {
                $post->update(['status' => 'revision_requested']);

                $approval->update([
                    'approval_status' => 'revision_requested',
                    'reviewed_at' => Carbon::now(),
                    'reviewer_user_id' => $reviewer->id,
                    'revision_notes' => $notes,
                ]);

                if ($creator) {
                    $this->notificationDispatcher->notifyUser(
                        user: $creator,
                        companyId: $post->company_id,
                        type: 'revision_requested',
                        title: 'Permintaan Perbaikan Konten ⚠️',
                        message: "Postingan [{$post->title}] memerlukan revisi dari {$reviewer->name}: \"{$notes}\"",
                        actionData: ['post_id' => $post->id, 'url' => "/dashboard?tab=composer&post_id={$post->id}"]
                    );
                }
            } elseif ($action === 'rejected') {
                $post->update(['status' => 'rejected']);

                $approval->update([
                    'approval_status' => 'rejected',
                    'reviewed_at' => Carbon::now(),
                    'reviewer_user_id' => $reviewer->id,
                    'revision_notes' => $notes,
                ]);

                if ($creator) {
                    $this->notificationDispatcher->notifyUser(
                        user: $creator,
                        companyId: $post->company_id,
                        type: 'post_rejected',
                        title: 'Konten Ditolak ❌',
                        message: "Postingan [{$post->title}] telah ditolak oleh {$reviewer->name}. Catatan: \"{$notes}\"",
                        actionData: ['post_id' => $post->id, 'url' => "/dashboard?tab=composer&post_id={$post->id}"]
                    );
                }
            }

            ApprovalHistory::create([
                'content_approval_id' => $approval->id,
                'actor_user_id' => $reviewer->id,
                'action' => $action,
                'comments' => $notes,
            ]);

            CompanyService::recordAudit(
                companyId: $post->company_id,
                actorUserId: $reviewer->id,
                action: "approval.{$action}",
                targetEntity: 'content_post',
                targetId: $post->id,
                newValues: ['approval_status' => $approval->approval_status, 'notes' => $notes]
            );

            return $approval->load(['post.variants', 'currentStep', 'histories.actor', 'reviewer']);
        });
    }

    /**
     * Get pending approval queue list for managers / owners.
     */
    public function getPendingApprovals(string $companyId, ?string $brandId = null)
    {
        $query = ContentApproval::whereHas('post', function ($q) use ($companyId, $brandId) {
            $q->where('company_id', $companyId);
            if ($brandId) {
                $q->where('brand_id', $brandId);
            }
        })
        ->with([
            'post.author',
            'post.brand',
            'post.variants.platform',
            'post.mediaAssets',
            'currentStep',
            'histories.actor',
        ])
        ->orderBy('created_at', 'desc');

        return $query->get();
    }

    /**
     * Get timeline history for a post.
     */
    public function getTimeline(string $postId, ?string $companyId = null)
    {
        $postQuery = ContentPost::where('id', $postId);
        if ($companyId) {
            $postQuery->where('company_id', $companyId);
        }
        $postQuery->firstOrFail();

        $approval = ContentApproval::where('post_id', $postId)
            ->with(['histories.actor', 'currentStep'])
            ->first();

        return $approval ? $approval->histories : [];
    }
}
