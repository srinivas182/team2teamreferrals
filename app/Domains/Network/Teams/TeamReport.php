<?php

declare(strict_types=1);

namespace App\Domains\Network\Teams;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Pipeline;
use App\Domains\Referrals\Referral;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The team report, for the leader and assistants: every referral the team has out (sent to other teams) and in
 * (received from them), network by network: where each one stands, who on each side has it, what needs a look, and
 * what changed in the last day. The page, the CSV and the 7am email are all built from this.
 *
 * Open referrals always show, however old; finished ones (won, lost, declined, not accepted in time) only when they
 * finished inside the chosen period. Clients show in full on the page and CSV (as on the referral itself; for
 * referrals in, only once accepted); the email uses the short name ("Jane D."). Contact details never appear.
 *
 * Status colours ("tones") are fixed: waiting is amber, a network's working stages take blue, violet, teal and indigo
 * in pipeline order, won is green, and lost or not taken are grey.
 */
final class TeamReport
{
    public const PERIODS = [7, 30, 90];

    private const STAGE_TONES = ['s1', 's2', 's3', 's4'];

    public function __construct(private readonly Pipeline $pipeline) {}

    /**
     * @param  array{days?: int, group?: ?int, member?: ?int}  $filters
     * @return array{kpis: array<string, int>, networks: list<array<string, mixed>>, attention: list<array<string, string>>, changes: list<array<string, string>>}
     */
    public function build(Team $team, array $filters = [], ?User $viewer = null): array
    {
        $days = in_array($filters['days'] ?? 30, self::PERIODS, true) ? (int) ($filters['days'] ?? 30) : 30;
        $since = CarbonImmutable::now()->subDays($days);
        $rows = $this->rows($team, 'out', $since, $filters, $viewer)->merge($this->rows($team, 'in', $since, $filters, $viewer));
        $open = fn (Collection $c) => $c->whereIn('kind', ['waiting', 'open']);

        $networks = $rows->groupBy('networkSlug')->map(function (Collection $g) use ($open) {
            $side = function (Collection $c) use ($open) {
                $stages = $open($c)->groupBy('stage')->map(fn (Collection $s, $label) => ['label' => (string) $label, 'tone' => (string) ($s->first()['tone'] ?? 's1'),
                    'count' => $s->count(), 'order' => (int) $s->min('order')])->sortBy('order')->values()
                    ->map(fn ($s) => ['label' => $s['label'], 'tone' => $s['tone'], 'count' => $s['count']])->all();
                $finished = $c->whereNotIn('kind', ['waiting', 'open'])->countBy('kind');

                return ['open' => $open($c)->count(), 'stages' => array_values($stages), 'won' => (int) ($finished['won'] ?? 0), 'lost' => (int) ($finished['lost'] ?? 0),
                    // Open first, by pipeline order (oldest in its stage first), then the finished ones.
                    'rows' => array_values($c->sortBy(fn ($r) => [in_array($r['kind'], ['waiting', 'open'], true) ? 0 : 1, $r['order'], -$r['days']])
                        ->map(fn ($r) => array_diff_key($r, ['order' => 1, 'networkSlug' => 1]))->all())];
            };

            return ['slug' => (string) ($g->first()['networkSlug'] ?? ''), 'name' => (string) ($g->first()['network'] ?? ''), 'out' => $side($g->where('dir', 'out')), 'in' => $side($g->where('dir', 'in'))];
        })->sortBy('name')->values()->all();

        $attention = $rows->filter(fn ($r) => $r['flags'] !== [])->sortByDesc('days')->map(fn ($r) => ['id' => (string) $r['id'], 'client' => (string) $r['client'], 'clientShort' => (string) $r['clientShort'],
            'dir' => (string) $r['dir'], 'network' => (string) $r['network'], 'text' => self::attentionText($r)])->values()->all();
        $out = $rows->where('dir', 'out');
        $in = $rows->where('dir', 'in');

        return [
            'kpis' => ['out' => $open($out)->count(), 'outWaiting' => $out->where('kind', 'waiting')->count(), 'in' => $open($in)->count(), 'inWaiting' => $in->where('kind', 'waiting')->count(),
                'won' => $rows->where('kind', 'won')->count(), 'lost' => $rows->where('kind', 'lost')->count(), 'attention' => count($attention), 'days' => $days, 'networks' => count($networks)],
            'networks' => array_values($networks),
            'attention' => array_values($attention),
            'changes' => $this->changes($team, CarbonImmutable::now()->subDay(), $filters, $viewer),
        ];
    }

