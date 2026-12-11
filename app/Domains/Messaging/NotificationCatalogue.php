<?php

declare(strict_types=1);

namespace App\Domains\Messaging;

use InvalidArgumentException;

/**
 * Every notification the platform sends, defined once: its group, default channels,
 * whether it is urgent (ignores quiet hours, never bundled) and whether members may
 * turn it off. Default wording lives here; admins override it with versioned templates.
 *
 * Merge fields: {pro}, {pros}, {client_term}, {clients_term}, {referral_term}, {fee_term} (the industry's own words), {first_name}, {client}, {city}, {industry}, {team}, {hours}, {days}, {month}, {next_month}, {date}, {device}.
 */
final class NotificationCatalogue
{
    public const CHANNELS = ['mail' => 'Email', 'sms' => 'Text', 'database' => 'In-app', 'push' => 'Push'];

    /**
     * @var array<string, array{group: string, label: string, description: string, channels: list<string>, urgent: bool, locked: bool, title: string, body: string, sms: string}>
     */
    public const TYPES = [
        'referral.waiting' => ['group' => 'Referrals', 'label' => 'New referral waiting for you', 'description' => 'A member sent you a client and the clock is running.', 'channels' => ['mail', 'sms', 'database', 'push'], 'urgent' => true, 'locked' => false,
            'title' => 'New {referral_term}: {client} in {city}', 'body' => '{team} sent you a {client_term} in {city}. Accept or decline within {hours} hours.', 'sms' => 'New t2t {referral_term}: {client} in {city}. Respond within {hours}h: {url}'],
        'referral.unclaimed' => ['group' => 'Referrals', 'label' => 'No one in your team has accepted yet', 'description' => 'For team leaders: halfway to the deadline, nobody in the team has accepted a new referral.', 'channels' => ['mail', 'database', 'push'], 'urgent' => true, 'locked' => false,
            'title' => 'No one has accepted {client} yet', 'body' => 'The {referral_term} for {client} in {city} is still waiting, with about {hours} hours left. Accept it, or assign it to a teammate.', 'sms' => ''],
        'referral.assigned' => ['group' => 'Referrals', 'label' => 'A referral was assigned to you', 'description' => 'When your team leader gives you a referral.', 'channels' => ['mail', 'sms', 'database', 'push'], 'urgent' => true, 'locked' => false,
            'title' => '{leader} assigned you {client}', 'body' => '{leader} gave you the {referral_term} for {client} in {city}. Please contact them soon.', 'sms' => 't2t: {leader} assigned you {client} in {city}. {url}'],
        'referral.deadline' => ['group' => 'Referrals', 'label' => 'Deadline reminders', 'description' => 'Before a response, first contact or update is due.', 'channels' => ['mail', 'sms', 'database', 'push'], 'urgent' => true, 'locked' => false,
            'title' => '{hours} hours left to respond', 'body' => 'Your {referral_term} for {client} in {city} needs a response within {hours} hours.', 'sms' => 't2t: {hours}h left on the {client} {referral_term}. {url}'],
        'referral.accepted' => ['group' => 'Referrals', 'label' => 'Your referral was accepted', 'description' => 'When a pro accepts a client you sent.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => false,
            'title' => '{team} accepted {client}', 'body' => '{team} in {city} accepted your {referral_term} and will contact {client} shortly.', 'sms' => ''],
        'referral.declined' => ['group' => 'Referrals', 'label' => 'Your referral was declined', 'description' => 'When a pro declines, with their reason.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{team} declined {client}', 'body' => '{team} declined the {referral_term}. It has moved to the backup {pro} in {city}.', 'sms' => ''],
        'referral.agreement' => ['group' => 'Referrals', 'label' => 'Referral agreements', 'description' => 'When an agreement is ready to sign and when both sides have signed.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'referral.tax' => ['group' => 'Referrals', 'label' => 'Tax forms (W-9)', 'description' => 'When you need a W-9 on file to be paid a referral fee, and your year-end fee summary.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'referral.message' => ['group' => 'Referrals', 'label' => 'Messages on a referral', 'description' => 'When the other team sends you a message about a referral.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'referral.nurture' => ['group' => 'Referrals', 'label' => 'Future lead check-ins', 'description' => 'A monthly prompt for each long-term lead you’re nurturing.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'referral.update' => ['group' => 'Referrals', 'label' => 'Progress updates', 'description' => 'Stage changes and notes on referrals you sent.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => 'Update on {client}', 'body' => '{team}: {client} is now at “{stage}”. {note}', 'sms' => ''],
        'seat.offered' => ['group' => 'Network', 'label' => 'A seat opened for you', 'description' => 'A city you are waitlisted for became available.', 'channels' => ['mail', 'sms', 'database'], 'urgent' => true, 'locked' => false,
            'title' => '{city} is available to you', 'body' => 'The {industry} seat in {city} is yours to claim for the next {hours} hours.', 'sms' => 't2t: the {city} seat is available to you for {hours}h. Claim it: {url}'],
        'seat.decision' => ['group' => 'Network', 'label' => 'Your seat applications', 'description' => 'Approved, waitlisted or declined, and when you claim a seat.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => true,
            'title' => '{group}: {headline}', 'body' => '{body}', 'sms' => ''],
        'seat.payment' => ['group' => 'Billing', 'label' => 'Seat at risk', 'description' => 'When a payment problem puts your seat into grace, makes it inactive or releases it.', 'channels' => ['mail', 'sms', 'database'], 'urgent' => true, 'locked' => true,
            'title' => '{headline}', 'body' => '{body}', 'sms' => 't2t: {headline}. {url}'],
        'seat.update' => ['group' => 'Network', 'label' => 'Seat activity in groups you run', 'description' => 'For group owners and platform owners: applications, claims, grace, inactive and released seats.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{group}: {headline}', 'body' => '{body}', 'sms' => ''],
        'license.update' => ['group' => 'Account and security', 'label' => 'License verification and expiry', 'description' => 'When a license is verified or rejected, and before it expires.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => true,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'onboarding.nudge' => ['group' => 'Network', 'label' => 'Getting started reminders', 'description' => 'A nudge in your first week if you haven’t applied for a seat yet.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'training.reminder' => ['group' => 'Network', 'label' => 'Training reminders', 'description' => 'A nudge to finish the network training, from the platform or your team leader.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'network.report_card' => ['group' => 'Network', 'label' => 'Monthly report card', 'description' => 'Your month on the network: referrals, response times and your service score.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'network.score' => ['group' => 'Network', 'label' => 'Service score alerts', 'description' => 'A heads-up when your service score dips, with what would help most.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => true,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'seat.challenge' => ['group' => 'Seats', 'label' => 'Seat challenges', 'description' => 'When your seat is challenged, its progress and outcome, and appeals.', 'channels' => ['mail', 'database', 'push'], 'urgent' => true, 'locked' => true,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'profile.lead' => ['group' => 'Referrals', 'label' => 'Leads from your profile', 'description' => 'When someone outside the network refers a client from your public profile.', 'channels' => ['mail', 'database', 'push'], 'urgent' => true, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'network.invite' => ['group' => 'Network', 'label' => 'Invite rewards', 'description' => 'When someone you invited is up and running, and what you earned.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'feed.mention' => ['group' => 'Community', 'label' => 'Mentions', 'description' => 'When someone mentions your team in the feed.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'feed.reply' => ['group' => 'Community', 'label' => 'Replies', 'description' => 'Replies to your posts, and requests to share a win.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'team.broker' => ['group' => 'Referrals', 'label' => 'Broker approval', 'description' => 'Real estate: when we ask your broker to approve your team, when they approve or decline, and if the link expires.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => true,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'team.daily_report' => ['group' => 'Referrals', 'label' => 'Team report at 7am', 'description' => 'For team leaders and assistants: every referral out and in, where each stands, who has it, and what changed since yesterday.', 'channels' => ['mail'], 'urgent' => false, 'locked' => false,
            'title' => 'Team report for {team}', 'body' => 'Your team’s referrals out and in.', 'sms' => ''],
        'feed.digest' => ['group' => 'Community', 'label' => 'Feed digest', 'description' => 'What happened in your network’s feed, daily or weekly (your choice).', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'feed.moderation' => ['group' => 'Community', 'label' => 'Moderation', 'description' => 'For network owners: items hidden after reports.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'referral.minimum' => ['group' => 'Referrals', 'label' => 'Monthly referral minimum', 'description' => 'When your team is behind on the referrals a network asks for each month, and if it becomes inactive there.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => true,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'referral.minimum_last' => ['group' => 'Referrals', 'label' => 'Last days to meet the referral minimum', 'description' => 'Two days before the month ends, if your team still needs to send referrals.', 'channels' => ['mail', 'sms', 'database'], 'urgent' => true, 'locked' => true,
            'title' => '{headline}', 'body' => '{body}', 'sms' => 't2t: {headline}. Send now: {url}'],
        'referral.missed' => ['group' => 'Referrals', 'label' => 'Leads you missed', 'description' => 'When a lead for your city went to another team because your team is inactive there.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'referral.ask' => ['group' => 'Referrals', 'label' => 'Monthly “who do you know?”', 'description' => 'Once a month: a reminder to send referrals for people you know, with what your team sent last month.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'social.draft' => ['group' => 'Network', 'label' => 'Celebration posts to approve', 'description' => 'When a celebration post for a network you own is ready for your approval.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'social.featured' => ['group' => 'Network', 'label' => 'Your team was featured', 'description' => 'When Team to Team Referrals celebrates your team on its social pages.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'network.recap' => ['group' => 'Network', 'label' => 'Monthly recap', 'description' => 'Your network’s month on the 1st: activity, the leaderboard and your badges.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'event.reminder' => ['group' => 'Community', 'label' => 'Event reminders', 'description' => 'A day and an hour before events you’re going to, in your time zone.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'event.update' => ['group' => 'Community', 'label' => 'Event changes', 'description' => 'When an event you’re going to changes or is cancelled, or a place opens up.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => true,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'network.insights' => ['group' => 'Network', 'label' => 'Weekly insights', 'description' => 'For network owners: cities to strengthen, teams to check in with, rising members.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'referral.draft_ready' => ['group' => 'Referrals', 'label' => 'Draft ready', 'description' => 'When a forwarded email, voice note or photo has been turned into a draft referral.', 'channels' => ['mail', 'database', 'push'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'admin.contact' => ['group' => 'Admin', 'label' => 'Messages from the Contact page', 'description' => 'When someone writes through the website.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'admin.support' => ['group' => 'Admin', 'label' => 'Support tickets', 'description' => 'New tickets, replies from customers, tickets assigned to you and missed response times.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'admin.partners' => ['group' => 'Admin', 'label' => 'Partner applications', 'description' => 'When a business applies to advertise in the partner directory.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'network.checkin' => ['group' => 'Network', 'label' => 'Check-ins from your network owner', 'description' => 'A friendly note when deadlines slip.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'network.announcement' => ['group' => 'Network', 'label' => 'Network announcements', 'description' => 'News from your network owner.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => 'News from your network', 'body' => '{body}', 'sms' => ''],
        'growth.tasks' => ['group' => 'Network', 'label' => 'Prospect tasks', 'description' => 'For staff and network owners: prospect tasks that are due, and prospects given to you.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'integrations.attention' => ['group' => 'Account and security', 'label' => 'CRM connections', 'description' => 'When a connected CRM refuses your key, or shows a referral as closed so you can record it.', 'channels' => ['mail', 'database'], 'urgent' => true, 'locked' => false,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'api.webhook_disabled' => ['group' => 'Account and security', 'label' => 'Webhook endpoint switched off', 'description' => 'When one of your team’s webhook endpoints is switched off after failing for 3 days.', 'channels' => ['mail', 'database'], 'urgent' => true, 'locked' => true,
            'title' => '{headline}', 'body' => '{body}', 'sms' => ''],
        'billing.trial_ending' => ['group' => 'Billing', 'label' => 'Free days ending', 'description' => 'When a city’s first lead arrives, and 14, 7 and 1 days before its free days end once its Platform Usage Fee is due to start.', 'channels' => ['mail', 'database'], 'urgent' => false, 'locked' => true,
            'title' => 'Your free days for {city} end in {days} days', 'body' => 'Your {industry} seat in {city} moves to the monthly Platform Usage Fee on {date}.', 'sms' => ''],
        'billing.payment_failed' => ['group' => 'Billing', 'label' => 'Payment problems', 'description' => 'When a card payment fails.', 'channels' => ['mail', 'sms', 'database'], 'urgent' => true, 'locked' => true,
            'title' => 'Your payment didn’t go through', 'body' => 'Update your card to keep your seats active. We’ll retry automatically.', 'sms' => 't2t: your payment failed. Update your card to keep your seats: {url}'],
        'account.security' => ['group' => 'Account and security', 'label' => 'Security alerts', 'description' => 'New sign-ins, password and two-step changes.', 'channels' => ['mail'], 'urgent' => true, 'locked' => true,
            'title' => 'Security alert for your account', 'body' => '{body}', 'sms' => ''],
    ];

    /** @return array{group: string, label: string, description: string, channels: list<string>, urgent: bool, locked: bool, title: string, body: string, sms: string} */
    public static function get(string $type): array
    {
        return self::TYPES[$type] ?? throw new InvalidArgumentException("Unknown notification type {$type}");
    }

    /** @param array<string, scalar|null> $data */
    public static function render(string $text, array $data): string
    {
        return (string) preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => array_key_exists($m[1], $data) ? (string) $data[$m[1]] : $m[0], $text);
    }
}
