<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Broker approval for networks whose industry needs it (real estate). A team gives its brokerage and broker; once a
 * super admin or the group owner approves its seat, the broker gets an email link (valid 7 days, reminders on days 3
 * and 6, the team owner can resend) to approve the team, accepting the Platform Terms, or decline it.
 *
 * Until its broker approves, the team only sees its Brokerage page and its city's referrals go to the backup team; a
 * team that has never been approved has its city held 14 days, then released. A team that changes brokerage gives the
 * new one, which goes through the same approval (the old broker is told); meanwhile new referrals pause, and the
 * referrals it already accepted carry on.
 */
final class Brokers
{
    public const LINK_DAYS = 7;

    public const REMIND_AFTER_DAYS = [3, 6];

    public const HOLD_DAYS = 14;

    public function __construct(private readonly Notifier $notifier) {}

    /** The team's current brokerage (the newest one it gave), if any. */
    public static function current(Team $team): ?stdClass
    {
        return DB::table('team_brokerages')->where('team_id', $team->id)->orderByDesc('id')->first();
    }

    public static function approved(Team $team): bool
    {
        return self::current($team)?->status === 'approved';
    }

    /** Whether the team holds or backs up a seat in a network that needs broker approval. */
    public static function required(Team $team): bool
    {
        return Seat::query()->where(fn ($q) => $q->where('primary_team_id', $team->id)->orWhere('backup_team_id', $team->id))
            ->whereHas('group.industry', fn ($q) => $q->where('needs_broker', true))->exists();
    }

    /** The team must wait for its broker before using the platform. */
    public static function gated(Team $team): bool
    {
        $s = self::snapshot($team);

        return $s['required'] && $s['status'] !== 'approved';
    }

    /**
     * The current brokerage status and whether one is required, in one query, remembered for the rest of the request
     * (the gate and the menu both ask on every portal page).
     *
     * @return array{status: ?string, required: bool}
     */
    public static function snapshot(Team $team): array
    {
        $key = 'brokers.snapshot.'.$team->id;
        $request = ! app()->runningInConsole() && app()->bound('request') ? request() : null;
        if ($request !== null && $request->attributes->has($key)) {
            /** @var array{status: ?string, required: bool} */
            return $request->attributes->get($key);
        }
        $row = DB::selectOne(
            'select (select status from team_brokerages where team_id = ? order by id desc limit 1) as status,
                    exists(select 1 from seats s join `groups` g on g.id = s.group_id join industries i on i.id = g.industry_id
                           where i.needs_broker = ? and (s.primary_team_id = ? or s.backup_team_id = ?)) as req',
            [$team->id, true, $team->id, $team->id],
        );
        $out = ['status' => $row?->status !== null ? (string) $row->status : null, 'required' => (bool) ($row->req ?? false)];
        $request?->attributes->set($key, $out);

        return $out;
    }

    /** The team can't receive this network's referrals yet (its broker hasn't approved it). */
    public static function blocks(Team $team, Group $group): bool
    {
        return $group->industry->needs_broker && ! self::approved($team);
    }

    /** The team has had a broker approve it before (so a brokerage change doesn't release its cities). */
    public static function everApproved(Team $team): bool
    {
        return DB::table('team_brokerages')->where('team_id', $team->id)->whereIn('status', ['approved', 'replaced', 'withdrawn'])->whereNotNull('signed_name')->exists();
    }

