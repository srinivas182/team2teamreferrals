import { router, usePage } from '@inertiajs/react';
import { Trophy } from 'lucide-react';
import { BoardList, type BoardRow, type Standing, standingText } from '@/components/leaderboard/Board';
import { SeoHead } from '@/components/seo/SeoHead';
import { Card } from '@/components/ui/card';
import { PortalLayout } from '@/layouts/PortalLayout';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type ServiceRow = { team: string; score: number | null; responseMinutes?: number | null; updatesOnTime?: number | null };
type Props = {
    scope: 'team' | 'network' | 'platform';
    scopes: { key: string; label: string }[];
    period: string;
    periods: Record<string, string>;
    groups: { slug: string; name: string }[];
    group: { slug: string; name: string; serviceOnly: boolean } | null;
    rows: (BoardRow | ServiceRow)[];
    me: ({ id: number } & Standing) | null;
    team: { name: string; onPlatform: boolean; canEdit: boolean } | null;
    seo: Seo;
};

/**
 * Leaderboards: who sent the most accepted referrals today, this week, this month and this quarter, inside the
 * member's team, in a network, or across every network.
 */
export default function Leaderboards({ scope, scopes, period, periods, groups, group, rows, me, team, seo }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const go = (q: Record<string, string>) =>
        router.get(
            '/app/leaderboards',
            { scope, period, ...(group ? { group: group.slug } : {}), ...q },
            { preserveScroll: true, preserveState: true },
        );
    const serviceOnly = scope === 'network' && group?.serviceOnly;
    const heading = scope === 'team' ? `${team?.name ?? 'Your team'}` : scope === 'network' ? (group?.name ?? 'Network') : 'All networks';
    const who = scope === 'team' ? 'You’re' : 'Your team is';
    return (
        <PortalLayout title="Leaderboards" user={{ name: auth.user?.name ?? '', team: team?.name ?? '' }}>
            <SeoHead seo={seo} />
            <div className="max-w-3xl space-y-4">
                <div className="flex flex-wrap items-center gap-2">
                    <div className="inline-flex rounded-lg border border-line bg-surface p-1" role="tablist" aria-label="Board">
                        {scopes.map((s) => (
                            <button
                                key={s.key}
                                role="tab"
                                aria-selected={scope === s.key}
                                onClick={() => go({ scope: s.key })}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm font-medium',
                                    scope === s.key ? 'bg-primary text-white' : 'text-muted hover:text-ink',
                                )}
                            >
                                {s.label}
                            </button>
                        ))}
                    </div>
                    {scope === 'network' && groups.length > 1 && (
                        <select
                            aria-label="Network"
                            className="h-10 rounded-md border border-line bg-surface px-2 text-sm"
                            value={group?.slug}
                            onChange={(e) => go({ group: e.target.value })}
                        >
                            {groups.map((g) => (
                                <option key={g.slug} value={g.slug}>
                                    {g.name}
                                </option>
                            ))}
                        </select>
                    )}
                </div>
                <div className="flex flex-wrap gap-1.5" role="tablist" aria-label="Period">
                    {Object.entries(periods).map(([k, label]) => (
                        <button
                            key={k}
                            role="tab"
                            aria-selected={period === k}
                            onClick={() => go({ period: k })}
                            className={cn(
                                'rounded-full border px-3 py-1 text-sm',
                                period === k
                                    ? 'border-primary bg-cobalt-50 font-semibold text-primary dark:bg-cobalt-500/10'
                                    : 'border-line text-muted hover:text-ink',
                            )}
                        >
                            {label}
                        </button>
                    ))}
                </div>
                <Card className="overflow-hidden">
                    <div className="flex items-center gap-3 border-b border-line bg-gradient-to-r from-cobalt-50 to-transparent px-5 py-4 dark:from-cobalt-500/10">
                        <Trophy className="size-6 text-amber-500" aria-hidden />
                        <div className="min-w-0 flex-1">
                            <h1 className="font-display text-lg font-bold">
                                {heading} · {periods[period]}
                            </h1>
                            {me && !serviceOnly && <p className="text-sm text-muted">{standingText(me, who)}</p>}
                            {serviceOnly && <p className="text-sm text-muted">This industry ranks service quality, never referral counts.</p>}
                        </div>
                        {!serviceOnly && <span className="hidden text-right text-xs text-muted sm:block">Accepted referrals sent</span>}
                    </div>
                    <div className="px-3 py-1">
                        {serviceOnly ? (
                            <ServiceTable rows={rows as ServiceRow[]} />
                        ) : (
                            <BoardList
                                rows={rows as BoardRow[]}
                                me={me?.id}
                                empty={
                                    period === 'today'
                                        ? 'No accepted referrals yet today. Be the first on the board.'
                                        : 'No accepted referrals in this period yet.'
                                }
                            />
                        )}
                    </div>
                </Card>
                <p className="text-xs text-muted">
                    A referral counts once the receiving team accepts it; ties go to the most closed. ▲▼ is the move since the end of the previous
                    period (NEW: not on that board). {scope === 'team' && 'Only your team sees this board.'}
                </p>
                {scope === 'platform' && team?.canEdit && (
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={team.onPlatform}
                            onChange={(e) => router.post('/app/leaderboards/platform', { on: e.target.checked }, { preserveScroll: true })}
                        />
                        Show {team.name} on the all-networks board
                    </label>
                )}
            </div>
        </PortalLayout>
    );
}

function ServiceTable({ rows }: { rows: ServiceRow[] }) {
    return (
        <table className="w-full text-sm">
            <thead className="text-left text-xs text-muted">
                <tr>
                    <th className="py-2">#</th>
                    <th>Team</th>
                    <th>Service score</th>
                    <th>Typical response</th>
                    <th>Updates on time</th>
                </tr>
            </thead>
            <tbody className="divide-y divide-line">
                {rows.map((r, i) => (
                    <tr key={r.team}>
                        <td className="py-2 tabular">{i + 1}</td>
                        <td className="font-medium">{r.team}</td>
                        <td className="tabular">{r.score ?? '—'}</td>
                        <td className="tabular">
                            {r.responseMinutes == null
                                ? '—'
                                : r.responseMinutes < 60
                                  ? `${r.responseMinutes} min`
                                  : `${Math.round(r.responseMinutes / 60)} h`}
                        </td>
                        <td className="tabular">{r.updatesOnTime == null ? '—' : `${r.updatesOnTime}%`}</td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
