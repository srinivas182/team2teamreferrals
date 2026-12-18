<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use stdClass;

/**
 * Each brokerage's own referral form, which real estate agreements into its teams are signed on. Uploaded by the
 * broker (account or email link) or by a team owner (the broker is told and can replace it); versioned.
 *
 * A team that wants to send a referral to a team whose brokerage has no form yet saves it and asks for the form: the
 * receiving team's owner and broker are told, and once it's uploaded everyone waiting gets a link to send. Brokerages
 * without a form are reminded weekly while teams are waiting or could be.
 */
final class BrokerageForms
{
    public const MAX_KB = 10240;

    public const REMIND_DAYS = 7;

    public function __construct(private readonly Notifier $notifier) {}

    public static function current(int $brokerageId): ?stdClass
    {
        return DB::table('brokerage_forms as f')->join('brokerages as b', 'b.id', '=', 'f.brokerage_id')->where(['f.brokerage_id' => $brokerageId, 'f.status' => 'active'])
            ->orderByDesc('f.version')->first(['f.*', 'b.name as brokerage_name']);
    }

    /** The form referrals into this team are signed on: its brokerage's. */
    public static function forTeam(Team $team): ?stdClass
    {
        $b = Brokerages::forTeam($team);

        return $b !== null ? self::current((int) $b->id) : null;
    }

    /**
     * The form referrals into this team are signed on: its brokerage's own form, or else Team to Team's standard
     * broker-to-broker agreement. Never none, so a referral never waits for a form.
     */
    public static function forTeamIn(Team $team, Group $group): stdClass
    {
        unset($group); // the same agreement in every real estate network

        return self::forTeam($team) ?? self::standard();
    }

    /** Whether referrals into this team are signed on the standard agreement (its brokerage has no form of its own). */
    public static function usesStandard(Team $team): bool
    {
        return self::forTeam($team) === null;
    }

    public const STANDARD_EMAIL = 'standard-agreement@teamtoteamreferrals.invalid';

    /** Raise this when the standard agreement's text changes: a new version is made, and signed referrals keep theirs. */
    public const STANDARD_VERSION = 1;

    public static function standardFileName(): string
    {
        return 'Team to Team standard referral agreement v'.self::STANDARD_VERSION.'.pdf';
    }