    /**
     * One direction's referrals as report rows.
     *
     * @param  array{days?: int, group?: ?int, member?: ?int}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(Team $team, string $dir, CarbonImmutable $since, array $filters, ?User $viewer): Collection
    {
        $mine = $dir === 'out' ? 'sender_team_id' : 'receiver_team_id';
        $person = $dir === 'out' ? 'sender_user_id' : 'receiver_user_id';
        $refs = Referral::query()->with(['group.industry', 'seat:id,territory_name', 'sender:id,name', 'receiver:id,name'])->where($mine, $team->id)
            ->when($filters['group'] ?? null, fn ($q, $g) => $q->where('group_id', $g))
            ->when($filters['member'] ?? null, fn ($q, $m) => $q->where($person, $m))
            ->where(fn ($q) => $q->where('status', 'sent')->orWhere(fn ($q) => $q->where('status', 'accepted')->whereNull('closed_at'))
                ->orWhere(fn ($q) => $q->where('status', 'accepted')->where('closed_at', '>=', $since))
                ->orWhere(fn ($q) => $q->whereIn('status', ['declined', 'expired'])->where('updated_at', '>=', $since)))
            ->orderByDesc('created_at')->limit(500)->get();
        $people = User::query()->whereIn('id', $refs->pluck('sender_user_id')->merge($refs->pluck('receiver_user_id'))->filter()->unique())->get()->keyBy('id');
        $who = function (?int $id) use ($people, $viewer): array {
            $u = $id !== null ? $people->get($id) : null;
            if (! $u instanceof User) {
                return [null, null, null];
            }
            $you = $viewer !== null && $viewer->id === $u->id;

            return [$you ? 'You' : $u->name, $you ? 'You' : self::short($u), mb_strtoupper(mb_substr((string) $u->first_name, 0, 1).mb_substr((string) $u->last_name, 0, 1))];
        };

        /** @var Collection<int, array<string, mixed>> $rows */
        $rows = $refs->map(function (Referral $r) use ($dir, $who) {
            $state = $this->state($r);
            [$our, $ourShort, $ourInitials] = $who($dir === 'out' ? $r->sender_user_id : $r->receiver_user_id);
            [$their, $theirShort] = $who($dir === 'out' ? $r->receiver_user_id : $r->sender_user_id);

            return [
                'id' => $r->ulid,
                'dir' => $dir,
                'client' => $dir === 'in' && $r->status !== 'accepted' ? $r->shortClientName() : $r->client_name,
                'clientShort' => $r->shortClientName(),
                'network' => $r->group->name,
                'networkSlug' => $r->group->slug,
                'city' => $r->seat->territory_name,
                // Out: who on our team sent it, to which team and who there has it. In: which team and who sent it, who on our team has it.
                'ourPerson' => $our, 'ourShort' => $ourShort, 'ourInitials' => $ourInitials,
                'otherTeam' => $dir === 'out' ? $r->receiver?->name : $r->sender->name,
                'otherPerson' => $their, 'otherShort' => $theirShort,
                'stage' => $state['label'],
                'tone' => $state['tone'],
                'kind' => $state['kind'],
                'order' => $state['order'],
                'days' => (int) CarbonImmutable::parse($r->stage_changed_at ?? $r->created_at)->diffInDays(now()),
                'sent' => $r->created_at->isToday() ? 'today' : $r->created_at->format('j M'),
                'flags' => $this->flags($r, $state),
            ];
        });

