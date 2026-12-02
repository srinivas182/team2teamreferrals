import { useForm, usePage } from '@inertiajs/react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/field';
import { AdminLayout } from '@/layouts/AdminLayout';
import { statusMessage } from '@/lib/status';
import type { Seo } from '@/types/seo';

type Terms = { company: string; state: string; approved: boolean; approved_by: string | null; approved_at: string | null };

type Props = {
    terms: Terms;
    wording: { title: string; text: string }[];
    version: string;
    industries: string[];
    stats: Record<string, number>;
    seo: Seo;
};

const statusLabel: Record<string, string> = {
    draft: 'Saved, not sent',
    pending: 'Waiting for broker',
    approved: 'Approved',
    declined: 'Declined',
    expired: 'Link expired',
};

/** Admin: the Platform Terms brokers accept when approving a team (with the attorney's approval), and broker approvals. */
export default function PlatformTerms({ terms: t, wording, version, industries, stats, seo }: Props) {
    const { flash } = usePage<{ flash?: { status?: string } }>().props;
    const approve = useForm({ attorney: '', confirm: false });

    return (
        <AdminLayout title="Platform terms">
            <SeoHead seo={seo} />
            {flash?.status && (
                <Alert tone="success" className="mb-4 max-w-4xl">
                    {statusMessage(flash.status)}
                </Alert>
            )}
            <div className="grid max-w-6xl gap-6 lg:grid-cols-2">
                <Card className="p-6">
                    <h2 className="font-semibold">Broker approval</h2>
                    <p className="mt-1 text-sm text-muted">
                        On for: {industries.length ? industries.join(', ') : 'no industries'} (change it on each industry). Brokers accept these terms
                        once for their brokerage when they approve a team. There are no fees in them: {t.company} provides the software only.
                    </p>
                    <ul className="mt-3 flex flex-wrap gap-2 text-sm">
                        {Object.entries(statusLabel).map(([k, label]) => (
                            <li key={k}>
                                <Badge tone={k === 'approved' ? 'success' : k === 'pending' || k === 'draft' ? 'warning' : 'neutral'}>
                                    {label}: {stats[k] ?? 0}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                </Card>

                <Card className="p-6" data-testid="terms-approval">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-semibold">Attorney approval</h2>
                        {t.approved ? <Badge tone="success">Approved</Badge> : <Badge tone="warning">Draft, awaiting attorney approval</Badge>}
                    </div>
                    <p className="mt-1 text-xs text-muted">
                        Version {version} · governed by the laws of {t.state} (Admin → System → General)
                    </p>
                    {t.approved ? (
                        <p className="mt-3 text-sm">
                            Approved by {t.approved_by} on {t.approved_at}.
                        </p>
                    ) : (
                        <form
                            className="mt-3 space-y-3"
                            onSubmit={(ev) => {
                                ev.preventDefault();
                                approve.post('/admin/platform-terms/approve', { preserveScroll: true });
                            }}
                        >
                            <Field label="Approved by (attorney or firm)" error={approve.errors.attorney}>
                                <Input value={approve.data.attorney} onChange={(ev) => approve.setData('attorney', ev.target.value)} />
                            </Field>
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={approve.data.confirm}
                                    onChange={(ev) => approve.setData('confirm', ev.target.checked)}
                                />
                                The attorney reviewed and approved this exact wording (version {version}).
                            </label>
                            {approve.errors.confirm && <p className="text-sm text-danger">{approve.errors.confirm}</p>}
                            <Button type="submit" variant="secondary" loading={approve.processing}>
                                Record approval
                            </Button>
                        </form>
                    )}
                </Card>

                <Card className="p-6 lg:col-span-2">
                    <h2 className="font-semibold">Wording brokers accept</h2>
                    <ol className="mt-3 space-y-3 text-sm leading-relaxed">
                        {wording.map((c, i) => (
                            <li key={c.title}>
                                <strong>
                                    {i + 1}. {c.title}.
                                </strong>{' '}
                                {c.text}
                            </li>
                        ))}
                    </ol>
                </Card>
            </div>
        </AdminLayout>
    );
}
