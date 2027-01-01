<?php

declare(strict_types=1);

namespace App\Domains\Network\Groups\Http;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\GroupSettings;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Models\Industry;
use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Groups: list, and one group's details, pricing and rules (now or scheduled), owners and health. */
final class AdminGroupsController
{
    public function __invoke(): Response
    {
        $pending = DB::table('seat_applications')->where('status', 'pending')->selectRaw('group_id, count(*) as n')->groupBy('group_id')->pluck('n', 'group_id');
        $referrals = DB::table('referrals')->selectRaw('group_id, count(*) as n')->groupBy('group_id')->pluck('n', 'group_id');

        return Inertia::render('admin/groups/Index', [
            'groups' => Group::query()->with('industry:id,slug,name,tier,needs_broker')->orderBy('name')->get()->map(fn (Group $g) => [
                'slug' => $g->slug, 'name' => $g->name, 'status' => $g->status, 'launch' => $g->is_launch, 'private' => $g->is_private, 'region' => $g->region,
                'industry' => ['slug' => $g->industry->slug, 'name' => $g->industry->name, 'tier' => $g->industry->tier->value],
                'pricing' => $g->pricing, 'rules' => $g->rules, 'pendingApplications' => (int) ($pending[$g->id] ?? 0), 'referrals' => (int) ($referrals[$g->id] ?? 0),
            ]),
            'industries' => Industry::query()->orderBy('name')->get(['slug', 'name'])->map(fn (Industry $i) => ['slug' => $i->slug, 'name' => $i->name]),
            'status' => session('status'),
            'seo' => SeoData::private('Groups')->toArray(),
        ]);
    }

    public function show(Group $group): Response
    {
        $group->load('industry');

        return Inertia::render('admin/groups/Show', [
            'group' => [
                'claimLink' => $group->status === 'live' && ! $group->is_private ? url('/claim/'.$group->slug) : null,
                'slug' => $group->slug, 'name' => $group->name, 'description' => $group->description, 'status' => $group->status, 'visibility' => $group->visibility,
                'photo' => $group->photo_path ? Storage::disk('public')->url($group->photo_path) : null, 'launch' => $group->is_launch, 'private' => $group->is_private, 'region' => $group->region,
                'pricing' => array_diff_key([...Group::defaultPricing($group->industry), ...$group->pricing], ['trial_months' => true]), 'rules' => [...Group::defaultRules(), ...$group->rules],
                // Licensed industries: the fee always starts on the first accepted lead.
                'feeLicensed' => \App\Domains\Billing\UsageFee::licensed($group),
                'needsBroker' => (bool) $group->industry->needs_broker,
                'industry' => ['slug' => $group->industry->slug, 'name' => $group->industry->name, 'tier' => $group->industry->tier->value, 'terms' => $group->industry->terms()],
            ],
            'owners' => $group->owners()->orderBy('first_name')->get()->map(fn (User $u) => ['id' => $u->ulid, 'name' => $u->name, 'email' => $u->email]),
            'scheduled' => DB::table('group_scheduled_changes')->where('group_id', $group->id)->whereNull('applied_at')->whereNull('cancelled_at')->orderBy('effective_on')->get()
                ->map(fn ($c) => ['id' => (int) $c->id, 'section' => (string) $c->section, 'values' => json_decode((string) $c->values, true), 'effectiveOn' => (string) $c->effective_on, 'notified' => $c->notified_at !== null]),
            'overrides' => collect(['form' => 'Referral form', 'stages' => 'Pipeline', 'agreement' => 'Agreement'])->map(fn ($label, $kind) => [
                'kind' => $kind, 'label' => $label,
                'version' => DB::table('industry_templates')->where(['kind' => $kind, 'scope_type' => 'group', 'scope_id' => $group->id, 'is_active' => true])->value('version'),
            ])->values(),
            'seats' => \App\Domains\Network\Seats\Models\Seat::query()->with(['primary:id,name', 'backup:id,name'])->withCount('waitlist')->where('group_id', $group->id)->orderBy('territory_name')->limit(500)->get()
                ->map(fn ($s) => ['id' => $s->id, 'territory' => $s->territory_name, 'status' => $s->status, 'primary' => $s->primary?->name, 'backup' => $s->backup?->name, 'waitlist' => (int) $s->getAttribute('waitlist_count'),
                    'trialEnds' => $s->trial_ends_at?->toDateString(), 'founding' => $s->founding,
                    'history' => DB::table('seat_events')->leftJoin('teams', 'teams.id', '=', 'seat_events.team_id')->where('seat_id', $s->id)->orderByDesc('seat_events.id')->limit(10)->get(['seat_events.event', 'seat_events.created_at', 'teams.name as team'])
                        ->map(fn ($e) => ['event' => (string) $e->event, 'when' => (string) $e->created_at, 'team' => $e->team])]),
            'pendingApplications' => DB::table('seat_applications')->where(['group_id' => $group->id, 'status' => 'pending'])->count(),
            // Cities with no team that members sent referrals from anyway (to a nearby team): seats worth filling.
            'emptyCityDemand' => DB::table('referrals')->where('group_id', $group->id)->whereNotNull('client_city_id')->where('created_at', '>=', now()->subDays(180))
                ->selectRaw('client_city_id, count(*) as n')->groupBy('client_city_id')->orderByDesc('n')->limit(10)->get()
                ->map(fn ($r) => ['city' => (string) \App\Domains\Network\Locations\Models\City::label((int) $r->client_city_id), 'referrals' => (int) $r->n])->values(),
            'affected' => GroupSettings::affected($group),
            'health' => GroupSettings::health($group),
            'cities' => \App\Domains\Network\Groups\OwnerCities::board($group),
            'fee' => $group->industry->tier === \App\Domains\Network\Industries\Tier::Open ? ['default' => \App\Domains\Referrals\Fees::groupDefault($group), 'dueDays' => (int) data_get($group->rules, 'fee_due_days', 10), 'range' => \App\Domains\Referrals\Fees::range($group)] : null,
            'helpers' => app(\App\Domains\Network\Groups\Helpers\NetworkHelpers::class)->list($group),
            'inviteNote' => request()->session()->get('inviteNote'),
            'status' => session('status'),
            'seo' => SeoData::private($group->name)->toArray(),
        ]);
    }

