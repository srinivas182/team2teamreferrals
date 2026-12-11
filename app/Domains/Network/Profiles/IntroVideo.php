<?php

declare(strict_types=1);

namespace App\Domains\Network\Profiles;

/**
 * A team's intro video, from a YouTube, Vimeo or Loom link. Played in each provider's own player (YouTube in its
 * privacy-enhanced mode, so no cookies until the visitor presses play).
 */
final class IntroVideo
{
    /** @return array{provider: string, embed: string, url: string}|null */
    public static function embed(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        $patterns = [
            'youtube' => '~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~',
            'vimeo' => '~^https?://(?:www\.)?vimeo\.com/(?:video/)?(\d{6,12})~',
            'loom' => '~^https?://(?:www\.)?loom\.com/(?:share|embed)/([a-f0-9]{32})~',
        ];
        foreach ($patterns as $provider => $re) {
            if (preg_match($re, $url, $m) === 1) {
                $embed = match ($provider) {
                    'youtube' => 'https://www.youtube-nocookie.com/embed/'.$m[1].'?rel=0',
                    'vimeo' => 'https://player.vimeo.com/video/'.$m[1].'?dnt=1',
                    default => 'https://www.loom.com/embed/'.$m[1],
                };

                return ['provider' => $provider, 'embed' => $embed, 'url' => $url];
            }
        }

        return null;
    }
}
