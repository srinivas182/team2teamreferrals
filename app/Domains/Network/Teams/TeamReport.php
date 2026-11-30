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
 * (received from them), where each one stands now, who on the team has it, and what changed in the last day. The
 * page and the 7am email are both built from this.
 *
 * Open referrals are always listed, however old; finished ones (won, lost, declined, not accepted in time) only when
 * they finished inside the chosen period. The client's full name is shown on the page as on the referral itself
 * (only after accepting, for referrals in); the email uses the short name ("Jane D.") and never contact details.
 */
final class TeamReport
{
    public const PERIODS = [7, 30, 90];

    /** Stages that count as open but haven't been accepted yet. */
    private const WAITING = ['key' => 'waiting', 'label' => 'Waiting to accept', 'kind' => 'waiting'];

    public function __construct(private readonly Pipeline $pipeline) {}

    /**
     * @param  array{days?: int, group?: ?int, member?: ?int}  $filters
     * @return array{out: array<string, mixed>, in: array<string, mixed>, changes: list<array<string, mixed>>, attention: int}
     */
    public function build(Team $team, array $filters = []): array
    {
        $days = in_array($filters['days'] ?? 30, self::PERIODS, true) ? (int) ($filters['days'] ?? 30) : 30;
        $since = CarbonImmutable::now()->subDays($days);
        $out = $this->direction($team, 'out', $since, $filters);
        $in = $this->direction($team, 'in', $since, $filters);

        return ['out' => $out, 'in' => $in, 'changes' => $this->changes($team, CarbonImmutable::now()->subDay(), $filters),
            'attention' => count(array_filter([...$out['rows'], ...$in['rows']], fn ($r) => $r['flags'] !== []))];
    }

    /**
     * One direction: open referrals by stage, finished counts for the period, and a row per referral.
     *
     * @param  array{days?: int, group?: ?int, member?: ?int}  $filters
     * @return array{tiles: array<string, int>, stages: list<array{label: string, kind: string, count: int}>, rows: list<array<string, mixed>>}
     */
    private function direction(Team $team, string $dir, CarbonImmutable $since, array $filters): array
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
        $names = User::query()->whereIn('id', $refs->pluck('sender_user_id')->merge($refs->pluck('receiver_user_id'))->filter()->unique())->get()
            ->mapWithKeys(fn (User $u) => [$u->id => $u->name])->all();

        $rows = $refs->map(function (Referral $r) use ($dir, $names) {
            $state = $this->state($r);
            $hidden = $dir === 'in' && $r->status !== 'accepted';

            return [
                'id' => $r->ulid,
                'client' => $hidden ? $r->shortClientName() : $r->client_name,
                'clientShort' => $r->shortClientName(),
                'network' => $r->group->name,
                'city' => $r->seat->territory_name,
                // Out: who on our team sent it, to which team, and who there has it. In: which team sent it, who sent it, who on our team has it.
                'ourPerson' => $names[$dir === 'out' ? $r->sender_user_id : (int) $r->receiver_user_id] ?? null,
                'otherTeam' => $dir === 'out' ? $r->receiver?->name : $r->sender->name,
                'otherPerson' => $dir === 'out' ? ($names[(int) $r->receiver_user_id] ?? null) : ($names[$r->sender_user_id] ?? null),
                'stage' => $state['label'],
                'kind' => $state['kind'],
                'order' => $state['order'],
                'days' => (int) CarbonImmutable::parse($r->stage_changed_at ?? $r->created_at)->diffInDays(now()),
                'sent' => $r->created_at->toDateString(),
                'flags' => $this->flags($r, $state),
            ];
        });
        $open = $rows->whereIn('kind', ['waiting', 'open']);
        $stages = $open->groupBy('stage')->map(fn (Collection $g, $label) => ['label' => (string) $label, 'kind' => (string) ($g->first()['kind'] ?? 'open'), 'count' => $g->count(), 'order' => (int) $g->min('order')])
            ->sortBy('order')->values()->map(fn ($s) => ['label' => $s['label'], 'kind' => $s['kind'], 'count' => $s['count']])->values()->all();