    public function updateDetails(Request $request, Group $group): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:draft,live,closed'],
            'visibility' => ['required', 'in:open,invite_only'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        if ($data['status'] === 'live' && ! $group->industry->isLive()) {
            throw ValidationException::withMessages(['status' => 'The industry has to be live (compliance approved) before its groups can go live.']);
        }
        $before = $group->only(['name', 'description', 'status', 'visibility']);
        if ($request->hasFile('photo')) {
            $group->photo_path = $request->file('photo')?->store('groups', 'public') ?: $group->photo_path;
        }
        unset($data['photo']);
        $group->fill($data)->save();
        activity('admin')->causedBy($request->user())->performedOn($group)->event('group-updated')->withProperties(['old' => $before, 'attributes' => $group->only(['name', 'description', 'status', 'visibility'])])->log("Updated {$group->name}");

        return back()->with('status', 'group-saved');
    }

    /** Pricing or rules, applied now or scheduled for a future date (members are told 30 days ahead). */
    public function updateSettings(Request $request, Group $group, string $section): RedirectResponse
    {
        abort_unless(in_array($section, ['pricing', 'rules'], true), 404);
        $timing = $request->validate(['when' => ['required', 'in:now,scheduled'], 'effective_on' => ['required_if:when,scheduled', 'nullable', 'date', 'after:today']]);
        $values = $section === 'pricing' ? GroupSettings::pricing($group, (array) $request->input('values')) : GroupSettings::rules((array) $request->input('values'));

        if ($timing['when'] === 'scheduled') {
            DB::table('group_scheduled_changes')->insert(['group_id' => $group->id, 'section' => $section, 'values' => json_encode($values), 'effective_on' => $timing['effective_on'], 'created_by' => $request->user()?->getKey(), 'created_at' => now(), 'updated_at' => now()]);
            activity('admin')->causedBy($request->user())->performedOn($group)->event('group-change-scheduled')->withProperties(['section' => $section, 'effective_on' => $timing['effective_on'], 'attributes' => $values])->log("Scheduled a {$section} change for {$group->name}");

            return back()->with('status', 'group-change-scheduled');
        }
        $before = $group->{$section};
        $group->forceFill([$section => $values])->save();
        activity('admin')->causedBy($request->user())->performedOn($group)->event('group-'.$section.'-changed')->withProperties(['old' => $before, 'attributes' => $values])->log("Changed {$group->name} {$section}");

        return back()->with('status', 'group-saved');
    }

