<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Tier;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The monthly referral minimum: every team holding a city in a network sends at least the network's minimum number of
 * referrals there each calendar month (default 1; 0 turns it off). It keeps every network made of teams that send.
 *
 *  - Checked from the first full calendar month after the team took the city (seats.minimum_from).
 *  - Counted: referrals the team sent in that network that month, not from the website, and not found to be "not a
 *    real client".
 *  - Reminders to the team (owner and members) on the 21st and 2 days before the month ends while it's behind.
 *  - On the 1st, a team that sent fewer becomes inactive in that network only: its referrals not yet accepted pass to
 *    the backup, new leads go to the backup (or senders choose a nearby team or save and wait), every lead it misses is
 *    listed for it, and its Platform Usage Fee there pauses. Accepted referrals carry on, and it can still send.
 *  - The network's owner or platform staff reactivate it (checked again from the next full month) or release the city.
 *
 * Restricted (Tier B) networks never have a minimum: a referral quota there could be a thing of value given for
 * referrals (RESPA section 8 and similar rules).
 */
final class ReferralMinimum
{
    public function __construct(private readonly Notifier $notifier, private readonly Referrals $referrals) {}

    public static function required(Group $group): int
    {
        return $group->industry->tier === Tier::Open ? max(0, (int) $group->rule('min_referrals')) : 0;
    }

    /** Referrals that count toward the minimum, sent by the team in the network between the two moments. */
    public static function sent(int $teamId, int $groupId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return DB::table('referrals')->where(['sender_team_id' => $teamId, 'group_id' => $groupId])->where('source', '!=', 'consumer')
            ->whereBetween('created_at', [$from, $to])->whereNull('invalid_at')->count();
    }

    /** Whether the seat's team is checked in the month starting on this day. */
    public static function checkedIn(Seat $seat, CarbonImmutable $month): bool
    {
        return $seat->minimum_from !== null && ! CarbonImmutable::parse($seat->minimum_from)->startOfDay()->gt($month);
    }

    /**
     * Where a team stands this month in each network it holds a city in (for its dashboard).
     *
     * @return list<array{group: string, slug: string, required: int, sent: int, needed: int, checked: bool, inactive: bool, startsOn: ?string}>
     */
    public static function status(Team $team): array
    {
        $month = CarbonImmutable::now()->startOfMonth();
        $out = [];
        foreach (self::seatsByGroup(Seat::query()->with('group.industry')->where('primary_team_id', $team->id)->get()) as $seats) {
            $seat = $seats->first();
            assert($seat instanceof Seat);
            $req = self::required($seat->group);
            if ($req === 0) {
                continue;
            }
            $sent = self::sent($team->id, $seat->group_id, $month, CarbonImmutable::now());
            $out[] = ['group' => $seat->group->name, 'slug' => $seat->group->slug, 'required' => $req, 'sent' => $sent, 'needed' => max(0, $req - $sent),
                'checked' => self::checkedIn($seat, $month), 'inactive' => $seats->contains(fn (Seat $s) => $s->referral_paused_at !== null),
                'startsOn' => $seat->minimum_from?->toFormattedDateString()];
        }

        return $out;
    }

    /** Daily: reminders on the 21st and 2 days before month end; on the 1st, last month's check. */
    public function tick(): void
    {
        $today = CarbonImmutable::today();
        if ($today->day === 1) {
            $this->monthEnd($today->subMonthNoOverflow()->startOfMonth());
        }
        $last = $today->day === $today->daysInMonth - 2;
        if ($today->day === 21 || $last) {
            $this->remind($today->startOfMonth(), $last);
        }
    }

    public function remind(CarbonImmutable $month, bool $last): void
    {
        foreach ($this->behind($month, CarbonImmutable::now()) as [$team, $group, $seats, $sent, $req]) {
            $key = 'min_'.$month->format('Ym').($last ? '_last' : '_21');
            if (DB::table('billing_notices')->insertOrIgnore(['seat_id' => (int) $seats->first()?->id, 'kind' => $key, 'sent_at' => now()]) !== 1) {
                continue;
            }
            $need = $req - $sent;
            $end = $month->endOfMonth()->toFormattedDateString();
            $headline = $last ? "2 days left: send {$need} ".($need === 1 ? 'referral' : 'referrals')." in {$group->name}" : "Send {$need} more ".($need === 1 ? 'referral' : 'referrals')." in {$group->name} this month";
            $body = "Each team in {$group->name} sends at least {$req} ".($req === 1 ? 'referral' : 'referrals')." a month. Your team has sent {$sent} this month. Send {$need} more by {$end} to keep getting leads in "
                .$seats->pluck('territory_name')->implode(', ').'. Otherwise your team becomes inactive in this network and new leads go to other teams.';
            foreach ($this->people($team) as $u) {
                $this->notifier->send($u, $last ? 'referral.minimum_last' : 'referral.minimum', ['headline' => $headline, 'body' => $body], url('/app/send'), $group->industry, $group->id);
            }
        }
    }

    /** The month is over: teams that sent fewer than the minimum become inactive in that network. */
    public function monthEnd(CarbonImmutable $month): void
    {
        foreach ($this->behind($month, $month->endOfMonth()) as [$team, $group, $seats, $sent, $req]) {
            $this->pause($team, $group, $seats, $sent, $req, $month);
        }
    }

