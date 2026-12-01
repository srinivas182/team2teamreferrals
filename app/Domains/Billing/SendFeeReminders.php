<?php

declare(strict_types=1);

namespace App\Domains\Billing;

use App\Domains\Messaging\Notifier;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Referrals\SharingReward;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Daily: keeps teams in groups where sending waives the platform fee up to date, so nobody pays by surprise.
 *
 *  - Every {reminder_days} days after the team's last qualified referral (or since it joined): where it stands.
 *  - 7 days before the fee would start: a last-chance reminder with the date.
 *  - The day the fee starts: one notice, until the team sends again.
 *
 * Each is recorded in fee_reminders, so a rerun never sends twice. Not for annual plans, small groups or paused teams
 * (they hear about the pause separately).
 */
final class SendFeeReminders extends Command
{
    protected $signature = 't2t:billing:fee-reminders';

    protected $description = 'Remind teams about their referral status before the platform fee starts';

    public function handle(Notifier $notifier): int
    {
        $today = CarbonImmutable::today();
        $seats = Seat::query()->with(['group.industry', 'primary.leader'])->whereNotNull('primary_team_id')->where('billing_cycle', 'monthly')
            ->whereIn('status', ['trial', 'active', 'grace'])->whereHas('group', fn ($q) => $q->where('is_sandbox', false))->get();
        foreach ($seats as $seat) {
            $group = $seat->group;
            if (SharingReward::settings($group)['free_join'] || ! SharingReward::on($group) || SharingReward::smallGroup($group)) {
                continue;
            }
            $st = SharingReward::seatStatus($seat);
            if ($st['paused']) {
                continue;
            }
            $s = SharingReward::settings($group);
            $anchor = $this->anchor($seat);
            $fee = '$'.$s['fee'];
            $need = $s['min_referrals'] === 1 ? '1 qualified referral' : "{$s['min_referrals']} qualified referrals";
            $sent = $st['sent'] === 1 ? '1 qualified referral' : "{$st['sent']} qualified referrals";
            $card = BillingAccounts::payerFor($seat) !== null && $seat->primary !== null && BillingAccounts::cardFor($seat->primary) === null ? ' Add a card on the Billing page so your seat keeps running if the fee starts.' : '';
            $msg = null;
            if ($st['feeFree'] && $st['untilDate'] !== null && CarbonImmutable::parse($st['untilDate'])->diffInDays($today, true) === (float) SharingReward::LAST_CHANCE_DAYS && $today->lt(CarbonImmutable::parse($st['untilDate']))) {
                $msg = ['last_chance', $st['untilDate'], "7 days left to keep your platform fee at $0 in {$group->name}",
                    "Send {$need} by {$st['until']} and you pay nothing. If not, the {$fee} a month platform fee starts the next day.{$card}"];
            } elseif (! $st['feeFree'] && $st['reason'] === 'paying') {
                $msg = ['started', $anchor->toDateString(), "Your platform fee in {$group->name} has started",
                    "No qualified referral in the last {$s['window_days']} days, so the {$fee} a month platform fee applies from today, charged by the day. Send {$need} and it stops from that day.{$card}"];
            }
            $days = (int) $anchor->diffInDays($today, true);
            if ($msg === null && $days > 0 && $days % $s['reminder_days'] === 0) {
                $msg = $st['feeFree']
                    ? ['status', $today->toDateString(), "Referral update for {$group->name}: no platform fee until {$st['until']}",
                        ($st['sent'] > 0 ? "You’ve sent {$sent} in the last {$s['window_days']} days. " : '')."Send {$need} by {$st['until']} to keep paying $0.".($st['waiting'] > 0 ? " {$st['waiting']} of your referrals ".($st['waiting'] === 1 ? 'is' : 'are').' still waiting on the other team.' : '')]
                    : ['status', $today->toDateString(), "Referral update for {$group->name}: you’re paying the platform fee",
                        "You haven’t sent a qualified referral in the last {$s['window_days']} days, so the {$fee} a month platform fee applies. Send {$need} and it stops from that day."];
            }
            if ($msg === null) {
                continue;
            }
            [$kind, $key, $headline, $body] = $msg;
            if (DB::table('fee_reminders')->insertOrIgnore(['seat_id' => $seat->id, 'kind' => $kind, 'key' => $key, 'sent_at' => now()]) !== 1) {
                continue;
            }
            $payer = BillingAccounts::payerFor($seat);
            $people = $payer !== null ? BillingAccounts::contacts($payer['type'], $payer['id']) : [];
            if ($seat->primary?->leader !== null) {
                $people[] = $seat->primary->leader;
            }
            foreach (collect($people)->unique('id') as $u) {
                $notifier->send($u, 'billing.fee_status', ['group' => $group->name, 'headline' => $headline, 'body' => $body], url('/app/billing'), $group->industry, $group->id);
            }
        }

        return self::SUCCESS;
    }

    /** Where the reminder count starts: the team's last qualified referral in the group, or when it took the seat. */
    private function anchor(Seat $seat): CarbonImmutable
    {
        $last = DB::table('referrals')->where(['sender_team_id' => $seat->primary_team_id, 'group_id' => $seat->group_id])->whereNull('invalid_at')
            ->whereNotNull('accepted_at')->whereNotNull('first_contact_at')->max('created_at');
        $claimed = DB::table('seat_events')->where(['seat_id' => $seat->id, 'team_id' => $seat->primary_team_id, 'event' => 'claimed'])->max('created_at');
        $dates = array_filter([$last, $claimed]);

        return $dates === [] ? CarbonImmutable::parse((string) $seat->created_at)->startOfDay() : CarbonImmutable::parse((string) max($dates))->startOfDay();
    }
}
