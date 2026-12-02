<?php

namespace App\Modules\VideoClipper\Services;

class FFmpegVideoProcessor
{
    public function isBinaryAvailable(): bool
    {
        $output = @shell_exec('which ffmpeg 2>/dev/null || where ffmpeg 2>NUL');
        return !empty(trim((string) $output));
    }

    public function probeMetadata(string $videoPath): array
    {
        $cmd = sprintf(
            'ffprobe -v quiet -print_format json -show_format -show_streams %s 2>&1',
            escapeshellarg($videoPath)
        );
        $raw = (string) @shell_exec($cmd);
        $parsed = json_decode($raw, true);

        if (!is_array($parsed)) {
            return [
                'duration_seconds' => 0.0,
                'width' => null,
                'height' => null,
                'codec' => null,
                'has_audio' => false,
            ];
        }

        $streams = collect($parsed['streams'] ?? []);
        $video = $streams->firstWhere('codec_type', 'video');
        $audio = $streams->firstWhere('codec_type', 'audio');

        return [
            'duration_seconds' => (float) ($parsed['format']['duration'] ?? ($video['duration'] ?? 0)),
            'width' => isset($video['width']) ? (int) $video['width'] : null,
            'height' => isset($video['height']) ? (int) $video['height'] : null,
            'codec' => $video['codec_name'] ?? null,
            'has_audio' => !empty($audio),
        ];
    }

    public function extractAudio(string $videoPath, string $audioOutPath): bool
    {
        $cmd = sprintf(
            'ffmpeg -y -i %s -vn -ar 16000 -ac 1 -b:a 64k %s 2>&1',
            escapeshellarg($videoPath),
            escapeshellarg($audioOutPath)
        );
        @exec($cmd, $out, $code);
        return $code === 0 && file_exists($audioOutPath) && filesize($audioOutPath) > 0;
    }

    public function detectSceneChanges(string $videoPath, float $threshold = 0.35): array
    {
        $cmd = sprintf(
            'ffmpeg -i %s -vf %s -f null - 2>&1',
            escapeshellarg($videoPath),
            escapeshellarg("select='gt(scene,{$threshold})',showinfo")
        );
        @exec($cmd, $lines);

        $timestamps = [];
        foreach ($lines as $line) {
            if (preg_match('/pts_time:([0-9.]+)/', $line, $m)) {
                $timestamps[] = round((float) $m[1], 2);
            }
        }
        return array_values(array_unique($timestamps));
    }

    public function buildSrtForWindow(array $segments, float $windowStart, float $windowEnd): string
    {
        $srtLines = [];
        $idx = 1;

        foreach ($segments as $seg) {
            $s = (float) ($seg['start'] ?? 0);
            $e = (float) ($seg['end'] ?? 0);
            $text = trim((string) ($seg['text'] ?? ''));

            if ($text === '' || $e <= $windowStart || $s >= $windowEnd) {
                continue;
            }

            $relStart = max(0.0, $s - $windowStart);
            $relEnd = min($windowEnd - $windowStart, $e - $windowStart);
            if ($relEnd <= $relStart) {
                continue;
            }

            $srtLines[] = (string) $idx++;
            $srtLines[] = $this->formatSrtTime($relStart) . ' --> ' . $this->formatSrtTime($relEnd);
            $srtLines[] = $text;
            $srtLines[] = '';
        }

        return implode("\n", $srtLines);
    }

    public function renderClip(
        string $sourcePath,
        string $outputPath,
        string $thumbnailPath,
        float $startSec,
        float $durationSec,
        string $aspectRatio = '9:16',
        ?string $srtPath = null,
        array $subtitleStyle = []
    ): bool {
        $filters = [];

        if ($aspectRatio === '9:16') {
            $filters[] = 'scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920';
        } elseif ($aspectRatio === '1:1') {
            $filters[] = 'scale=1080:1080:force_original_aspect_ratio=increase,crop=1080:1080';
        } else {
            $filters[] = 'scale=1920:1080:force_original_aspect_ratio=decrease,pad=1920:1080:(ow-iw)/2:(oh-ih)/2';
        }

        if ($srtPath && file_exists($srtPath) && filesize($srtPath) > 0) {
            $escapedSrt = str_replace(['\\', ':', "'"], ['/', '\\:', "\\'"], $srtPath);
            $fontSize = (int) ($subtitleStyle['font_size'] ?? 20);
            $filters[] = "subtitles='{$escapedSrt}':force_style='FontSize={$fontSize},PrimaryColour=&H00FFFFFF,OutlineColour=&H00000000,BorderStyle=1,Outline=2'";
        }

        $vf = implode(',', $filters);
        $cmd = sprintf(
            'ffmpeg -y -ss %.2F -i %s -t %.2F -vf %s -c:v libx264 -preset fast -crf 23 -c:a aac -b:a 128k -movflags +faststart %s 2>&1',
            max(0.0, $startSec),
            escapeshellarg($sourcePath),
            max(1.0, $durationSec),
            escapeshellarg($vf),
            escapeshellarg($outputPath)
        );
        @exec($cmd, $out, $code);

        if ($code === 0 && file_exists($outputPath) && filesize($outputPath) > 0) {
            $thumbCmd = sprintf(
                'ffmpeg -y -ss %.2F -i %s -vframes 1 -q:v 3 %s 2>&1',
                max(0.0, $startSec + min(1.0, $durationSec / 2)),
                escapeshellarg($sourcePath),
                escapeshellarg($thumbnailPath)
            );
            @exec($thumbCmd);
            return true;
        }

        return false;
    }

    protected function formatSrtTime(float $seconds): string
    {
        $totalMs = (int) round($seconds * 1000);
        $ms = $totalMs % 1000;
        $totalSec = intdiv($totalMs, 1000);
        $s = $totalSec % 60;
        $m = intdiv($totalSec, 60) % 60;
        $h = intdiv($totalSec, 3600);
        return sprintf('%02d:%02d:%02d,%03d', $h, $m, $s, $ms);
    }
}