    /**
     * The team owner gives (or changes) the brokerage. Sent to the broker at once if the team already has a seat that
     * needs it; otherwise kept until the seat is approved.
     *
     * @param  array{brokerage_name: string, broker_name: string, broker_email: string, broker_license: string, license_state: string}  $data
     */
    public function enter(Team $team, array $data, ?User $actor): void
    {
        $old = self::current($team);
        $same = $old !== null && strtolower((string) $old->broker_email) === strtolower($data['broker_email']) && $old->brokerage_name === $data['brokerage_name'];
        if ($old !== null && $old->status === 'approved' && $same) {
            throw ValidationException::withMessages(['broker_email' => 'This broker has already approved your team.']);
        }
        $id = DB::transaction(function () use ($team, $data, $actor, $old) {
            if ($old !== null) {
                DB::table('team_brokerages')->where('id', $old->id)->update(['status' => $old->status === 'approved' ? 'replaced' : 'replaced', 'token_hash' => null, 'updated_at' => now()]);
            }

            return (int) DB::table('team_brokerages')->insertGetId([...$data, 'license_state' => strtoupper($data['license_state']), 'team_id' => $team->id, 'status' => 'draft',
                'entered_by' => $actor?->id, 'created_at' => now(), 'updated_at' => now()]);
        });
        // The broker's account (one per broker email), welcomed now with a link to set a password and give their form.
        [$brokerage, $newAccount] = Brokerages::ensure($data);
        DB::table('team_brokerages')->where('id', $id)->update(['brokerage_id' => $brokerage->id]);
        if (! $same) {
            Brokerages::welcome($brokerage, $team, $newAccount);
        }
        // A brokerage change: tell the broker the team had before that it has moved.
        if ($old !== null && $old->status === 'approved' && ! $same) {
            Mail::to((string) $old->broker_email)->queue(new BrokerMovedMail($team->name, (string) $old->broker_name, (string) $old->brokerage_name, $data['brokerage_name']));
        }
        if (self::required($team)) {
            $this->send($id, $team);
        }
    }

    /** A seat in a network that needs broker approval was given to the team: ask its broker now. */
    public function seatGiven(Team $team, Group $group): void
    {
        if (! $group->industry->needs_broker) {
            return;
        }
        $row = self::current($team);
        if ($row !== null && $row->status === 'draft') {
            $this->send((int) $row->id, $team);
        }
    }

    /** The team owner sends the link again (a fresh 7 days). */
    public function resend(Team $team): void
    {
        $row = self::current($team);
        if ($row === null || ! in_array($row->status, ['pending', 'expired'], true)) {
            throw ValidationException::withMessages(['resend' => 'There is no broker request to send again.']);
        }
        if ($row->sent_at !== null && now()->subMinutes(10)->lt((string) $row->sent_at)) {
            throw ValidationException::withMessages(['resend' => 'The email was just sent. You can send it again in a few minutes.']);
        }
        $this->send((int) $row->id, $team);
    }

    private function send(int $id, Team $team): void
    {
        $token = Str::random(48);
        DB::table('team_brokerages')->where('id', $id)->update(['status' => 'pending', 'token_hash' => hash('sha256', $token), 'sent_at' => now(), 'expires_at' => now()->addDays(self::LINK_DAYS),
            'reminders' => 0, 'sends' => DB::raw('sends + 1'), 'updated_at' => now()]);
        $row = DB::table('team_brokerages')->where('id', $id)->first();
        assert($row !== null);
        Mail::to((string) $row->broker_email)->queue(new BrokerApprovalMail($this->summary($team), (array) $row, url('/broker/'.$token), false));
        $this->tellTeam($team, 'We’ve asked your broker to approve your team', "We emailed {$row->broker_name} at {$row->brokerage_name}. The link is valid for ".self::LINK_DAYS.' days. You can send it again from your Brokerage page.');
    }

    /** The request a link belongs to, if it's still open. */
    public static function byToken(string $token): ?stdClass
    {
        return DB::table('team_brokerages')->where('token_hash', hash('sha256', $token))->first();
    }

    public function approve(string $token, string $typedName, string $ip, string $device): Team
    {
        $row = self::byToken($token);
        abort_if($row === null || $row->status !== 'pending' || now()->gte((string) $row->expires_at), 410, 'This link has expired or was already used.');

        return $this->approveRow($row, $typedName, $ip, $device);
    }

    /**
     * From the broker office: approve one of the brokerage's teams (waiting for approval, or given but not yet sent),
     * decline it, or withdraw an approval (the team's referrals then pause, as for a team waiting for its broker).
     */
    public function office(User $broker, int $rowId, string $action, string $text, string $ip, string $device): Team
    {
        $b = Brokerages::forUser($broker);
        $row = DB::table('team_brokerages')->where('id', $rowId)->first();
        abort_if($b === null || $row === null || (int) $row->brokerage_id !== (int) $b->id, 404);
        abort_unless(DB::table('team_brokerages')->where('team_id', $row->team_id)->max('id') == $row->id, 410, 'This team has given a different brokerage since.');
        $open = in_array($row->status, ['draft', 'pending', 'expired'], true);
        $team = match (true) {
            $action === 'approve' && $open => $this->approveRow($row, $text, $ip, $device),
            $action === 'decline' && $open => $this->declineRow($row, $text),
            $action === 'withdraw' && $row->status === 'approved' => $this->withdrawRow($row, $text),
            default => abort(422, 'That isn’t possible for this team now.'),
        };

        return $team;
    }

