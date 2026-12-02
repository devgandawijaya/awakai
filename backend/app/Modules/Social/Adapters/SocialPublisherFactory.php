<?php

namespace App\Modules\Social\Adapters;

use App\Modules\Publishing\Contracts\SocialPublisherInterface;
use InvalidArgumentException;

class SocialPublisherFactory
{
    public static function make(string $platformCode): SocialPublisherInterface
    {
        return match (strtolower(trim($platformCode))) {
            'instagram' => new InstagramAdapter(),
            'facebook' => new FacebookAdapter(),
            'youtube' => new YouTubeAdapter(),
            'tiktok' => new TikTokAdapter(),
            'linkedin' => new LinkedInAdapter(),
            'telegram' => new TelegramAdapter(),
            'x', 'twitter' => new XAdapter(),
            'pinterest' => new PinterestAdapter(),
            default => throw new InvalidArgumentException("Unsupported social media platform: [{$platformCode}]"),
        };
    }
}
