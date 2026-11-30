import { Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowDownLeft, ArrowUpRight } from 'lucide-react';
import { useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Kpi } from '@/components/ui/data';
import { Select } from '@/components/ui/field';
import { PortalLayout } from '@/layouts/PortalLayout';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type Kind = 'waiting' | 'open' | 'won' | 'lost' | 'not_taken';

type Row = {
    id: string;
    client: string;
    network: string;
    city: string;
    ourPerson: string | null;
    otherTeam: string | null;
    otherPerson: string | null;
    stage: string;
    kind: Kind;
    days: number;
    sent: string;
    flags: string[];
};

type Direction = {
    tiles: { open: number; waiting: number; working: number; won: number; lost: number; notTaken: number; attention: number };
    stages: { label: string; kind: Kind; count: number }[];
    rows: Row[];
};

type Change = { at: string; ago: string; dir: 'out' | 'in'; client: string; what: string; id: string };

type Props = {
    team: string;
    report: { out: Direction; in: Direction; changes: Change[]; attention: number };
    filters: { days: number; network: string | null; member: string | null };
    periods: number[];
    networks: { slug: string; name: string }[];
    members: { id: string; name: string }[];
    seo: Seo;
};

const kindTone: Record<Kind, BadgeTone> = { waiting: 'warning', open: 'info', won: 'success', lost: 'neutral', not_taken: 'neutral' };

/** "today", "1 day", "5 days". */
const daysText = (n: number) => (n === 0 ? 'today' : `${n} ${n === 1 ? 'day' : 'days'}`);