    private function withdrawRow(stdClass $row, string $reason): Team
    {
        DB::table('team_brokerages')->where('id', $row->id)->update(['status' => 'withdrawn', 'token_hash' => null, 'decided_at' => now(), 'decline_reason' => $reason, 'updated_at' => now()]);
        $team = Team::query()->findOrFail((int) $row->team_id);
        $this->tellTeam($team, 'Your broker withdrew their approval', "{$row->broker_name} ({$row->brokerage_name}) withdrew their approval of your team: “{$reason}”. New referrals pause until a broker approves your team again. Referrals you already accepted carry on.");
        foreach ($this->groupsOf($team) as $group) {
            $this->tellOwners($group, 'A broker withdrew a team’s approval', "{$row->broker_name} ({$row->brokerage_name}) withdrew their approval of {$team->name}: “{$reason}”.");
        }
        activity('team')->performedOn($team)->event('broker-withdrew')->withProperties(['brokerage' => $row->brokerage_name, 'reason' => $reason])->log("Broker {$row->broker_name} withdrew approval of {$team->name}");

        return $team;
    }

    private function approveRow(stdClass $row, string $typedName, string $ip, string $device): Team
    {
        DB::table('team_brokerages')->where('id', $row->id)->update(['status' => 'approved', 'token_hash' => null, 'decided_at' => now(), 'signed_name' => $typedName,
            'agreement_version' => PlatformTerms::VERSION, 'agreement_hash' => PlatformTerms::hash((string) $row->brokerage_name),
            'signed_ip' => $ip, 'signed_device' => mb_substr($device, 0, 255), 'updated_at' => now()]);
        $team = Team::query()->findOrFail((int) $row->team_id);
        $this->tellTeam($team, 'Your broker approved your team', "{$row->broker_name} ({$row->brokerage_name}) approved your team. You can now use everything: add your assistants and members, and send and receive referrals.");
        foreach ($this->groupsOf($team) as $group) {
            $this->tellOwners($group, 'Broker approved a team', "{$row->broker_name} ({$row->brokerage_name}) approved {$team->name}.");
        }
        activity('team')->performedOn($team)->event('broker-approved')->withProperties(['brokerage' => $row->brokerage_name, 'broker' => $row->broker_name, 'version' => PlatformTerms::VERSION, 'ip' => $ip])->log("Broker {$row->broker_name} ({$row->brokerage_name}) approved {$team->name}");

        return $team;
    }

    public function decline(string $token, string $reason): Team
    {
        $row = self::byToken($token);
        abort_if($row === null || $row->status !== 'pending' || now()->gte((string) $row->expires_at), 410, 'This link has expired or was already used.');

        return $this->declineRow($row, $reason);
    }

    private function declineRow(stdClass $row, string $reason): Team
    {
        DB::table('team_brokerages')->where('id', $row->id)->update(['status' => 'declined', 'token_hash' => null, 'decided_at' => now(), 'decline_reason' => $reason, 'updated_at' => now()]);
        $team = Team::query()->findOrFail((int) $row->team_id);
        $this->tellTeam($team, 'Your broker didn’t approve your team', "{$row->broker_name} ({$row->brokerage_name}) declined: “{$reason}”. Check the details on your Brokerage page, or give a different brokerage.");

        return $team;
    }

