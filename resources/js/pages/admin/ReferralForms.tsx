import { FileText } from 'lucide-react';
import { useMemo, useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/field';
import { AdminLayout } from '@/layouts/AdminLayout';
import type { Seo } from '@/types/seo';

type Brokerage = {
    id: number;
    name: string;
    broker: string;
    email: string;
    state: string;
    hasAccount: boolean;
    teams: string[];
    waiting: number;
    form: { name: string; version: number; source: string; date: string; download: string } | null;
};
type Props = { brokerages: Brokerage[]; seo: Seo };

const source: Record<string, string> = { broker: 'by the broker', team: 'by a team owner', demo: 'demo' };

/** Admin → Referral forms (read only): each brokerage's own referral form, and which brokerages don't have one yet. */
export default function ReferralForms({ brokerages, seo }: Props) {
    const [show, setShow] = useState<'missing' | 'all'>('missing');
    const [q, setQ] = useState('');
    const missing = brokerages.filter((b) => !b.form && b.teams.length > 0).length;
    const list = useMemo(
        () =>
            brokerages
                .filter((b) => (show === 'missing' ? !b.form && b.teams.length > 0 : true))
                .filter((b) => !q || `${b.name} ${b.broker} ${b.teams.join(' ')}`.toLowerCase().includes(q.toLowerCase())),
        [brokerages, show, q],
    );

    return (
        <AdminLayout title="Referral forms">
            <SeoHead seo={seo} />
            <p className="mb-4 max-w-3xl text-sm text-muted">
                Real estate referrals are signed on the receiving team’s brokerage form. Each brokerage’s broker (or a team owner there) uploads it;
                teams without one are reminded every week, and senders can save a referral until it’s in place.
            </p>
            <div className="mb-4 flex flex-wrap items-center gap-2">
                {(
                    [
                        ['missing', `No form yet (${missing})`],
                        ['all', `All brokerages (${brokerages.length})`],
                    ] as const
                ).map(([k, l]) => (
                    <Button key={k} size="sm" variant={show === k ? 'primary' : 'secondary'} onClick={() => setShow(k)}>
                        {l}
                    </Button>
                ))}
                <Input className="ml-auto max-w-56" placeholder="Find a brokerage or team" value={q} onChange={(e) => setQ(e.target.value)} />
            </div>
            <Card className="overflow-x-auto">
                <table className="w-full min-w-[760px] text-sm">
                    <thead className="text-left text-muted">
                        <tr>
                            {['Brokerage', 'Broker', 'Teams', 'Waiting', 'Referral form'].map((h) => (
                                <th key={h} scope="col" className="px-4 py-3 font-medium">
                                    {h}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {list.length === 0 && (
                            <tr>
                                <td colSpan={5} className="px-4 py-10 text-center text-muted">
                                    {show === 'missing' ? 'Every brokerage with teams has its form.' : 'No brokerages match.'}
                                </td>
                            </tr>
                        )}
                        {list.map((b) => (
                            <tr key={b.id} className="border-t border-line align-top">
                                <td className="px-4 py-3 font-medium">
                                    {b.name} {b.state && <span className="text-muted">{b.state}</span>}
                                </td>
                                <td className="px-4 py-3">
                                    {b.broker}
                                    <div className="text-xs text-muted">{b.email}</div>
                                    {!b.hasAccount && <div className="text-xs text-muted">No account yet</div>}
                                </td>
                                <td className="px-4 py-3">{b.teams.length === 0 ? <span className="text-muted">None</span> : b.teams.join(', ')}</td>
                                <td className="px-4 py-3 tabular-nums">{b.waiting}</td>
                                <td className="px-4 py-3">
                                    {b.form ? (
                                        <a href={b.form.download} className="inline-flex items-center gap-1 text-primary hover:underline">
                                            <FileText className="size-4" aria-hidden /> {b.form.name}
                                            <span className="text-xs text-muted">
                                                v{b.form.version}, {b.form.date}, {source[b.form.source] ?? b.form.source}
                                            </span>
                                        </a>
                                    ) : (
                                        <Badge tone={b.teams.length > 0 ? 'warning' : 'neutral'}>No form yet</Badge>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>
        </AdminLayout>
    );
}
