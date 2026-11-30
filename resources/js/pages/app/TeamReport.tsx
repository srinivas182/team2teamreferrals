import { Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowDownLeft, ArrowUpRight, CheckCircle2, Download } from 'lucide-react';
import { useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Card } from '@/components/ui/card';
import { Select } from '@/components/ui/field';
import { PortalLayout } from '@/layouts/PortalLayout';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type Tone = 'waiting' | 's1' | 's2' | 's3' | 's4' | 'won' | 'gone';
type Kind = 'waiting' | 'open' | 'won' | 'lost' | 'not_taken';

type Row = {
    id: string;
    dir: 'out' | 'in';
    client: string;
    city: string;
    ourPerson: string | null;
    ourInitials: string | null;
    otherTeam: string | null;
    otherPerson: string | null;
    stage: string;
    tone: Tone;
    kind: Kind;
    days: number;
    sent: string;
    flags: string[];
};

type Side = { open: number; stages: { label: string; tone: Tone; count: number }[]; won: number; lost: number; rows: Row[] };
type Network = { slug: string; name: string; out: Side; in: Side };
type Attention = { id: string; client: string; dir: 'out' | 'in'; network: string; text: string };
type Change = { id: string; tag: 'out' | 'in' | 'won' | 'lost'; client: string; what: string; where: string; ago: string };

type Props = {
    team: string;
    today: string;
    report: {
        kpis: { out: number; outWaiting: number; in: number; inWaiting: number; won: number; lost: number; attention: number; days: number };
        networks: Network[];
        attention: Attention[];
        changes: Change[];
    };
    filters: { days: number; network: string | null; member: string | null };
    periods: number[];
    networks: { slug: string; name: string }[];
    members: { id: string; name: string }[];
    seo: Seo;
};

/** Fixed status colours: amber waiting, blue / violet / teal / indigo for working stages in order, green won, grey closed. */
const pill: Record<Tone, string> = {
    waiting: 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200',
    s1: 'bg-blue-100 text-blue-700 dark:bg-blue-500/20 dark:text-blue-200',
    s2: 'bg-violet-100 text-violet-700 dark:bg-violet-500/20 dark:text-violet-200',
    s3: 'bg-teal-100 text-teal-700 dark:bg-teal-500/20 dark:text-teal-200',
    s4: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-200',
    won: 'bg-green-100 text-green-700 dark:bg-green-500/20 dark:text-green-200',
    gone: 'bg-slate-100 text-slate-600 dark:bg-slate-500/20 dark:text-slate-300',
};
const bar: Record<Tone, string> = {
    waiting: 'bg-amber-500',
    s1: 'bg-blue-500',
    s2: 'bg-violet-600',
    s3: 'bg-teal-500',
    s4: 'bg-indigo-500',
    won: 'bg-green-600',
    gone: 'bg-slate-400',
};
const tag: Record<Change['tag'], [string, string]> = {
    out: ['Out', 'bg-blue-100 text-blue-700 dark:bg-blue-500/20 dark:text-blue-200'],
    in: ['In', 'bg-orange-100 text-orange-700 dark:bg-orange-500/20 dark:text-orange-200'],
    won: ['Won', 'bg-green-100 text-green-700 dark:bg-green-500/20 dark:text-green-200'],
    lost: ['Closed', 'bg-slate-100 text-slate-600 dark:bg-slate-500/20 dark:text-slate-300'],
};

const daysText = (n: number) => (n === 0 ? 'today' : `${n} ${n === 1 ? 'day' : 'days'}`);

function StatusPill({ row }: { row: Row }) {
    return (
        <>
            <span className={cn('inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap', pill[row.tone])}>{row.stage}</span>
            {row.flags.map((f) => (
                <span key={f} className="mt-1 flex items-center gap-1 text-xs text-amber-700 dark:text-amber-300">
                    <AlertTriangle className="size-3 shrink-0" aria-hidden />
                    {f}
                </span>
            ))}
        </>
    );
}

function Person({ name, initials }: { name: string | null; initials: string | null }) {
    if (!name) return <span className="text-muted">Not accepted yet</span>;
    return (
        <span className="flex items-center gap-2">
            <span
                className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[11px] font-bold text-primary"
                aria-hidden
            >
                {initials}
            </span>
            {name}
        </span>
    );
}