        return [
            'tiles' => ['open' => $open->count(), 'waiting' => $rows->where('kind', 'waiting')->count(), 'working' => $rows->where('kind', 'open')->count(),
                'won' => $rows->where('kind', 'won')->count(), 'lost' => $rows->where('kind', 'lost')->count(), 'notTaken' => $rows->where('kind', 'not_taken')->count(),
                'attention' => $rows->filter(fn ($r) => $r['flags'] !== [])->count()],
            'stages' => array_values($stages),
            // Open first (oldest in its stage first), then the finished ones, newest first.
            'rows' => array_values($rows->sortBy(fn ($r) => [in_array($r['kind'], ['waiting', 'open'], true) ? 0 : 1, $r['order'], -$r['days']])->all()),
        ];
    }

    /**
     * Where a referral stands: waiting, one of its network's stages, or finished.
     *
     * @return array{label: string, kind: string, order: int, limit: ?int}
     */
    private function state(Referral $r): array
    {
        if ($r->status === 'sent') {
            return ['label' => self::WAITING['label'], 'kind' => 'waiting', 'order' => 0, 'limit' => null];
        }
        if ($r->status !== 'accepted') {
            return ['label' => $r->status === 'expired' ? 'Not accepted in time' : 'Declined', 'kind' => 'not_taken', 'order' => 1000, 'limit' => null];
        }
        $stages = $this->pipeline->stages($r);
        $i = (int) collect($stages)->search(fn ($s) => $s['key'] === $r->stage);
        $s = $stages[$i] ?? ['label' => 'In progress', 'kind' => 'open'];
        $kind = $r->closed_at !== null ? ($s['kind'] === 'lost' ? 'lost' : 'won') : 'open';

        return ['label' => (string) $s['label'], 'kind' => $kind, 'order' => $i + 1 + ($kind === 'open' ? 0 : 500), 'limit' => isset($s['limit_days']) ? (int) $s['limit_days'] : null];
    }

    /**
     * What needs a look: a reply due within a day, first contact overdue, or too long in a stage.
     *
     * @param  array{label: string, kind: string, order: int, limit: ?int}  $state
     * @return list<string>
     */
    private function flags(Referral $r, array $state): array
    {
        $flags = [];
        if ($state['kind'] === 'waiting' && $r->respond_by->isFuture() && $r->respond_by->lte(now()->addDay())) {
            $flags[] = 'Reply due '.$r->respond_by->diffForHumans();
        }
        if ($state['kind'] === 'open' && $r->first_contact_at === null && $r->accepted_at !== null
            && $r->accepted_at->copy()->addHours((int) $r->group->rule('first_contact_hours'))->isPast()) {
            $flags[] = 'First contact overdue';
        }
        if ($state['kind'] === 'open' && $state['limit'] !== null && $r->stage_changed_at !== null && $r->stage_changed_at->copy()->addDays($state['limit'])->isPast()) {
            $flags[] = 'Over time in stage';
        }

        return $flags;
    }

    /**
     * What happened to the team's referrals (either direction) since a moment, newest first.
     *
     * @param  array{days?: int, group?: ?int, member?: ?int}  $filters
     * @return list<array{at: string, ago: string, dir: string, client: string, what: string, id: string}>
     */
    public function changes(Team $team, CarbonImmutable $since, array $filters = []): array
    {
        $events = DB::table('referral_events as e')->join('referrals as r', 'r.id', '=', 'e.referral_id')
            ->where(fn ($q) => $q->where('r.sender_team_id', $team->id)->orWhere('r.receiver_team_id', $team->id))
            ->when($filters['group'] ?? null, fn ($q, $g) => $q->where('r.group_id', $g))
            ->whereIn('e.event', ['sent', 'accepted', 'declined', 'expired', 'passed_to_backup', 'stage', 'close_confirmed', 'close_auto_confirmed', 'close_disputed', 'marked_not_real'])
            ->where('e.created_at', '>=', $since)->orderByDesc('e.id')->limit(100)
            ->get(['e.event', 'e.meta', 'e.created_at', 'e.actor_id', 'r.id', 'r.ulid', 'r.sender_team_id', 'r.client_name', 'r.group_id']);
        $actors = User::query()->whereIn('id', $events->pluck('actor_id')->filter()->unique())->get()->mapWithKeys(fn (User $u) => [$u->id => $u->name])->all();
        $refs = Referral::query()->with('group.industry')->whereIn('id', $events->pluck('id')->unique())->get()->keyBy('id');

        return array_values($events->map(function ($e) use ($team, $actors, $refs) {
            $ref = $refs[$e->id] ?? null;
            $by = isset($actors[$e->actor_id]) ? " by {$actors[$e->actor_id]}" : '';
            $meta = (array) json_decode((string) $e->meta, true);
            $to = $ref !== null && isset($meta['to']) ? ($this->pipeline->stage($ref, (string) $meta['to'])['label'] ?? (string) $meta['to']) : null;
            $what = match ($e->event) {
                'sent' => 'Sent'.$by,
                'accepted' => 'Accepted'.$by,
                'declined' => 'Declined'.$by,
                'expired' => 'Not accepted in time',
                'passed_to_backup' => 'Passed to the backup team',
                'stage' => 'Moved to '.($to ?? 'the next stage').$by,
                'close_confirmed', 'close_auto_confirmed' => 'Close confirmed',
                'close_disputed' => 'Close disputed',
                default => 'Marked not a real client',
            };
            $short = $ref?->shortClientName() ?? '';

            $at = CarbonImmutable::parse((string) $e->created_at);

            return ['at' => $at->toIso8601String(), 'ago' => $at->diffForHumans(), 'dir' => (int) $e->sender_team_id === $team->id ? 'out' : 'in',
                'client' => $short, 'what' => $what, 'id' => (string) $e->ulid];
        })->all());
    }
}
