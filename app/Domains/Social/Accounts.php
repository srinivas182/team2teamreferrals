<?php

declare(strict_types=1);

namespace App\Domains\Social;

use App\Domains\Platform\Settings\Settings;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The platform's own social accounts: a Facebook Page with its linked Instagram professional account (through a
 * Meta app), and a YouTube channel (through a Google OAuth client). App keys are entered in Admin → Social media
 * and stored encrypted; the page token and the YouTube refresh token come from the "Connect" sign-in.
 */
final class Accounts
{
    public const GRAPH = 'https://graph.facebook.com/v21.0';

    public const META_SCOPES = 'pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish,business_management';

    public const YOUTUBE_SCOPES = 'https://www.googleapis.com/auth/youtube.upload https://www.googleapis.com/auth/youtube.readonly';

    public function __construct(private readonly Settings $s) {}

    public static function redirectUri(string $provider): string
    {
        return url('/admin/social/callback/'.$provider);
    }

    public function connected(string $platform): bool
    {
        return match ($platform) {
            'facebook' => $this->s->has('social.meta.page_id') && $this->s->has('social.meta.page_token'),
            'instagram' => $this->connected('facebook') && $this->s->has('social.meta.ig_id'),
            'youtube' => $this->s->has('social.youtube.refresh_token') && $this->googleClient() !== null,
            default => false,
        };
    }

    /** @return array{id: string, secret: string}|null */
    public function metaApp(): ?array
    {
        $id = (string) $this->s->get('social.meta.app_id');
        $secret = (string) $this->s->get('social.meta.app_secret');

        return $id !== '' && $secret !== '' ? ['id' => $id, 'secret' => $secret] : null;
    }

    /**
     * The YouTube client, or the Google client already set up for calendars (Admin → Integrations).
     *
     * @return array{id: string, secret: string}|null
     */
    public function googleClient(): ?array
    {
        $id = (string) ($this->s->get('social.youtube.client_id') ?? $this->s->get('integrations.google.client_id'));
        $secret = (string) ($this->s->get('social.youtube.client_secret') ?? $this->s->get('integrations.google.client_secret'));

        return $id !== '' && $secret !== '' ? ['id' => $id, 'secret' => $secret] : null;
    }

    public function authorizeUrl(string $provider, string $state): string
    {
        if ($provider === 'meta') {
            $app = $this->metaApp() ?? throw new RuntimeException('Add the Meta app ID and secret first.');

            return 'https://www.facebook.com/v21.0/dialog/oauth?'.http_build_query(['client_id' => $app['id'], 'redirect_uri' => self::redirectUri('meta'),
                'state' => $state, 'scope' => self::META_SCOPES, 'response_type' => 'code']);
        }
        $c = $this->googleClient() ?? throw new RuntimeException('Add the Google client ID and secret first.');

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id' => $c['id'], 'redirect_uri' => self::redirectUri('youtube'),
            'response_type' => 'code', 'scope' => self::YOUTUBE_SCOPES, 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true', 'state' => $state]);
    }

    /**
     * Finish the Meta sign-in: a long-lived user token, then the chosen Page (or the first) with its own token and
     * linked Instagram account. Page tokens from a long-lived user token don't expire.
     */
    public function finishMeta(string $code, ?int $userId): string
    {
        $app = $this->metaApp() ?? throw new RuntimeException('The Meta app keys are missing.');
        $short = Http::timeout(20)->get(self::GRAPH.'/oauth/access_token', ['client_id' => $app['id'], 'client_secret' => $app['secret'],
            'redirect_uri' => self::redirectUri('meta'), 'code' => $code])->throw()->json('access_token');
        $long = Http::timeout(20)->get(self::GRAPH.'/oauth/access_token', ['grant_type' => 'fb_exchange_token', 'client_id' => $app['id'],
            'client_secret' => $app['secret'], 'fb_exchange_token' => $short])->throw()->json('access_token');
        $pages = (array) Http::timeout(20)->get(self::GRAPH.'/me/accounts', ['access_token' => $long,
            'fields' => 'id,name,access_token,instagram_business_account{id,username}'])->throw()->json('data', []);
        if ($pages === []) {
            throw new RuntimeException('No Facebook Page was shared. Sign in again and tick the Team to Team Referrals Page.');
        }
        $want = (string) $this->s->get('social.meta.page_wanted');
        $page = collect($pages)->firstWhere('id', $want) ?? $pages[0];
        $this->s->set('social.meta.page_id', (string) $page['id'], false, $userId);
        $this->s->set('social.meta.page_name', (string) $page['name'], false, $userId);
        $this->s->set('social.meta.page_token', (string) $page['access_token'], true, $userId);
        $this->s->set('social.meta.ig_id', (string) ($page['instagram_business_account']['id'] ?? ''), false, $userId);
        $this->s->set('social.meta.ig_username', (string) ($page['instagram_business_account']['username'] ?? ''), false, $userId);

        return (string) $page['name'];
    }

    public function finishYoutube(string $code, ?int $userId): string
    {
        $c = $this->googleClient() ?? throw new RuntimeException('The Google client keys are missing.');
        $t = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', ['code' => $code, 'client_id' => $c['id'], 'client_secret' => $c['secret'],
            'redirect_uri' => self::redirectUri('youtube'), 'grant_type' => 'authorization_code'])->throw()->json();
        if (empty($t['refresh_token'])) {
            throw new RuntimeException('Google didn’t return a long-term sign-in. Remove the app’s access in your Google account and connect again.');
        }
        $channel = Http::withToken((string) $t['access_token'])->timeout(20)->get('https://www.googleapis.com/youtube/v3/channels', ['part' => 'snippet', 'mine' => 'true'])->throw()->json('items.0');
        $this->s->set('social.youtube.refresh_token', (string) $t['refresh_token'], true, $userId);
        $this->s->set('social.youtube.channel_id', (string) ($channel['id'] ?? ''), false, $userId);
        $this->s->set('social.youtube.channel_title', (string) ($channel['snippet']['title'] ?? 'YouTube channel'), false, $userId);

        return (string) ($channel['snippet']['title'] ?? 'YouTube channel');
    }

    public function disconnect(string $provider, ?int $userId): void
    {
        $keys = $provider === 'meta' ? ['page_id', 'page_name', 'page_token', 'ig_id', 'ig_username'] : ['refresh_token', 'channel_id', 'channel_title'];
        foreach ($keys as $k) {
            $this->s->set("social.{$provider}.{$k}", null, str_ends_with($k, 'token'), $userId);
        }
    }

    public function youtubeAccessToken(): string
    {
        $c = $this->googleClient() ?? throw new RuntimeException('The Google client keys are missing.');

        return (string) Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', ['client_id' => $c['id'], 'client_secret' => $c['secret'],
            'refresh_token' => (string) $this->s->get('social.youtube.refresh_token'), 'grant_type' => 'refresh_token'])->throw()->json('access_token');
    }

    /** @return array<string, array{connected: bool, name: ?string}> */
    public function status(): array
    {
        return [
            'facebook' => ['connected' => $this->connected('facebook'), 'name' => $this->s->get('social.meta.page_name')],
            'instagram' => ['connected' => $this->connected('instagram'), 'name' => ($u = $this->s->get('social.meta.ig_username')) ? '@'.$u : null],
            'youtube' => ['connected' => $this->connected('youtube'), 'name' => $this->s->get('social.youtube.channel_title')],
        ];
    }
}