    /** Team to Team's standard broker-to-broker referral agreement: a PDF kept as the platform brokerage's form. */
    public static function standard(): stdClass
    {
        $id = DB::table('brokerages')->where('broker_email', self::STANDARD_EMAIL)->value('id');
        if ($id === null) {
            $id = DB::table('brokerages')->insertGetId(['name' => 'Team to Team Referrals (standard agreement)', 'broker_name' => 'Team to Team Referrals',
                'broker_email' => self::STANDARD_EMAIL, 'broker_license' => null, 'license_state' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
        $form = self::current((int) $id);
        if ($form !== null && $form->file_name === self::standardFileName()) {
            return $form;
        }
        DB::table('brokerages')->where('id', $id)->update(['name' => 'Team to Team Referrals (standard agreement)', 'updated_at' => now()]);
        $pdf = Pdf::loadView('pdf.standard-agreement', ['version' => self::STANDARD_VERSION])->setPaper('letter')->output();

        return app(self::class)->storeBytes((int) $id, $pdf, self::standardFileName(), 'platform', null);
    }

    /**
     * The team's choice, made when it claims a city (or later on its Brokerage page): the standard agreement, accepted
     * by this person now; or its brokerage's own form (uploaded with the choice).
     */
    public function choose(Team $team, string $choice, User $by, ?UploadedFile $file = null): void
    {
        if ($choice === 'own') {
            $b = Brokerages::forTeam($team);
            abort_if($b === null || $file === null, 422, 'Give your brokerage and its form first.');
            $this->store((int) $b->id, $file, 'team', $by);
        }
        DB::table('teams')->where('id', $team->id)->update(['agreement_choice' => $choice, 'agreement_version' => $choice === 'standard' ? self::STANDARD_VERSION : null,
            'agreement_accepted_at' => now(), 'agreement_accepted_by' => $by->id, 'updated_at' => now()]);
        activity('team')->causedBy($by)->performedOn($team)->event('agreement-choice')->withProperties(['choice' => $choice, 'version' => $choice === 'standard' ? self::STANDARD_VERSION : null])
            ->log($choice === 'standard' ? 'Agreed to use the standard referral agreement' : 'Uploaded the brokerage’s own referral form');
    }

    /**
     * The team's agreement, for its pages.
     *
     * @return array{choice: ?string, usesStandard: bool, acceptedBy: ?string, acceptedAt: ?string, version: ?int}
     */
    public static function choiceOf(Team $team): array
    {
        $t = DB::table('teams')->where('id', $team->id)->first(['agreement_choice', 'agreement_version', 'agreement_accepted_at', 'agreement_accepted_by']);
        $by = $t?->agreement_accepted_by !== null ? User::query()->find((int) $t->agreement_accepted_by) : null;

        return ['choice' => $t?->agreement_choice, 'usesStandard' => self::usesStandard($team), 'acceptedBy' => $by?->name,
            'acceptedAt' => $t?->agreement_accepted_at !== null ? \Carbon\CarbonImmutable::parse((string) $t->agreement_accepted_at)->toFormattedDateString() : null,
            'version' => $t?->agreement_version !== null ? (int) $t->agreement_version : null];
    }

    /** Referrals saved while waiting for a form, and agreements that had none, go ahead on the standard agreement. */
    public function releaseWaiting(): void
    {
        $teams = DB::table('form_requests')->whereNull('fulfilled_at')->distinct()->pluck('receiver_team_id')
            ->merge(DB::table('referral_agreements as a')->join('referrals as r', 'r.id', '=', 'a.referral_id')->where('a.status', 'no_form')->pluck('r.receiver_team_id'))
            ->filter()->unique();
        foreach ($teams as $teamId) {
            $this->fulfilTeams([(int) $teamId]);
        }
    }

    /** @return list<string> */
    public static function fileRules(): array
    {
        return ['file', 'mimes:pdf', 'max:'.self::MAX_KB];
    }

    /** A new form for the brokerage (the last one retires), then everyone waiting for it is told. */
    public function store(int $brokerageId, UploadedFile $file, string $source, ?User $by): stdClass
    {
        $bytes = (string) file_get_contents($file->getRealPath());

        return $this->storeBytes($brokerageId, $bytes, mb_substr($file->getClientOriginalName(), 0, 190), $source, $by);
    }

    public function storeBytes(int $brokerageId, string $bytes, string $name, string $source, ?User $by): stdClass
    {
        $hash = hash('sha256', $bytes);
        $path = 'brokerage-forms/'.$brokerageId.'/'.$hash.'.pdf';
        Storage::disk('private')->put($path, $bytes);
        $id = DB::transaction(function () use ($brokerageId, $path, $name, $hash, $source, $by) {
            $version = (int) DB::table('brokerage_forms')->where('brokerage_id', $brokerageId)->max('version') + 1;
            DB::table('brokerage_forms')->where(['brokerage_id' => $brokerageId, 'status' => 'active'])->update(['status' => 'retired', 'updated_at' => now()]);

            return DB::table('brokerage_forms')->insertGetId(['brokerage_id' => $brokerageId, 'version' => $version, 'file_path' => $path, 'file_name' => $name, 'file_hash' => $hash,
                'status' => 'active', 'source' => $source, 'uploaded_by' => $by?->id, 'created_at' => now(), 'updated_at' => now()]);
        });
        $form = self::current($brokerageId);
        assert($form !== null && (int) $form->id === $id);
        $brokerage = DB::table('brokerages')->where('id', $brokerageId)->first();
        if ($brokerage !== null && $source === 'team' && ! str_ends_with((string) $brokerage->broker_email, '.invalid')) {
            // A team owner uploaded it: the broker sees it and can replace it.
            Mail::to((string) $brokerage->broker_email)->queue(BrokerNoticeMail::formUploaded((string) $brokerage->broker_name, (string) $brokerage->name, $by !== null ? $by->name : 'A team owner', url('/broker/office?tab=form')));
        }
        $this->fulfil($brokerageId);

        return $form;
    }

    /**
     * The sender asked for the receiving team's form: save the referral as a draft, tell the receiving team's owner and
     * broker. Returns the draft's id.
     *
     * @param  array<string, mixed>  $answers
     */
    public function request(User $sender, Group $group, City $city, Team $receiver, array $answers, ?string $notes): string
    {
        $team = Team::of($sender) ?? Team::forLeader($sender);
        $str = fn (string $k): ?string => isset($answers[$k]) && is_scalar($answers[$k]) && (string) $answers[$k] !== '' ? mb_substr((string) $answers[$k], 0, 190) : null;
        $rest = array_diff_key($answers, array_flip(['client_name', 'client_phone', 'client_email']));
        $ulid = strtolower((string) Str::ulid());
        $draft = DB::table('referral_drafts')->insertGetId(['ulid' => $ulid, 'user_id' => $sender->id, 'team_id' => $team->id, 'group_id' => $group->id, 'city_id' => $city->id,
            'client_name' => $str('client_name'), 'client_phone' => $str('client_phone'), 'client_email' => $str('client_email'), 'notes' => $notes, 'answers' => json_encode($rest),
            'review' => json_encode([]), 'status' => 'pending', 'expires_at' => now()->addDays(60), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('form_requests')->insert(['sender_team_id' => $team->id, 'sender_user_id' => $sender->id, 'receiver_team_id' => $receiver->id, 'draft_id' => $draft, 'created_at' => now(), 'updated_at' => now()]);
        $this->askFor($receiver, $team->name);

        return $ulid;
    }

    /** Tell the receiving team's owner and broker that someone is waiting to send them a referral. */
    public function askFor(Team $receiver, string $senderName): void
    {
        $receiver->loadMissing('leader');
        $waiting = DB::table('form_requests')->where('receiver_team_id', $receiver->id)->whereNull('fulfilled_at')->distinct()->count('sender_team_id');
        $this->notifier->send($receiver->leader, 'referral.agreement', ['headline' => "{$senderName} wants to send you a referral",
            'body' => "Referrals to your team are signed on your brokerage’s referral form, and it isn’t in place yet. Upload it on your Brokerage page, or ask your broker to. {$waiting} ".($waiting === 1 ? 'team is' : 'teams are').' waiting.'], url('/app/brokerage'));
        $b = Brokerages::forTeam($receiver);
        if ($b !== null && ! str_ends_with((string) $b->broker_email, '.invalid')) {
            Mail::to((string) $b->broker_email)->queue(BrokerNoticeMail::formNeeded((string) $b->broker_name, (string) $b->name, $receiver->name, $senderName, $waiting, url('/broker/office?tab=form')));
        }
    }

    /** The brokerage has a form now: everyone waiting to send to one of its teams can send. */
    public function fulfil(int $brokerageId): void
    {
        $this->fulfilTeams(array_values(Brokerages::teamRows($brokerageId)->pluck('team_id')->map(fn ($v) => (int) $v)->all()));
    }

    /** @param  list<int>  $teams */
    private function fulfilTeams(array $teams): void
    {
        foreach (DB::table('form_requests')->whereIn('receiver_team_id', $teams)->whereNull('fulfilled_at')->get() as $r) {
            DB::table('form_requests')->where('id', $r->id)->update(['fulfilled_at' => now(), 'updated_at' => now()]);
            $user = User::query()->find((int) $r->sender_user_id);
            $to = Team::query()->find((int) $r->receiver_team_id);
            $draft = DB::table('referral_drafts')->where('id', $r->draft_id)->value('ulid');
            if ($user !== null && $to !== null) {
                $this->notifier->send($user, 'referral.agreement', ['headline' => "You can send your referral to {$to->name} now",
                    'body' => 'Your saved referral is ready to review, sign and send.'], url($draft !== null ? '/app/send?draft='.$draft : '/app/send'));
            }
        }
        // Agreements waiting for the form (a referral that passed to a team without one) are redone now.
        foreach (DB::table('referral_agreements as a')->join('referrals as r', 'r.id', '=', 'a.referral_id')->where('a.status', 'no_form')->whereIn('r.receiver_team_id', $teams)->pluck('r.id') as $refId) {
            $ref = \App\Domains\Referrals\Referral::query()->find((int) $refId);
            if ($ref !== null) {
                app(\App\Domains\Referrals\BrokerAgreements::class)->receiverChanged($ref);
            }
        }
    }

    /**
     * Daily: a brokerage with no form whose team chose to give its own gets a reminder (and that team's owner) every
     * 7 days. Until then that team's referrals are signed on the standard agreement.
     */
    public function remind(): void
    {
        foreach (DB::table('brokerages')->get() as $b) {
            if (self::current((int) $b->id) !== null || ($b->form_reminded_at !== null && now()->subDays(self::REMIND_DAYS)->lt((string) $b->form_reminded_at))) {
                continue;
            }
            // Only teams that said they'd give their brokerage's own form are reminded; the others use the standard agreement.
            $own = DB::table('teams')->where('agreement_choice', 'own')->pluck('id')->map(fn ($v) => (int) $v)->all();
            $rows = Brokerages::teamRows((int) $b->id)->whereIn('status', ['draft', 'pending', 'approved'])->filter(fn ($r) => in_array((int) $r->team_id, $own, true));
            if ($rows->isEmpty() || str_ends_with((string) $b->broker_email, '.invalid')) {
                continue;
            }
            DB::table('brokerages')->where('id', $b->id)->update(['form_reminded_at' => now()]);
            $waiting = DB::table('form_requests')->whereIn('receiver_team_id', $rows->pluck('team_id'))->whereNull('fulfilled_at')->distinct()->count('sender_team_id');
            $line = $waiting > 0 ? " {$waiting} ".($waiting === 1 ? 'team is' : 'teams are').' waiting to send you referrals.' : '';
            Mail::to((string) $b->broker_email)->queue(BrokerNoticeMail::formNeeded((string) $b->broker_name, (string) $b->name, (string) $rows->pluck('team_name')->implode(', '), null, $waiting, url('/broker/office?tab=form')));
            foreach (User::query()->whereIn('id', $rows->pluck('leader_id'))->get() as $owner) {
                $this->notifier->send($owner, 'referral.agreement', ['headline' => 'Upload your brokerage’s referral form',
                    'body' => 'You chose to use your brokerage’s own referral form. Upload it on your Brokerage page, or ask your broker to; until then referrals to your team are signed on the Team to Team standard agreement.'.$line], url('/app/brokerage'));
            }
        }
    }
}
