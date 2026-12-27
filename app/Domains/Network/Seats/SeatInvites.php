<?php

declare(strict_types=1);

namespace App\Domains\Network\Seats;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/** Invite teams to specific territories, one or many at once. Accepting runs through the normal seat rules. */
final class SeatInvites
{
    public const DAYS = 14;

    public function __construct(private readonly Seats $seats) {}

    /**
     * @param  list<array{email: string, city_id: int, first_name?: ?string, last_name?: ?string}>  $rows
     * @return array{sent: int, skipped: list<string>}
     */
    public function send(Group $group, array $rows, User $inviter, ?string $fromName = null): array
    {
        $sent = 0;
        $skipped = [];
        // The network's owner always invites in their own name; HQ staff invite under the name they type (or the platform's).
        $owner = DB::table('group_owners')->where(['group_id' => $group->id, 'user_id' => $inviter->id])->exists();
        $typed = trim(strip_tags((string) $fromName));
        $from = $owner ? $inviter->name : ($typed !== '' ? mb_substr($typed, 0, 80) : 'Team to Team Referrals');
        $fee = \App\Domains\Billing\UsageFee::settings($group);
        $tokens = \App\Domains\Content\Tokens::company();
        foreach ($rows as $row) {
            $email = strtolower(trim($row['email']));
            $city = City::query()->find($row['city_id']);
            if (! $city instanceof City || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped[] = "{$email}: invalid email or city";

                continue;
            }
            if (! \App\Domains\Network\Groups\GroupCities::allows($group, $city)) {
                $skipped[] = "{$email}: {$city->name} isn’t one of this network’s cities";

                continue;
            }
            $first = trim((string) ($row['first_name'] ?? '')) ?: null;
            $last = trim((string) ($row['last_name'] ?? '')) ?: null;
            $territory = Territory::fromCity($group->industry->territory_unit, $city);
            $seat = Seat::query()->firstOrCreate(['group_id' => $group->id, 'territory_type' => $territory['territory_type'], 'territory_id' => $territory['territory_id']], $territory);
            if (DB::table('seat_invites')->where(['seat_id' => $seat->id, 'email' => $email, 'status' => 'pending'])->where('expires_at', '>', now())->exists()) {
                $skipped[] = "{$email}: already invited to {$seat->territory_name}";

                continue;
            }
            $token = Str::random(48);
            DB::table('seat_invites')->insert(['group_id' => $group->id, 'seat_id' => $seat->id, 'email' => $email, 'first_name' => $first !== null ? mb_substr($first, 0, 60) : null, 'last_name' => $last !== null ? mb_substr($last, 0, 60) : null, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::DAYS), 'invited_by' => $inviter->id, 'created_at' => now(), 'updated_at' => now()]);
            Notification::route('mail', $email)->notify(new SeatInviteNotification($group->name, $seat->territory_name, url('/invites/'.$token), $from, [
                'first' => $first, 'industry' => (string) $group->industry->terms()['pros'], 'industrySlug' => (string) $group->industry->slug, 'expires' => now()->addDays(self::DAYS)->toFormattedDateString(),
                'fee' => $fee['fee'], 'freeDays' => $fee['free_days'], 'feeOn' => $fee['on'], 'company' => $tokens['company_legal_name'], 'support' => $tokens['support_email'],
            ]));
            DB::table('seat_events')->insert(['seat_id' => $seat->id, 'event' => 'invited', 'meta' => json_encode(['email' => $email]), 'actor_id' => $inviter->id, 'created_at' => now()]);
            $sent++;
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /** @return ?stdClass the pending, unexpired invite for this token */
    public function find(string $token): ?stdClass
    {
        /** @var ?stdClass $row */
        $row = DB::table('seat_invites')->where('token_hash', hash('sha256', $token))->where('status', 'pending')->where('expires_at', '>', now())->first();

        return $row;
    }

    /** @return string primary, backup or waitlist */
    public function accept(string $token, User $user): string
    {
        $invite = $this->find($token);
        if ($invite === null) {
            throw ValidationException::withMessages(['invite' => 'This invitation has expired or was already used.']);
        }
        if (strtolower($user->email) !== strtolower((string) $invite->email)) {
            throw ValidationException::withMessages(['invite' => 'This invitation was sent to '.$invite->email.'. Sign in with that email to accept it.']);
        }
        $team = Team::forLeader($user);
        $appId = (int) DB::table('seat_applications')->insertGetId(['group_id' => $invite->group_id, 'team_id' => $team->id, 'seat_id' => $invite->seat_id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $outcome = $this->seats->approve($appId, $invite->invited_by ? User::query()->find((int) $invite->invited_by) : null);
        DB::table('seat_invites')->where('id', $invite->id)->update(['status' => 'accepted', 'accepted_team_id' => $team->id, 'updated_at' => now()]);

        return $outcome;
    }
}