    /**
     * @param  Collection<int, Seat>  $seats
     */
    private function pause(Team $team, Group $group, Collection $seats, int $sent, int $req, CarbonImmutable $month): void
    {
        foreach ($seats as $seat) {
            if (Seat::query()->whereKey($seat->id)->whereNull('referral_paused_at')->update(['referral_paused_at' => now()]) !== 1) {
                continue;
            }
            self::event($seat, $team, 'referral_paused', ['month' => $month->format('Y-m'), 'sent' => $sent, 'required' => $req]);
            // Its referrals not yet accepted go to the backup now, so no client waits.
            foreach (Referral::query()->with(['seat.backup', 'group.industry', 'sender.leader', 'receiver'])->where(['seat_id' => $seat->id, 'receiver_team_id' => $team->id, 'status' => 'sent'])->get() as $ref) {
                $this->referrals->passOnInactive($ref, "{$team->name} is inactive in {$group->name}");
            }
        }
        $cities = $seats->pluck('territory_name')->implode(', ');
        $body = "Your team sent {$sent} of the {$req} ".($req === 1 ? 'referral' : 'referrals')." {$group->name} asks for each month in ".$month->format('F').'. New leads in '.$cities
            .' now go to other teams. The clients you already accepted are still yours, and you can keep sending referrals. Your Platform Usage Fee there is paused. The network’s owner can reactivate your team.';
        foreach ($this->people($team) as $u) {
            $this->notifier->send($u, 'referral.minimum', ['headline' => "Your team is inactive in {$group->name}", 'body' => $body], url('/app'), $group->industry, $group->id);
        }
        $this->tellOwners($group, "{$team->name} is inactive in {$group->name}", "{$team->name} sent {$sent} of {$req} in ".$month->format('F').". Its leads in {$cities} now go to backups. Reactivate the team or release the city on the group’s Referrals page.");
    }

    /** The network's owner or staff reactivate the team there; it's checked again from the next full month. */
    public function reactivate(Group $group, Team $team, User $by, string $reason): int
    {
        $n = 0;
        foreach (Seat::query()->with('group')->where(['group_id' => $group->id, 'primary_team_id' => $team->id])->whereNotNull('referral_paused_at')->get() as $seat) {
            $seat->forceFill(['referral_paused_at' => null, 'minimum_from' => now()->addMonthNoOverflow()->startOfMonth()->toDateString()])->save();
            self::event($seat, $team, 'referral_resumed', ['reason' => $reason], $by);
            app(\App\Domains\Network\Seats\SeatWaits::class)->open($seat);
            $n++;
        }
        if ($n > 0) {
            activity('team')->causedBy($by)->performedOn($team)->event('referral-reactivated')->withProperties(['group' => $group->slug, 'reason' => $reason])->log("Reactivated {$team->name} in {$group->name}");
            foreach ($this->people($team) as $u) {
                $this->notifier->send($u, 'referral.minimum', ['headline' => "Your team is active again in {$group->name}", 'body' => 'New leads come to your team again, and your Platform Usage Fee there resumes. From '
                    .now()->addMonthNoOverflow()->startOfMonth()->format('F').', send at least '.self::required($group).' '.(self::required($group) === 1 ? 'referral' : 'referrals').' a month there.'], url('/app'), $group->industry, $group->id);
            }
        }

        return $n;
    }

    /**
     * Teams behind on a month: each with its network, its seats there (checked that month), what it sent and needs.
     *
     * @return list<array{0: Team, 1: Group, 2: Collection<int, Seat>, 3: int, 4: int}>
     */
    private function behind(CarbonImmutable $month, CarbonImmutable $until): array
    {
        $seats = Seat::query()->with(['group.industry', 'group.owners', 'primary.leader'])->whereNotNull('primary_team_id')->whereNull('referral_paused_at')
            ->whereIn('status', ['trial', 'active', 'grace'])->whereNotNull('minimum_from')->whereDate('minimum_from', '<=', $month->toDateString())
            ->whereHas('group', fn ($q) => $q->where('is_sandbox', false))->get();
        $out = [];
        foreach (self::seatsByGroup($seats) as $group) {
            $seat = $group->first();
            assert($seat instanceof Seat && $seat->primary !== null);
            $req = self::required($seat->group);
            if ($req === 0) {
                continue;
            }
            $sent = self::sent((int) $seat->primary_team_id, $seat->group_id, $month, $until);
            if ($sent < $req) {
                $out[] = [$seat->primary, $seat->group, $group, $sent, $req];
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, Seat>  $seats
     * @return Collection<string, Collection<int, Seat>>
     */
    private static function seatsByGroup(Collection $seats): Collection
    {
        return $seats->groupBy(fn (Seat $s) => $s->primary_team_id.':'.$s->group_id);
    }

    /** @return Collection<int, User> */
    private function people(Team $team): Collection
    {
        $team->loadMissing('leader');

        return $team->members()->get()->push($team->leader)->filter()->unique('id')->values();
    }

    private function tellOwners(Group $group, string $headline, string $body): void
    {
        foreach ($group->owners()->get()->merge(User::role('super_admin')->get())->unique('id') as $u) {
            /** @var User $u */
            $this->notifier->send($u, 'seat.update', ['group' => $group->name, 'headline' => $headline, 'body' => $body], url('/admin/groups/'.$group->slug.'/referrals'), $group->industry);
        }
    }

    /** @param  array<string, mixed>  $meta */
    private static function event(Seat $seat, Team $team, string $event, array $meta, ?User $by = null): void
    {
        DB::table('seat_events')->insert(['seat_id' => $seat->id, 'team_id' => $team->id, 'event' => $event, 'meta' => json_encode($meta), 'actor_id' => $by?->id, 'created_at' => now()]);
    }
}
