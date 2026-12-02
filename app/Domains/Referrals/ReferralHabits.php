<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use App\Domains\Community\Badges\Leaderboards;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Tier;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Intake\IntakeAddress;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Encouraging referrals: what a team has sent and earned (on the dashboard), where it stands this month, and a
 * monthly "who do you know?" prompt to every member. In restricted (Tier B) networks nothing ranks or counts
 * referrals and nothing mentions fees: those only ever speak about introductions.
 */
final class ReferralHabits
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * The dashboard card.
     *
     * @return array{sentThisMonth: int, sentAllTime: int, acceptedAllTime: int, feesReceived: int, feesExpected: int, topReferrer: bool, rank: array{group: string, place: int, of: int}|null, forward: string|null, showFees: bool, defaultFee: array{type: string, value: int}|null}
     */
    public static function card(Team $team, User $user): array
    {
        $sent = DB::table('referrals')->where('sender_team_id', $team->id)->where('source', '!=', 'consumer');
        $fees = DB::table('referral_fees')->where('payee_team_id', $team->id);
        $groups = Group::query()->with('industry')->whereIn('id', DB::table('seats')->where('primary_team_id', $team->id)->select('group_id'))->get();
        $open = $groups->filter(fn (Group $g) => $g->industry->tier === Tier::Open);

        return [
            'sentThisMonth' => (clone $sent)->where('created_at', '>=', now()->startOfMonth())->count(),
            'sentAllTime' => (clone $sent)->count(),
            'acceptedAllTime' => (clone $sent)->whereNotNull('accepted_at')->count(),
            'feesReceived' => (int) (clone $fees)->where('status', 'received')->sum('amount_cents'),
            'feesExpected' => (int) (clone $fees)->whereIn('status', ['due', 'paid'])->sum('amount_cents'),
            'topReferrer' => DB::table('member_badges')->where(['team_id' => $team->id, 'badge' => 'top_referrer'])->whereNull('revoked_at')->exists(),
            'rank' => self::rank($team, $open->first()),
            'forward' => IntakeAddress::for($user),
            'showFees' => $open->isNotEmpty(),
            'defaultFee' => ($g = $open->first()) !== null ? Fees::groupDefault($g) : null,
        ];
    }

    /**
     * The default referral fee of the team's first open (Tier A) network, for the earnings calculator.
     *
     * @return array{type: string, value: int}|null
     */
    public static function defaultFee(Team $team): ?array
    {
        $g = Group::query()->with('industry')->whereIn('id', DB::table('seats')->where('primary_team_id', $team->id)->select('group_id'))->get()
            ->first(fn (Group $g) => $g->industry->tier === Tier::Open);

        return $g !== null ? Fees::groupDefault($g) : null;
    }

    /**
     * The team's place on this month's board so far, in a network that ranks referrals (only when it has sent one).
     *
     * @return array{group: string, place: int, of: int}|null
     */
    public static function rank(Team $team, ?Group $group): ?array
    {
        if ($group === null || Leaderboards::serviceOnly($group)) {
            return null;
        }
        $rows = Leaderboards::rows($group, CarbonImmutable::now()->startOfMonth(), CarbonImmutable::now());
        $i = collect($rows)->search(fn ($r) => $r['team'] === $team->name && ($r['sent'] ?? 0) > 0);

        return $i === false ? null : ['group' => $group->name, 'place' => $i + 1, 'of' => count($rows)];
    }

    /**
     * Monthly (the 3rd): every member of a team holding a seat is asked who they know. Tier A networks also hear what
     * their team sent last month and, where the network has a default fee, that referrals can earn one.
     */
    public function ask(): int
    {
        $n = 0;
        $last = CarbonImmutable::now()->subMonthNoOverflow();
        foreach (Team::query()->with('leader')->whereIn('id', DB::table('seats')->whereNotNull('primary_team_id')->select('primary_team_id'))->get() as $team) {
            $group = Group::query()->with('industry')->whereIn('id', DB::table('seats')->where('primary_team_id', $team->id)->select('group_id'))->orderBy('id')->first();
            if ($group === null) {
                continue;
            }
            $t = $group->industry->terms();
            $open = $group->industry->tier === Tier::Open;
            $sent = DB::table('referrals')->where('sender_team_id', $team->id)->whereBetween('created_at', [$last->startOfMonth(), $last->endOfMonth()])->count();
            $fee = $open ? Fees::groupDefault($group) : null;
            $people = $team->members()->get()->push($team->leader)->filter()->unique('id');
            foreach ($people as $u) {
                $forward = IntakeAddress::for($u);
                $a = self::article($t['pro']);
                $body = "Is anyone you know moving, or needing {$a} {$t['pro']} in another city? Send a {$t['referral']} in a minute and we’ll match them with a vetted team there.";
                if ($open) {
                    $body .= ' Your team sent '.$sent.' '.($sent === 1 ? $t['referral'] : $t['referral'].'s').' in '.$last->format('F').'.';
                }
                if ($fee !== null) {
                    $body .= ' When '.self::article($t['client']).' '.$t['client'].' you send closes, your brokerage earns a '.$t['fee'].' ('.Fees::describe($fee).').';
                }
                if ($forward !== null) {
                    $body .= " Or just forward an email about them to {$forward}.";
                }
                $this->notifier->send($u, 'referral.ask', ['headline' => 'Who do you know who needs '.$a.' '.$t['pro'].'?', 'body' => $body], url('/app/send'), $group->industry, $group->id);
                $n++;
            }
        }

        return $n;
    }

    private static function article(string $word): string
    {
        return preg_match('/^[aeiou]/i', $word) === 1 ? 'an' : 'a';
    }
}
