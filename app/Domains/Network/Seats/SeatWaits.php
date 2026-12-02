<?php

declare(strict_types=1);

namespace App\Domains\Network\Seats;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Senders waiting for a city nobody can take right now (its team is inactive there or has no card on file, and there's
 * no backup): their referral is saved as a draft, and they're told with a "send now" link as soon as someone can take
 * it again (the team is reactivated or adds a card, a backup joins, or a new team takes the city).
 */
final class SeatWaits
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Save the sender's referral and wait for the city. Returns the draft's id.
     *
     * @param  array<string, mixed>  $answers
     */
    public function wait(User $sender, Group $group, City $city, Seat $seat, array $answers, ?string $notes): string
    {
        $team = Team::of($sender) ?? Team::forLeader($sender);
        $str = fn (string $k): ?string => isset($answers[$k]) && is_scalar($answers[$k]) && (string) $answers[$k] !== '' ? mb_substr((string) $answers[$k], 0, 190) : null;
        $ulid = strtolower((string) Str::ulid());
        $draft = DB::table('referral_drafts')->insertGetId(['ulid' => $ulid, 'user_id' => $sender->id, 'team_id' => $team->id, 'group_id' => $group->id, 'city_id' => $city->id,
            'client_name' => $str('client_name'), 'client_phone' => $str('client_phone'), 'client_email' => $str('client_email'), 'notes' => $notes,
            'answers' => json_encode(array_diff_key($answers, array_flip(['client_name', 'client_phone', 'client_email']))), 'review' => json_encode([]), 'status' => 'pending',
            'expires_at' => now()->addDays(60), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('seat_waits')->insert(['seat_id' => $seat->id, 'sender_user_id' => $sender->id, 'draft_id' => $draft, 'created_at' => now(), 'updated_at' => now()]);
        // The city's team is inactive there or has no card: it's a lead it missed.
        \App\Domains\Billing\TeamLock::recordMissed($seat, null, (string) ($str('client_name') ?? 'A client'));

        return $ulid;
    }

    /** Someone can take the city's referrals again: everyone waiting is told. */
    public function open(Seat $seat): void
    {
        $seat->loadMissing('group.industry');
        foreach (DB::table('seat_waits')->where('seat_id', $seat->id)->whereNull('notified_at')->get() as $w) {
            if (DB::table('seat_waits')->where('id', $w->id)->whereNull('notified_at')->update(['notified_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }
            $user = User::query()->find((int) $w->sender_user_id);
            $draft = $w->draft_id !== null ? DB::table('referral_drafts')->where('id', $w->draft_id)->value('ulid') : null;
            if ($user !== null) {
                $this->notifier->send($user, 'referral.agreement', ['headline' => "{$seat->territory_name} can take referrals again: send yours now",
                    'body' => "A team can take {$seat->group->name} referrals in {$seat->territory_name} again. Your saved referral is ready to review and send."],
                    url($draft !== null ? '/app/send?draft='.$draft : '/app/send'), $seat->group->industry, $seat->group_id);
            }
        }
    }
}
