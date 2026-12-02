<?php

namespace App\Modules\Content\Services;

use App\Modules\Content\Models\ContentCategory;
use App\Modules\Content\Models\ContentPost;
use App\Modules\Content\Models\ContentPostVersion;
use App\Modules\Content\Models\ContentTag;
use App\Modules\Content\Models\ContentTemplate;
use App\Modules\Content\Models\ContentVariant;
use App\Modules\Social\Models\SocialPlatform;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContentService
{
    public function getPosts(string $companyId, array $filters = [], int $perPage = 15)
    {
        $query = ContentPost::with(['brand', 'category', 'tags', 'variants.platform', 'mediaAssets', 'author'])
            ->orderBy('created_at', 'desc');

        if (!empty($filters['brand_id'])) {
            $query->where('brand_id', $filters['brand_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        if (!empty($filters['content_format'])) {
            $query->where('content_format', $filters['content_format']);
        }

        if (!empty($filters['tag_id'])) {
            $query->whereHas('tags', fn ($q) => $q->where('content_tags.id', $filters['tag_id']));
        }

        if (!empty($filters['search'])) {
            $term = '%' . mb_strtolower(trim((string) $filters['search'])) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw("LOWER(COALESCE(title, '')) LIKE ?", [$term])
                    ->orWhereRaw("LOWER(COALESCE(master_caption, '')) LIKE ?", [$term]);
            });
        }

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $query->whereBetween('scheduled_at', [$filters['start_date'], $filters['end_date']]);
        }

        return $query->paginate($perPage);
    }

    public function createPost(string $companyId, string $userId, array $data): ContentPost
    {
        return DB::transaction(function () use ($companyId, $userId, $data) {
            $scheduledAt = !empty($data['scheduled_at'])
                ? \Carbon\Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone'))
                : null;

            $post = ContentPost::create([
                'company_id' => $companyId,
                'brand_id' => $data['brand_id'],
                'author_user_id' => $userId,
                'category_id' => $data['category_id'] ?? null,
                'ai_agent_id' => $data['ai_agent_id'] ?? null,
                'content_format' => $data['content_format'] ?? 'post',
                'title' => $data['title'] ?? null,
                'master_caption' => $data['master_caption'] ?? null,
                'master_hashtags' => $data['master_hashtags'] ?? [],
                'provenance_metadata' => $data['provenance_metadata'] ?? [],
                'status' => $data['status'] ?? 'draft',
                'scheduled_at' => $scheduledAt,
            ]);

            if (!empty($data['media_asset_ids'])) {
                $syncData = [];
                foreach ($data['media_asset_ids'] as $index => $assetId) {
                    $syncData[$assetId] = ['display_order' => $index];
                }
                $post->mediaAssets()->sync($syncData);
            }

            if (!empty($data['tag_ids'])) {
                $this->syncTags($post, $companyId, $data['tag_ids']);
            }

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

            $this->recordVersionSnapshot($post->fresh(['variants.platform']), $userId, $data['change_reason'] ?? 'Initial version');

            return $post->load(['brand', 'category', 'tags', 'variants.platform', 'mediaAssets', 'author']);
        });
    }

    public function updatePost(string $postId, array $data, ?string $editorUserId = null): ContentPost
    {
        return DB::transaction(function () use ($postId, $data, $editorUserId) {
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
                'category_id' => array_key_exists('category_id', $data) ? $data['category_id'] : $post->category_id,
                'ai_agent_id' => array_key_exists('ai_agent_id', $data) ? $data['ai_agent_id'] : $post->ai_agent_id,
                'content_format' => $data['content_format'] ?? $post->content_format,
                'title' => $data['title'] ?? $post->title,
                'master_caption' => $data['master_caption'] ?? $post->master_caption,
                'master_hashtags' => $data['master_hashtags'] ?? $post->master_hashtags,
                'provenance_metadata' => $data['provenance_metadata'] ?? $post->provenance_metadata,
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

            if (array_key_exists('tag_ids', $data)) {
                $this->syncTags($post, $post->company_id, $data['tag_ids'] ?? []);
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

            $this->recordVersionSnapshot($post->fresh(['variants.platform']), $editorUserId ?? auth()->id(), $data['change_reason'] ?? 'Updated content');

            return $post->fresh(['brand', 'category', 'tags', 'variants.platform', 'mediaAssets', 'author']);
        });
    }

    public function getPostById(string $postId): ContentPost
    {
        return ContentPost::with(['brand', 'category', 'tags', 'variants.platform', 'mediaAssets', 'author', 'versions.editor:id,name'])
            ->findOrFail($postId);
    }

    public function getVersions(string $postId)
    {
        $post = ContentPost::findOrFail($postId);
        return $post->versions()->with('editor:id,name,email')->get();
    }

    public function restoreVersion(string $postId, string $versionId, ?string $editorUserId = null): ContentPost
    {
        return DB::transaction(function () use ($postId, $versionId, $editorUserId) {
            $post = ContentPost::findOrFail($postId);
            $version = ContentPostVersion::where('post_id', $post->id)->findOrFail($versionId);

            $post->update([
                'title' => $version->title,
                'master_caption' => $version->master_caption,
                'master_hashtags' => $version->master_hashtags ?? [],
            ]);

            if (!empty($version->variants_snapshot)) {
                $post->variants()->delete();
                foreach ($version->variants_snapshot as $snap) {
                    $platform = SocialPlatform::where('code', $snap['platform_code'] ?? '')->first();
                    if (!$platform) continue;
                    ContentVariant::create([
                        'post_id' => $post->id,
                        'platform_id' => $platform->id,
                        'platform_caption' => $snap['platform_caption'] ?? $version->master_caption,
                        'platform_hashtags' => $snap['platform_hashtags'] ?? [],
                        'platform_specific_metadata' => $snap['platform_specific_metadata'] ?? [],
                    ]);
                }
            }

            $this->recordVersionSnapshot(
                $post->fresh(['variants.platform']),
                $editorUserId ?? auth()->id(),
                "Restored from version #{$version->version_number}"
            );

            return $post->fresh(['brand', 'category', 'tags', 'variants.platform', 'mediaAssets', 'author']);
        });
    }

    protected function syncTags(ContentPost $post, string $companyId, array $tagIds): void
    {
        $sync = [];
        foreach ($tagIds as $tagId) {
            $sync[$tagId] = ['id' => (string) Str::uuid(), 'company_id' => $companyId];
        }
        $post->tags()->sync($sync);
    }

    protected function recordVersionSnapshot(ContentPost $post, ?string $editorUserId, string $reason): ContentPostVersion
    {
        $nextNumber = ((int) ContentPostVersion::where('post_id', $post->id)->max('version_number')) + 1;
        $variantsSnap = $post->variants->map(fn ($v) => [
            'platform_code' => $v->platform?->code,
            'platform_caption' => $v->platform_caption,
            'platform_hashtags' => $v->platform_hashtags,
            'platform_specific_metadata' => $v->platform_specific_metadata,
        ])->values()->all();

        return ContentPostVersion::create([
            'company_id' => $post->company_id,
            'post_id' => $post->id,
            'edited_by_user_id' => $editorUserId,
            'version_number' => $nextNumber,
            'title' => $post->title,
            'master_caption' => $post->master_caption,
            'master_hashtags' => $post->master_hashtags ?? [],
            'variants_snapshot' => $variantsSnap,
            'change_reason' => $reason,
        ]);
    }

    public function listCategories(string $companyId)
    {
        return ContentCategory::where('company_id', $companyId)->orderBy('name')->get();
    }

    public function createCategory(string $companyId, string $name): ContentCategory
    {
        return ContentCategory::firstOrCreate(
            ['company_id' => $companyId, 'slug' => Str::slug($name)],
            ['name' => trim($name)]
        );
    }

    public function listTags(string $companyId)
    {
        return ContentTag::where('company_id', $companyId)->orderBy('name')->get();
    }

    public function createTag(string $companyId, string $name): ContentTag
    {
        return ContentTag::firstOrCreate(
            ['company_id' => $companyId, 'slug' => Str::slug($name)],
            ['name' => trim($name)]
        );
    }

    public function listTemplates(string $companyId, ?string $brandId = null)
    {
        $query = ContentTemplate::where('company_id', $companyId)->with('brand:id,name')->orderBy('created_at', 'desc');
        if ($brandId) {
            $query->where(fn ($q) => $q->where('brand_id', $brandId)->orWhereNull('brand_id'));
        }
        return $query->get();
    }

    public function createTemplate(string $companyId, array $data): ContentTemplate
    {
        return ContentTemplate::create([
            'company_id' => $companyId,
            'brand_id' => $data['brand_id'] ?? null,
            'title' => $data['title'],
            'template_body' => $data['template_body'],
            'default_hashtags' => $data['default_hashtags'] ?? [],
        ]);
    }

    public function deleteTemplate(string $companyId, string $id): void
    {
        ContentTemplate::where('company_id', $companyId)->findOrFail($id)->delete();
    }

    public function submitApproval(string $postId): ContentPost
    {
        $post = ContentPost::findOrFail($postId);
        if (!in_array($post->status, ['draft', 'revision_required', 'revision_requested'])) {
            throw ValidationException::withMessages([
                'status' => ['Hanya postingan berstatus Draft atau Perlu Revisi yang dapat diajukan untuk persetujuan.'],
            ]);
        }

        $post->update(['status' => 'pending_approval']);
        return $post->fresh();
    }

    public function approvePost(string $postId): ContentPost
    {
        $post = ContentPost::findOrFail($postId);
        $newStatus = $post->scheduled_at ? 'scheduled' : 'approved';
        $post->update(['status' => $newStatus]);
        return $post->fresh();
    }

    public function deletePost(string $postId): void
    {
        $post = ContentPost::findOrFail($postId);
        $post->delete();
    }
}
