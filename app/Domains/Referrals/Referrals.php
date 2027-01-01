<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Phone\PhoneNumber;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\FieldRules;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Territory;
use App\Domains\Network\Training\Training;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * The referral engine: route to the right seat, send with the client's consent, accept or decline within the
 * group's deadline, and pass to the backup automatically on a decline or a missed deadline. Every step is on the
 * referral's timeline and both sides are told.
 */
final class Referrals
{
    public const DUPLICATE_DAYS = 90;

    public function __construct(private readonly Training $training, private readonly Notifier $notifier, private readonly IndustryTemplates $templates) {}

    /** @return array{seat: Seat, team: ?Team, role: string, territory: string} */
    public function route(Group $group, City $city): array
    {
        $t = Territory::fromCity($group->industry->territory_unit, $city);
        $seat = Seat::query()->with(['primary', 'backup', 'group'])->firstOrCreate(['group_id' => $group->id, 'territory_type' => $t['territory_type'], 'territory_id' => $t['territory_id']], $t);
        $team = $this->training->receiver($seat);

        return ['seat' => $seat, 'team' => $team, 'role' => $team !== null && $team->id === $seat->primary_team_id ? 'holder' : 'backup', 'territory' => $t['territory_name']];
    }

    /** Groups the person's team can send in: ones it has been approved into. */
    /** @return list<Group> */
    public function groupsFor(User $user): array
    {
        $team = Team::of($user);
        if ($team === null) {
            return [];
        }
        $ids = DB::table('seat_applications')->where(['team_id' => $team->id, 'status' => 'approved'])->pluck('group_id')->unique();

        // Directory (Tier C) networks never route clients between members: they're listings only.
        return array_values(Group::query()->with('industry')->whereIn('id', $ids)->whereHas('industry', fn ($q) => $q->where('tier', '!=', \App\Domains\Network\Industries\Tier::Directory->value))->orderBy('name')->get()->all());
    }

