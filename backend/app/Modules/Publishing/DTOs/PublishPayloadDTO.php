<?php

namespace App\Modules\Publishing\DTOs;

class PublishPayloadDTO
{
    public function __construct(
        public string $postId,
        public string $caption,
        public array $hashtags = [],
        public array $mediaUrls = [], // Array URL media
        public string $mediaType = 'text', // text, image, carousel, video
        public ?int $videoDurationSeconds = null,
        public ?int $width = null,
        public ?int $height = null,
        public array $specificMetadata = [] // first_comment, video_title, allow_duet, dll
    ) {}

    public function getFullText(): string
    {
        $tagsString = empty($this->hashtags) ? '' : "\n\n" . implode(' ', $this->hashtags);
        return trim($this->caption . $tagsString);
    }
}
