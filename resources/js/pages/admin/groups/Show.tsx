import { Link, router, useForm } from '@inertiajs/react';
import { CalendarClock, Check, Info, Trash2, UserPlus } from 'lucide-react';
import { Fragment, useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Kpi, Segmented } from '@/components/ui/data';
import { Field, Input, Select, Textarea } from '@/components/ui/field';
import { AdminLayout } from '@/layouts/AdminLayout';
import { statusMessage } from '@/lib/status';
import { cn, money, firstFree } from '@/lib/utils';
import type { Seo } from '@/types/seo';

type Pricing = {
    free_join: boolean;
    seat_price: number;
    founding_price: number;
    free_days: number;
    window_days: number;
    min_referrals: number;
    reminder_days: number;
    small_group_teams: number;
    sharing_reward: boolean;
    annual_months_free: number;
    discounts: Record<string, number>;
};
type Rules = {
    accept_hours: number;
    first_contact_hours: number;
    update_days: number;
    challenge_days: number;
    challenge_threshold: number;
    company_cap_pct: number;
    waitlist: string;
    grace_days: number;
    release_days: number;
    offer_hours: number;
    auto_approve: boolean;
    credit_sent: number;
    credit_closed: number;
    credit_received: number;
    min_balance_enabled: boolean;
    min_balance: number;
};
type SeatRow = {
    id: number;
    territory: string;
    status: string;
    primary: string | null;
    backup: string | null;
    waitlist: number;
    trialEnds: string | null;
    founding: boolean;
    history: { event: string; when: string; team: string | null }[];
};

type Props = {
    group: {
        slug: string;
        name: string;
        description: string | null;
        status: string;
        visibility: string;
        photo: string | null;
        launch: boolean;
        private: boolean;
        region: string | null;
        pricing: Pricing;
        rules: Rules;
        industry: { slug: string; name: string; tier: string; rewardAllowed: boolean; terms: Record<string, string> };
    };
    owners: { id: string; name: string; email: string }[];
    scheduled: { id: number; section: string; values: Record<string, unknown>; effectiveOn: string; notified: boolean }[];
    overrides: { kind: string; label: string; version: number | null }[];
    seats: SeatRow[];
    pendingApplications: number;
    emptyCityDemand: { city: string; referrals: number }[];
    platformFee: {
        allowed: boolean;
        canEdit: boolean;
        unlocked: boolean;
        industry: { mode: string; flatCents: number | null; percent: number | null; enabled: boolean };
        group: { mode: string; flatCents: number | null; percent: number | null; enabled: boolean } | null;
    };
    affected: { seats: number; trial: number; paying: number };
    health: { owners: number; seats: number; referralsThisMonth: number | null; avgAcceptMinutes: number | null; quietSeats: number | null };
    status?: string;
    seo: Seo;
};

function When({
    when,
    date,
    setWhen,
    setDate,
    error,
}: {
    when: string;
    date: string;
    setWhen: (v: 'now' | 'scheduled') => void;
    setDate: (v: string) => void;
    error?: string;
}) {
    return (
        <div className="flex flex-wrap items-end gap-3">
            <Segmented
                label="When"
                value={when as 'now' | 'scheduled'}
                onChange={setWhen}
                options={[
                    ['now', 'Apply now'],
                    ['scheduled', 'Schedule'],
                ]}
            />
            {when === 'scheduled' && (
                <Field label="Takes effect on" error={error}>
                    <Input type="date" value={date} onChange={(e) => setDate(e.target.value)} />
                </Field>
            )}
        </div>
    );
}

