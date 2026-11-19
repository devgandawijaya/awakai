<?php

namespace App\Modules\Calendar\Services;

use App\Modules\Content\Models\ContentPost;
use Carbon\Carbon;
use Illuminate\Support\Str;

class CalendarService
{
    /**
     * Dapatkan daftar event konten untuk tampilan kalender berdasarkan rentang tanggal.
     */
    public function getCalendarEvents(string $companyId, string $startDate, string $endDate, ?string $brandId = null): array
    {
        $query = ContentPost::with(['brand', 'variants.platform', 'mediaAssets'])
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay()
            ]);

        if (!empty($brandId)) {
            $query->where('brand_id', $brandId);
        }

        $posts = $query->orderBy('scheduled_at', 'asc')->get();

        return $posts->map(function ($post) {
            return [
                'id' => $post->id,
                'title' => $post->title ?: Str::limit($post->master_caption, 30),
                'caption' => $post->master_caption,
                'status' => $post->status,
                'scheduled_at' => $post->scheduled_at->toIso8601String(),
                'brand' => [
                    'id' => $post->brand->id,
                    'name' => $post->brand->name,
                    'colors' => $post->brand->brand_colors,
                ],
                'platforms' => $post->variants->map(fn($v) => [
                    'code' => $v->platform->code,
                    'name' => $v->platform->name,
                ]),
                'media_count' => $post->mediaAssets->count(),
                'thumbnail_url' => $post->mediaAssets->first()?->thumbnail_url,
            ];
        })->toArray();
    }

    /**
     * Reschedule jadwal postingan (drag-and-drop).
     */
    public function reschedule(string $postId, string $newScheduledAt): ContentPost
    {
        $post = ContentPost::findOrFail($postId);
        $post->update([
            'scheduled_at' => Carbon::parse($newScheduledAt),
        ]);

        return $post->fresh(['brand', 'variants.platform']);
    }
}
