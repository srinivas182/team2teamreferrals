<?php

declare(strict_types=1);

namespace App\Domains\Social;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Works through approved posts, oldest approval first, so the pages stay steady rather than busy: at most
 * `social.daily_cap` posts a day per platform (3 by default) and at least `social.gap_minutes` between two posts
 * on the same platform (120 by default). Platform staff can pause everything (`social.paused`).
 *
 * A platform that isn't connected yet simply waits: its posts stay queued until it is. A failed attempt is tried
 * again on later runs, up to 3 times.
 */
final class Publisher
{
    public function __construct(private readonly Settings $s, private readonly Accounts $accounts, private readonly Channels $channels) {}

    public function dailyCap(): int
    {
        return max(1, (int) $this->s->get('social.daily_cap', '3'));
    }

    public function gapMinutes(): int
    {
        return max(0, (int) $this->s->get('social.gap_minutes', '120'));
    }

    public function paused(): bool
    {
        return $this->s->get('social.paused') === '1';
    }

    /** Called every 15 minutes. Returns how many posts went out. */
    public function run(): int
    {
        if ($this->paused()) {
            return 0;
        }
        $sent = 0;
        foreach (array_keys(SocialPostTarget::PLATFORMS) as $platform) {
            if (! $this->accounts->connected($platform) || ! $this->room($platform)) {
                continue;
            }
            $target = SocialPostTarget::query()->with('post.group.industry')
                ->join('social_posts', 'social_posts.id', '=', 'social_post_targets.social_post_id')
                ->where('social_post_targets.platform', $platform)->where('social_post_targets.status', 'pending')
                ->where('social_posts.status', 'approved')->whereNotNull('social_posts.media_key')
                ->orderBy('social_posts.approved_at')->orderBy('social_post_targets.id')->select('social_post_targets.*')->first();
            if ($target === null) {
                continue;
            }
            $sent += $this->send($target) ? 1 : 0;
        }

        return $sent;
    }

    /** Room for another post today on this platform, and long enough since the last one. */
    public function room(string $platform): bool
    {
        $today = SocialPostTarget::query()->where(['platform' => $platform, 'status' => 'published'])->where('published_at', '>=', now()->startOfDay())->count();
        $last = SocialPostTarget::query()->where(['platform' => $platform, 'status' => 'published'])->max('published_at');

        return $today < $this->dailyCap() && ($last === null || now()->diffInMinutes($last, true) >= $this->gapMinutes());
    }

    public function send(SocialPostTarget $t): bool
    {
        $post = $t->post;
        try {
            $r = $this->channels->publish($post, $t->platform);
            $t->forceFill(['status' => 'published', 'external_id' => $r['id'], 'url' => $r['url'], 'error' => null, 'attempts' => $t->attempts + 1, 'published_at' => now()])->save();
            $ok = true;
        } catch (Throwable $e) {
            $attempts = $t->attempts + 1;
            $t->forceFill(['attempts' => $attempts, 'error' => mb_substr($e->getMessage(), 0, 500), 'status' => $attempts >= SocialPostTarget::MAX_ATTEMPTS ? 'failed' : 'pending'])->save();
            $ok = false;
        }
        $this->settle($post->fresh() ?? $post);

        return $ok;
    }

    /** When every platform is done, the post is published (if any went out) or failed; the first time, teams are told. */
    public function settle(SocialPost $post): void
    {
        $targets = $post->targets()->get();
        if ($targets->contains('status', 'pending') || $post->status !== 'approved') {
            return;
        }
        $published = $targets->where('status', 'published');
        $post->forceFill(['status' => $published->isNotEmpty() ? 'published' : 'failed', 'published_at' => $published->min('published_at')])->save();
        if ($published->isNotEmpty()) {
            self::tellFeatured($post, (string) ($published->firstWhere('platform', 'facebook')->url ?? $published->first()->url ?? ''));
        }
    }

    /** The teams named in the post hear they were featured, with a link to share. */
    public static function tellFeatured(SocialPost $post, string $link): void
    {
        $ids = array_column((array) ($post->data['items'] ?? []), 'team_id');
        $leaders = DB::table('teams')->whereIn('id', $ids)->pluck('leader_id');
        foreach (User::query()->whereIn('id', $leaders)->get() as $u) {
            app(Notifier::class)->send($u, 'social.featured', [
                'headline' => 'Your team is featured: '.SocialPost::KINDS[$post->kind].' in '.$post->group->name,
                'body' => 'Team to Team Referrals just celebrated your team on its social pages. Share it with your clients and followers.',
            ], $link !== '' ? $link : url('/app/performance'), $post->group->industry, $post->group_id);
        }
    }
}
