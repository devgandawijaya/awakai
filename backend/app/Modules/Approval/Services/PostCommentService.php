<?php

namespace App\Modules\Approval\Services;

use App\Modules\Approval\Models\PostComment;
use App\Modules\Auth\Models\User;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Notification\Services\NotificationDispatcherService;

class PostCommentService
{
    public function __construct(
        protected NotificationDispatcherService $notificationDispatcher
    ) {}

    public function addComment(string $companyId, string $postId, User $user, string $commentText): PostComment
    {
        $post = ContentPost::where('company_id', $companyId)->findOrFail($postId);

        $comment = PostComment::create([
            'post_id' => $post->id,
            'user_id' => $user->id,
            'comment' => $commentText,
            'created_at' => now(),
        ]);

        // Notify post author if comment is by another person
        if ($post->author_user_id !== $user->id && $post->author) {
            $this->notificationDispatcher->notifyUser(
                user: $post->author,
                companyId: $companyId,
                type: 'post_comment',
                title: 'Komentar Baru pada Konten',
                message: "{$user->name} memberikan komentar pada [{$post->title}]: \"{$commentText}\"",
                actionData: ['post_id' => $post->id]
            );
        }

        return $comment->load('user');
    }

    public function getComments(string $companyId, string $postId)
    {
        $post = ContentPost::where('company_id', $companyId)->findOrFail($postId);

        return PostComment::where('post_id', $post->id)
            ->with('user')
            ->orderBy('created_at', 'asc')
            ->get();
    }
}