    /**
     * @param  array<string, mixed>  $answers
     * @return array{referral: Referral, duplicate: false}|array{referral: null, duplicate: true}
     */
    public function send(User $sender, Group $group, City $city, array $answers, bool $consent, ?string $notes, bool $confirmDuplicate = false, bool $textClient = false, ?Group $from = null, ?City $clientCity = null, ?int $feeBasisPoints = null): array
    {
        $team = Team::of($sender) ?? Team::forLeader($sender);
        if ($group->industry->tier === \App\Domains\Network\Industries\Tier::Directory) {
            throw ValidationException::withMessages(['group' => 'This is a directory network: clients find pros in the public directory, and members don’t send referrals to each other here.']);
        }
        // A cross-industry introduction is sent from the member's own network into another industry's network.
        $home = $from ?? $group;
        if (! in_array($home->id, array_map(fn (Group $g) => $g->id, $this->groupsFor($sender)), true)) {
            throw ValidationException::withMessages(['group' => 'You can send referrals in groups you’ve been approved into.']);
        }
        if ($from !== null && ! app(\App\Domains\Platform\Modules\Modules::class)->enabled('cross_industry')) {
            throw ValidationException::withMessages(['group' => 'Cross-industry introductions aren’t available.']);
        }
        if ($from !== null && ! Introductions::allowed($from->industry, $group->industry)) {
            throw ValidationException::withMessages(['group' => 'Introductions between these industries aren’t available.']);
        }
        if ($this->training->blocks($sender, $home)) {
            throw ValidationException::withMessages(['group' => 'Finish your network training to start sending referrals in this group.']);
        }
        if (! $consent) {
            throw ValidationException::withMessages(['consent' => 'Your client must agree to be contacted before you send a referral.']);
        }
        $form = $this->templates->resolve('form', $group->industry, $group->id)['body'];
        $clean = [];
        $errors = [];
        foreach ($form as $f) {
            $key = (string) $f['key'];
            if (! FieldRules::shows($f, $answers)) {
                continue; // a question that doesn't apply (an address when they're buying) is neither required nor kept
            }
            $v = $answers[$key] ?? null;
            if (($f['required'] ?? false) && ($v === null || $v === '' || $v === [])) {
                $errors["answers.{$key}"] = ($f['label'] ?? $key).' is required.';
            }
            if ($v !== null && $v !== '') {
                $clean[$key] = is_array($v) ? array_values(array_map('strval', $v)) : (is_bool($v) ? $v : mb_substr((string) $v, 0, 2000));
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $str = fn (string $k): ?string => isset($clean[$k]) && is_string($clean[$k]) ? $clean[$k] : null;
        $phone = $str('client_phone') !== null ? (PhoneNumber::normalize((string) $str('client_phone')) ?? $str('client_phone')) : null;
        $email = $str('client_email') !== null ? strtolower((string) $str('client_email')) : null;
        $clientName = $str('client_name') ?? 'Client';

        $route = $this->route($group, $city);
        if ($route['team'] === null) {
            throw ValidationException::withMessages(['city_id' => "No verified pro can take referrals in {$route['territory']} yet."]);
        }
        if ($route['team']->id === $team->id) {
            throw ValidationException::withMessages(['city_id' => 'That’s your own territory.']);
        }
        // Real estate: referrals are signed on the receiving team's brokerage form; without one the sender saves and asks for it.
        if (! $confirmDuplicate && ($phone || $email) && Referral::query()->where('group_id', $group->id)->where('created_at', '>', now()->subDays(self::DUPLICATE_DAYS))
            ->where(fn ($q) => $q->when($phone, fn ($q) => $q->orWhere('client_phone', $phone))->when($email, fn ($q) => $q->orWhere('client_email', $email)))->exists()) {
            return ['referral' => null, 'duplicate' => true];
        }

        $receiver = $route['team'];
        // Sent to a nearby team because no one holds the client's own city: remember where the client is, and how far.
        $away = $clientCity !== null && $clientCity->id !== $city->id ? ['client_city_id' => $clientCity->id, 'distance_miles' => Assist\Matches::between($clientCity->id, $city->id)] : [];
        // The sender may ask for their own percentage, inside the network's range (else the network's default applies).
        if ($feeBasisPoints !== null) {
            Fees::mustBeInRange($group, 'percent', $feeBasisPoints, 'fee_percent');
        }
        $ref = DB::transaction(function () use ($group, $route, $receiver, $team, $sender, $clean, $phone, $email, $notes, $clientName, $from, $away, $feeBasisPoints) {
            $ref = Referral::create([
                'client_token' => \Illuminate\Support\Str::random(40),
                'group_id' => $group->id, 'introduced_from_group_id' => $from?->id, 'seat_id' => $route['seat']->id, 'sender_team_id' => $team->id, 'sender_user_id' => $sender->id, 'receiver_team_id' => $receiver->id,
                'routed_to' => $route['role'], 'client_name' => $clientName, 'client_phone' => $phone, 'client_email' => $email, 'answers' => $clean, 'notes' => $notes,
                'consent_at' => now(), 'consent_method' => 'sender_attested', 'consent_text' => self::consentText($group),
                'respond_by' => now()->addHours((int) $group->rule('accept_hours')),
            ]);
            if ($away !== []) {
                $ref->forceFill($away)->save();
            }
            if ($feeBasisPoints !== null && Fees::groupDefault($group) !== ['type' => 'percent', 'value' => $feeBasisPoints] && $group->industry->tier === \App\Domains\Network\Industries\Tier::Open) {
                $ref->forceFill(['fee_type' => 'percent', 'fee_value' => $feeBasisPoints])->save();
            }
            $askFee = Fees::forReferral($ref);
            $this->event($ref, 'sent', $team, $sender, ['to' => $receiver->name, 'role' => $route['role']] + ($askFee !== null ? ['fee' => Fees::describe($askFee)] : []));
            $ref->forceFill(['temperature' => Nurture::classify($ref)])->save();

            return $ref;
        });
        app(BrokerAgreements::class)->created($ref);
        // A seat that's inactive (unpaid) sent this to its backup: the holder sees it as missed on their Renew page.
        \App\Domains\Billing\TeamLock::recordMissed($route['seat'], $ref, $clientName);
        if ($clientCity !== null && $clientCity->id !== $city->id) {
            \App\Domains\Billing\TeamLock::recordMissed($this->route($group, $clientCity)['seat'], $ref, $clientName);
        }
        $this->tellReceiver($ref);
        if ($textClient) {
            $this->requestClientConsent($ref);
        }

        return ['referral' => $ref, 'duplicate' => false];
    }

    /**
     * A request from the public ("Find a trusted pro"), placed with a team: the referral is "sent" by the platform's
     * website team, carries the client's own consent, and follows the same accept, backup and timeline flow.
     *
     * @param  array<string, mixed>  $answers
     */
    public function placeConsumerRequest(Group $group, Seat $seat, Team $receiver, string $role, Team $house, stdClass $req, array $answers): Referral
    {
        $ref = DB::transaction(function () use ($group, $seat, $receiver, $role, $house, $req, $answers) {
            $ref = Referral::create([
                'client_token' => \Illuminate\Support\Str::random(40), 'group_id' => $group->id, 'seat_id' => $seat->id, 'sender_team_id' => $house->id, 'sender_user_id' => $house->leader_id,
                'receiver_team_id' => $receiver->id, 'routed_to' => $role, 'source' => 'consumer', 'client_name' => (string) $req->name, 'client_phone' => (string) $req->phone,
                'client_email' => $req->email, 'answers' => $answers, 'notes' => null, 'consent_at' => $req->consent_at, 'consent_method' => 'client_confirmed', 'consent_text' => (string) $req->consent_text,
                'respond_by' => now()->addHours((int) $group->rule('accept_hours')),
            ]);
            $ref->forceFill(['client_confirmed_at' => $req->phone_verified_at])->save();
            $this->event($ref, 'sent', $house, null, ['to' => $receiver->name, 'role' => $role, 'source' => 'consumer']);
            $ref->forceFill(['temperature' => Nurture::classify($ref)])->save();

            return $ref;
        });
        \App\Domains\Billing\TeamLock::recordMissed($seat, $ref, (string) $req->name);
        $this->tellReceiver($ref);

        return $ref;
    }

    /**
     * Accept a referral. Where brokers sign (real estate), the receiver signs the agreement in the same step.
     *
     * @param  array{name?: string, consent?: bool, ip?: string, device?: string}|null  $sign
     */
    public function accept(Referral $ref, User $user, ?array $sign = null): void
    {
        $this->mustReceive($ref, $user);
        $signs = BrokerAgreements::applies($ref->group) && $ref->source !== 'consumer';
        if ($signs) {
            app(BrokerAgreements::class)->checkAccept($ref, $sign);
        }
        $mine = Team::of($user);
        abort_unless($mine !== null && LeadSharing::mayAccept($ref, $mine, $user), 403, LeadSharing::mode($mine ?? new Team) === 'leader'
            ? 'Your team leader gives out new referrals.' : 'It’s a teammate’s turn on this referral right now.');
        // Conditional update: if two teammates tap Accept at the same moment, only one of them gets the referral.
        $won = Referral::query()->whereKey($ref->id)->where(['status' => 'sent', 'receiver_team_id' => $ref->receiver_team_id])
            ->update(['status' => 'accepted', 'accepted_at' => now(), 'receiver_user_id' => $user->id, 'offered_user_id' => null, 'offered_until' => null, 'updated_at' => now()]);
        abort_unless($won === 1, 422, 'This referral is no longer waiting for a decision. A teammate may have accepted it.');
        $ref->refresh();
        if ($signs) {
            app(BrokerAgreements::class)->receiverSigns($ref, $user, ['name' => (string) ($sign['name'] ?? ''), 'ip' => (string) ($sign['ip'] ?? ''), 'device' => (string) ($sign['device'] ?? '')]);
        }
        app(Pipeline::class)->start($ref);
        if ($ref->source === 'consumer') {
            Consumer\ConsumerRequests::accepted($ref);
        }
        app(Nurture::class)->onAccepted($ref);
        Credits::onAccepted($ref);
        app(\App\Domains\Billing\UsageFee::class)->leadAccepted($ref); // a city's first lead starts its Platform Usage Fee
        if ($ref->receiver !== null) {
            app(\App\Domains\Network\Invites\InviteRewards::class)->check($ref->receiver);
        }
        Events\ReferralChanged::dispatch($ref, 'status');
        $this->event($ref, 'accepted', $ref->receiver, $user);
        app(ReferralAgreements::class)->start($ref);
        app(Tax\TaxForms::class)->ask($ref, 'accepted'); // a fee may follow: ask the referring side for its W-9 now, not at payday
        $this->notifier->send($ref->sender->leader, 'referral.accepted', ['client' => $ref->client_name, 'city' => $ref->seat->territory_name, 'team' => (string) $ref->receiver?->name], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
    }

    public function decline(Referral $ref, User $user, string $reason): void
    {
        $this->mustReceive($ref, $user);
        // Declining passes the client on to another team, so only the team's leader or an assistant can do it.
        abort_unless(Visibility::seesAll(Team::of($user) ?? new Team, $user), 403, 'Only your team leader can decline a referral for the team.');
        abort_unless($ref->status === 'sent', 422, 'This referral is no longer waiting for a decision.');
        $this->passOn($ref, $user, 'declined', $reason);
    }

    /** Hourly: referrals past their deadline pass to the backup (or close) as if declined. */
    public function expireOverdue(): int
    {
        $n = 0;
        foreach (Referral::query()->with(['group', 'seat', 'receiver', 'sender'])->where('status', 'sent')->where('respond_by', '<=', now())->get() as $ref) {
            $this->passOn($ref, null, 'expired', 'No response before the deadline');
            $n++;
        }

        return $n;
    }

    /** Who may see a referral: the sending team, and the team that currently has it. */
    public function canView(Referral $ref, User $user): bool
    {
        return Visibility::canView($ref, $user);
    }

    /** One-tap link for the current receiver: opens a confirm screen (never accepts on open, so email scanners can't). */
    /** One-tap accept from the email or text. With $for, accepting from it gives the referral to that teammate. */
    public static function quickLink(Referral $ref, ?User $for = null): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('referrals.quick', $ref->respond_by, ['referral' => $ref->ulid, 'team' => (int) $ref->receiver_team_id, ...($for !== null ? ['u' => $for->id] : [])]);
    }

    /**
     * The leader (or an assistant) gives a waiting referral to a teammate: it is accepted for the team, in that
     * teammate's name, and they are told straight away.
     */
    public function assign(Referral $ref, User $leader, User $member): void
    {
        $team = Team::of($leader);
        abort_unless($team !== null && $team->id === $ref->receiver_team_id && Visibility::seesAll($team, $leader), 403, 'Only your team leader or an assistant can assign referrals.');
        abort_unless($team->roleOf($member) !== null, 422, 'That person isn’t in your team.');
        $this->accept($ref, $leader);
        $ref->forceFill(['receiver_user_id' => $member->id])->save();
        $this->event($ref, 'assigned', $team, $leader, ['to' => $member->name]);
        $ref->loadMissing(['seat', 'group.industry']);
        if ($member->id !== $leader->id) {
            $this->notifier->send($member, 'referral.assigned', ['client' => $ref->client_name, 'city' => $ref->seat->territory_name, 'leader' => $leader->first_name ?: $leader->name], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
        }
    }

    /** @param list<\Illuminate\Http\UploadedFile> $files */
    public function message(Referral $ref, User $user, string $body, array $files = []): void
    {
        $team = Team::of($user);
        abort_unless($team !== null && Visibility::canView($ref, $user), 403);
        $messageId = DB::table('referral_messages')->insertGetId(['referral_id' => $ref->id, 'team_id' => $team->id, 'user_id' => $user->id, 'body' => mb_substr(trim($body), 0, 4000), 'created_at' => now()]);
        if ($files !== []) {
            Attachments::store($ref, $team, $user, (int) $messageId, $files);
            $body = trim($body.' ['.count($files).' file'.(count($files) > 1 ? 's' : '').' attached]');
        }
        $ref->loadMissing(['sender.leader', 'receiver.leader', 'group.industry']);
        $other = $team->id === $ref->sender_team_id ? $ref->receiver : $ref->sender;
        Events\ReferralChanged::dispatch($ref, 'message');
        // Messages to the receiving side go to whoever is working the referral (the teammate who accepted it).
        $to = $other !== null && $other->id === $ref->receiver_team_id ? ($ref->handler() ?? $other->leader) : $other?->leader;
        if ($other !== null && $to !== null && ! Conversations::muted($ref, $to)) {
            $toReceiverEarly = $other->id === $ref->receiver_team_id && $ref->status !== 'accepted';
            $excerpt = mb_strimwidth($toReceiverEarly ? Referral::maskContacts($body) : $body, 0, 160, '…');
            $name = $toReceiverEarly ? $ref->shortClientName() : $ref->client_name;
            $this->notifier->send($to, 'referral.message', ['headline' => "{$team->name} sent a message about {$name}", 'body' => $excerpt, '_reply_to' => ReplyAddress::for($ref, $to)], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
        }
    }

    /** Whether the client can be asked to confirm by text: industry approved, a mobile on file, not opted out. */
    public static function canTextClient(Referral $ref): bool
    {
        return ! $ref->group->is_sandbox && $ref->group->industry->client_texting_approved && $ref->client_phone !== null && $ref->consent_requested_at === null
            && ! DB::table('sms_opt_outs')->where('phone', $ref->client_phone)->whereNotNull('opted_out_at')->exists();
    }

    /** One text per referral asking the client to confirm they want to be contacted. */
    public function requestClientConsent(Referral $ref): bool
    {
        $ref->loadMissing(['group.industry', 'seat', 'sender']);
        if (! self::canTextClient($ref)) {
            return false;
        }
        $token = \Illuminate\Support\Str::random(40);
        $ref->forceFill(['consent_token_hash' => hash('sha256', $token), 'consent_requested_at' => now()])->save();
        $t = $ref->group->industry->terms();
        app(\App\Support\Sms\SmsSender::class)->send((string) $ref->client_phone, "{$ref->sender->name} would like to connect you with a verified {$t['pro']} in {$ref->seat->territory_name} via Team to Team Referrals. Reply YES or tap to confirm: ".url('/c/'.$token).' Reply STOP to opt out.');
        ReferralEvents::record($ref, 'consent_requested', $ref->sender_team_id, null);

        return true;
    }

    public function confirmClient(Referral $ref, string $via): void
    {
        if ($ref->client_confirmed_at !== null) {
            return;
        }
        $ref->loadMissing(['group.industry', 'sender.leader']);
        $ref->forceFill(['client_confirmed_at' => now(), 'consent_method' => 'client_confirmed', 'consent_token_hash' => null])->save();
        ReferralEvents::record($ref, 'client_confirmed', null, null, ['via' => $via]);
        if ($ref->client_phone !== null && $ref->client_token !== null) {
            app(\App\Support\Sms\SmsSender::class)->send($ref->client_phone, 'Thanks! See who will contact you and track your introduction: '.url('/r/'.$ref->client_token));
        }
        $this->notifier->send($ref->sender->leader, 'referral.message', ['headline' => "{$ref->client_name} confirmed by text", 'body' => 'Your client confirmed they want to be contacted. Their consent is now recorded as client-confirmed.'], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
    }

    /** A YES reply to our number confirms the newest pending request from that phone (within 7 days). */
    public function confirmByReply(string $fromE164): bool
    {
        $ref = Referral::query()->where('client_phone', $fromE164)->whereNull('client_confirmed_at')->where('consent_requested_at', '>=', now()->subDays(7))->latest('consent_requested_at')->first();
        if ($ref === null) {
            return false;
        }
        $this->confirmClient($ref, 'reply');

        return true;
    }

    public static function consentText(Group $group): string
    {
        $t = $group->industry->terms();

        $fee = BrokerAgreements::applies($group) ? ' They were told that their agent’s brokerage may receive a referral fee from the brokerage that helps them, and that it doesn’t change what they pay.' : '';

        return "The {$t['client']} agreed to be contacted by a verified {$t['pro']} in their area through Team to Team Referrals, and to share these details for that purpose.{$fee}";
    }

    /** The receiving team became inactive in the network before accepting: the referral goes to the backup now. */
    public function passOnInactive(Referral $ref, string $reason): void
    {
        $this->passOn($ref, null, 'inactive', $reason);
    }

    private function passOn(Referral $ref, ?User $actor, string $why, string $reason): void
    {
        Events\ReferralChanged::dispatch($ref, 'status');
        $from = $ref->receiver;
        $this->event($ref, $why, $from, $actor, ['reason' => $reason]);
        $backup = $ref->seat->backup;
        $tried = DB::table('referral_events')->where('referral_id', $ref->id)->whereIn('event', ['declined', 'expired'])->pluck('team_id')->all();
        $next = $backup !== null && ! in_array($backup->id, $tried, true) && $backup->id !== $ref->sender_team_id && ! $this->training->blocks($backup->leader, $ref->group) ? $backup : null;
        $data = ['client' => $ref->client_name, 'city' => $ref->seat->territory_name, 'team' => (string) $from?->name];
        if ($next !== null) {
            $ref->forceFill(['receiver_team_id' => $next->id, 'routed_to' => 'backup', 'respond_by' => now()->addHours((int) $ref->group->rule('accept_hours')), 'decline_reason' => $reason])->save();
            $this->event($ref, 'passed_to_backup', $next, null);
            app(BrokerAgreements::class)->receiverChanged($ref);
            $this->notifier->send($ref->sender->leader, 'referral.declined', $data, url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
            $this->tellReceiver($ref->fresh() ?? $ref);

            return;
        }
        $ref->forceFill(['status' => $why === 'expired' ? 'expired' : 'declined', 'decline_reason' => $reason])->save();
        if ($ref->source === 'consumer') {
            app(Consumer\ConsumerRequests::class)->toBoard($ref); // nobody in the seat took it: it goes to the open request board

            return;
        }
        $this->notifier->send($ref->sender->leader, 'network.announcement', ['body' => "Your referral for {$ref->client_name} in {$ref->seat->territory_name} couldn’t be placed: {$reason}. No backup was available. You can send it again later or contact us."], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
    }

    private function tellReceiver(Referral $ref): void
    {
        $ref->loadMissing(['receiver', 'sender', 'seat', 'group']);
        if ($ref->receiver === null) {
            return;
        }
        // Who hears depends on how the team shares referrals (LeadSharing). Each person's one-tap link is their own.
        $team = $ref->receiver;
        $ref->forceFill(['offered_user_id' => null, 'offered_until' => null])->save();
        // A routing rule (by city or by type) sends it to one member first.
        if (($to = LeadSharing::routeFor($ref, $team)) !== null) {
            $this->offerTurn($ref, $team, $to, 'rule');

            return;
        }
        $this->shareAsUsual($ref, $team);
    }

    /**
     * A routed (or fallback) offer ran out with nobody accepting: the fallback member next, if there is one who hasn't
     * had it; otherwise it's shared the team's usual way.
     */
    public function offerRanOut(Referral $ref, Team $team): void
    {
        $had = self::hadOffer($ref, $team);
        $fallback = LeadSharing::fallback($team);
        if ($fallback !== null && ! in_array($fallback->id, $had, true)) {
            $this->offerTurn($ref, $team, $fallback, 'fallback');

            return;
        }
        $ref->forceFill(['offered_user_id' => null, 'offered_until' => null])->save();
        DB::table('referral_reminders')->insertOrIgnore(['referral_id' => $ref->id, 'kind' => 'opened', 'cycle' => (string) $team->id, 'sent_at' => now()]);
        $this->shareAsUsual($ref, $team, $had);
    }

    /** @return list<int> who has already been offered this referral in this team */
    public static function hadOffer(Referral $ref, Team $team): array
    {
        return array_values(DB::table('referral_reminders')->where(['referral_id' => $ref->id, 'kind' => 'turn'])->where('cycle', 'like', $team->id.':%')
            ->pluck('cycle')->map(fn ($c) => (int) explode(':', (string) $c)[1])->all());
    }

    /** @param  list<int>  $skip  people already offered it (taking turns skips them) */
    private function shareAsUsual(Referral $ref, Team $team, array $skip = []): void
    {
        $people = match (LeadSharing::mode($team)) {
            'leader' => LeadSharing::leadersAndAssistants($team),
            'turns' => collect([LeadSharing::next($team, $team->turn_last_user_id, $skip)])->filter(),
            default => $team->members()->get()->push($team->leader)->unique('id'),
        };
        if (LeadSharing::mode($team) === 'turns') {
            if (($first = $people->first()) !== null) {
                $this->offerTurn($ref, $team, $first);

                return;
            }
            $people = $team->members()->get()->push($team->leader)->unique('id'); // everyone has had it: open to all
        } elseif (LeadSharing::mode($team) === 'everyone') {
            $people = $people->reject(fn (User $u) => in_array($u->id, $skip, true) && $u->id !== $team->leader_id); // they've already been told
        }
        foreach ($people as $person) {
            $this->tellPerson($ref, $person);
        }
    }

    /** Take turns: offer the referral to one person for the members' time, and remember whose turn it was. */
    public function offerTurn(Referral $ref, Team $team, User $person, ?string $why = null): void
    {
        $until = now()->addMinutes(LeadSharing::memberMinutes($team, $ref->group));
        $ref->forceFill(['offered_user_id' => $person->id, 'offered_until' => $until->lt($ref->respond_by) ? $until : $ref->respond_by])->save();
        if ($why === null) {
            DB::table('teams')->where('id', $team->id)->update(['turn_last_user_id' => $person->id]); // a rule or the fallback doesn't use up a turn
        }
        DB::table('referral_reminders')->insertOrIgnore(['referral_id' => $ref->id, 'kind' => 'turn', 'cycle' => $team->id.':'.$person->id, 'sent_at' => now()]);
        $this->event($ref, 'offered', $team, null, ['to' => $person->name] + ($why !== null ? ['why' => $why] : []));
        $this->tellPerson($ref, $person);
    }

    private function tellPerson(Referral $ref, User $person): void
    {
        $data = ['client' => $ref->shortClientName(), 'city' => $ref->seat->territory_name, 'team' => $ref->sender->name, 'hours' => (int) $ref->group->rule('accept_hours')];
        $this->notifier->send($person, 'referral.waiting', $data, self::quickLink($ref, $person->id === $ref->receiver?->leader_id ? null : $person), $ref->group->industry, $ref->group_id);
    }

    private function mustReceive(Referral $ref, User $user): void
    {
        $team = Team::of($user);
        abort_unless($team !== null && $team->id === $ref->receiver_team_id, 403);
    }

    /** @param array<string, mixed> $meta */
    private function event(Referral $ref, string $event, ?Team $team, ?User $actor, array $meta = []): void
    {
        ReferralEvents::record($ref, $event, $team?->id, $actor?->id, $meta);
    }
}
