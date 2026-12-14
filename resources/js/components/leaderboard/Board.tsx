import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type BoardRow = {
    rank: number;
    id: number;
    name: string;
    slug?: string;
    where?: string;
    role?: string;
    sent: number;
    closed: number;
    move: number | null;
};

export type Standing = { rank: number | null; of: number; sent: number; toNext: number | null };

const MEDAL = ['bg-amber-400 text-amber-950', 'bg-slate-300 text-slate-800', 'bg-orange-300 text-orange-950'];

/** The rank, as a medal for the top three. */
export function RankBadge({ rank, size = 'md' }: { rank: number; size?: 'sm' | 'md' }) {
    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center justify-center rounded-full font-display font-bold tabular',
                size === 'sm' ? 'size-7 text-xs' : 'size-9 text-sm',
                rank <= 3 ? MEDAL[rank - 1] : 'bg-bg text-muted',
            )}
            aria-label={`Rank ${rank}`}
        >
            {rank}
        </span>
    );
}

/** Up or down since the same stretch of the previous period. */
export function Move({ move }: { move: number | null }) {
    if (move === null) {
        return <span className="text-[11px] font-semibold text-primary">NEW</span>;
    }
    if (move === 0) {
        return <span className="text-xs text-muted">–</span>;
    }
    return (
        <span className={cn('text-xs font-semibold tabular', move > 0 ? 'text-success' : 'text-danger')}>
            {move > 0 ? '▲' : '▼'} {Math.abs(move)}
        </span>
    );
}

/** A ranked list: medal, name, where or role, movement, accepted referrals sent and closed. */
export function BoardList({ rows, me, compact = false, empty }: { rows: BoardRow[]; me?: number | null; compact?: boolean; empty: string }) {
    if (rows.length === 0) {
        return <p className="py-6 text-center text-sm text-muted">{empty}</p>;
    }
    return (
        <ol className="divide-y divide-line">
            {rows.map((r) => {
                const mine = me != null && r.id === me;
                return (
                    <li
                        key={r.id}
                        className={cn(
                            'flex items-center gap-3 px-2',
                            compact ? 'py-2' : 'py-3',
                            mine && 'rounded-lg bg-cobalt-50 dark:bg-cobalt-500/10',
                        )}
                    >
                        <RankBadge rank={r.rank} size={compact ? 'sm' : 'md'} />
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-medium">
                                {r.slug && !compact ? (
                                    <Link href={`/t/${r.slug}`} className="hover:underline">
                                        {r.name}
                                    </Link>
                                ) : (
                                    r.name
                                )}
                                {mine && <span className="ml-2 rounded-full bg-primary px-2 py-0.5 text-[10px] font-semibold text-white">You</span>}
                            </p>
                            {(r.where || r.role) && <p className="truncate text-xs text-muted">{r.where || r.role}</p>}
                        </div>
                        <Move move={r.move} />
                        <div className="w-16 text-right">
                            <p className={cn('font-display font-bold tabular', compact ? 'text-base' : 'text-xl')}>{r.sent}</p>
                            {!compact && <p className="text-[11px] text-muted">{r.closed} closed</p>}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}

/** "You're #4 of 18 · 2 more to pass #3." */
export function standingText(s: Standing, who: string): string {
    if (s.rank === null) {
        return `${who} not on the board yet: one accepted referral puts ${who === 'You’re' ? 'you' : 'your team'} on it.`;
    }
    const next =
        s.rank === 1 ? 'Top of the board.' : s.toNext !== null ? `${s.toNext} more to move up.` : 'Level with the team above: one more moves you up.';
    return `${who} #${s.rank} of ${s.of} · ${next}`;
}
