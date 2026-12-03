<?php

declare(strict_types=1);

namespace App\Domains\Social;

use App\Domains\Platform\Settings\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Publishing one post to one platform, and taking it down again where the platform allows it.
 *  - Facebook: the square image with the caption, on the Page.
 *  - Instagram: the portrait image with the caption (Instagram takes JPEG only), via a media container.
 *  - YouTube: the reel as a Short (resumable upload), public.
 */
final class Channels
{
    public function __construct(private readonly Settings $s, private readonly Accounts $accounts) {}

    /** @return array{id: string, url: ?string} */
    public function publish(SocialPost $post, string $platform): array
    {
        return match ($platform) {
            'facebook' => $this->facebook($post),
            'instagram' => $this->instagram($post),
            'youtube' => $this->youtube($post),
            default => throw new RuntimeException("Unknown platform {$platform}"),
        };
    }

    /** Remove a published post. Returns false where the platform doesn't allow it (Instagram): remove it by hand. */
    public function remove(SocialPostTarget $t): bool
    {
        if ($t->external_id === null) {
            return true;
        }

        return match ($t->platform) {
            'facebook' => (bool) Http::timeout(20)->delete(Accounts::GRAPH.'/'.$t->external_id.'?'.http_build_query(['access_token' => $this->pageToken()]))->throw()->json('success', true),
            'youtube' => Http::withToken($this->accounts->youtubeAccessToken())->timeout(20)->delete('https://www.googleapis.com/youtube/v3/videos?id='.urlencode($t->external_id))->throw()->successful(),
            default => false,
        };
    }

    /** @return array{id: string, url: ?string} */
    private function facebook(SocialPost $post): array
    {
        $r = Http::asForm()->timeout(60)->post(Accounts::GRAPH.'/'.$this->s->get('social.meta.page_id').'/photos', [
            'url' => $post->url('square'), 'caption' => $post->caption, 'access_token' => $this->pageToken(),
        ])->throw()->json();
        $id = (string) ($r['post_id'] ?? $r['id'] ?? '');
        if ($id === '') {
            throw new RuntimeException('Facebook didn’t return a post ID.');
        }

        return ['id' => $id, 'url' => 'https://www.facebook.com/'.$id];
    }

    /** @return array{id: string, url: ?string} */
    private function instagram(SocialPost $post): array
    {
        $ig = (string) $this->s->get('social.meta.ig_id');
        $token = $this->pageToken();
        $container = (string) Http::asForm()->timeout(60)->post(Accounts::GRAPH."/{$ig}/media", [
            'image_url' => $post->url('portrait'), 'caption' => mb_substr($post->caption, 0, 2200), 'access_token' => $token,
        ])->throw()->json('id');
        // Images are usually ready at once; wait briefly if Instagram is still fetching it.
        for ($i = 0; $i < 5; $i++) {
            $status = (string) Http::timeout(20)->get(Accounts::GRAPH."/{$container}", ['fields' => 'status_code', 'access_token' => $token])->json('status_code', 'FINISHED');
            if ($status === 'FINISHED') {
                break;
            }
            if ($status === 'ERROR') {
                throw new RuntimeException('Instagram couldn’t process the image.');
            }
            usleep(app()->runningUnitTests() ? 0 : 2_000_000);
        }
        $id = (string) Http::asForm()->timeout(60)->post(Accounts::GRAPH."/{$ig}/media_publish", ['creation_id' => $container, 'access_token' => $token])->throw()->json('id');
        $link = Http::timeout(20)->get(Accounts::GRAPH."/{$id}", ['fields' => 'permalink', 'access_token' => $token])->json('permalink');

        return ['id' => $id, 'url' => is_string($link) ? $link : null];
    }

    /** @return array{id: string, url: ?string} */
    private function youtube(SocialPost $post): array
    {
        $bytes = Storage::disk('public')->get($post->path('reel'));
        if ($bytes === null || $bytes === '') {
            throw new RuntimeException('The reel file is missing.');
        }
        $token = $this->accounts->youtubeAccessToken();
        $g = $post->group;
        $title = mb_substr(SocialPost::KINDS[$post->kind].' · '.$g->name.($post->kind === 'milestone' ? '' : ' · '.($post->data['label'] ?? '')), 0, 90).' #Shorts';
        $start = Http::withToken($token)->timeout(30)
            ->withHeaders(['X-Upload-Content-Type' => 'video/mp4', 'X-Upload-Content-Length' => (string) strlen($bytes)])
            ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                'snippet' => ['title' => $title, 'description' => mb_substr($post->caption, 0, 4900), 'categoryId' => '22', 'tags' => ['Team to Team Referrals', 'referrals', (string) $g->industry->name]],
                'status' => ['privacyStatus' => 'public', 'selfDeclaredMadeForKids' => false],
            ])->throw();
        $location = $start->header('Location');
        if ($location === '') {
            throw new RuntimeException('YouTube didn’t return an upload address.');
        }
        $id = (string) Http::withToken($token)->timeout(240)->withBody($bytes, 'video/mp4')->put($location)->throw()->json('id');

        return ['id' => $id, 'url' => 'https://www.youtube.com/shorts/'.$id];
    }

    private function pageToken(): string
    {
        return (string) $this->s->get('social.meta.page_token');
    }
}
