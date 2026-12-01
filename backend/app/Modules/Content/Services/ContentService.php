<?php

namespace App\Modules\Content\Services;

use App\Modules\Content\Models\ContentPost;
use App\Modules\Content\Models\ContentVariant;
use App\Modules\Social\Models\SocialPlatform;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContentService
{
    /**
     * Dapatkan daftar postingan dengan filter brand, status, atau rentang tanggal.
     */
    public function getPosts(string $companyId, array $filters = [], int $perPage = 15)
    {
        $query = ContentPost::with(['brand', 'variants.platform', 'mediaAssets', 'author'])
            ->orderBy('created_at', 'desc');

        if (!empty($filters['brand_id'])) {
            $query->where('brand_id', $filters['brand_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $query->whereBetween('scheduled_at', [$filters['start_date'], $filters['end_date']]);
        }

        return $query->paginate($perPage);
    }

    /**
     * Buat postingan konten master beserta varian platform spesifik dan lampiran media.
     */
    public function createPost(string $companyId, string $userId, array $data): ContentPost
    {
        return DB::transaction(function () use ($companyId, $userId, $data) {
            // 1. Buat Konten Master (konversi scheduled_at ke app.timezone agar konsisten dengan kolom timestamp)
            $scheduledAt = !empty($data['scheduled_at'])
                ? \Carbon\Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone'))
                : null;

            $post = ContentPost::create([
                'company_id' => $companyId,
                'brand_id' => $data['brand_id'],
                'author_user_id' => $userId,
                'title' => $data['title'] ?? null,
                'master_caption' => $data['master_caption'] ?? null,
                'master_hashtags' => $data['master_hashtags'] ?? [],
                'status' => $data['status'] ?? 'draft',
                'scheduled_at' => $scheduledAt,
            ]);

            // 2. Lampirkan Aset Media dengan Urutan Display (Carousel)
            if (!empty($data['media_asset_ids'])) {
                $syncData = [];
                foreach ($data['media_asset_ids'] as $index => $assetId) {
                    $syncData[$assetId] = ['display_order' => $index];
                }
                $post->mediaAssets()->sync($syncData);
            }

            // 3. Buat Platform-Specific Variants
            if (!empty($data['variants'])) {
                foreach ($data['variants'] as $variantData) {
                    $platform = SocialPlatform::where('code', $variantData['platform_code'])->first();
                    if (!$platform) continue;

                    ContentVariant::create([
                        'post_id' => $post->id,
                        'platform_id' => $platform->id,
                        'platform_caption' => $variantData['caption'] ?? $post->master_caption,
                        'platform_hashtags' => $variantData['hashtags'] ?? $post->master_hashtags,
                        'platform_specific_metadata' => $variantData['specific_metadata'] ?? [],
                    ]);
                }
            }

            return $post->load(['brand', 'variants.platform', 'mediaAssets', 'author']);
        });
    }

    /**
     * Perbarui postingan konten master, media, dan varian platform spesifik.
     */
    public function updatePost(string $postId, array $data): ContentPost
    {
        return DB::transaction(function () use ($postId, $data) {
            $post = ContentPost::findOrFail($postId);

            if (in_array($post->status, ['published', 'publishing'])) {
                throw ValidationException::withMessages([
                    'status' => ['Postingan yang sedang atau sudah diterbitkan tidak dapat diubah.'],
                ]);
            }

            $scheduledAt = array_key_exists('scheduled_at', $data)
                ? (!empty($data['scheduled_at']) ? \Carbon\Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone')) : null)
                : $post->scheduled_at;

            $post->update([
                'brand_id' => $data['brand_id'] ?? $post->brand_id,
                'title' => $data['title'] ?? $post->title,
                'master_caption' => $data['master_caption'] ?? $post->master_caption,
                'master_hashtags' => $data['master_hashtags'] ?? $post->master_hashtags,
                'status' => $data['status'] ?? $post->status,
                'scheduled_at' => $scheduledAt,
            ]);

            if (array_key_exists('media_asset_ids', $data)) {
                $syncData = [];
                foreach (($data['media_asset_ids'] ?? []) as $index => $assetId) {
                    $syncData[$assetId] = ['display_order' => $index];
                }
                $post->mediaAssets()->sync($syncData);
            }

            if (array_key_exists('variants', $data)) {
                $post->variants()->delete();
                foreach (($data['variants'] ?? []) as $variantData) {
                    $platform = SocialPlatform::where('code', $variantData['platform_code'])->first();
                    if (!$platform) continue;

                    ContentVariant::create([
                        'post_id' => $post->id,
                        'platform_id' => $platform->id,
                        'platform_caption' => $variantData['caption'] ?? $post->master_caption,
                        'platform_hashtags' => $variantData['hashtags'] ?? $post->master_hashtags,
                        'platform_specific_metadata' => $variantData['specific_metadata'] ?? [],
                    ]);
                }
            }

            return $post->fresh(['brand', 'variants.platform', 'mediaAssets', 'author']);
        });
    }

    /**
     * Dapatkan detail postingan lengkap.
     */
    public function getPostById(string $postId): ContentPost
    {
        return ContentPost::with(['brand', 'variants.platform', 'mediaAssets', 'author'])
            ->findOrFail($postId);
    }

    /**
     * Ajukan postingan ke tahap persetujuan.
     */
    public function submitApproval(string $postId): ContentPost
    {
        $post = ContentPost::findOrFail($postId);
        if (!in_array($post->status, ['draft', 'revision_required', 'revision_requested'])) {
            throw ValidationException::withMessages([
                'status' => ['Hanya postingan berstatus Draft atau Perlu Revisi yang dapat diajukan untuk persetujuan.'],
            ]);
        }

        $post->update(['status' => 'pending_approval']);
        return $post->fresh(['brand', 'variants.platform', 'mediaAssets']);
    }

    /**
     * Setujui postingan konten.
     */
    public function approvePost(string $postId): ContentPost
    {
        $post = ContentPost::findOrFail($postId);
        $post->update(['status' => 'approved']);

        \App\Modules\Approval\Models\ContentApproval::where('post_id', $post->id)
            ->where('approval_status', 'pending')
            ->update([
                'approval_status' => 'approved',
                'reviewed_at' => now(),
                'reviewer_user_id' => auth()->id(),
            ]);

        return $post->fresh(['brand', 'variants.platform', 'mediaAssets']);
    }

    /**
     * Hapus postingan.
     */
    public function deletePost(string $postId): void
    {
        $post = ContentPost::findOrFail($postId);
        $post->delete();
    }
}
