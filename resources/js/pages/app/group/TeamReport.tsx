import { router, usePage } from '@inertiajs/react';
import { Download, FileText, Search } from 'lucide-react';
import { useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/field';
import { PortalLayout } from '@/layouts/PortalLayout';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type Row = {
    id: number;
    team: string;
    slug: string;
    cities: number;
    states: string[];
    places: string[];
    active: boolean;
    sent: number;
    sentClosed: number;
    sentOpen: number;
    sentRate: number | null;
    received: number;
    receivedClosed: number;
    receivedOpen: number;
    receivedRate: number | null;
    score: number | null;
};
type Summary = {
    teams: number;
    active: number;
    sent: number;
    sentClosed: number;
    sentRate: number | null;
    received: number;
    receivedClosed: number;
    receivedRate: number | null;
    noSent: number;
    noReceived: number;
};
type Filters = { filter: string; q: string; state: string };
type Period = { preset: string; from: string; to: string; label: string };
type Props = {
    group: { slug: string; name: string; restricted: boolean };
    all: boolean;
    period: Period;
    presets: Record<string, string>;
    filters: Filters;
    filterOptions: Record<string, string>;
    states: string[];
    rows: Row[];
    summary: Summary | null;
    place: { row: Row; rank: number | null; of: number } | null;
    seo: Seo;
};

const sel = 'h-9 rounded-md border border-line bg-surface px-2 text-sm';
const pct = (v: number | null) => (v === null ? '—' : `${v}%`);

/** Query string for the current view, shared by the page and its PDF and CSV links. */
function query(period: Period, f: Filters): string {
    const p = new URLSearchParams({ preset: period.preset });
    if (period.preset === 'custom') {
        p.set('from', period.from);
        p.set('to', period.to);
    }
    if (f.filter !== 'all') p.set('filter', f.filter);
    if (f.q) p.set('q', f.q);
    if (f.state) p.set('state', f.state);
    return p.toString();
}

function Tile({ label, value, hint }: { label: string; value: string; hint?: string }) {
    return (
        <div className="rounded-lg border border-line bg-surface p-4">
            <p className="text-xs text-muted">{label}</p>
            <p className="font-display text-2xl font-bold tabular">{value}</p>
            {hint && <p className="text-xs text-muted">{hint}</p>}
        </div>
    );
}

/** A network's team performance: who sends, who receives and how many close. Owners see all teams; a team sees its own row. */
export default function TeamReport({ group, all, period, presets, filters, filterOptions, states, rows, summary, place, seo }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const base = `/app/group/${group.slug}/team-report`;
    const [q, setQ] = useState(filters.q);
    const [from, setFrom] = useState(period.from);
    const [to, setTo] = useState(period.to);
    const [custom, setCustom] = useState(period.preset === 'custom');
    const go = (p: Period, f: Filters) => router.get(`${base}?${query(p, f)}`, {}, { preserveScroll: true, preserveState: true });
    const qs = query(period, filters);

    return (
        <PortalLayout title={`${group.name}: team performance`} user={{ name: auth.user?.name ?? '', team: '' }}>
            <SeoHead seo={seo} />
            <div className="max-w-7xl space-y-5">
                <Card className="flex flex-wrap items-center gap-2 p-3 text-sm">
                    <select
                        aria-label="Dates"
                        className={sel}
                        value={custom ? 'custom' : period.preset}
                        onChange={(e) => {
                            if (e.target.value === 'custom') {
                                setCustom(true);
                                return;
                            }
                            setCustom(false);
                            go({ ...period, preset: e.target.value }, filters);
                        }}
                    >
                        {Object.entries(presets).map(([k, l]) => (
                            <option key={k} value={k}>
                                {k === 'custom' ? 'Custom dates' : l}
                            </option>
                        ))}
                    </select>
                    {custom ? (
                        <form
                            className="flex flex-wrap items-center gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                go({ ...period, preset: 'custom', from, to }, filters);
                            }}
                        >
                            <Input
                                type="date"
                                aria-label="From"
                                className="h-9 w-auto"
                                value={from}
                                max={to}
                                onChange={(e) => setFrom(e.target.value)}
                            />
                            <span className="text-muted">to</span>
                            <Input type="date" aria-label="To" className="h-9 w-auto" value={to} min={from} onChange={(e) => setTo(e.target.value)} />
                            <Button size="sm" type="submit">
                                Apply
                            </Button>
                        </form>
                    ) : (
                        <span className="text-muted">
                            {period.from} to {period.to}
                        </span>
                    )}
                    <span className="ml-auto flex gap-2">
                        <a
                            href={`${base}/export.pdf?${qs}`}
                            className="inline-flex h-9 items-center gap-1 rounded-md bg-primary px-3 font-semibold text-on-primary"
                        >
                            <FileText className="size-4" aria-hidden /> PDF
                        </a>
                        <a href={`${base}/export.csv?${qs}`} className="inline-flex h-9 items-center gap-1 rounded-md border border-line px-3">
                            <Download className="size-4" aria-hidden /> CSV
                        </a>
                    </span>
                </Card>

                {place && (
                    <section aria-labelledby="mine" className="space-y-2">
                        <h2 id="mine" className="text-sm font-semibold">
                            {all ? 'Your team' : 'Your team in this network'}
                        </h2>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                            <Tile
                                label="Rank"
                                value={place.rank ? `#${place.rank}` : '—'}
                                hint={`of ${place.of} teams${group.restricted ? ' · by service quality' : ''}`}
                            />
                            <Tile
                                label="Referrals sent"
                                value={String(place.row.sent)}
                                hint={`${place.row.sentClosed} closed · ${place.row.sentOpen} open`}
                            />
                            <Tile label="Sent closure rate" value={pct(place.row.sentRate)} />
                            <Tile
                                label="Referrals received"
                                value={String(place.row.received)}
                                hint={`${place.row.receivedClosed} closed · ${place.row.receivedOpen} open`}
                            />
                            <Tile label="Received closure rate" value={pct(place.row.receivedRate)} />
                            <Tile label="Cities" value={String(place.row.cities)} hint={place.row.active ? 'Active' : 'Inactive'} />
                        </div>
                    </section>
                )}
                {!all && !place && <Card className="p-4 text-sm text-muted">Your team has no activity in this network for these dates.</Card>}

                {all && summary && (
                    <>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                            <Tile label="Teams" value={String(summary.teams)} hint={`${summary.active} active`} />
                            <Tile label="Referrals sent" value={String(summary.sent)} hint={`${summary.sentClosed} closed`} />
                            <Tile label="Sent closure rate" value={pct(summary.sentRate)} />
                            <Tile label="Referrals received" value={String(summary.received)} hint={`${summary.receivedClosed} closed`} />
                            <Tile label="Received closure rate" value={pct(summary.receivedRate)} />
                            <Tile label="Sent none" value={String(summary.noSent)} hint="teams in these dates" />
                        </div>

                        <Card className="flex flex-wrap items-center gap-2 p-3 text-sm">
                            <form
                                className="flex min-w-[14rem] flex-1 items-center gap-2"
                                role="search"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    go(period, { ...filters, q });
                                }}
                            >
                                <Search className="size-4 text-muted" aria-hidden />
                                <Input
                                    aria-label="Search teams or cities"
                                    placeholder="Search a team or city"
                                    className="h-9"
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                />
                            </form>
                            <select
                                aria-label="Show"
                                className={sel}
                                value={filters.filter}
                                onChange={(e) => go(period, { ...filters, filter: e.target.value })}
                            >
                                {Object.entries(filterOptions).map(([k, l]) => (
                                    <option key={k} value={k}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                            {states.length > 1 && (
                                <select
                                    aria-label="State"
                                    className={sel}
                                    value={filters.state}
                                    onChange={(e) => go(period, { ...filters, state: e.target.value })}
                                >
                                    <option value="">All states</option>
                                    {states.map((s) => (
                                        <option key={s} value={s}>
                                            {s}
                                        </option>
                                    ))}
                                </select>
                            )}
                            {(filters.filter !== 'all' || filters.q || filters.state) && (
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    onClick={() => {
                                        setQ('');
                                        go(period, { filter: 'all', q: '', state: '' });
                                    }}
                                >
                                    Clear
                                </Button>
                            )}
                        </Card>

                        <Card className="overflow-x-auto p-0">
                            <table className="w-full min-w-[56rem] text-sm">
                                <caption className="sr-only">
                                    Team performance, {period.from} to {period.to}
                                </caption>
                                <thead>
                                    <tr className="text-xs text-muted">
                                        <th rowSpan={2} className="px-3 py-2 text-left align-bottom font-medium">
                                            Team
                                        </th>
                                        <th rowSpan={2} className="px-3 py-2 text-right align-bottom font-medium">
                                            Cities
                                        </th>
                                        <th colSpan={4} className="border-b-2 border-primary px-3 pt-2 pb-1 text-center font-semibold text-primary">
                                            Referrals sent
                                        </th>
                                        <th
                                            colSpan={4}
                                            className="border-b-2 border-orange-500 px-3 pt-2 pb-1 text-center font-semibold text-orange-600"
                                        >
                                            Referrals received
                                        </th>
                                    </tr>
                                    <tr className="border-b border-line text-xs text-muted">
                                        {['Sent', 'Closed', 'Open', 'Closure', 'Received', 'Closed', 'Open', 'Closure'].map((h, i) => (
                                            <th key={i} className="px-3 py-2 text-right font-medium">
                                                {h}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {rows.length === 0 && (
                                        <tr>
                                            <td colSpan={10} className="px-3 py-6 text-center text-muted">
                                                No teams match these filters.
                                            </td>
                                        </tr>
                                    )}
                                    {rows.map((r) => (
                                        <tr key={r.id} className={place?.row.id === r.id ? 'bg-cobalt-50/60 dark:bg-cobalt-500/10' : undefined}>
                                            <td className="px-3 py-2">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium">{r.team}</span>
                                                    {!r.active && <Badge tone="danger">Inactive</Badge>}
                                                </div>
                                                {r.places.length > 0 && <p className="max-w-xs truncate text-xs text-muted">{r.places.join(', ')}</p>}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular">{r.cities}</td>
                                            <td className="px-3 py-2 text-right tabular">{r.sent}</td>
                                            <td className="px-3 py-2 text-right tabular">{r.sentClosed}</td>
                                            <td className="px-3 py-2 text-right text-muted tabular">{r.sentOpen}</td>
                                            <td className="px-3 py-2 text-right font-semibold tabular">{pct(r.sentRate)}</td>
                                            <td className="px-3 py-2 text-right tabular">{r.received}</td>
                                            <td className="px-3 py-2 text-right tabular">{r.receivedClosed}</td>
                                            <td className="px-3 py-2 text-right text-muted tabular">{r.receivedOpen}</td>
                                            <td className="px-3 py-2 text-right font-semibold tabular">{pct(r.receivedRate)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </Card>
                    </>
                )}
                <p className="text-xs text-muted">
                    Counted by the day a referral was sent. Referrals marked “not a real client” or withdrawn are left out; “sent” never includes
                    website leads. Closure rate = closed ÷ finished (closed, lost, declined or expired), so referrals still being worked don’t lower
                    it.
                    {group.restricted && ' In this industry, rankings use service quality only, never referral counts.'}
                </p>
            </div>
        </PortalLayout>
    );
}