/** Team report (leader and assistants): every referral out and in, where it stands, and who has it. */
export default function TeamReport({ team, report, filters, periods, networks, members, seo }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const [dir, setDir] = useState<'out' | 'in'>('out');
    const [stage, setStage] = useState<string | null>(null);
    const d = report[dir];
    const rows = stage === null ? d.rows : d.rows.filter((r) => r.stage === stage);
    const go = (next: Partial<Props['filters']>) =>
        router.get('/app/team/report', Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v !== null && v !== '')), {
            preserveScroll: true,
            preserveState: true,
        });

    return (
        <PortalLayout title="Team report" user={{ name: auth.user?.name ?? '', team }}>
            <SeoHead seo={seo} />
            <p className="mb-4 max-w-3xl text-sm text-muted">
                Every referral your team has out and in, where each one stands now, and who has it. Open referrals always show; finished ones show for
                the period you pick. You also get this by email at 7am.
            </p>

            <div className="mb-5 flex flex-wrap items-end gap-3">
                <nav aria-label="Period" className="flex w-fit flex-wrap rounded-lg border border-line bg-surface p-1 text-sm">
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
                            Last {p} days
                        </button>
                    ))}
                </nav>
                <label className="text-sm">
                    <span className="mb-1 block text-muted">Network</span>
                    <Select value={filters.network ?? ''} onChange={(e) => go({ network: e.target.value || null })} aria-label="Network">
                        <option value="">All networks</option>
                        {networks.map((n) => (
                            <option key={n.slug} value={n.slug}>
                                {n.name}
                            </option>
                        ))}
                    </Select>
                </label>
                <label className="text-sm">
                    <span className="mb-1 block text-muted">Team member</span>
                    <Select value={filters.member ?? ''} onChange={(e) => go({ member: e.target.value || null })} aria-label="Team member">
                        <option value="">Everyone</option>
                        {members.map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.name}
                            </option>
                        ))}
                    </Select>
                </label>
            </div>

            <div role="tablist" aria-label="Direction" className="mb-5 flex gap-2">
                {(['out', 'in'] as const).map((k) => (
                    <button
                        key={k}
                        role="tab"
                        type="button"
                        aria-selected={dir === k}
                        onClick={() => {
                            setDir(k);
                            setStage(null);
                        }}
                        className={cn(
                            'flex items-center gap-2 rounded-lg border px-4 py-2 text-sm font-semibold',
                            dir === k ? 'border-primary bg-primary/10 text-primary' : 'border-line text-muted hover:text-ink',
                        )}
                    >
                        {k === 'out' ? <ArrowUpRight className="size-4" /> : <ArrowDownLeft className="size-4" />}
                        {k === 'out' ? 'Referrals out' : 'Referrals in'}
                        <span className="tabular-nums">{report[k].tiles.open}</span>
                    </button>
                ))}
            </div>

            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <Kpi label="Open now" value={String(d.tiles.open)} />
                <Kpi label="Waiting to accept" value={String(d.tiles.waiting)} />
                <Kpi label="In progress" value={String(d.tiles.working)} />
                <Kpi
                    label={`Closed won (${filters.days} days)`}
                    value={String(d.tiles.won)}
                    hint={d.tiles.lost ? `${d.tiles.lost} lost` : undefined}
                />
                <Kpi label="Need a look" value={String(d.tiles.attention)} hint={d.tiles.notTaken ? `${d.tiles.notTaken} not taken` : undefined} />
            </div>

            {d.stages.length > 0 && (
                <div className="mb-5 flex flex-wrap gap-2" aria-label="Open referrals by stage">
                    <button
                        type="button"
                        onClick={() => setStage(null)}
                        className={cn(
                            'rounded-full border px-3 py-1 text-sm',
                            stage === null ? 'border-primary text-primary' : 'border-line text-muted',
                        )}
                    >
                        All
                    </button>
                    {d.stages.map((s) => (
                        <button
                            key={s.label}
                            type="button"
                            onClick={() => setStage(stage === s.label ? null : s.label)}
                            aria-pressed={stage === s.label}
                            className={cn(
                                'rounded-full border px-3 py-1 text-sm',
                                stage === s.label ? 'border-primary text-primary' : 'border-line text-ink',
                            )}
                        >
                            {s.label} <span className="font-semibold tabular-nums">{s.count}</span>
                        </button>
                    ))}
                </div>
            )}

            <Card className="mb-6 overflow-x-auto">
                <table className="w-full min-w-[900px] text-sm" data-testid={`report-${dir}`}>
                    <caption className="sr-only">{dir === 'out' ? 'Referrals your team sent' : 'Referrals your team received'}</caption>
                    <thead className="border-b border-line text-left text-muted">
                        <tr>
                            {(dir === 'out'
                                ? ['Client', 'Sent by', 'To', 'Network · city', 'Status', 'In this status']
                                : ['Client', 'From', 'Given to', 'Network · city', 'Status', 'In this status']
                            ).map((h) => (
                                <th key={h} scope="col" className="px-4 py-3 font-medium">
                                    {h}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-4 py-6 text-center text-muted">
                                    {dir === 'out' ? 'No referrals out for these filters.' : 'No referrals in for these filters.'}
                                </td>
                            </tr>
                        )}
                        {rows.map((r) => (
                            <tr key={r.id} className="align-top">
                                <th scope="row" className="px-4 py-3 text-left font-medium">
                                    <Link href={`/app/referrals/${r.id}`} className="text-primary hover:underline">
                                        {r.client}
                                    </Link>
                                    <span className="block text-xs font-normal text-muted">Sent {r.sent}</span>
                                </th>
                                {dir === 'out' ? (
                                    <>
                                        <td className="px-4 py-3">{r.ourPerson ?? '—'}</td>
                                        <td className="px-4 py-3">
                                            {r.otherTeam ?? '—'}
                                            {r.otherPerson && <span className="block text-xs text-muted">{r.otherPerson}</span>}
                                        </td>
                                    </>
                                ) : (
                                    <>
                                        <td className="px-4 py-3">
                                            {r.otherTeam ?? '—'}
                                            {r.otherPerson && <span className="block text-xs text-muted">{r.otherPerson}</span>}
                                        </td>
                                        <td className="px-4 py-3">{r.ourPerson ?? <span className="text-muted">Not accepted yet</span>}</td>
                                    </>
                                )}
                                <td className="px-4 py-3">
                                    {r.network}
                                    <span className="block text-xs text-muted">{r.city}</span>
                                </td>
                                <td className="px-4 py-3">
                                    <Badge tone={kindTone[r.kind]}>{r.stage}</Badge>
                                    {r.flags.map((f) => (
                                        <span key={f} className="mt-1 flex items-center gap-1 text-xs text-warning">
                                            <AlertTriangle className="size-3" aria-hidden />
                                            {f}
                                        </span>
                                    ))}
                                </td>
                                <td className="px-4 py-3 tabular-nums">{daysText(r.days)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>

            <Card className="p-6" data-testid="report-changes">
                <h2 className="mb-3 font-semibold">In the last 24 hours</h2>
                {report.changes.length === 0 ? (
                    <p className="text-sm text-muted">No changes.</p>
                ) : (
                    <ul className="space-y-2 text-sm">
                        {report.changes.map((c, i) => (
                            <li key={`${c.id}-${i}`} className="flex flex-wrap items-center gap-2">
                                <Badge tone={c.dir === 'out' ? 'sender' : 'receiver'}>{c.dir === 'out' ? 'Out' : 'In'}</Badge>
                                <Link href={`/app/referrals/${c.id}`} className="font-medium hover:underline">
                                    {c.client}
                                </Link>
                                <span className="text-muted">{c.what}</span>
                                <time className="text-xs text-muted" dateTime={c.at}>
                                    {c.ago}
                                </time>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </PortalLayout>
    );
}
