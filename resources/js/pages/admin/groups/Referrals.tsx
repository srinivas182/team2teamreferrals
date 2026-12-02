import { Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { LedgerTable, LedgerTotalsRow, type LedgerRow, type LedgerTotals } from '@/components/admin/ReferralLedger';
import { SeoHead } from '@/components/seo/SeoHead';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/field';
import { AdminLayout } from '@/layouts/AdminLayout';
import type { Seo } from '@/types/seo';

type Props = {
    group: { slug: string; name: string };
    basePath: string;
    admin: boolean;
    filters: Record<string, string>;
    totals: LedgerTotals;
    page: number;
    pages: number;
    stages: string[];
    rows: LedgerRow[];
    notRealReviews: { id: string; date: string; sender: string; receiver: string; reason: string; note: string }[];
    flaggedTeams: FlaggedTeam[];
    minimum?: Minimum;
    seo: Seo;
};

/** A group's referrals (owners and staff): how many, the list with the money, and a CSV for any date range. */
export default function GroupReferrals({
    group,
    basePath,
    admin,
    filters,
    totals,
    page,
    pages,
    stages,
    rows,
    notRealReviews,
    flaggedTeams,
    minimum,
    seo,
}: Props) {
    const [f, setF] = useState<Record<string, string>>(filters);
    const apply = (extra: Record<string, string | number> = {}) =>
        router.get(`${basePath}/referrals`, { ...Object.fromEntries(Object.entries(f).filter(([, v]) => v)), ...extra }, { preserveState: true });
    const qs = new URLSearchParams(Object.entries(filters)).toString();
    return (
        <AdminLayout title={`Referrals · ${group.name}`}>
            <SeoHead seo={seo} />
            <div className="space-y-4">
                <Link href={admin ? `/admin/groups/${group.slug}` : `/app/group/${group.slug}`} className="text-sm font-medium text-primary">
                    ← {group.name}
                </Link>
                <Card className="flex flex-wrap items-end gap-2 p-3">
                    <label className="text-sm">
                        <span className="block text-muted">From</span>
                        <Input type="date" className="h-9 w-40" value={f.from ?? ''} onChange={(e) => setF({ ...f, from: e.target.value })} />
                    </label>
                    <label className="text-sm">
                        <span className="block text-muted">To</span>
                        <Input type="date" className="h-9 w-40" value={f.to ?? ''} onChange={(e) => setF({ ...f, to: e.target.value })} />
                    </label>
                    <Select
                        aria-label="Lead status"
                        className="h-9 w-auto"
                        value={f.stage ?? ''}
                        onChange={(e) => setF({ ...f, stage: e.target.value })}
                    >
                        <option value="">Any status</option>
                        {stages.map((s) => (
                            <option key={s} value={s}>
                                {s}
                            </option>
                        ))}
                    </Select>
                    {(
                        [
                            ['city', 'City'],
                            ['sender', 'Referred by'],
                            ['receiver', 'Referred to'],
                        ] as const
                    ).map(([k, l]) => (
                        <Input
                            key={k}
                            aria-label={l}
                            placeholder={l}
                            className="h-9 w-36"
                            value={f[k] ?? ''}
                            onChange={(e) => setF({ ...f, [k]: e.target.value })}
                        />
                    ))}
                    <Button size="sm" onClick={() => apply()}>
                        Filter
                    </Button>
                    <a
                        href={`${basePath}/referrals.csv?${qs}`}
                        className="ml-auto inline-flex h-9 items-center gap-1 rounded-md border border-line px-3 text-sm"
                    >
                        <Download className="size-4" aria-hidden /> Export {filters.from || filters.to ? 'these dates' : 'all'} (CSV)
                    </a>
                </Card>
                {minimum && minimum.required > 0 && <MinimumSection m={minimum} basePath={basePath} />}
                {flaggedTeams.length > 0 && (
                    <Card className="space-y-3 p-4 text-sm">
                        <h2 className="font-semibold">Teams to review ({flaggedTeams.length})</h2>
                        <p className="text-muted">
                            These teams had 3 referrals marked “not a real client” in 90 days. Have a look, then dismiss the flag or remove the team
                            from the group.
                        </p>
                        <ul className="divide-y divide-line">
                            {flaggedTeams.map((t) => (
                                <FlaggedTeamRow key={t.teamId} t={t} basePath={basePath} />
                            ))}
                        </ul>
                    </Card>
                )}
                {notRealReviews.length > 0 && (
                    <Card className="space-y-3 border-warning/40 p-4 text-sm">
                        <h2 className="font-semibold">“Not a real client” calls to review ({notRealReviews.length})</h2>
                        <p className="text-muted">
                            The receiving team said the client wasn’t real; the sending team disagrees. Reinstate if the client was real (it then
                            counts against the receiver), or uphold (it counts against the sender).
                        </p>
                        <ul className="divide-y divide-line">
                            {notRealReviews.map((n) => (
                                <li key={n.id} className="flex flex-wrap items-start justify-between gap-3 py-2">
                                    <span>
                                        {n.date} · {n.sender} → {n.receiver}
                                        <span className="block text-muted">
                                            {n.reason}: {n.note}
                                        </span>
                                    </span>
                                    <span className="flex gap-2">
                                        <Button
                                            size="sm"
                                            variant="secondary"
                                            onClick={() =>
                                                router.post(`${basePath}/not-real/${n.id}`, { decision: 'reinstate' }, { preserveScroll: true })
                                            }
                                        >
                                            Reinstate
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.post(`${basePath}/not-real/${n.id}`, { decision: 'uphold' }, { preserveScroll: true })
                                            }
                                        >
                                            Uphold
                                        </Button>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
                <LedgerTotalsRow totals={totals} />
                <LedgerTable rows={rows} showNetwork={false} />
                {pages > 1 && (
                    <div className="flex items-center gap-2 text-sm">
                        <Button size="sm" variant="secondary" disabled={page <= 1} onClick={() => apply({ page: page - 1 })}>
                            Previous
                        </Button>
                        <span>
                            Page {page} of {pages}
                        </span>
                        <Button size="sm" variant="secondary" disabled={page >= pages} onClick={() => apply({ page: page + 1 })}>
                            Next
                        </Button>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}

type FlaggedTeam = { team: string; teamId: number; count: number; flagged: string; flags: number };

/** One flagged team: dismiss the flag or remove the team from the group, each with a reason. */
function FlaggedTeamRow({ t, basePath }: { t: FlaggedTeam; basePath: string }) {
    const [mode, setMode] = useState<'none' | 'dismiss' | 'remove'>('none');
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);
    const send = (action: 'dismiss' | 'remove') =>
        router.post(
            `${basePath}/quality-review/${t.teamId}`,
            { action, reason },
            { preserveScroll: true, onError: (e) => setError(e.reason ?? Object.values(e)[0] ?? null) },
        );
    return (
        <li className="space-y-2 py-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <span>
                    <span className="font-medium">{t.team}</span>
                    <span className="block text-muted">
                        {t.count} not-real in 90 days · flagged {t.flagged}
                        {t.flags > 1 && ` · flag ${t.flags} in 12 months`}
                    </span>
                </span>
                {mode === 'none' && (
                    <span className="flex flex-wrap gap-2">
                        <Button size="sm" variant="secondary" onClick={() => setMode('dismiss')}>
                            Dismiss
                        </Button>
                        <Button size="sm" variant="ghost" className="text-danger" onClick={() => setMode('remove')}>
                            Remove team
                        </Button>
                    </span>
                )}
            </div>
            {mode !== 'none' && (
                <div className="flex flex-wrap items-end gap-2">
                    <label className="min-w-64 flex-1">
                        <span className="mb-1 block text-xs text-muted">
                            {mode === 'dismiss'
                                ? 'Why dismiss it? (kept in the activity log)'
                                : 'Why remove them? Their seats are offered to the next teams.'}
                        </span>
                        <Input value={reason} onChange={(e) => setReason(e.target.value)} aria-invalid={error !== null} />
                    </label>
                    <Button size="sm" variant={mode === 'remove' ? 'danger' : 'primary'} onClick={() => send(mode)}>
                        {mode === 'dismiss' ? 'Dismiss flag' : `Remove ${t.team}`}
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => {
                            setMode('none');
                            setError(null);
                        }}
                    >
                        Cancel
                    </Button>
                    {error && <p className="w-full text-xs text-danger">{error}</p>}
                </div>
            )}
        </li>
    );
}

type MinimumTeam = { teamId: number; team: string; cities: string; sent: number; since?: string; missed?: number };
type Minimum = { required: number; behind: MinimumTeam[]; inactive: MinimumTeam[] };

/** The monthly referral minimum: teams inactive here (reactivate or release their cities) and teams behind this month. */
function MinimumSection({ m, basePath }: { m: Minimum; basePath: string }) {
    const [open, setOpen] = useState<{ id: number; action: 'reactivate' | 'release' } | null>(null);
    const [reason, setReason] = useState('');
    return (
        <Card className="space-y-3 p-4 text-sm" data-testid="minimum-section">
            <h2 className="font-semibold">Referral minimum: {m.required} a month</h2>
            {m.inactive.length === 0 && m.behind.length === 0 && <p className="text-muted">Every team is on track this month.</p>}
            {m.inactive.length > 0 && (
                <ul className="divide-y divide-line">
                    {m.inactive.map((t) => (
                        <li key={t.teamId} className="space-y-2 py-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="flex-1">
                                    <strong>{t.team}</strong> · {t.cities}
                                    <span className="block text-muted">
                                        Inactive since {t.since} · {t.missed} {t.missed === 1 ? 'lead' : 'leads'} missed · sent {t.sent} this month
                                    </span>
                                </span>
                                <Button size="sm" variant="secondary" onClick={() => setOpen({ id: t.teamId, action: 'reactivate' })}>
                                    Reactivate
                                </Button>
                                <Button size="sm" variant="ghost" onClick={() => setOpen({ id: t.teamId, action: 'release' })}>
                                    Release cities
                                </Button>
                            </div>
                            {open?.id === t.teamId && (
                                <form
                                    className="flex flex-wrap items-end gap-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        router.post(
                                            `${basePath}/minimum/${t.teamId}`,
                                            { action: open.action, reason },
                                            { preserveScroll: true, onSuccess: () => (setOpen(null), setReason('')) },
                                        );
                                    }}
                                >
                                    <Input
                                        className="h-9 min-w-64 flex-1"
                                        placeholder="Reason (kept in the activity log)"
                                        value={reason}
                                        onChange={(e) => setReason(e.target.value)}
                                    />
                                    <Button size="sm" type="submit" variant={open.action === 'release' ? 'danger' : 'primary'}>
                                        {open.action === 'release' ? 'Release so another team can claim' : 'Reactivate'}
                                    </Button>
                                </form>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {m.behind.length > 0 && (
                <div>
                    <p className="font-medium">Behind this month ({m.behind.length})</p>
                    <p className="text-muted">
                        {m.behind.map((t) => `${t.team} (${t.sent} of ${m.required})`).join(', ')}. They’re reminded on the 21st and 2 days before the
                        month ends.
                    </p>
                </div>
            )}
        </Card>
    );
}