function Kpi({ label, value, hint, icon, tone }: { label: string; value: number; hint: string; icon: React.ReactNode; tone: string }) {
    return (
        <Card
            className={cn(
                'p-4 sm:p-5',
                tone === 'warn' && value > 0 && 'border-amber-300 bg-amber-50/60 dark:border-amber-500/40 dark:bg-amber-500/10',
            )}
        >
            <div className="flex items-start justify-between text-sm text-muted">
                {label}
                <span className="flex size-8 items-center justify-center rounded-lg bg-bg" aria-hidden>
                    {icon}
                </span>
            </div>
            <div
                className={cn(
                    'mt-1 font-display text-3xl font-bold tabular-nums',
                    tone === 'won' && 'text-green-700 dark:text-green-300',
                    tone === 'warn' && value > 0 && 'text-amber-700 dark:text-amber-300',
                )}
            >
                {value}
            </div>
            <div className="mt-1 text-xs text-muted">{hint}</div>
        </Card>
    );
}

/** One network: Out / In switch, stage bar, then the referrals (a table on wide screens, cards on phones). */
function NetworkCard({ n }: { n: Network }) {
    const [dir, setDir] = useState<'out' | 'in'>(n.out.rows.length || !n.in.rows.length ? 'out' : 'in');
    const side = n[dir];
    const total = side.stages.reduce((a, s) => a + s.count, 0);
    const heads = dir === 'out' ? ['Client', 'Sent by', 'To', 'Status', 'Days'] : ['Client', 'From', 'Given to', 'Status', 'Days'];
    return (
        <Card className="p-5 sm:p-6" data-testid={`network-${n.slug}`}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-base font-semibold">{n.name}</h2>
                <div role="tablist" aria-label={`${n.name}: direction`} className="flex rounded-lg bg-bg p-1 text-xs font-semibold">
                    {(['out', 'in'] as const).map((k) => (
                        <button
                            key={k}
                            type="button"
                            role="tab"
                            aria-selected={dir === k}
                            onClick={() => setDir(k)}
                            className={cn('rounded-md px-3 py-1.5', dir === k ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}
                        >
                            {k === 'out' ? 'Out' : 'In'} · {n[k].open}
                        </button>
                    ))}
                </div>
            </div>

            {total > 0 && (
                <>
                    <div className="mt-4 flex h-8 overflow-hidden rounded-lg text-xs font-semibold text-white" aria-hidden>
                        {side.stages.map((s) => (
                            <div
                                key={s.label}
                                className={cn('flex items-center justify-center', bar[s.tone])}
                                style={{ flexGrow: s.count, flexBasis: 0 }}
                            >
                                {s.count}
                            </div>
                        ))}
                    </div>
                    <ul className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted" aria-label="Open referrals by stage">
                        {side.stages.map((s) => (
                            <li key={s.label} className="flex items-center gap-1.5">
                                <span className={cn('size-2.5 rounded-sm', bar[s.tone])} aria-hidden />
                                {s.label} <span className="font-semibold text-ink">{s.count}</span>
                            </li>
                        ))}
                        {side.won > 0 && (
                            <li className="flex items-center gap-1.5">
                                <span className="size-2.5 rounded-sm bg-green-600" aria-hidden />
                                Won <span className="font-semibold text-ink">{side.won}</span>
                            </li>
                        )}
                    </ul>
                </>
            )}

            {side.rows.length === 0 ? (
                <p className="mt-4 text-sm text-muted">
                    {dir === 'out' ? 'No referrals out in this network.' : 'No referrals in from this network.'}
                </p>
            ) : (
                <>
                    <table className="mt-4 hidden w-full text-sm md:table" data-testid={`rows-${n.slug}-${dir}`}>
                        <caption className="sr-only">
                            {n.name}: referrals {dir}
                        </caption>
                        <thead>
                            <tr className="border-b border-line text-left text-[11px] tracking-wide text-muted uppercase">
                                {heads.map((h, i) => (
                                    <th key={h} scope="col" className={cn('px-2 py-2 font-semibold', i === 4 && 'text-right')}>
                                        {h}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {side.rows.map((r) => (
                                <tr key={r.id} className="align-middle">
                                    <th scope="row" className="px-2 py-3 text-left font-semibold">
                                        <Link href={`/app/referrals/${r.id}`} className="hover:text-primary hover:underline">
                                            {r.client}
                                        </Link>
                                        <span className="block text-xs font-normal text-muted">
                                            {r.city} · sent {r.sent}
                                        </span>
                                    </th>
                                    {dir === 'out' ? (
                                        <>
                                            <td className="px-2 py-3">
                                                <Person name={r.ourPerson} initials={r.ourInitials} />
                                            </td>
                                            <td className="px-2 py-3">
                                                {r.otherTeam ?? '—'}
                                                <span className="block text-xs text-muted">{r.otherPerson ?? '—'}</span>
                                            </td>
                                        </>
                                    ) : (
                                        <>
                                            <td className="px-2 py-3">
                                                {r.otherTeam ?? '—'}
                                                <span className="block text-xs text-muted">{r.otherPerson ?? '—'}</span>
                                            </td>
                                            <td className="px-2 py-3">
                                                <Person name={r.ourPerson} initials={r.ourInitials} />
                                            </td>
                                        </>
                                    )}
                                    <td className="px-2 py-3">
                                        <StatusPill row={r} />
                                    </td>
                                    <td className="px-2 py-3 text-right tabular-nums">{daysText(r.days)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <ul className="mt-4 divide-y divide-line md:hidden">
                        {side.rows.map((r) => (
                            <li key={r.id} className="py-3">
                                <div className="flex items-start justify-between gap-3">
                                    <Link href={`/app/referrals/${r.id}`} className="font-semibold hover:underline">
                                        {r.client}
                                    </Link>
                                    <span className="text-xs text-muted tabular-nums">{daysText(r.days)}</span>
                                </div>
                                <div className="mt-0.5 text-xs text-muted">
                                    {dir === 'out'
                                        ? `${r.ourPerson ?? '—'} → ${r.otherTeam ?? '—'}${r.otherPerson ? ` (${r.otherPerson})` : ''}`
                                        : `${r.otherTeam ?? '—'}${r.otherPerson ? ` (${r.otherPerson})` : ''} → ${r.ourPerson ?? 'not accepted yet'}`}
                                </div>
                                <div className="mt-1.5">
                                    <StatusPill row={r} />
                                </div>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </Card>
    );
}

/** Team report (leader and assistants): every referral out and in, network by network. */
export default function TeamReport({ team, today, report, filters, periods, networks, members, seo }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const k = report.kpis;
    const [allChanges, setAllChanges] = useState(false);
    const query = (next: Partial<Props['filters']>) =>
        Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v !== null && v !== '')) as Record<string, string | number>;
    const go = (next: Partial<Props['filters']>) => router.get('/app/team/report', query(next), { preserveScroll: true });
    const csv = `/app/team/report.csv?${new URLSearchParams(Object.entries(query({})).map(([a, b]) => [a, String(b)])).toString()}`;

    return (
        <PortalLayout title="Team report" user={{ name: auth.user?.name ?? '', team }}>
            <SeoHead seo={seo} />
            <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
                <p className="text-sm text-muted">
                    {team} · <span data-vr-mask>{today}</span>
                </p>
                <a
                    href={csv}
                    className="inline-flex items-center gap-2 rounded-lg border border-line bg-surface px-3 py-2 text-sm font-medium hover:bg-bg"
                >
                    <Download className="size-4" aria-hidden />
                    Export CSV
                </a>
            </div>

            <div className="mb-6 flex flex-wrap items-center gap-3">
                <nav aria-label="Period" className="flex rounded-lg border border-line bg-surface p-1 text-sm">
                    {periods.map((p) => (
                        <button
                            key={p}
                            type="button"
                            onClick={() => go({ days: p })}
                            aria-current={p === filters.days ? 'page' : undefined}
                            className={cn(
                                'rounded-md px-3 py-1.5 font-medium',
                                p === filters.days ? 'bg-primary text-white' : 'text-muted hover:text-ink',
                            )}
                        >
                            {p} days
                        </button>
                    ))}
                </nav>
                <Select
                    value={filters.network ?? ''}
                    onChange={(e) => go({ network: e.target.value || null })}
                    aria-label="Network"
                    className="w-auto min-w-48"
                >
                    <option value="">All networks</option>
                    {networks.map((n) => (
                        <option key={n.slug} value={n.slug}>
                            {n.name}
                        </option>
                    ))}
                </Select>
                <Select
                    value={filters.member ?? ''}
                    onChange={(e) => go({ member: e.target.value || null })}
                    aria-label="Team member"
                    className="w-auto min-w-40"
                >
                    <option value="">Everyone</option>
                    {members.map((m) => (
                        <option key={m.id} value={m.id}>
                            {m.name}
                        </option>
                    ))}
                </Select>
            </div>

            <div className="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4" data-testid="report-kpis">
                <Kpi
                    label="Referrals out"
                    value={k.out}
                    hint={`open · ${k.outWaiting} waiting to accept`}
                    icon={<ArrowUpRight className="size-4 text-blue-600" />}
                    tone=""
                />
                <Kpi
                    label="Referrals in"
                    value={k.in}
                    hint={`open · ${k.inWaiting} waiting for your team`}
                    icon={<ArrowDownLeft className="size-4 text-orange-600" />}
                    tone=""
                />
                <Kpi
                    label="Closed won"
                    value={k.won}
                    hint={`last ${k.days} days${k.lost ? ` · ${k.lost} lost` : ''}`}
                    icon={<CheckCircle2 className="size-4 text-green-600" />}
                    tone="won"
                />
                <Kpi
                    label="Need attention"
                    value={k.attention}
                    hint={k.attention ? 'reply due · contact overdue · over time' : 'all on track'}
                    icon={<AlertTriangle className="size-4 text-amber-600" />}
                    tone="warn"
                />
            </div>

            {/* Phones: needs attention, then the networks, then the last 24 hours. Wide screens: networks on the left, the other two on the right. */}
            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px] lg:grid-rows-[auto_1fr]">
                <Card className="p-5 lg:col-start-2 lg:row-start-1 lg:self-start" data-testid="report-attention">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold">Needs attention</h2>
                        {report.attention.length > 0 && (
                            <span className="rounded-full bg-amber-100 px-2 text-xs font-bold text-amber-800">{report.attention.length}</span>
                        )}
                    </div>
                    {report.attention.length === 0 ? (
                        <p className="mt-3 text-sm text-muted">Nothing needs a look. Everything is on track.</p>
                    ) : (
                        <ul className="mt-3 space-y-2">
                            {report.attention.map((a) => (
                                <li key={a.id}>
                                    <Link
                                        href={`/app/referrals/${a.id}`}
                                        className="block rounded-md border-l-[3px] border-amber-500 bg-amber-50 px-3 py-2 text-sm hover:bg-amber-100 dark:bg-amber-500/10"
                                    >
                                        <span className="font-semibold">{a.client}</span>
                                        <span className="text-xs text-muted">
                                            {' '}
                                            · {a.dir === 'out' ? 'Out' : 'In'} · {a.network}
                                        </span>
                                        <span className="block text-xs text-amber-800 dark:text-amber-200">{a.text}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <div className="space-y-6 lg:col-start-1 lg:row-span-2 lg:row-start-1">
                    {report.networks.length === 0 && (
                        <Card className="p-8 text-center text-sm text-muted">No referrals out or in for these filters yet.</Card>
                    )}
                    {report.networks.map((n) => (
                        <NetworkCard key={n.slug} n={n} />
                    ))}
                </div>

                <Card className="p-5 lg:col-start-2 lg:row-start-2 lg:self-start" data-testid="report-changes">
                    <h2 className="font-semibold">Last 24 hours</h2>
                    {report.changes.length === 0 ? (
                        <p className="mt-3 text-sm text-muted">No changes.</p>
                    ) : (
                        <ul className="mt-2 divide-y divide-line">
                            {(allChanges ? report.changes : report.changes.slice(0, 8)).map((c, i) => (
                                <li key={`${c.id}-${i}`} className="flex gap-3 py-2.5 text-sm">
                                    <span className={cn('h-fit rounded px-1.5 py-0.5 text-[10px] font-bold uppercase', tag[c.tag][1])}>
                                        {tag[c.tag][0]}
                                    </span>
                                    <span>
                                        <Link href={`/app/referrals/${c.id}`} className="font-semibold hover:underline">
                                            {c.client}
                                        </Link>{' '}
                                        {c.what}
                                        <span className="block text-xs text-muted">
                                            {c.where} · <span data-vr-mask>{c.ago}</span>
                                        </span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {report.changes.length > 8 && (
                        <button
                            type="button"
                            onClick={() => setAllChanges(!allChanges)}
                            className="mt-2 text-sm font-medium text-primary hover:underline"
                        >
                            {allChanges ? 'Show fewer' : `Show all ${report.changes.length}`}
                        </button>
                    )}
                </Card>
            </div>
        </PortalLayout>
    );
}