    /** One pricing change applied to many groups (now or scheduled). */
    public function bulkPricing(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['string', 'exists:groups,slug'],
            'when' => ['required', 'in:now,scheduled'],
            'effective_on' => ['required_if:when,scheduled', 'nullable', 'date', 'after:today'],
        ]);
        $groups = Group::query()->with('industry')->whereIn('slug', $data['groups'])->get();
        $applied = 0;
        DB::transaction(function () use ($groups, $request, $data, &$applied) {
            foreach ($groups as $group) {
                $input = (array) $request->input('values');
                $values = GroupSettings::pricing($group, $input);
                if ($data['when'] === 'scheduled') {
                    DB::table('group_scheduled_changes')->insert(['group_id' => $group->id, 'section' => 'pricing', 'values' => json_encode($values), 'effective_on' => $data['effective_on'], 'created_by' => $request->user()?->getKey(), 'created_at' => now(), 'updated_at' => now()]);
                } else {
                    $before = $group->pricing;
                    $group->forceFill(['pricing' => $values])->save();
                    activity('admin')->causedBy($request->user())->performedOn($group)->event('group-pricing-changed')->withProperties(['old' => $before, 'attributes' => $values, 'bulk' => true])->log("Changed {$group->name} pricing (bulk)");
                }
                $applied++;
            }
        });

        return back()->with('status', 'bulk-pricing-'.($data['when'] === 'scheduled' ? 'scheduled' : 'applied'))->with('bulkNote', "{$applied} groups updated.");
    }

    /**
     * Switch several networks live (open to claim) or back to draft (hidden from claiming) at once. A network goes live
     * only when its industry is approved; the others are skipped and named.
     */
    public function bulkStatus(Request $request): RedirectResponse
    {
        $data = $request->validate(['groups' => ['required', 'array', 'min:1'], 'groups.*' => ['string', 'exists:groups,slug'], 'status' => ['required', 'in:live,draft']]);
        $done = 0;
        $skipped = [];
        foreach (Group::query()->with('industry')->whereIn('slug', $data['groups'])->get() as $group) {
            if ($data['status'] === 'live' && ! $group->industry->isLive()) {
                $skipped[] = $group->name;

                continue;
            }
            if ($group->status !== $data['status']) {
                $before = $group->status;
                $group->forceFill(['status' => $data['status']])->save();
                activity('admin')->causedBy($request->user())->performedOn($group)->event('group-updated')->withProperties(['old' => ['status' => $before], 'attributes' => ['status' => $data['status']], 'bulk' => true])->log('Group '.$data['status']);
            }
            $done++;
        }
        $note = "{$done} ".($data['status'] === 'live' ? 'live' : 'back to draft').'.'.($skipped !== [] ? ' Not live (industry not approved yet): '.implode(', ', $skipped).'.' : '');

        return back()->with('status', 'bulk-status')->with('bulkNote', $note);
    }

    public function cancelScheduled(Request $request, Group $group, int $change): RedirectResponse
    {
        $n = DB::table('group_scheduled_changes')->where(['id' => $change, 'group_id' => $group->id])->whereNull('applied_at')->update(['cancelled_at' => now()]);
        abort_if($n === 0, 404);
        activity('admin')->causedBy($request->user())->performedOn($group)->event('group-change-cancelled')->withProperties(['change' => $change])->log("Cancelled a scheduled change for {$group->name}");

        return back()->with('status', 'group-change-cancelled');
    }

    public function addOwner(Request $request, Group $group): RedirectResponse
    {
        $email = strtolower((string) $request->validate(['email' => ['required', 'email']])['email']);
        $user = User::query()->where('email', $email)->first();
        if (! $user instanceof User) {
            throw ValidationException::withMessages(['email' => 'No account uses this email yet. Ask them to sign up first; inviting new owners by email arrives with onboarding.']);
        }
        $group->owners()->syncWithoutDetaching([$user->id => ['added_by' => $request->user()?->getKey()]]);
        \App\Domains\Network\Groups\Helpers\NetworkHelpers::forgetRole($user);
        activity('admin')->causedBy($request->user())->performedOn($group)->event('group-owner-added')->withProperties(['owner' => $user->ulid])->log("Made {$user->name} an owner of {$group->name}");

        return back()->with('status', 'group-owner-added');
    }

    public function removeOwner(Request $request, Group $group, User $user): RedirectResponse
    {
        $group->owners()->detach($user->id);
        \App\Domains\Network\Groups\Helpers\NetworkHelpers::forgetRole($user);
        activity('admin')->causedBy($request->user())->performedOn($group)->event('group-owner-removed')->withProperties(['owner' => $user->ulid])->log("Removed {$user->name} as owner of {$group->name}");

        return back()->with('status', 'group-owner-removed');
    }
}
