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

type Network = {
    name: string;
    state: string;
    broker_name: string;
    broker_email: string;
    license: string;
    network_fee: number;
    referral_fee: number;
    approved: boolean;
    approved_by: string | null;
    approved_at: string | null;
};

type Props = {
    network: Network;
    agreement: { title: string; text: string }[];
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

/** Super admin: the network brokerage (Red Rock Realty), its fees, and the master Network Broker Agreement. */
export default function NetworkBrokerage({ network: n, agreement, version, industries, stats, seo }: Props) {
    const { flash } = usePage<{ flash?: { status?: string } }>().props;
    const form = useForm({
        name: n.name,
        state: n.state,
        broker_name: n.broker_name,
        broker_email: n.broker_email,
        license: n.license,
        network_fee: n.network_fee,
        referral_fee: n.referral_fee,
    });
    const approve = useForm({ attorney: '', confirm: false });
    const e = form.errors as Record<string, string>;

    return (
        <AdminLayout title="Network brokerage">
            <SeoHead seo={seo} />
            {flash?.status && (
                <Alert tone="success" className="mb-4 max-w-4xl">
                    {statusMessage(flash.status)}
                </Alert>
            )}
            <div className="grid max-w-6xl gap-6 lg:grid-cols-[1fr_1fr]">
                <Card className="p-6">
                    <h2 className="font-semibold">The network brokerage</h2>
                    <p className="mt-1 text-sm text-muted">
                        Named in every Network Broker Agreement and paid the network fee on each referral that closes (three-way: the receiving
                        brokerage pays the referring brokerage and the network brokerage directly).
                    </p>
                    <form
                        className="mt-4 grid gap-4 sm:grid-cols-2"
                        onSubmit={(ev) => {
                            ev.preventDefault();
                            form.put('/admin/network-brokerage', { preserveScroll: true });
                        }}
                    >
                        <Field label="Brokerage name" error={e.name} className="sm:col-span-2">
                            <Input value={form.data.name} onChange={(ev) => form.setData('name', ev.target.value)} />
                        </Field>
                        <Field label="State (2 letters)" error={e.state}>
                            <Input value={form.data.state} maxLength={2} onChange={(ev) => form.setData('state', ev.target.value.toUpperCase())} />
                        </Field>
                        <Field label="Broker licence number" error={e.license}>
                            <Input value={form.data.license} onChange={(ev) => form.setData('license', ev.target.value)} />
                        </Field>
                        <Field label="Broker’s name" error={e.broker_name}>
                            <Input value={form.data.broker_name} onChange={(ev) => form.setData('broker_name', ev.target.value)} />
                        </Field>
                        <Field label="Broker’s email" error={e.broker_email}>
                            <Input type="email" value={form.data.broker_email} onChange={(ev) => form.setData('broker_email', ev.target.value)} />
                        </Field>
                        <Field label="Network fee (%)" hint="Of the receiving brokerage’s commission." error={e.network_fee}>
                            <Input type="number" value={form.data.network_fee} onChange={(ev) => form.setData('network_fee', +ev.target.value)} />
                        </Field>
                        <Field label="Default referral fee (%)" hint="To the referring brokerage." error={e.referral_fee}>
                            <Input type="number" value={form.data.referral_fee} onChange={(ev) => form.setData('referral_fee', +ev.target.value)} />
                        </Field>
                        <p className="text-sm text-muted sm:col-span-2">
                            Example on a $12,000 commission: referring brokerage ${((12000 * form.data.referral_fee) / 100).toLocaleString()}, network
                            brokerage ${((12000 * form.data.network_fee) / 100).toLocaleString()}, receiving brokerage keeps $
                            {((12000 * (100 - form.data.referral_fee - form.data.network_fee)) / 100).toLocaleString()}.
                        </p>
                        <div className="sm:col-span-2">
                            <Button type="submit" loading={form.processing}>
                                Save
                            </Button>
                        </div>
                    </form>
                </Card>

                <div className="space-y-6">
                    <Card className="p-6">
                        <h2 className="font-semibold">Broker approval</h2>
                        <p className="mt-1 text-sm text-muted">
                            On for: {industries.length ? industries.join(', ') : 'no industries'} (change it on each industry).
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

                    <Card className="p-6" data-testid="agreement-approval">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">Master Network Broker Agreement</h2>
                            {n.approved ? <Badge tone="success">Approved</Badge> : <Badge tone="warning">Draft, awaiting attorney approval</Badge>}
                        </div>
                        <p className="mt-1 text-xs text-muted">Version {version}</p>
                        {n.approved ? (
                            <p className="mt-3 text-sm">
                                Approved by {n.approved_by} on {n.approved_at}.
                            </p>
                        ) : (
                            <form
                                className="mt-3 space-y-3"
                                onSubmit={(ev) => {
                                    ev.preventDefault();
                                    approve.post('/admin/network-brokerage/agreement', { preserveScroll: true });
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
                </div>

                <Card className="p-6 lg:col-span-2">
                    <h2 className="font-semibold">Wording brokers sign</h2>
                    <ol className="mt-3 space-y-3 text-sm leading-relaxed">
                        {agreement.map((c, i) => (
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