        return $rows;
    }

    /**
     * The longer line for the Needs attention list: "Reply due in 5h, not accepted yet by Red Rock Solar", "9 days in Quote sent (limit 7) at Apex Roofing".
     *
     * @param  array<string, mixed>  $r
     */
    private static function attentionText(array $r): string
    {
        $where = $r['dir'] === 'out' && $r['otherTeam'] ? (string) $r['otherTeam'] : null;

        return implode(' · ', array_map(fn (string $f) => match (true) {
            str_starts_with($f, 'Reply due') => $f.($r['dir'] === 'out' ? ', not accepted yet'.($where ? " by {$where}" : '') : ', not accepted yet'),
            str_starts_with($f, 'Over time') => "{$r['days']} days in {$r['stage']} ".str_replace('Over time ', '', $f).($where ? " at {$where}" : ''),
            default => $f.($where ? " at {$where}" : ''),
        }, (array) $r['flags']));
    }

    /** "Asha W." */
    public static function short(User $u): string
    {
        return trim($u->first_name.' '.($u->last_name !== '' ? mb_substr($u->last_name, 0, 1).'.' : ''));
    }

    /**
     * Where a referral stands: waiting, one of its network's stages, or finished; with its colour.
     *
     * @return array{label: string, kind: string, tone: string, order: int, limit: ?int}
     */
    private function state(Referral $r): array
    {
        if ($r->status === 'sent') {
            return ['label' => 'Waiting to accept', 'kind' => 'waiting', 'tone' => 'waiting', 'order' => 0, 'limit' => null];
        }
        if ($r->status !== 'accepted') {
            return ['label' => $r->status === 'expired' ? 'Not accepted in time' : 'Declined', 'kind' => 'not_taken', 'tone' => 'gone', 'order' => 1000, 'limit' => null];
        }
        $stages = $this->pipeline->stages($r);
        $i = (int) collect($stages)->search(fn ($s) => $s['key'] === $r->stage);
        $s = $stages[$i] ?? ['label' => 'In progress', 'kind' => 'open'];
        $kind = $r->closed_at !== null ? ($s['kind'] === 'lost' ? 'lost' : 'won') : 'open';
        $tone = match ($kind) {
            'won' => 'won', 'lost' => 'gone', default => self::STAGE_TONES[$i % count(self::STAGE_TONES)],
        };

        return ['label' => (string) $s['label'], 'kind' => $kind, 'tone' => $tone, 'order' => $i + 1 + ($kind === 'open' ? 0 : 500), 'limit' => isset($s['limit_days']) ? (int) $s['limit_days'] : null];
    }

    /**
     * What needs a look: a reply due within a day, first contact overdue, or too long in a stage.
     *
     * @param  array{label: string, kind: string, tone: string, order: int, limit: ?int}  $state
     * @return list<string>
     */
    private function flags(Referral $r, array $state): array
    {
        $flags = [];
        if ($state['kind'] === 'waiting' && $r->respond_by->isFuture() && $r->respond_by->lte(now()->addDay())) {
            $flags[] = 'Reply due in '.$r->respond_by->diffForHumans(['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'short' => true, 'parts' => 1]);
        }
        if ($state['kind'] === 'open' && $r->first_contact_at === null && $r->accepted_at !== null
            && $r->accepted_at->copy()->addHours((int) $r->group->rule('first_contact_hours'))->isPast()) {
            $flags[] = 'First contact overdue';
        }
        if ($state['kind'] === 'open' && $state['limit'] !== null && $r->stage_changed_at !== null && $r->stage_changed_at->copy()->addDays($state['limit'])->isPast()) {
            $flags[] = "Over time (limit {$state['limit']} days)";
        }

        return $flags;
    }

    /**
     * What happened to the team's referrals (either direction) since a moment, newest first.
     *
     * @param  array{days?: int, group?: ?int, member?: ?int}  $filters
     * @return list<array{at: string, ago: string, time: string, dir: string, tag: string, client: string, what: string, where: string, id: string}>
     */
    public function changes(Team $team, CarbonImmutable $since, array $filters = [], ?User $viewer = null): array
    {
        $events = DB::table('referral_events as e')->join('referrals as r', 'r.id', '=', 'e.referral_id')
            ->where(fn ($q) => $q->where('r.sender_team_id', $team->id)->orWhere('r.receiver_team_id', $team->id))
            ->when($filters['group'] ?? null, fn ($q, $g) => $q->where('r.group_id', $g))
            ->whereIn('e.event', ['sent', 'accepted', 'declined', 'expired', 'passed_to_backup', 'stage', 'close_confirmed', 'close_auto_confirmed', 'close_disputed', 'marked_not_real'])
            ->where('e.created_at', '>=', $since)->orderByDesc('e.id')->limit(50)
            ->get(['e.event', 'e.meta', 'e.created_at', 'e.actor_id', 'r.id', 'r.ulid', 'r.sender_team_id']);
        $actors = User::query()->whereIn('id', $events->pluck('actor_id')->filter()->unique())->get()->keyBy('id');
        $refs = Referral::query()->with(['group.industry', 'sender:id,name', 'receiver:id,name'])->whereIn('id', $events->pluck('id')->unique())->get()->keyBy('id');
        $tz = $viewer?->timezone ?: 'UTC';

        return array_values($events->map(function ($e) use ($team, $actors, $refs, $viewer, $tz) {
            $ref = $refs[$e->id] ?? null;
            $actor = $actors->get($e->actor_id);
            $by = $actor instanceof User ? ' by '.($viewer !== null && $viewer->id === $actor->id ? 'you' : self::short($actor)) : '';
            $meta = (array) json_decode((string) $e->meta, true);
            $stage = $ref !== null && isset($meta['to']) ? $this->pipeline->stage($ref, (string) $meta['to']) : null;
            $dir = (int) $e->sender_team_id === $team->id ? 'out' : 'in';
            [$what, $tag] = match ($e->event) {
                'sent' => ['sent'.$by, $dir],
                'accepted' => ['accepted'.$by, $dir],
                'declined' => ['declined'.$by, 'lost'],
                'expired' => ['not accepted in time', 'lost'],
                'passed_to_backup' => ['passed to the backup team', $dir],
                'stage' => match ($stage['kind'] ?? 'open') {
                    'won' => ['closed won'.$by, 'won'], 'lost' => ['closed lost'.$by, 'lost'], default => ['moved to '.($stage['label'] ?? 'the next stage').$by, $dir],
                },
                'close_confirmed', 'close_auto_confirmed' => ['close confirmed', 'won'],
                'close_disputed' => ['close disputed', $dir],
                default => ['marked not a real client', 'lost'],
            };
            $at = CarbonImmutable::parse((string) $e->created_at);
            $local = $at->setTimezone($tz);

            return ['at' => $at->toIso8601String(), 'ago' => $at->diffForHumans(), 'time' => $local->isSameDay(CarbonImmutable::now($tz)) ? $local->format('g:i a') : 'Yesterday '.$local->format('g:i a'),
                'dir' => $dir, 'tag' => $tag, 'client' => $ref?->shortClientName() ?? '', 'what' => $what,
                'where' => (string) ($dir === 'out' ? $ref?->receiver?->name : $ref?->sender->name).($ref !== null ? ' · '.$ref->group->name : ''), 'id' => (string) $e->ulid];
        })->all());
    }

    /**
     * Every row as CSV (no contact details), for the Export button.
     *
     * @param  array{kpis: array<string, int>, networks: list<array<string, mixed>>, attention: list<array<string, string>>, changes: list<array<string, string>>}  $report
     */
    public static function csv(array $report): string
    {
        $h = fopen('php://temp', 'r+');
        assert($h !== false);
        fputcsv($h, ['Direction', 'Network', 'Client', 'City', 'Our team member', 'Other team', 'Their team member', 'Status', 'Days in status', 'Sent', 'Needs attention'], escape: '');
        foreach ($report['networks'] as $n) {
            foreach (['out' => 'Out', 'in' => 'In'] as $dir => $label) {
                foreach ($n[$dir]['rows'] as $r) {
                    $cells = [$label, $n['name'], $r['client'], $r['city'], $r['ourPerson'] ?? '', $r['otherTeam'] ?? '', $r['otherPerson'] ?? '', $r['stage'], $r['days'], $r['sent'], implode('; ', $r['flags'])];
                    // A cell starting with = + - or @ would run as a formula in a spreadsheet: make it plain text.
                    fputcsv($h, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v, $cells), escape: '');
                }
            }
        }
        rewind($h);

        return (string) stream_get_contents($h);
    }
}