export default function GroupShow({
    group,
    owners,
    scheduled,
    overrides,
    seats,
    pendingApplications,
    emptyCityDemand,
    platformFee,
    affected,
    health,
    status,
    seo,
}: Props) {
    const g = group;
    const details = useForm<{ name: string; description: string; status: string; visibility: string; photo: File | null }>({
        name: g.name,
        description: g.description ?? '',
        status: g.status,
        visibility: g.visibility,
        photo: null,
    });
    const pricing = useForm({ when: 'now', effective_on: '', values: g.pricing });
    const rules = useForm({
        when: 'now',
        effective_on: '',
        values: g.rules,
    });
    const [openSeat, setOpenSeat] = useState<number | null>(null);
    const owner = useForm({ email: '' });
    const [tab, setTab] = useState<'details' | 'seats' | 'pricing' | 'rules' | 'overrides' | 'owners'>('details');
    const p = pricing.data.values;
    const errs = (f: { errors: Record<string, string> }, k: string) => f.errors[`values.${k}`] ?? f.errors[k];
    const setP = (k: keyof Pricing, v: unknown) => pricing.setData('values', { ...p, [k]: v });
    const setR = (k: keyof Rules, v: unknown) => rules.setData('values', { ...rules.data.values, [k]: v });

    return (
        <AdminLayout title={g.name}>
            <SeoHead seo={seo} />
            <Link href="/admin/groups" className="text-sm text-muted hover:text-ink">
                All groups
            </Link>
            <div className="mt-2 mb-5 flex flex-wrap gap-2">
                <Badge>{g.industry.name}</Badge>
                <Badge tone={g.industry.tier === 'A' ? 'success' : g.industry.tier === 'B' ? 'warning' : 'neutral'}>Tier {g.industry.tier}</Badge>
                {g.status === 'live' ? (
                    <Badge tone="success">Live</Badge>
                ) : g.status === 'closed' ? (
                    <Badge tone="danger">Closed</Badge>
                ) : (
                    <Badge>Draft</Badge>
                )}
                <Badge>{g.visibility === 'open' ? 'Open to applications' : 'Invite only'}</Badge>
                {g.launch && <Badge tone="sender">Launch group</Badge>}
                {g.private && <Badge tone="info">Private network</Badge>}
                {g.region && <Badge>{g.region[0]!.toUpperCase() + g.region.slice(1)} region</Badge>}
            </div>
            {status && (
                <Alert tone="success" className="mb-4 max-w-4xl">
                    {statusMessage(status)}
                </Alert>
            )}

            {pendingApplications > 0 && (
                <div className="mb-4 flex max-w-4xl flex-wrap items-center justify-between gap-3 rounded-md bg-[#FEF9E7] p-3 text-sm text-[#8A5A00] dark:bg-warning/15 dark:text-[#FCD34D]">
                    <span>
                        <strong>{pendingApplications}</strong> seat {pendingApplications === 1 ? 'application is' : 'applications are'} waiting for
                        your approval.
                    </span>
                    <Button size="sm" asChild>
                        <Link href={`/admin/groups/${g.slug}/applications`}>Review applications</Link>
                    </Button>
                </div>
            )}

            <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Kpi label="Owners" value={String(health.owners)} />
                <Kpi label="Seats" value={String(health.seats)} />
                <Kpi label="Referrals this month" value={health.referralsThisMonth === null ? '—' : String(health.referralsThisMonth)} />
                <Kpi label="Average time to accept" value={health.avgAcceptMinutes === null ? '—' : `${health.avgAcceptMinutes} min`} />
            </div>

            <div className="mb-5 flex gap-1 border-b border-line" role="tablist">
                {(['details', 'seats', 'pricing', 'rules', 'overrides', 'owners'] as const).map((t) => (
                    <button
                        key={t}
                        role="tab"
                        aria-selected={tab === t}
                        onClick={() => setTab(t)}
                        className={`-mb-px border-b-2 px-4 py-2.5 text-sm font-medium capitalize ${tab === t ? 'border-primary' : 'border-transparent text-muted hover:text-ink'}`}
                    >
                        {t === 'pricing' ? 'Pricing' : t}
                        {t === 'seats' && pendingApplications > 0 && (
                            <span className="ml-1.5 inline-flex min-w-5 items-center justify-center rounded-full bg-warning px-1.5 text-xs font-semibold text-white normal-case">
                                {pendingApplications}
                                <span className="sr-only"> waiting for approval</span>
                            </span>
                        )}
                    </button>
                ))}
            </div>

            {tab === 'details' && (
                <Card className="max-w-3xl space-y-4 p-6">
                    <Field label="Name" error={details.errors.name}>
                        <Input value={details.data.name} onChange={(e) => details.setData('name', e.target.value)} />
                    </Field>
                    <Field label="Description" error={details.errors.description}>
                        <Textarea rows={3} value={details.data.description} onChange={(e) => details.setData('description', e.target.value)} />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Status" error={details.errors.status}>
                            <Select value={details.data.status} onChange={(e) => details.setData('status', e.target.value)}>
                                <option value="draft">Draft</option>
                                <option value="live">Live</option>
                                <option value="closed">Closed</option>
                            </Select>
                        </Field>
                        <Field label="Who can join">
                            <Select value={details.data.visibility} onChange={(e) => details.setData('visibility', e.target.value)}>
                                <option value="open">Open: anyone can apply</option>
                                <option value="invite_only">Invite only</option>
                            </Select>
                        </Field>
                    </div>
                    <Field label="Photo" hint="Shown on the network page. JPG, PNG or WebP, up to 4 MB." error={details.errors.photo}>
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            onChange={(e) => details.setData('photo', e.target.files?.[0] ?? null)}
                        />
                    </Field>
                    {g.photo && <img src={g.photo} alt="" className="h-24 rounded-md object-cover" />}
                    <Button
                        loading={details.processing}
                        onClick={() => details.post(`/admin/groups/${g.slug}`, { forceFormData: true, preserveScroll: true })}
                    >
                        Save details
                    </Button>
                </Card>
            )}

            {tab === 'pricing' && (
                <div className="grid gap-6 xl:grid-cols-[1.3fr_1fr]">
                    <Card className="space-y-5 p-6">
                        <label className="flex items-start gap-3 rounded-lg border border-line p-4 text-sm" data-testid="free-join">
                            <input type="checkbox" className="mt-1" checked={p.free_join} onChange={(e) => setP('free_join', e.target.checked)} />
                            <span>
                                <strong>Free to join.</strong> Teams claim a city without a card and pay no monthly platform fee. Turn it off to use
                                the paid settings below.
                            </span>
                        </label>
                        <div className={cn('grid gap-4 sm:grid-cols-3', p.free_join && 'opacity-60')}>
                            <Field label="Platform fee / month ($)" error={errs(pricing, 'seat_price')}>
                                <Input type="number" value={p.seat_price} onChange={(e) => setP('seat_price', +e.target.value)} />
                            </Field>
                            <Field label="Founding price" error={errs(pricing, 'founding_price')}>
                                <Input type="number" value={p.founding_price} onChange={(e) => setP('founding_price', +e.target.value)} />
                            </Field>
                            <Field label="Free days for a new team" error={errs(pricing, 'free_days')}>
                                <Input type="number" value={p.free_days} onChange={(e) => setP('free_days', +e.target.value)} />
                            </Field>
                        </div>
                        <fieldset className="space-y-3 rounded-lg border border-line p-4">
                            <legend className="px-1 text-sm font-semibold">No fee while sending</legend>
                            <label className="flex items-start gap-3 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    disabled={!g.industry.rewardAllowed}
                                    checked={p.sharing_reward && g.industry.rewardAllowed}
                                    onChange={(e) => setP('sharing_reward', e.target.checked)}
                                />
                                <span>
                                    <strong>Waive the fee for teams that send referrals.</strong> A referral qualifies once the other team accepts it
                                    and contacts the client. Billing checks each day, so a team only pays for days it wasn’t covered.
                                    {!g.industry.rewardAllowed && (
                                        <span className="block text-muted">
                                            Only for Tier A: Tier B rules forbid anything of value for referrals, and Tier C fees can’t depend on
                                            them.
                                        </span>
                                    )}
                                </span>
                            </label>
                            {errs(pricing, 'sharing_reward') && <p className="text-sm text-danger">{errs(pricing, 'sharing_reward')}</p>}
                            <div className="grid gap-4 sm:grid-cols-3">
                                <Field label="Minimum qualified referrals" error={errs(pricing, 'min_referrals')}>
                                    <Input type="number" value={p.min_referrals} onChange={(e) => setP('min_referrals', +e.target.value)} />
                                </Field>
                                <Field label="In the last (days)" error={errs(pricing, 'window_days')}>
                                    <Input type="number" value={p.window_days} onChange={(e) => setP('window_days', +e.target.value)} />
                                </Field>
                                <Field label="Remind every (days)" error={errs(pricing, 'reminder_days')}>
                                    <Input type="number" value={p.reminder_days} onChange={(e) => setP('reminder_days', +e.target.value)} />
                                </Field>
                            </div>
                            <p className="text-xs text-muted">
                                Teams also get a last reminder 7 days before the fee would start, and a note the day it starts.
                            </p>
                        </fieldset>
                        <Field label="No fee for anyone while the group has fewer than (teams, 0 = off)" error={errs(pricing, 'small_group_teams')}>
                            <Input
                                type="number"
                                value={p.small_group_teams}
                                onChange={(e) => setP('small_group_teams', +e.target.value)}
                                className="max-w-32"
                            />
                        </Field>
                        <div className="grid gap-3 sm:grid-cols-3">
                            {['2', '5', '20'].map((k) => (
                                <Field
                                    key={k}
                                    label={`${k === '2' ? '2–4' : k === '5' ? '5–19' : '20+'} seats: % off`}
                                    error={errs(pricing, `discounts.${k}`)}
                                >
                                    <Input
                                        type="number"
                                        value={p.discounts[k]}
                                        onChange={(e) => setP('discounts', { ...p.discounts, [k]: +e.target.value })}
                                    />
                                </Field>
                            ))}
                        </div>
                        {errs(pricing, 'discounts') && <p className="text-sm text-danger">{errs(pricing, 'discounts')}</p>}
                        <Field label="Annual billing: months free" error={errs(pricing, 'annual_months_free')}>
                            <Input
                                type="number"
                                value={p.annual_months_free}
                                onChange={(e) => setP('annual_months_free', +e.target.value)}
                                className="max-w-32"
                            />
                        </Field>
                        <When
                            when={pricing.data.when}
                            date={pricing.data.effective_on}
                            setWhen={(v) => pricing.setData('when', v)}
                            setDate={(v) => pricing.setData('effective_on', v)}
                            error={pricing.errors.effective_on}
                        />
                        <Button loading={pricing.processing} onClick={() => pricing.put(`/admin/groups/${g.slug}/pricing`, { preserveScroll: true })}>
                            {pricing.data.when === 'now' ? 'Save pricing' : 'Schedule pricing change'}
                        </Button>
                    </Card>
                    <div className="space-y-6">
                        <Card className="p-6">
                            <h2 className="font-semibold">What members see</h2>
                            <div className="mt-3 rounded-lg border border-line p-5">
                                <div className="font-display text-3xl font-extrabold">
                                    {p.free_join ? 'Free' : money(p.seat_price)}
                                    <span className="text-base font-normal text-muted">
                                        {' '}
                                        {p.free_join
                                            ? 'to join'
                                            : `/ ${g.industry.terms.referral === 'referral' ? 'city' : 'seat'} / month platform fee`}
                                    </span>
                                </div>
                                <ul className="mt-3 space-y-1.5 text-sm">
                                    {(p.free_join
                                        ? ['No card needed', 'No monthly platform fee']
                                        : [
                                              firstFree(p.free_days),
                                              p.sharing_reward && g.industry.rewardAllowed
                                                  ? `$0 while you send ${p.min_referrals === 1 ? 'a referral' : `${p.min_referrals} referrals`} in any ${p.window_days} days`
                                                  : 'Billed monthly after the free days',
                                              ...(p.small_group_teams > 0
                                                  ? [`No fee while the group has fewer than ${p.small_group_teams} teams`]
                                                  : []),
                                              `Founding members: ${money(p.founding_price)}, locked`,
                                              `Annual billing: ${p.annual_months_free} months free`,
                                          ]
                                    ).map((t) => (
                                        <li key={t} className="flex gap-2">
                                            <Check className="size-4 text-success" aria-hidden />
                                            {t}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </Card>
                        <Card className="flex gap-3 p-6 text-sm">
                            <Info className="size-5 shrink-0 text-info" aria-hidden />
                            <div>
                                <h2 className="font-semibold">Who this change affects</h2>
                                <p className="mt-1 text-muted">
                                    {affected.seats === 0
                                        ? 'No seats yet, so nobody is affected. Seats open in the next sprint; this will then show seats in their free days and paying seats.'
                                        : `${affected.seats} seats: ${affected.trial} in their free days, ${affected.paying} paying. New prices apply from each seat’s next billing date.`}
                                </p>
                                <p className="mt-2 text-muted">
                                    Most it could bring in each month (if nobody sends): {money(affected.paying * p.seat_price)}
                                </p>
                            </div>
                        </Card>
                        <PlatformFeeCard slug={g.slug} fee={platformFee} />
                    </div>
                </div>
            )}

            {tab === 'rules' && (
                <Card className="max-w-3xl space-y-4 p-6">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {(
                            [
                                ['accept_hours', 'Accept or decline within (hours)'],
                                ['first_contact_hours', 'First contact within (hours)'],
                                ['update_days', 'Status update every (days)'],
                                ['challenge_days', 'Seat challenge after (days below threshold)'],
                                ['challenge_threshold', 'Challenge threshold (service score)'],
                                ['company_cap_pct', 'Company cap (% of a state’s seats)'],
                                ['grace_days', 'Grace after a failed payment (days)'],
                                ['release_days', 'Release an unpaid seat after (days)'],
                                ['offer_hours', 'Time to claim an offered seat (hours)'],
                                ['credit_sent', 'Credits for a referral sent and accepted'],
                                ['credit_closed', 'Bonus credits when it closes as Won'],
                                ['credit_received', 'Credits for each referral accepted (0 or less)'],
                                ['min_balance', 'Flag teams below this balance'],
                            ] as [keyof Rules, string][]
                        ).map(([k, l]) => (
                            <Field key={k} label={l} error={errs(rules, k)}>
                                <Input type="number" value={rules.data.values[k] as number} onChange={(e) => setR(k, +e.target.value)} />
                            </Field>
                        ))}
                        <label className="flex items-center gap-2 self-end pb-2 text-sm">
                            <input
                                type="checkbox"
                                checked={rules.data.values.min_balance_enabled}
                                onChange={(e) => setR('min_balance_enabled', e.target.checked)}
                            />{' '}
                            Flag teams that take much more than they give
                        </label>
                        <Field label="Waitlist ranking">
                            <Select value={rules.data.values.waitlist} onChange={(e) => setR('waitlist', e.target.value)}>
                                <option value="trust">Trust score and profile strength</option>
                                <option value="date">Date joined</option>
                            </Select>
                        </Field>
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={!!rules.data.values.auto_approve} onChange={(e) => setR('auto_approve', e.target.checked)} />{' '}
                        Approve applications automatically when the license format checks out (open groups only)
                    </label>
                    <When
                        when={rules.data.when}
                        date={rules.data.effective_on}
                        setWhen={(v) => rules.setData('when', v)}
                        setDate={(v) => rules.setData('effective_on', v)}
                        error={rules.errors.effective_on}
                    />
                    <Button loading={rules.processing} onClick={() => rules.put(`/admin/groups/${g.slug}/rules`, { preserveScroll: true })}>
                        {rules.data.when === 'now' ? 'Save rules' : 'Schedule rule change'}
                    </Button>
                </Card>
            )}

            {tab === 'seats' && (
                <Card className="overflow-x-auto">
                    <div className="flex items-center gap-3 border-b border-line p-4 text-sm">
                        <span className="text-muted">{seats.length} seats with a holder, backup or waitlist</span>
                        <Link href={`/admin/groups/${g.slug}/cities`} className="ml-auto font-medium text-primary">
                            Cities that can join
                        </Link>
                        <Link href={`/admin/groups/${g.slug}/referrals`} className="font-medium text-primary">
                            Referrals and export
                        </Link>
                        <Link href={`/admin/groups/${g.slug}/seat-map`} className="font-medium text-primary">
                            Seat map and invitations
                        </Link>
                        <Link href={`/admin/groups/${g.slug}/applications`} className="font-medium text-primary">
                            Applications{pendingApplications ? ` (${pendingApplications} pending)` : ''}
                        </Link>
                    </div>
                    {emptyCityDemand.length > 0 && (
                        <p className="border-b border-line p-4 text-sm">
                            <span className="font-medium">Cities without a team that members sent referrals from</span>{' '}
                            <span className="text-muted">(last 6 months, sent to a nearby team): </span>
                            {emptyCityDemand.map((d) => `${d.city} (${d.referrals})`).join(', ')}
                        </p>
                    )}
                    <table className="w-full min-w-[820px] text-sm">
                        <thead className="text-left text-muted">
                            <tr>
                                {['Territory', 'Holder', 'Backup', 'Waitlist', 'Status', 'Trial ends', ''].map((h) => (
                                    <th key={h} scope="col" className="px-4 py-3 font-medium">
                                        {h}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {seats.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-10 text-center text-muted">
                                        No seats yet. They appear as teams apply.
                                    </td>
                                </tr>
                            )}
                            {seats.map((s) => (
                                <Fragment key={s.id}>
                                    <tr key={s.id} className="border-t border-line">
                                        <td className="px-4 py-3 font-medium">
                                            {s.territory} {s.founding && <Badge tone="sender">Founding</Badge>}
                                        </td>
                                        <td className="px-4 py-3">{s.primary ?? '—'}</td>
                                        <td className="px-4 py-3">{s.backup ?? '—'}</td>
                                        <td className="px-4 py-3 tabular">{s.waitlist}</td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                tone={
                                                    s.status === 'active' || s.status === 'trial'
                                                        ? 'success'
                                                        : s.status === 'grace'
                                                          ? 'warning'
                                                          : s.status === 'inactive'
                                                            ? 'danger'
                                                            : 'neutral'
                                                }
                                            >
                                                {s.status}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-muted">{s.trialEnds ?? '—'}</td>
                                        <td className="px-4 py-3 text-right">
                                            <Button size="sm" variant="ghost" onClick={() => setOpenSeat(openSeat === s.id ? null : s.id)}>
                                                History
                                            </Button>
                                        </td>
                                    </tr>
                                    {openSeat === s.id && (
                                        <tr key={`${s.id}-h`} className="bg-bg">
                                            <td colSpan={7} className="px-4 py-3">
                                                <ol className="space-y-1 text-xs">
                                                    {s.history.map((e, i) => (
                                                        <li key={i}>
                                                            <span className="text-muted">
                                                                {new Date(e.when.replace(' ', 'T') + 'Z').toLocaleString()}
                                                            </span>{' '}
                                                            · {e.event.replace('_', ' ')}
                                                            {e.team ? ` · ${e.team}` : ''}
                                                        </li>
                                                    ))}
                                                </ol>
                                            </td>
                                        </tr>
                                    )}
                                </Fragment>
                            ))}
                        </tbody>
                    </table>
                </Card>
            )}

            {tab === 'overrides' && (
                <Card className="max-w-3xl">
                    <p className="border-b border-line p-5 text-sm text-muted">
                        By default this group uses its industry’s referral form, pipeline and agreement. Customise any of them for this group only. A
                        group agreement needs its own approval; until then members sign the industry’s approved agreement.
                    </p>
                    <ul className="divide-y divide-line">
                        {overrides.map((o) => (
                            <li key={o.kind} className="flex items-center gap-3 p-5">
                                <span className="flex-1 font-medium">{o.label}</span>
                                {o.version ? <Badge tone="info">Customised · v{o.version}</Badge> : <Badge>Uses {g.industry.name}’s</Badge>}
                                <Button variant="secondary" size="sm" asChild>
                                    <Link href={`/admin/groups/${g.slug}/${o.kind}`}>{o.version ? 'Edit' : 'Customise'}</Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {tab === 'owners' && (
                <Card className="max-w-3xl p-6">
                    <p className="text-sm text-muted">Owners approve applications and run the group. They can see pricing but never change it.</p>
                    <ul className="mt-4 divide-y divide-line rounded-md border border-line">
                        {owners.length === 0 && <li className="p-4 text-sm text-muted">No owners yet.</li>}
                        {owners.map((o) => (
                            <li key={o.id} className="flex items-center gap-3 p-3 text-sm">
                                <div className="flex-1">
                                    <div className="font-medium">{o.name}</div>
                                    <div className="text-muted">{o.email}</div>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Remove ${o.name}`}
                                    onClick={() => router.delete(`/admin/groups/${g.slug}/owners/${o.id}`, { preserveScroll: true })}
                                >
                                    <Trash2 />
                                </Button>
                            </li>
                        ))}
                    </ul>
                    <div className="mt-4 flex flex-wrap items-end gap-3">
                        <Field label="Add an owner by email" error={owner.errors.email} className="flex-1">
                            <Input type="email" value={owner.data.email} onChange={(e) => owner.setData('email', e.target.value)} />
                        </Field>
                        <Button
                            variant="secondary"
                            loading={owner.processing}
                            onClick={() => owner.post(`/admin/groups/${g.slug}/owners`, { preserveScroll: true, onSuccess: () => owner.reset() })}
                        >
                            <UserPlus /> Add owner
                        </Button>
                    </div>
                </Card>
            )}

            {scheduled.length > 0 && (
                <Card className="mt-6 max-w-4xl p-6">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <CalendarClock className="size-5 text-primary" aria-hidden /> Scheduled changes
                    </h2>
                    <ul className="mt-3 divide-y divide-line text-sm">
                        {scheduled.map((c) => (
                            <li key={c.id} className="flex flex-wrap items-center gap-3 py-3">
                                <Badge>{c.section === 'pricing' ? 'Pricing' : 'Rules'}</Badge>
                                <span>Takes effect {new Date(c.effectiveOn + 'T00:00').toLocaleDateString()}</span>
                                {c.notified ? <Badge tone="success">Members told</Badge> : <Badge>Notice goes out 30 days before</Badge>}
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="ml-auto"
                                    onClick={() => router.delete(`/admin/groups/${g.slug}/scheduled/${c.id}`, { preserveScroll: true })}
                                >
                                    Cancel
                                </Button>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
        </AdminLayout>
    );
}

const feeText = (f: { mode: string; flatCents: number | null; percent: number | null }) =>
    f.mode === 'flat'
        ? `${money((f.flatCents ?? 0) / 100)} flat per Won referral`
        : f.mode === 'percent'
          ? `${f.percent}% of each referral fee`
          : 'No fee';

/**
 * The platform's fee for this group (admins only): the industry default (a flat $250 per Won referral), or a flat
 * amount or percentage of its own. Taken from the referring team when they've been paid their referral fee.
 */
function PlatformFeeCard({ slug, fee }: { slug: string; fee: Props['platformFee'] }) {
    const form = useForm({
        mode: fee.group ? fee.group.mode : 'default',
        flat: fee.group?.mode === 'flat' ? (fee.group.flatCents ?? 0) / 100 : 250,
        percent: fee.group?.mode === 'percent' ? (fee.group.percent ?? 0) : 10,
    });
    const errors = form.errors as Record<string, string>;
    if (!fee.allowed) {
        return (
            <Card className="p-5 text-sm">
                <h3 className="font-semibold">Platform fee on referral fees</h3>
                <p className="mt-1 text-muted">None: this industry’s tier doesn’t allow fees tied to referrals.</p>
            </Card>
        );
    }
    const active = fee.unlocked && (fee.group ? fee.group.enabled : fee.industry.enabled);
    return (
        <Card className="space-y-3 p-5 text-sm">
            <div className="flex items-center gap-2">
                <h3 className="font-semibold">Platform fee on referral fees</h3>
                <Badge tone={active ? 'success' : 'neutral'} className="ml-auto">
                    {active ? 'Charging' : 'Off'}
                </Badge>
            </div>
            <p className="text-muted">
                Charged to the referring team’s card when they’ve received their referral fee. Industry default: {feeText(fee.industry)}
                {fee.industry.enabled ? '' : ' (off)'}.
                {!fee.unlocked && ' Platform fees are locked until a super admin unlocks them in Admin → Industries.'}
            </p>
            {fee.canEdit ? (
                <>
                    <Select aria-label="Platform fee for this group" value={form.data.mode} onChange={(e) => form.setData('mode', e.target.value)}>
                        <option value="default">Use the industry default</option>
                        <option value="flat">A flat amount for this group</option>
                        <option value="percent">A percentage of the referral fee</option>
                        <option value="none">No platform fee for this group</option>
                    </Select>
                    {form.data.mode === 'flat' && (
                        <Field label="Flat fee per Won referral ($)" error={errors.flat}>
                            <Input type="number" value={form.data.flat} onChange={(e) => form.setData('flat', +e.target.value)} />
                        </Field>
                    )}
                    {form.data.mode === 'percent' && (
                        <Field label="Percentage of the referral fee" error={errors.percent}>
                            <Input type="number" value={form.data.percent} onChange={(e) => form.setData('percent', +e.target.value)} />
                        </Field>
                    )}
                    {errors.fee && <p className="text-danger">{errors.fee}</p>}
                    <Button
                        size="sm"
                        onClick={() => form.put(`/admin/groups/${slug}/platform-fee`, { preserveScroll: true })}
                        loading={form.processing}
                    >
                        Save platform fee
                    </Button>
                </>
            ) : (
                <p>This group: {fee.group ? feeText(fee.group) : 'the industry default'}. Only a super admin can change it.</p>
            )}
        </Card>
    );
}
