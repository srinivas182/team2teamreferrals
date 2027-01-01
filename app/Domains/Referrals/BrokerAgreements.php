<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Brokers\BrokerageForms;
use App\Domains\Network\Brokers\Brokerages;
use App\Domains\Network\Brokers\Brokers;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Tier;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Real estate referral agreements, on the receiving team's brokerage's own referral form (BrokerageForms), between
 * the two brokerages through their agents:
 *
 *  1. The sending agent reads the agreement (a page of the referral's details that adopts the attached local form)
 *     and signs before the referral is sent.
 *  2. The receiving agent reads it and signs to accept; the client's contact details only show after that.
 *  3. The receiving broker countersigns (email link or broker office), rejects it with a reason, or uploads a revised form, which
 *     both agents then sign again (the upload is that broker's signature).
 *  4. The sending broker countersigns (or rejects).
 *  5. The signed certificate and the form go to both agents and both brokers.
 *
 * If the referral passes to another team (declined, expired), the agreement is redone for the new team and the
 * sender confirms it again before the new team can accept. Every earlier version is kept. Brokers are reminded on
 * days 3 and 6; after that both teams and the group owners are told the broker hasn't signed. A team whose brokerage
 * has no form yet can't be sent referrals: the sender saves theirs and asks for the form (BrokerageForms::request).
 *
 * Team to Team only provides the software: it is not a party and receives no part of any fee.
 */
final class BrokerAgreements
{
    public const REMIND_AFTER_DAYS = [3, 6];

    public function __construct(private readonly Notifier $notifier) {}

    /** Referrals in this network are signed this way: an open (Tier A) industry where brokers approve teams. */
    public static function applies(Group $group): bool
    {
        return $group->industry->needs_broker && $group->industry->tier === Tier::Open;
    }

    /**
     * What the sender reads before sending: the agreement for this city's team, its form, and a fingerprint so the
     * send can check nothing changed in between.
     *
     * @return array{sections: list<array{title: string, text: string}>, form: array{name: string, brokerage: string, version: int, url: string}, hash: string}
     */
    public function preview(User $sender, Group $group, Seat $seat, Team $receiver, string $client, ?int $feeBasisPoints = null): array
    {
        $form = BrokerageForms::forTeamIn($receiver, $group);
        $team = Team::of($sender) ?? Team::forLeader($sender);
        $fee = $feeBasisPoints !== null ? ['type' => 'percent', 'value' => $feeBasisPoints] : null;
        $sections = $this->sections($group, $seat, $team, $receiver, $sender, $client, (string) $form->brokerage_name, (int) $form->version, (string) $form->file_hash, null, $fee);

        return ['sections' => $sections, 'form' => self::formInfo($form), 'hash' => ReferralAgreements::contentHash($sections)];
    }

    /** @return array{name: string, brokerage: string, version: int, url: string} */
    public static function formInfo(stdClass $form): array
    {
        return ['name' => (string) $form->file_name, 'brokerage' => (string) $form->brokerage_name, 'version' => (int) $form->version, 'url' => '/app/brokerage-forms/'.$form->id.'.pdf'];
    }

    /** A referral was just sent: its agreement, waiting for the sender's signature (given in the same step on the send page). */
    public function created(Referral $ref): void
    {
        $ref->loadMissing(['group.industry', 'seat', 'sender.leader', 'receiver.leader']);
        if (! self::applies($ref->group) || $ref->source === 'consumer' || DB::table('referral_agreements')->where('referral_id', $ref->id)->exists()) {
            return;
        }
        $form = $ref->receiver !== null ? BrokerageForms::forTeamIn($ref->receiver, $ref->group) : null;
        if ($form === null) {
            return;
        }
        DB::table('referral_agreements')->insert(['referral_id' => $ref->id, 'created_at' => now(), 'updated_at' => now()] + $this->fresh($ref, $form));
    }

    /**
     * The sender (or a teammate) signs. On the send page this happens in the same step as sending, checked against the
     * fingerprint of what they read.
     */
    public function senderSigns(Referral $ref, User $user, string $name, string $ip, string $device, ?string $readHash = null): void
    {
        $a = $this->row($ref);
        abort_if($a === null || $a->status !== 'agents', 422, 'There is no agreement waiting for your signature.');
        if ($readHash !== null && ! hash_equals((string) $a->content_hash, $readHash)) {
            throw ValidationException::withMessages(['agreement' => 'The agreement changed while you were reading it. Please read it again.']);
        }
        $team = Team::of($user);
        abort_unless($team !== null && $team->id === $ref->sender_team_id, 403);
        $this->stamp($a, 'sender', $user, $name, $ip, $device);
        ReferralEvents::record($ref, 'signed', $team->id, $user->id, ['side' => 'sender']);
        $this->advance($ref);
    }

    /**
     * Before accepting: the agreement is ready (the sender has signed) and the receiver gave a signature.
     *
     * @param  array<string, mixed>|null  $sign
     */
    public function checkAccept(Referral $ref, ?array $sign): void
    {
        $a = $this->row($ref);
        if ($a !== null && $a->status === 'no_form') {
            throw ValidationException::withMessages(['agreement' => 'Referrals to your team are signed on your brokerage’s referral form, and it isn’t in place yet. Upload it on your Brokerage page (or ask your broker to), then accept.']);
        }
        if ($a === null || $a->status !== 'agents') {
            throw ValidationException::withMessages(['agreement' => 'The referral agreement isn’t ready yet. Please try again in a moment.']);
        }
        if ($a->sender_signed_at === null) {
            throw ValidationException::withMessages(['agreement' => 'The sending team is confirming the referral agreement for your team. You can accept once they have.']);
        }
        if (trim((string) ($sign['name'] ?? '')) === '' || empty($sign['consent'])) {
            throw ValidationException::withMessages(['agreement' => 'Read the referral agreement, then type your name and agree to sign, to accept.']);
        }
    }

    /**
     * The receiver signs as part of accepting (after checkAccept, once the accept went through).
     *
     * @param  array{name: string, ip: string, device: string}  $sign
     */
    public function receiverSigns(Referral $ref, User $user, array $sign): void
    {
        $a = $this->row($ref);
        if ($a === null) {
            return;
        }
        $this->stamp($a, 'receiver', $user, $sign['name'], $sign['ip'], $sign['device']);
        ReferralEvents::record($ref, 'signed', $ref->receiver_team_id, $user->id, ['side' => 'receiver']);
        $this->advance($ref);
    }

    /** An agent signs again after a broker's revision (or the sender confirms after the referral changed teams). */
    public function sign(Referral $ref, User $user, string $name, string $ip, string $device): void
    {
        $a = $this->row($ref);
        abort_if($a === null || $a->status !== 'agents', 422, 'There is no agreement waiting to be signed.');
        $team = Team::of($user);
        $side = $team?->id === $ref->sender_team_id ? 'sender' : ($team?->id === $ref->receiver_team_id ? 'receiver' : null);
        abort_if($side === null, 403);
        if ($side === 'receiver' && $ref->status !== 'accepted') {
            throw ValidationException::withMessages(['name' => 'Sign as part of accepting the referral.']);
        }
        if ($a->{$side.'_signed_at'} !== null) {
            throw ValidationException::withMessages(['name' => 'Your team has already signed.']);
        }
        $this->stamp($a, $side, $user, $name, $ip, $device);
        ReferralEvents::record($ref, 'signed', $team?->id, $user->id, ['side' => $side]);
        $this->advance($ref);
    }

    /**
     * The two teams agreed a different fee before the receiving team accepted: rewrite the agreement at that fee. The
     * referring agent's signature is carried over (they proposed or accepted this fee), so only the receiving team
     * signs, when accepting.
     */
    public function feeChanged(Referral $ref): void
    {
        $a = $this->row($ref);
        if ($a === null || $a->status !== 'agents' || $a->receiver_signed_at !== null) {
            return;
        }
        $form = $ref->receiver !== null ? BrokerageForms::forTeamIn($ref->receiver, $ref->group) : null;
        if ($form === null) {
            return;
        }
        $this->archive($ref, $a, 'fee_changed');
        DB::table('referral_agreements')->where('id', $a->id)->update(['updated_at' => now()] + $this->fresh($ref, $form));
        if ($a->sender_signed_at !== null && $a->sender_signer_id !== null && ($signer = User::query()->find((int) $a->sender_signer_id)) !== null) {
            $this->stamp($this->row($ref) ?? $a, 'sender', $signer, (string) $a->sender_signed_name, (string) $a->sender_ip, (string) $a->sender_device);
            ReferralEvents::record($ref, 'signed', $ref->sender_team_id, $signer->id, ['side' => 'sender', 'reason' => 'fee agreed']);
        }
        $this->advance($ref);
    }

    /** The referral passed to another team: redo the agreement for them; the sender confirms it again. */
    public function receiverChanged(Referral $ref): void
    {
        $a = $this->row($ref);
        $ref->loadMissing(['group.industry', 'seat', 'sender.leader']);
        $ref->refresh();
        if ($a === null || ! in_array($a->status, ['agents', 'rejected', 'no_form'], true)) {
            return;
        }
        $form = $ref->receiver !== null ? BrokerageForms::forTeamIn($ref->receiver, $ref->group) : null;
        if ($form === null) {
            // The new team's brokerage has no form yet: the agreement waits for it, and they're asked for it.
            if ($a->status !== 'no_form') {
                $this->archive($ref, $a, 'receiver_changed');
                DB::table('referral_agreements')->where('id', $a->id)->update(['status' => 'no_form', 'brokerage_form_id' => null, 'updated_at' => now()]);
            }
            if ($ref->receiver !== null) {
                app(BrokerageForms::class)->askFor($ref->receiver, $ref->sender->name);
            }

            return;
        }
        if ($a->status !== 'no_form') {
            $this->archive($ref, $a, 'receiver_changed');
        }
        DB::table('referral_agreements')->where('id', $a->id)->update(['updated_at' => now()] + $this->fresh($ref, $form));
        $this->notifier->send($ref->sender->leader, 'referral.agreement', ['headline' => "Confirm the agreement for {$ref->shortClientName()}",
            'body' => "Your referral now goes to {$ref->receiver?->name}. Please read and sign the updated agreement so they can accept it."], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
    }

    // ---- Brokers (by email link) ----

    /** @return array{0: stdClass, 1: string}|null the agreement and which broker the link is for */
    public static function byToken(string $token): ?array
    {
        $hash = hash('sha256', $token);
        foreach (['receiving_broker', 'sending_broker'] as $b) {
            $a = DB::table('referral_agreements')->where($b.'_token_hash', $hash)->first();
            if ($a !== null) {
                return [$a, $b];
            }
        }

        return null;
    }

    /**
     * An agreement waiting for this broker, from their broker office: which side they sign for (the brokerage whose
     * email matches theirs).
     *
     * @return array{0: stdClass, 1: string, 2: Referral}
     */
    public function forBroker(int $agreementId, User $user): array
    {
        $b = Brokerages::forUser($user);
        $a = DB::table('referral_agreements')->where('id', $agreementId)->first();
        abort_if($b === null || $a === null || ! in_array($a->status, ['receiving_broker', 'sending_broker'], true), 404);
        abort_unless(strtolower((string) $a->{$a->status.'_email'}) === strtolower((string) $b->broker_email), 403);
        $ref = Referral::query()->with(['group.industry', 'group.owners', 'sender.leader', 'receiver.leader', 'seat'])->findOrFail((int) $a->referral_id);

        return [$a, (string) $a->status, $ref];
    }

    /**
     * @param  string|array{0: stdClass, 1: string, 2: Referral}  $link  an email link's token, or forBroker()
     */
    public function brokerApproves(string|array $link, string $name, string $ip, string $device): Referral
    {
        [$a, $b, $ref] = is_array($link) ? $link : $this->brokerLink($link);
        DB::table('referral_agreements')->where('id', $a->id)->update([$b.'_signed_name' => $name, $b.'_signed_at' => now(), $b.'_ip' => $ip, $b.'_device' => mb_substr($device, 0, 255),
            $b.'_token_hash' => null, 'updated_at' => now()]);
        ReferralEvents::record($ref, 'broker_signed', null, null, ['broker' => $b]);
        $this->advance($ref);

        return $ref;
    }

    /** @param  string|array{0: stdClass, 1: string, 2: Referral}  $link */
    public function brokerRejects(string|array $link, string $reason): Referral
    {
        [$a, $b, $ref] = is_array($link) ? $link : $this->brokerLink($link);
        DB::table('referral_agreements')->where('id', $a->id)->update(['status' => 'rejected', 'rejected_by' => $b, 'rejected_reason' => mb_substr($reason, 0, 500), 'rejected_at' => now(),
            $b.'_token_hash' => null, 'updated_at' => now()]);
        ReferralEvents::record($ref, 'broker_rejected', null, null, ['broker' => $b, 'reason' => $reason]);
        $who = $b === 'receiving_broker' ? 'The receiving broker' : 'The referring broker';
        $this->tellAll($ref, "Agreement rejected by a broker: {$ref->shortClientName()}", "{$who} ({$a->{$b.'_name'}}, {$a->{$b.'_brokerage'}}) rejected the referral agreement: “{$reason}”. Please talk to your brokers; the group owner can help.", true);

        return $ref;
    }

    /** The receiving broker uploads their own form for this referral (their signature); both agents sign again. */
    /** @param  string|array{0: stdClass, 1: string, 2: Referral}  $link */
    public function brokerRevises(string|array $link, string $name, UploadedFile $file, string $ip, string $device): Referral
    {
        [$a, $b, $ref] = is_array($link) ? $link : $this->brokerLink($link);
        abort_unless($b === 'receiving_broker', 403, 'Only the receiving broker can give a revised form.');
        $bytes = (string) file_get_contents($file->getRealPath());
        $hash = hash('sha256', $bytes);
        $path = 'referral-forms/revised/'.$ref->ulid.'-'.substr($hash, 0, 12).'.pdf';
        Storage::disk('private')->put($path, $bytes);
        $this->archive($ref, $a, 'broker_revised');
        $sections = $this->sectionsFor($ref, (string) $a->receiving_broker_brokerage, 0, $hash, 'the revised referral form '.$a->receiving_broker_brokerage.' gave for this referral');
        DB::table('referral_agreements')->where('id', $a->id)->update([
            'status' => 'agents', 'sections' => json_encode($sections), 'content_hash' => ReferralAgreements::contentHash($sections),
            'revised_form_path' => $path, 'revised_form_name' => mb_substr($file->getClientOriginalName(), 0, 190), 'revised_form_hash' => $hash,
            'sender_signed_at' => null, 'sender_signed_name' => null, 'sender_signer_id' => null, 'receiver_signed_at' => null, 'receiver_signed_name' => null, 'receiver_signer_id' => null,
            'receiving_broker_signed_name' => $name, 'receiving_broker_signed_at' => now(), 'receiving_broker_ip' => $ip, 'receiving_broker_device' => mb_substr($device, 0, 255), 'receiving_broker_token_hash' => null,
            'updated_at' => now(),
        ]);
        ReferralEvents::record($ref, 'broker_revised', null, null, ['broker' => $b]);
        $this->tellAll($ref, "Please sign the revised agreement: {$ref->shortClientName()}", "{$a->receiving_broker_name} ({$a->receiving_broker_brokerage}) gave their own referral form for this referral. Both teams please read and sign it again. You can keep working with the client meanwhile.", false);

        return $ref;
    }

    /** Daily: remind brokers on days 3 and 6; after that, tell both teams and the group owners once. */
    public function remindBrokers(): void
    {
        foreach (DB::table('referral_agreements')->whereIn('status', ['receiving_broker', 'sending_broker'])->get() as $a) {
            $b = (string) $a->status;
            $sent = $a->{$b.'_sent_at'};
            if ($sent === null) {
                continue;
            }
            $days = (int) now()->parse((string) $sent)->startOfDay()->diffInDays(now()->startOfDay());
            $n = (int) $a->{$b.'_reminders'};
            $ref = Referral::query()->with(['group.industry', 'group.owners', 'sender.leader', 'receiver.leader', 'seat'])->find((int) $a->referral_id);
            if ($ref === null) {
                continue;
            }
            if ($n < count(self::REMIND_AFTER_DAYS) && $days >= self::REMIND_AFTER_DAYS[$n]) {
                $this->mailBroker($ref, $a, $b, true);
                DB::table('referral_agreements')->where('id', $a->id)->update([$b.'_reminders' => $n + 1]);
            } elseif ($n === count(self::REMIND_AFTER_DAYS) && $days >= self::REMIND_AFTER_DAYS[$n - 1] + 2) {
                DB::table('referral_agreements')->where('id', $a->id)->update([$b.'_reminders' => $n + 1]);
                $this->tellAll($ref, "A broker hasn’t signed: {$ref->shortClientName()}", "{$a->{$b.'_name'}} ({$a->{$b.'_brokerage'}}) hasn’t countersigned the referral agreement after two reminders. Please ask them to check their email from Team to Team Referrals.", true);
            }
        }
    }

    // ---- Internals ----

    private function row(Referral $ref): ?stdClass
    {
        $a = DB::table('referral_agreements')->where('referral_id', $ref->id)->first();

        return $a !== null && $a->flow === 'broker' ? $a : null;
    }

    /** @return array{0: stdClass, 1: string, 2: Referral} */
    private function brokerLink(string $token): array
    {
        $found = self::byToken($token);
        abort_if($found === null || $found[0]->status !== $found[1], 410, 'This link has expired or was already used.');
        $ref = Referral::query()->with(['group.industry', 'group.owners', 'sender.leader', 'receiver.leader', 'seat'])->findOrFail((int) $found[0]->referral_id);

        return [$found[0], $found[1], $ref];
    }

    private function stamp(stdClass $a, string $side, User $user, string $name, string $ip, string $device): void
    {
        DB::table('referral_agreements')->where('id', $a->id)->update([$side.'_signer_id' => $user->id, $side.'_signed_name' => mb_substr(trim($name), 0, 160), $side.'_signed_at' => now(),
            $side.'_ip' => $ip, $side.'_device' => mb_substr($device, 0, 255), 'updated_at' => now()]);
    }

    /** Move on once a step is done: agents → receiving broker → sending broker → signed. */
    private function advance(Referral $ref): void
    {
        $a = $this->row($ref);
        if ($a === null) {
            return;
        }
        $ref->loadMissing(['group.industry', 'group.owners', 'sender.leader', 'receiver.leader', 'seat']);
        $next = match (true) {
            $a->sender_signed_at === null || $a->receiver_signed_at === null => 'agents',
            $a->receiving_broker_signed_at === null => 'receiving_broker',
            $a->sending_broker_signed_at === null => 'sending_broker',
            default => 'signed',
        };
        if ($next === $a->status) {
            return;
        }
        DB::table('referral_agreements')->where('id', $a->id)->update(['status' => $next, 'updated_at' => now()]);
        $a->status = $next;
        if ($next === 'signed') {
            $this->complete($ref, $a);
        } elseif ($next !== 'agents') {
            $this->mailBroker($ref, $a, $next, false);
        }
    }

    private function mailBroker(Referral $ref, stdClass $a, string $b, bool $reminder): void
    {
        $email = (string) $a->{$b.'_email'};
        if ($email === '' || str_ends_with(strtolower($email), '.invalid')) {
            return; // none given, or a demo broker (.invalid addresses can never receive mail)
        }
        $token = Str::random(48);
        DB::table('referral_agreements')->where('id', $a->id)->update([$b.'_token_hash' => hash('sha256', $token)] + ($reminder ? [] : [$b.'_sent_at' => now(), $b.'_reminders' => 0]));
        Mail::to($email)->queue(new BrokerAgreementMail(self::summary($ref), $b, (string) $a->{$b.'_name'}, url('/broker/agreement/'.$token), $reminder));
    }

    private function complete(Referral $ref, stdClass $a): void
    {
        $a = DB::table('referral_agreements')->where('id', $a->id)->first();
        assert($a !== null);
        $sections = (array) json_decode((string) $a->sections, true);
        $path = 'agreements/'.$ref->ulid.'.pdf';
        Storage::disk('private')->put($path, \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.broker-agreement', ['ref' => $ref, 'a' => $a, 'sections' => $sections, 'form' => $this->formFile($a)])->output());
        DB::table('referral_agreements')->where('id', $a->id)->update(['pdf_path' => $path, 'updated_at' => now()]);
        ReferralEvents::record($ref, 'agreement_signed', null, null, []);
        $form = $this->formFile($a);
        $files = [['path' => $path, 'name' => 'referral-agreement-'.$ref->ulid.'.pdf']] + ($form !== null ? [1 => ['path' => $form['path'], 'name' => $form['name']]] : []);
        $people = collect([[(string) $a->receiving_broker_email, (string) $a->receiving_broker_name], [(string) $a->sending_broker_email, (string) $a->sending_broker_name]]);
        foreach ([$a->sender_signer_id, $a->receiver_signer_id] as $uid) {
            $u = $uid !== null ? User::query()->find((int) $uid) : null;
            if ($u instanceof User) {
                $people->push([$u->email, $u->name]);
            }
        }
        foreach ($people->filter(fn ($p) => $p[0] !== '')->unique(fn ($p) => strtolower($p[0])) as [$email, $name]) {
            Mail::to($email)->queue(new AgreementSignedMail(self::summary($ref), (string) $name, array_values($files)));
        }
        $this->tellAll($ref, "Agreement signed by everyone: {$ref->shortClientName()}", 'Both agents and both brokers have signed. The signed agreement and the referral form are on the referral and in your email.', false);
    }

    /** @return array{path: string, name: string}|null */
    public function formFile(stdClass $a): ?array
    {
        if ($a->revised_form_path !== null) {
            return ['path' => (string) $a->revised_form_path, 'name' => (string) $a->revised_form_name];
        }
        $f = $a->brokerage_form_id !== null ? DB::table('brokerage_forms')->where('id', $a->brokerage_form_id)->first() : null;

        return $f !== null ? ['path' => (string) $f->file_path, 'name' => (string) $f->file_name] : null;
    }

    /** @return array{client: string, city: string, sender: string, receiver: string, network: string, ref: string} */
    public static function summary(Referral $ref): array
    {
        return ['client' => $ref->shortClientName(), 'city' => (string) $ref->seat->territory_name, 'sender' => (string) $ref->sender->name, 'receiver' => (string) $ref->receiver?->name,
            'network' => (string) $ref->group->name, 'ref' => (string) $ref->ulid];
    }

    private function archive(Referral $ref, stdClass $a, string $reason): void
    {
        DB::table('referral_agreement_history')->insert(['referral_id' => $ref->id, 'reason' => $reason, 'snapshot' => json_encode((array) $a), 'created_at' => now()]);
    }

    /** @return array<string, mixed> a new, unsigned agreement on this form for the referral's current receiver */
    private function fresh(Referral $ref, stdClass $form): array
    {
        $sections = $this->sectionsFor($ref, (string) $form->brokerage_name, (int) $form->version, (string) $form->file_hash, null);
        $sb = $this->brokerage($ref->sender);
        $rb = $ref->receiver !== null ? $this->brokerage($ref->receiver) : null;
        $clear = [];
        foreach (['sender', 'receiver'] as $s) {
            $clear += [$s.'_signer_id' => null, $s.'_signed_name' => null, $s.'_signed_at' => null, $s.'_ip' => null, $s.'_device' => null];
        }
        foreach (['receiving_broker', 'sending_broker'] as $b) {
            $clear += [$b.'_token_hash' => null, $b.'_sent_at' => null, $b.'_signed_name' => null, $b.'_signed_at' => null, $b.'_ip' => null, $b.'_device' => null, $b.'_reminders' => 0];
        }

        return [...$clear, 'status' => 'agents', 'flow' => 'broker', 'scope' => 'form', 'version' => (int) $form->version, 'brokerage_form_id' => $form->id, 'form_hash' => $form->file_hash,
            'revised_form_path' => null, 'revised_form_name' => null, 'revised_form_hash' => null, 'rejected_by' => null, 'rejected_reason' => null, 'rejected_at' => null,
            'sections' => json_encode($sections), 'summary' => json_encode([]), 'content_hash' => ReferralAgreements::contentHash($sections), 'pdf_path' => null,
            'receiving_broker_name' => $rb?->broker_name, 'receiving_broker_email' => $rb?->broker_email, 'receiving_broker_brokerage' => $rb?->brokerage_name,
            'sending_broker_name' => $sb?->broker_name, 'sending_broker_email' => $sb?->broker_email, 'sending_broker_brokerage' => $sb?->brokerage_name];
    }

    /** @return list<array{title: string, text: string}> */
    private function sectionsFor(Referral $ref, string $formBrokerage, int $formVersion, string $formHash, ?string $formLabel): array
    {
        $ref->loadMissing(['group.industry', 'seat', 'sender.leader', 'receiver.leader']);
        $sender = User::query()->find((int) $ref->sender_user_id) ?? $ref->sender->leader;

        return $this->sections($ref->group, $ref->seat, $ref->sender, $ref->receiver, $sender, $ref->client_name, $formBrokerage, $formVersion, $formHash, $formLabel, Fees::forReferral($ref));
    }

    /**
     * The agreement page: the parties (the two brokerages, through their agents), the client, the form it adopts, the
     * fee, Team to Team's role, and how it is signed.
     *
     * @param  array{type: string, value: int}|null  $fee
     * @return list<array{title: string, text: string}>
     */
    private function sections(Group $group, Seat $seat, Team $senderTeam, ?Team $receiver, User $sender, string $client, string $formBrokerage, int $formVersion, string $formHash, ?string $formLabel, ?array $fee = null): array
    {
        $fee ??= Fees::groupDefault($group);
        $sb = $this->brokerage($senderTeam);
        $rb = $receiver !== null ? $this->brokerage($receiver) : null;
        $lic = fn (Team $t): string => (string) (DB::table('team_licenses')->join('states', 'states.id', '=', 'team_licenses.state_id')->where(['team_id' => $t->id, 'industry_id' => $group->industry_id, 'status' => 'verified'])
            ->value('team_licenses.number') ?? 'on file');
        $broker = fn (?stdClass $b, string $fallback): string => $b !== null ? "{$b->brokerage_name} (broker {$b->broker_name}, licence {$b->broker_license} {$b->license_state})" : $fallback;
        $form = $formLabel ?? "the referral form of {$formBrokerage}".($formVersion > 0 ? " (version {$formVersion})" : '');
        $t = $group->industry->terms();
        $protection = (int) data_get($group->rules, 'protection_months', 12);
        $due = (int) data_get($group->rules, 'fee_due_days', 10);

        return [
            ['title' => 'Parties', 'text' => 'This referral agreement is between '.$broker($sb, $senderTeam->name.'’s brokerage')." (the Referring Brokerage), through its agent {$sender->name} of {$senderTeam->name} (licence ".$lic($senderTeam).'), and '
                .$broker($rb, ($receiver !== null ? $receiver->name : 'the receiving team').'’s brokerage').' (the Receiving Brokerage), through its agent of '.($receiver !== null ? $receiver->name : 'the receiving team').' (licence '.($receiver !== null ? $lic($receiver) : 'on file').'), dated '.now()->toFormattedDateString().'.'],
            ['title' => 'Referral', 'text' => "The Referring Brokerage refers {$client}, a {$t['client']} looking for help in {$seat->territory_name}, to the Receiving Brokerage. The {$t['client']} has agreed to be contacted, and has been told that the Referring Brokerage may receive a referral fee from the Receiving Brokerage."],
            ['title' => 'Referral form', 'text' => "The parties adopt {$form}, attached (fingerprint ".substr($formHash, 0, 16).'). This page completes that form with the details of this referral; where they differ, this page governs those details.'],
            ['title' => 'Referral fee', 'text' => 'If the client closes a transaction with the Receiving Brokerage within '.$protection.' months of this agreement, the Receiving Brokerage pays the Referring Brokerage '
                .($fee !== null ? Fees::describe($fee, legal: true) : 'the referral fee stated on the attached form').", within {$due} days of receiving its commission. Fees are paid only brokerage to brokerage, never to or from an agent directly."],
            ['title' => 'Team to Team Referrals', 'text' => 'Team to Team Referrals provides the software only. It is not a party to this agreement and receives no part of any fee.'],
            ['title' => 'Signatures', 'text' => 'Signed electronically by both agents and countersigned by both brokers. A typed name, with the time, IP address and device recorded, is each person’s signature.'],
        ];
    }

    private function brokerage(Team $team): ?stdClass
    {
        $b = Brokers::current($team);

        return $b !== null && $b->status === 'approved' ? $b : null;
    }

    private function tellAll(Referral $ref, string $headline, string $body, bool $owners): void
    {
        $people = collect([$ref->sender->leader, $ref->receiver?->leader])->filter();
        if ($owners) {
            $people = $people->merge($ref->group->owners);
        }
        foreach ($people->unique('id') as $u) {
            $this->notifier->send($u, 'referral.agreement', ['headline' => $headline, 'body' => $body], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
        }
    }
}
