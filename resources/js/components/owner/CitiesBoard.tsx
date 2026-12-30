import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Send, UserPlus, X } from 'lucide-react';
import { Alert } from '@/components/ui/alert';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/field';

export type CityBoard = {
    limited: boolean;
    counts: { total: number; claimed: number; applied: number; invited: number; open: number };
    rows: { id: number; city: string; state: string; status: Status; team: string | null; invitee: string | null; invitedOn: string | null }[];
};
type Status = 'claimed' | 'applied' | 'invited' | 'open';

const label: Record<Status, string> = { claimed: 'Claimed', applied: 'Applied', invited: 'Invited', open: 'Open' };
const tone: Record<Status, BadgeTone> = { claimed: 'success', applied: 'warning', invited: 'info', open: 'neutral' };
const PAGE = 25;

/** The owner's city board: claimed, applied, invited and open cities, with a personal invitation for each open one. */
export function CitiesBoard({
    slug,
    board,
    note,
    base = `/app/group/${slug}`,
    askFrom = false,
}: {
    slug: string;
    board: CityBoard;
    note?: string | null;
    /** Where invitations post and applications live: the owner's pages, or HQ's (/admin/groups/{slug}). */
    base?: string;
    /** HQ chooses the name invitations are sent from; an owner always sends in their own name. */
    askFrom?: boolean;
}) {
    const [show, setShow] = useState<Status | 'all'>(board.counts.open > 0 ? 'open' : 'all');
    const [state, setState] = useState('');
    const [q, setQ] = useState('');
    const [limit, setLimit] = useState(PAGE);
    const [inviting, setInviting] = useState<number | null>(null);
    const [form, setForm] = useState({ first_name: '', last_name: '', email: '' });
    const [busy, setBusy] = useState(false);
    const [fromName, setFromName] = useState('');
    const states = useMemo(() => [...new Set(board.rows.map((r) => r.state))].sort(), [board.rows]);
    const rows = board.rows.filter(
        (r) => (show === 'all' || r.status === show) && (!state || r.state === state) && (!q || r.city.toLowerCase().includes(q.toLowerCase())),
    );
    const c = board.counts;
    // Tab counts follow the state and search filters, so a tab never promises cities the list then hides.
    const scoped = board.rows.filter((r) => (!state || r.state === state) && (!q || r.city.toLowerCase().includes(q.toLowerCase())));
    const n = (k: Status | 'all') => (k === 'all' ? scoped.length : scoped.filter((r) => r.status === k).length);
    const filtered = state !== '' || q !== '';
    const pct = c.total ? Math.round((c.claimed / c.total) * 100) : 0;
    const send = (cityId: number) => {
        setBusy(true);
        router.post(
            `${base}/invites`,
            { rows: [{ ...form, city_id: cityId }], ...(askFrom ? { from_name: fromName } : {}) },
            {
                preserveScroll: true,
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setInviting(null);
                    setForm({ first_name: '', last_name: '', email: '' });
                },
            },
        );
    };

    return (
        <Card className="mt-6 space-y-4 p-6" data-testid="cities-board">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 className="font-semibold">Cities</h2>
                    <p className="text-sm text-muted">
                        {board.limited
                            ? 'Every city this network takes. Invite a pro to each open city; when they accept, the city is theirs.'
                            : 'Cities with a team, an application or an invitation. This network takes any city.'}
                    </p>
                </div>
                <p className="text-sm">
                    <span className="text-2xl font-semibold tabular">{c.claimed}</span> <span className="text-muted">of {c.total} claimed</span>
                </p>
            </div>
            <div className="h-2 overflow-hidden rounded-full bg-navy-100 dark:bg-navy-800" aria-label={`${pct}% claimed`}>
                <div className="h-full rounded-full bg-success" style={{ width: `${pct}%` }} />
            </div>
            <div className="flex flex-wrap gap-2" role="tablist">
                {(['open', 'invited', 'applied', 'claimed', 'all'] as const).map((k) => (
                    <button
                        key={k}
                        role="tab"
                        aria-selected={show === k}
                        onClick={() => {
                            setShow(k);
                            setLimit(PAGE);
                        }}
                        className={`rounded-full border px-3 py-1 text-sm ${show === k ? 'border-primary bg-primary text-white' : 'border-line hover:border-primary'}`}
                    >
                        {k === 'all' ? `All (${n('all')})` : `${label[k]} (${n(k)})`}
                    </button>
                ))}
                <div className="ml-auto flex gap-2">
                    <Select aria-label="State" value={state} onChange={(e) => setState(e.target.value)} className="h-9 w-28">
                        <option value="">All states</option>
                        {states.map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                    </Select>
                    <Input aria-label="Find a city" placeholder="Find a city" value={q} onChange={(e) => setQ(e.target.value)} className="h-9 w-40" />
                </div>
            </div>
            {askFrom && (
                <label className="flex flex-wrap items-center gap-2 text-sm">
                    <span className="font-medium">Send invitations from</span>
                    <Input
                        aria-label="Send invitations from"
                        placeholder="Team to Team Referrals"
                        maxLength={80}
                        value={fromName}
                        onChange={(e) => setFromName(e.target.value)}
                        className="h-9 w-64"
                    />
                    <span className="text-muted">
                        The email says “{fromName.trim() || 'Team to Team Referrals'} invited you…” and is signed with this name.
                    </span>
                </label>
            )}
            {note && <Alert tone="success">{note}</Alert>}
            <div className="divide-y divide-line rounded-lg border border-line">
                {rows.length === 0 && (
                    <p className="p-4 text-sm text-muted">
                        No cities here{filtered ? ` for ${[state, q].filter(Boolean).join(', ')}` : ''}.{' '}
                        {filtered && (
                            <button
                                type="button"
                                className="font-medium text-primary"
                                onClick={() => {
                                    setState('');
                                    setQ('');
                                }}
                            >
                                Clear filters
                            </button>
                        )}
                    </p>
                )}
                {rows.slice(0, limit).map((r) => (
                    <div key={r.id} className="p-3" data-testid="city-row">
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="min-w-40 font-medium">
                                {r.city}, {r.state}
                            </span>
                            <Badge tone={tone[r.status]}>{label[r.status]}</Badge>
                            <span className="text-sm text-muted">
                                {r.status === 'claimed' && r.team}
                                {r.status === 'invited' && `${r.invitee} · invited ${r.invitedOn}`}
                                {r.status === 'applied' && (
                                    <a className="text-primary" href={`${base}/applications`}>
                                        Waiting for your decision
                                    </a>
                                )}
                            </span>
                            {(r.status === 'open' || r.status === 'invited') && inviting !== r.id && (
                                <Button
                                    size="sm"
                                    variant={r.status === 'open' ? 'primary' : 'secondary'}
                                    className="ml-auto"
                                    onClick={() => setInviting(r.id)}
                                >
                                    <UserPlus /> {r.status === 'open' ? 'Invite' : 'Invite someone else'}
                                </Button>
                            )}
                        </div>
                        {inviting === r.id && (
                            <form
                                className="mt-3 grid gap-2 rounded-md bg-navy-50 p-3 sm:grid-cols-[1fr_1fr_1.5fr_auto_auto] dark:bg-navy-900"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    send(r.id);
                                }}
                            >
                                <Input
                                    required
                                    placeholder="First name"
                                    aria-label="First name"
                                    value={form.first_name}
                                    onChange={(e) => setForm({ ...form, first_name: e.target.value })}
                                />
                                <Input
                                    required
                                    placeholder="Last name"
                                    aria-label="Last name"
                                    value={form.last_name}
                                    onChange={(e) => setForm({ ...form, last_name: e.target.value })}
                                />
                                <Input
                                    required
                                    type="email"
                                    placeholder="Email"
                                    aria-label="Email"
                                    value={form.email}
                                    onChange={(e) => setForm({ ...form, email: e.target.value })}
                                />
                                <Button type="submit" size="sm" loading={busy}>
                                    <Send /> Send invitation
                                </Button>
                                <Button type="button" size="sm" variant="ghost" aria-label="Cancel" onClick={() => setInviting(null)}>
                                    <X />
                                </Button>
                            </form>
                        )}
                    </div>
                ))}
            </div>
            {rows.length > limit && (
                <Button variant="secondary" size="sm" onClick={() => setLimit(limit + PAGE * 4)}>
                    Show more ({rows.length - limit} left)
                </Button>
            )}
            <p className="text-xs text-muted">
                Each invitation is a personal email from you, valid for 14 days. When they create their account and accept, the city is claimed by
                their team straight away.
            </p>
        </Card>
    );
}
