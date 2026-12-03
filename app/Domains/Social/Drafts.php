<?php

declare(strict_types=1);

namespace App\Domains\Social;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Tier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Drafts celebration posts from each network's results, for its owner to approve:
 *  - in the first week of a month, last month's top referral senders and top closers (top 3 each);
 *  - when a network's closed referrals pass a milestone (10, 25, 50, 100 …), a thank-you to every team.
 *
 * Only live, listed networks in open (Tier A) industries. In restricted industries a public ranking by referral
 * counts could look like a reward for referrals (RESPA section 8), so none are drafted there.
 * Teams that opted out of public posts are never named. Posts never include client details or referral fees.
 */
final class Drafts
{
    public const MILESTONES = [10, 25, 50, 100, 250, 500, 1000, 2500, 5000, 10000];

    /** Drafts not approved within this many days are dropped: old news doesn't celebrate well. */
    public const EXPIRE_DAYS = 14;

    private const WON = ['confirmed', 'auto_confirmed'];

    /** Daily: last month's rankings (first week only), milestones, and expiry. Returns the posts drafted. */
    public static function run(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        $n = 0;
        foreach (self::groups() as $g) {
            if ($today->day <= 7) {
                $n += self::monthly($g, $today->subMonthNoOverflow()->startOfMonth());
            }
            $n += self::milestone($g) ? 1 : 0;
        }
        SocialPost::query()->where('status', 'draft')->where('created_at', '<', $today->subDays(self::EXPIRE_DAYS))->update(['status' => 'expired']);

        return $n;
    }

    /** @return \Illuminate\Support\Collection<int, Group> */
    public static function groups(): \Illuminate\Support\Collection
    {
        return Group::query()->listed()->with('industry')->get()->filter(fn (Group $g) => $g->industry->tier === Tier::Open)->values();
    }

    /** Last month's top senders and top closers for one network (each once). */
    public static function monthly(Group $g, CarbonImmutable $month): int
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $key = $month->format('Y-m');
        $label = $month->format('F Y');
        $n = 0;

        $sent = DB::table('referrals')->where('group_id', $g->id)->where('source', '!=', 'consumer')->whereNull('invalid_at')->where('status', '!=', 'withdrawn')
            ->whereBetween('created_at', [$from, $to])->whereNotNull('sender_team_id')
            ->groupBy('sender_team_id')->selectRaw('sender_team_id as team_id, count(*) as n')->pluck('n', 'team_id')->all();
        if (self::draft($g, 'top_senders', $key, [
            'label' => $label, 'headline' => 'Top referral senders',
            'sub' => 'The teams that sent the most referrals in '.$month->format('F'),
            'items' => self::top($g, $sent, 'referrals sent', 'referral sent'),
        ])) {
            $n++;
        }

        $closed = DB::table('referrals')->where('group_id', $g->id)->whereIn('close_status', self::WON)->whereNull('invalid_at')
            ->whereBetween('close_confirmed_at', [$from, $to])->whereNotNull('receiver_team_id')
            ->groupBy('receiver_team_id')->selectRaw('receiver_team_id as team_id, count(*) as n')->pluck('n', 'team_id')->all();
        if (self::draft($g, 'top_closers', $key, [
            'label' => $label, 'headline' => 'Top closers',
            'sub' => 'The teams that closed the most referrals in '.$month->format('F'),
            'items' => self::top($g, $closed, 'referrals closed', 'referral closed'),
        ])) {
            $n++;
        }