    /** Daily: reminders on days 3 and 6, links expire on day 7, and cities held 14 days for a team never approved are released. */
    public function tick(Seats $seats): void
    {
        foreach (DB::table('team_brokerages')->where('status', 'pending')->get() as $row) {
            $team = Team::query()->find((int) $row->team_id);
            if ($team === null) {
                continue;
            }
            if (now()->gte((string) $row->expires_at)) {
                DB::table('team_brokerages')->where('id', $row->id)->update(['status' => 'expired', 'token_hash' => null, 'updated_at' => now()]);
                $this->tellTeam($team, 'Your broker hasn’t replied', "The link we sent {$row->broker_name} has expired. Send it again from your Brokerage page, or give a different brokerage.");

                continue;
            }
            $due = self::REMIND_AFTER_DAYS[(int) $row->reminders] ?? null;
            if ($due !== null && now()->gte(\Carbon\CarbonImmutable::parse((string) $row->sent_at)->addDays($due))) {
                // A fresh link for the reminder; the expiry stays as it was.
                $token = Str::random(48);
                DB::table('team_brokerages')->where('id', $row->id)->update(['token_hash' => hash('sha256', $token), 'reminders' => (int) $row->reminders + 1, 'updated_at' => now()]);
                Mail::to((string) $row->broker_email)->queue(new BrokerApprovalMail($this->summary($team), (array) $row, url('/broker/'.$token), true));
            }
        }
        // Held 14 days from when the team got the seat (or became backup); never for a team changing brokerage.
        $seatsWaiting = Seat::query()->with(['group.industry', 'primary', 'backup'])->whereHas('group.industry', fn ($q) => $q->where('needs_broker', true))
            ->where(fn ($q) => $q->whereNotNull('primary_team_id')->orWhereNotNull('backup_team_id'))->get();
        foreach ($seatsWaiting as $seat) {
            foreach (['primary' => $seat->primary, 'backup' => $seat->backup] as $role => $team) {
                if ($team === null || self::approved($team) || self::everApproved($team)) {
                    continue;
                }
                $since = DB::table('seat_events')->where(['seat_id' => $seat->id, 'team_id' => $team->id])->whereIn('event', ['claimed', 'backup'])->max('created_at');
                if ($since === null || now()->lt(\Carbon\CarbonImmutable::parse((string) $since)->addDays(self::HOLD_DAYS))) {
                    continue;
                }
                if ($role === 'primary') {
                    $seats->release($seat->fresh() ?? $seat, 'broker_not_approved');
                } else {
                    $seat->forceFill(['backup_team_id' => null])->save();
                    DB::table('seat_events')->insert(['seat_id' => $seat->id, 'team_id' => $team->id, 'event' => 'backup_released', 'meta' => json_encode(['reason' => 'broker_not_approved']), 'created_at' => now()]);
                }
                $this->tellTeam($team, "Your {$seat->territory_name} seat was released", 'Your broker didn’t approve your team within '.self::HOLD_DAYS.' days, so the city went to the next team. Once your broker approves you, you can apply again.');
            }
        }
    }

    /**
     * What the broker sees about the team.
     *
     * @return array{team: string, leader: string, leaderEmail: string, members: int, seats: list<string>}
     */
    public function summary(Team $team): array
    {
        $seats = Seat::query()->with('group')->where(fn ($q) => $q->where('primary_team_id', $team->id)->orWhere('backup_team_id', $team->id))->get()
            ->map(fn (Seat $s) => "{$s->territory_name} · {$s->group->name}".($s->backup_team_id === $team->id ? ' (backup)' : ''))->values()->all();

        return ['team' => $team->name, 'leader' => (string) $team->leader->name, 'leaderEmail' => (string) $team->leader->email,
            'members' => DB::table('team_members')->where('team_id', $team->id)->count(), 'seats' => array_values($seats)];
    }

    /** @return list<Group> */
    private function groupsOf(Team $team): array
    {
        return array_values(Group::query()->whereIn('id', Seat::query()->where(fn ($q) => $q->where('primary_team_id', $team->id)->orWhere('backup_team_id', $team->id))->pluck('group_id'))->get()->all());
    }

    private function tellTeam(Team $team, string $headline, string $body): void
    {
        $people = $team->members()->wherePivot('role', 'assistant')->get()->push($team->leader)->filter()->unique('id');
        foreach ($people as $u) {
            $this->notifier->send($u, 'team.broker', ['headline' => $headline, 'body' => $body], url('/app/brokerage'));
        }
    }

    private function tellOwners(Group $group, string $headline, string $body): void
    {
        foreach (User::query()->whereIn('id', DB::table('group_owners')->where('group_id', $group->id)->pluck('user_id'))->get() as $u) {
            $this->notifier->send($u, 'team.broker', ['headline' => $headline, 'body' => $body], url('/app/groups/'.$group->slug.'/applications'));
        }
    }
}