        return $n;
    }

    /** A thank-you when the network's closed referrals pass a new milestone (only the highest one reached). */
    public static function milestone(Group $g): bool
    {
        $closed = DB::table('referrals')->where('group_id', $g->id)->whereIn('close_status', self::WON)->whereNull('invalid_at')->count();
        $reached = collect(self::MILESTONES)->filter(fn ($m) => $m <= $closed)->max();
        if ($reached === null) {
            return false;
        }
        $done = SocialPost::query()->where(['group_id' => $g->id, 'kind' => 'milestone'])->pluck('period_key')->map(fn ($k) => (int) $k)->max() ?? 0;
        if ($reached <= $done) {
            return false;
        }

        return self::draft($g, 'milestone', (string) $reached, [
            'label' => 'Milestone', 'headline' => 'A milestone to celebrate',
            'sub' => 'Thank you to every team in the network', 'items' => [],
            'big' => $reached, 'bigUnit' => 'referrals closed',
        ]);
    }

    /**
     * Create the draft (once per network, kind and period) and queue its artwork. Ranking posts need at least one
     * team that may be named.
     *
     * @param  array<string, mixed>  $data
     */
    public static function draft(Group $g, string $kind, string $key, array $data): bool
    {
        if ($kind !== 'milestone' && ($data['items'] ?? []) === []) {
            return false;
        }
        if (SocialPost::query()->where(['group_id' => $g->id, 'kind' => $kind, 'period_key' => $key])->exists()) {
            return false;
        }
        $data = [...$data, 'group' => $g->name, 'cta' => $kind === 'milestone' ? 'Join the network: teamtoteamreferrals.com' : 'Claim your city: teamtoteamreferrals.com'];
        $post = SocialPost::query()->create([
            'group_id' => $g->id, 'kind' => $kind, 'period_key' => $key, 'headline' => mb_substr((string) $data['headline'], 0, 120),
            'data' => $data, 'caption' => self::caption($g, $kind, $data), 'status' => 'draft',
        ]);
        RenderPost::dispatch($post->id)->afterCommit();

        return true;
    }

    /**
     * The top three teams that may be named, with their city.
     *
     * @param  array<int|string, int|string>  $counts  team id => count
     * @return list<array{team_id: int, name: string, place: string, value: int, unit: string}>
     */
    public static function top(Group $g, array $counts, string $units, string $unit): array
    {
        arsort($counts);
        $teams = DB::table('teams')->whereIn('id', array_keys($counts))->where('social_ok', true)->pluck('name', 'id')->all();
        $out = [];
        foreach ($counts as $id => $n) {
            if (! isset($teams[$id]) || (int) $n < 1) {
                continue;
            }
            $place = DB::table('seats')->where(['group_id' => $g->id, 'primary_team_id' => $id])->orderBy('id')->value('territory_name');
            $out[] = ['team_id' => (int) $id, 'name' => (string) $teams[$id], 'place' => (string) ($place ?? ''), 'value' => (int) $n, 'unit' => (int) $n === 1 ? $unit : $units];
            if (count($out) === 3) {
                break;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $d */
    public static function caption(Group $g, string $kind, array $d): string
    {
        $url = url('/groups/'.$g->slug);
        $tag = '#'.Str::studly((string) $g->industry->name);
        if ($kind === 'milestone') {
            $body = "🎉 {$d['big']} referrals closed in the {$g->name}!\n\nEvery one of them started with a pro sending a client to a trusted, verified pro in another city. Thank you to every team that made it happen.";
        } else {
            $lines = [];
            foreach ($d['items'] as $i => $it) {
                $lines[] = ['🥇', '🥈', '🥉'][$i].' '.$it['name'].($it['place'] !== '' ? " ({$it['place']})" : '').' – '.$it['value'].' '.$it['unit'];
            }
            $body = ($kind === 'top_senders' ? '🏆 Top referral senders' : '🏆 Top closers')." in the {$g->name}, {$d['label']}\n\n".implode("\n", $lines)
                ."\n\nCongratulations, and thank you for looking after each other’s clients.";
        }

        return $body."\n\nOne verified pro per city. Trusted referrals, tracked to the close. Claim your city: {$url}\n\n#TeamToTeamReferrals #Referrals {$tag} #SmallBusiness";
    }

    /** Draw the images (and the reel, when ffmpeg is available), store them, and tell the owners. */
    public static function render(SocialPost $post): void
    {
        if (! PostArt::available()) {
            Log::warning('Social post artwork not rendered: rsvg-convert is not installed.', ['post' => $post->id]);

            return;
        }
        $art = [...$post->data, 'kind' => $post->kind, 'seed' => $post->ulid];
        $key = $post->media_key ?? Str::lower(Str::random(32));
        $disk = Storage::disk('public');
        $disk->put('social/'.$key.'-square.jpg', PostArt::jpeg(PostArt::png(PostArt::svg('square', $art))));
        $disk->put('social/'.$key.'-portrait.jpg', PostArt::jpeg(PostArt::png(PostArt::svg('portrait', $art))));
        $disk->put('social/'.$key.'-story.png', PostArt::png(PostArt::svg('story', $art)));
        $video = false;
        // Reels can be switched off (setting social.video = 0), for example on a small server.
        if (Reel::available() && app(\App\Domains\Platform\Settings\Settings::class)->get('social.video', '1') === '1') {
            try {
                $disk->put('social/'.$key.'-reel.mp4', Reel::render($art));
                $video = true;
            } catch (Throwable $e) {
                Log::warning('Social post reel not rendered.', ['post' => $post->id, 'error' => $e->getMessage()]);
            }
        }
        $first = $post->media_key === null;
        $post->forceFill(['media_key' => $key, 'has_video' => $video])->save();
        if ($first && $post->status === 'draft') {
            self::tellOwners($post);
        }
    }

    public static function tellOwners(SocialPost $post): void
    {
        $g = $post->group;
        foreach (User::query()->whereIn('id', DB::table('group_owners')->where('group_id', $g->id)->pluck('user_id'))->get() as $owner) {
            app(Notifier::class)->send($owner, 'social.draft', [
                'headline' => "A celebration post for {$g->name} is ready for you",
                'body' => SocialPost::KINDS[$post->kind].': review the images and caption, then approve it to post on the Team to Team Referrals pages.',
            ], url('/app/group/'.$g->slug.'/social'), $g->industry, $g->id);
        }
    }
}
