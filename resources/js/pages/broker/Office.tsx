import { router, useForm, usePage } from '@inertiajs/react';
import { FileSignature, FileText, Landmark, Upload } from 'lucide-react';
import { useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/field';
import { W9Panel, type W9Summary } from '@/components/tax/W9Panel';
import { PublicLayout } from '@/layouts/PublicLayout';
import { statusMessage } from '@/lib/status';
import type { Seo } from '@/types/seo';

type TeamRow = {
    id: number;
    team: string;
    status: string;
    owner: string | null;
    ownerEmail: string | null;
    decidedAt: string | null;
    reason: string | null;
};
type RefRow = { ulid: string; client: string; city: string; direction: 'in' | 'out'; from: string; to: string; status: string; date: string | null };
type AgreementRow = {
    id: number;
    client: string;
    city: string;
    from: string;
    to: string;
    status: string;
    date: string | null;
    signedPdf: string | null;
    formPdf: string;
    sections?: { title: string; text: string }[];
    side?: 'receiving_broker' | 'sending_broker';
};
type Fee = {
    id: number;
    statement: boolean;
    reference: string | null;
    ref: string;
    client: string;
    payer: string;
    payee: string;
    direction: 'pay' | 'receive';
    amount: number;
    status: string;
    due: string | null;
    w9: number | null;
};
type Props = {
    brokerage: { name: string; broker: string; license: string; state: string };
    tab: string;
    form: { id: number; name: string; version: number; date: string | null; source: string } | null;
    formHistory: { id: number; version: number; name: string; status: string; source: string; by: string | null; date: string | null }[];
    waiting: number;
    teams: TeamRow[];
    referrals: RefRow[];
    toSign: AgreementRow[];
    signed: AgreementRow[];
    fees: Fee[];
    earnings: {
        receivedYear: number;
        receivedAll: number;
        expected: number;
        toPay: number;
        byTeam: { team: string; sent: number; received: number; expected: number }[];
    };
    tax: { form: W9Summary; classes: Record<string, string> };
    seo: Seo;
};

const tabs = [
    ['overview', 'Overview'],
    ['teams', 'Teams'],
    ['referrals', 'Referrals'],
    ['sign', 'To countersign'],
    ['signed', 'Signed agreements'],
    ['fees', 'Referral fees'],
    ['form', 'Referral form'],
    ['tax', 'W-9'],
] as const;

const teamStatus: Record<string, [string, BadgeTone]> = {
    draft: ['Waiting for approval', 'warning'],
    pending: ['Waiting for approval', 'warning'],
    expired: ['Waiting for approval', 'warning'],
    approved: ['Approved', 'success'],
    declined: ['Declined', 'danger'],
    withdrawn: ['Approval withdrawn', 'danger'],
    replaced: ['Moved brokerage', 'neutral'],
};
const money = (cents: number) => `$${(cents / 100).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;
const source: Record<string, string> = { broker: 'you', team: 'a team owner', demo: 'demo' };

/** The broker office: a brokerage's teams, referrals, agreements to countersign, signed agreements, fees and referral form. */
export default function Office(p: Props) {
    const { flash } = usePage<{ flash?: { status?: string } }>().props;
    const [tab, setTab] = useState(tabs.some(([k]) => k === p.tab) ? p.tab : 'overview');
    const waitingTeams = p.teams.filter((t) => ['draft', 'pending', 'expired'].includes(t.status)).length;

    return (
        <PublicLayout>
            <SeoHead seo={p.seo} />
            <div className="mx-auto max-w-6xl px-4 py-8 sm:py-10">
                <div className="flex flex-wrap items-center gap-3">
                    <Landmark className="size-7 text-primary" aria-hidden />
                    <div>
                        <h1 className="text-2xl font-semibold">{p.brokerage.name}</h1>
                        <p className="text-sm text-muted">
                            Broker office · {p.brokerage.broker}
                            {p.brokerage.license && ` · licence ${p.brokerage.license} ${p.brokerage.state}`}
                        </p>
                    </div>
                </div>
                {flash?.status && (
                    <Alert tone="success" className="mt-4">
                        {statusMessage(flash.status)}
                    </Alert>
                )}
                {!p.form && (
                    <Alert tone="info" className="mt-4" data-testid="office-no-form">
                        Referrals to your teams are signed on the{' '}
                        <a href="/referral-agreement.pdf" target="_blank" rel="noreferrer" className="font-medium underline">
                            Team to Team standard broker-to-broker agreement
                        </a>
                        , which you countersign. To use your brokerage’s own form instead, upload it in the Referral form tab.
                    </Alert>
                )}
                <nav className="mt-6 flex flex-wrap gap-2" aria-label="Broker office">
                    {tabs.map(([k, l]) => (
                        <Button key={k} size="sm" variant={tab === k ? 'primary' : 'secondary'} onClick={() => setTab(k)}>
                            {l}
                            {k === 'sign' && p.toSign.length > 0 && ` (${p.toSign.length})`}
                            {k === 'teams' && waitingTeams > 0 && ` (${waitingTeams})`}
                        </Button>
                    ))}
                </nav>
                <div className="mt-6">
                    {tab === 'overview' && (
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <Stat
                                label="Teams"
                                value={p.teams.filter((t) => t.status === 'approved').length}
                                hint={`${waitingTeams} waiting for approval`}
                            />
                            <Stat
                                label="Referrals"
                                value={p.referrals.length}
                                hint={`${p.referrals.filter((r) => r.direction === 'in').length} received, ${p.referrals.filter((r) => r.direction === 'out').length} sent`}
                            />
                            <Stat label="To countersign" value={p.toSign.length} hint={`${p.signed.length} signed`} />
                            <Stat
                                label="Fees due to you"
                                value={money(
                                    p.fees.filter((f) => f.direction === 'receive' && f.status !== 'received').reduce((s, f) => s + f.amount, 0),
                                )}
                                hint="Paid brokerage to brokerage"
                            />
                        </div>
                    )}
                    {tab === 'teams' && <Teams teams={p.teams} brokerage={p.brokerage.name} />}
                    {tab === 'referrals' && (
                        <Table
                            empty="No referrals yet."
                            head={['Client', 'City', 'Direction', 'From', 'To', 'Status', 'Date']}
                            rows={p.referrals.map((r) => [
                                r.client,
                                r.city,
                                r.direction === 'in' ? 'Received' : 'Sent',
                                r.from,
                                r.to,
                                r.status,
                                r.date ?? '',
                            ])}
                        />
                    )}
                    {tab === 'sign' && (
                        <div className="space-y-4">
                            {p.toSign.length === 0 && <Card className="p-6 text-muted">Nothing waiting for your countersignature.</Card>}
                            {p.toSign.map((a) => (
                                <Countersign key={a.id} a={a} brokerage={p.brokerage.name} />
                            ))}
                        </div>
                    )}
                    {tab === 'signed' && (
                        <Card className="overflow-x-auto">
                            <table className="w-full min-w-[640px] text-sm">
                                <thead className="text-left text-muted">
                                    <tr>
                                        {['Client', 'City', 'From', 'To', 'Signed', ''].map((h) => (
                                            <th key={h} scope="col" className="px-4 py-3 font-medium">
                                                {h}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {p.signed.length === 0 && (
                                        <tr>
                                            <td colSpan={6} className="px-4 py-8 text-center text-muted">
                                                No signed agreements yet.
                                            </td>
                                        </tr>
                                    )}
                                    {p.signed.map((a) => (
                                        <tr key={a.id} className="border-t border-line">
                                            <td className="px-4 py-3">{a.client}</td>
                                            <td className="px-4 py-3">{a.city}</td>
                                            <td className="px-4 py-3">{a.from}</td>
                                            <td className="px-4 py-3">{a.to}</td>
                                            <td className="px-4 py-3">{a.date}</td>
                                            <td className="px-4 py-3 text-right">
                                                {a.signedPdf && (
                                                    <a href={a.signedPdf} className="text-primary hover:underline">
                                                        Signed PDF
                                                    </a>
                                                )}{' '}
                                                ·{' '}
                                                <a href={a.formPdf} className="text-primary hover:underline">
                                                    Form
                                                </a>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </Card>
                    )}
                    {tab === 'fees' && (
                        <div className="space-y-4">
                            <p className="text-sm text-muted">
                                Referral fees between your teams and other brokerages. They’re paid brokerage to brokerage; Team to Team takes no
                                part.
                            </p>
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-testid="office-earnings">
                                <Stat
                                    label="Received this year"
                                    value={money(p.earnings.receivedYear)}
                                    hint={`${money(p.earnings.receivedAll)} all time`}
                                />
                                <Stat label="Expected" value={money(p.earnings.expected)} hint="Due or marked paid, not yet received" />
                                <Stat label="Owed to others" value={money(p.earnings.toPay)} hint="Fees your teams owe" />
                                <Stat
                                    label="Referrals sent"
                                    value={p.earnings.byTeam.reduce((s, t) => s + t.sent, 0)}
                                    hint="By your teams, all time"
                                />
                            </div>
                            <Table
                                empty="No teams yet."
                                head={['Team', 'Referrals sent', 'Fees received', 'Expected']}
                                rows={p.earnings.byTeam.map((t) => [t.team, String(t.sent), money(t.received), money(t.expected)])}
                            />
                            <FeeList fees={p.fees} />
                        </div>
                    )}
                    {tab === 'form' && <FormTab form={p.form} history={p.formHistory} waiting={p.waiting} />}
                    {tab === 'tax' && (
                        <W9Panel
                            title={`${p.brokerage.name}’s W-9`}
                            intro="Referral fees are paid brokerage to brokerage, so brokerages that pay you need your W-9 (your EIN, or your SSN as a sole proprietor). Add it once; it’s shared only with brokerages that pay you, and every view is logged."
                            form={p.tax.form}
                            classes={p.tax.classes}
                            fillUrl="/broker/office/tax-form"
                            uploadUrl="/broker/office/tax-form/upload"
                            canAct
                            defaultName={p.brokerage.name}
                        />
                    )}
                </div>
            </div>
        </PublicLayout>
    );
}

function Stat({ label, value, hint }: { label: string; value: string | number; hint: string }) {
    return (
        <Card className="p-5">
            <p className="text-sm text-muted">{label}</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{value}</p>
            <p className="mt-1 text-xs text-muted">{hint}</p>
        </Card>
    );
}

function Table({ head, rows, empty }: { head: string[]; rows: string[][]; empty: string }) {
    return (
        <Card className="overflow-x-auto">
            <table className="w-full min-w-[640px] text-sm">
                <thead className="text-left text-muted">
                    <tr>
                        {head.map((h) => (
                            <th key={h} scope="col" className="px-4 py-3 font-medium">
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.length === 0 && (
                        <tr>
                            <td colSpan={head.length} className="px-4 py-8 text-center text-muted">
                                {empty}
                            </td>
                        </tr>
                    )}
                    {rows.map((r, i) => (
                        <tr key={i} className="border-t border-line">
                            {r.map((c, j) => (
                                <td key={j} className="px-4 py-3">
                                    {c}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </Card>
    );
}

function Teams({ teams, brokerage }: { teams: TeamRow[]; brokerage: string }) {
    const [open, setOpen] = useState<{ id: number; action: 'approve' | 'decline' | 'withdraw' } | null>(null);
    const f = useForm({ action: 'approve', text: '', consent: false });
    if (teams.length === 0) return <Card className="p-6 text-muted">No teams have named your brokerage yet.</Card>;
    return (
        <div className="space-y-3">
            {teams.map((t) => {
                const [label, tone] = teamStatus[t.status] ?? [t.status, 'neutral'];
                const waiting = ['draft', 'pending', 'expired'].includes(t.status);
                return (
                    <Card key={t.id} className="p-5">
                        <div className="flex flex-wrap items-center gap-3">
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">{t.team}</p>
                                <p className="text-sm text-muted">
                                    {t.owner} {t.ownerEmail && `· ${t.ownerEmail}`}
                                    {t.decidedAt && ` · ${t.decidedAt}`}
                                    {t.reason && ` · “${t.reason}”`}
                                </p>
                            </div>
                            <Badge tone={tone}>{label}</Badge>
                            {waiting && (
                                <>
                                    <Button size="sm" onClick={() => setOpen({ id: t.id, action: 'approve' })}>
                                        Approve
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => setOpen({ id: t.id, action: 'decline' })}>
                                        Decline
                                    </Button>
                                </>
                            )}
                            {t.status === 'approved' && (
                                <Button size="sm" variant="ghost" onClick={() => setOpen({ id: t.id, action: 'withdraw' })}>
                                    Withdraw approval
                                </Button>
                            )}
                        </div>
                        {open?.id === t.id && (
                            <form
                                className="mt-4 space-y-3 border-t border-line pt-4"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    f.transform((d) => ({ ...d, action: open.action }));
                                    f.post(`/broker/office/teams/${t.id}`, { preserveScroll: true, onSuccess: () => (setOpen(null), f.reset()) });
                                }}
                            >
                                <Field
                                    label={open.action === 'approve' ? 'Type your full name to sign' : 'Reason (the team sees it)'}
                                    error={f.errors.text}
                                >
                                    <Input value={f.data.text} onChange={(e) => f.setData('text', e.target.value)} />
                                </Field>
                                {open.action === 'approve' && (
                                    <label className="flex items-start gap-3 text-sm">
                                        <input
                                            type="checkbox"
                                            className="mt-1"
                                            checked={f.data.consent}
                                            onChange={(e) => f.setData('consent', e.target.checked)}
                                        />
                                        <span>
                                            I am the broker for {brokerage}. I approve {t.team} and accept the Platform Terms, and agree to sign
                                            electronically.
                                        </span>
                                    </label>
                                )}
                                {f.errors.consent && <p className="text-sm text-danger">{f.errors.consent}</p>}
                                <div className="flex gap-2">
                                    <Button type="submit" size="sm" loading={f.processing} variant={open.action === 'approve' ? 'primary' : 'danger'}>
                                        {open.action === 'approve' ? 'Approve and sign' : open.action === 'decline' ? 'Decline' : 'Withdraw approval'}
                                    </Button>
                                    <Button type="button" size="sm" variant="ghost" onClick={() => setOpen(null)}>
                                        Cancel
                                    </Button>
                                </div>
                            </form>
                        )}
                    </Card>
                );
            })}
        </div>
    );
}

function Countersign({ a, brokerage }: { a: AgreementRow; brokerage: string }) {
    const [mode, setMode] = useState<'approve' | 'reject' | 'revise'>('approve');
    const f = useForm<{ action: string; text: string; consent: boolean; form: File | null }>({
        action: 'approve',
        text: '',
        consent: false,
        form: null,
    });
    return (
        <Card className="p-6" data-testid="office-agreement">
            <h2 className="flex items-center gap-2 font-semibold">
                <FileSignature className="size-5 text-primary" aria-hidden />
                {a.client} · {a.city}
            </h2>
            <p className="text-sm text-muted">
                {a.from} → {a.to} · you sign as the {a.side === 'receiving_broker' ? 'receiving' : 'referring'} broker
            </p>
            <div className="mt-4 max-h-80 space-y-3 overflow-y-auto rounded-lg border border-line p-4 text-sm">
                {(a.sections ?? []).map((s) => (
                    <div key={s.title}>
                        <p className="font-medium">{s.title}</p>
                        <p className="text-muted">{s.text}</p>
                    </div>
                ))}
            </div>
            <a href={a.formPdf} className="mt-3 inline-flex items-center gap-1 text-sm text-primary hover:underline">
                <FileText className="size-4" aria-hidden /> Read the referral form
            </a>
            <div className="mt-4 flex flex-wrap gap-2">
                <Button size="sm" variant={mode === 'approve' ? 'primary' : 'secondary'} onClick={() => setMode('approve')}>
                    Countersign
                </Button>
                {a.side === 'receiving_broker' && (
                    <Button size="sm" variant={mode === 'revise' ? 'primary' : 'secondary'} onClick={() => setMode('revise')}>
                        Use my own form
                    </Button>
                )}
                <Button size="sm" variant={mode === 'reject' ? 'danger' : 'ghost'} onClick={() => setMode('reject')}>
                    Reject
                </Button>
            </div>
            <form
                className="mt-4 space-y-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    f.transform((d) => ({ ...d, action: mode }));
                    f.post(`/broker/office/agreements/${a.id}`, { preserveScroll: true, forceFormData: mode === 'revise' });
                }}
            >
                {mode === 'revise' && (
                    <Field label="Your referral form for this referral (PDF)" error={f.errors.form}>
                        <Input type="file" accept="application/pdf" onChange={(e) => f.setData('form', e.target.files?.[0] ?? null)} />
                    </Field>
                )}
                <Field label={mode === 'reject' ? 'Reason (both teams see it)' : 'Type your full name to sign'} error={f.errors.text}>
                    <Input value={f.data.text} onChange={(e) => f.setData('text', e.target.value)} />
                </Field>
                {mode !== 'reject' && (
                    <label className="flex items-start gap-3 text-sm">
                        <input type="checkbox" className="mt-1" checked={f.data.consent} onChange={(e) => f.setData('consent', e.target.checked)} />
                        <span>
                            I am the broker for {brokerage}. I{' '}
                            {mode === 'revise' ? 'give this form for this referral' : 'countersign this referral agreement'} and agree to sign
                            electronically. We record the time, IP address and device with my signature.
                        </span>
                    </label>
                )}
                {f.errors.consent && <p className="text-sm text-danger">{f.errors.consent}</p>}
                <Button type="submit" size="sm" loading={f.processing} variant={mode === 'reject' ? 'danger' : 'primary'}>
                    {mode === 'approve' ? 'Countersign' : mode === 'revise' ? 'Upload and sign' : 'Reject'}
                </Button>
            </form>
        </Card>
    );
}

const feeStatus: Record<string, [string, BadgeTone]> = {
    due: ['Due', 'warning'],
    paid: ['Marked paid', 'info'],
    received: ['Received', 'success'],
    disputed: ['Disputed', 'danger'],
};

/** Each fee between the brokerage's teams and others: the statement, and mark paid (paying side) or received (referring side). */
function FeeList({ fees }: { fees: Fee[] }) {
    const f = useForm({ reference: '' });
    const [paying, setPaying] = useState<number | null>(null);
    if (fees.length === 0) return <Card className="p-6 text-muted">No referral fees yet.</Card>;
    return (
        <Card className="divide-y divide-line" data-testid="office-fees">
            {fees.map((x) => {
                const [label, tone] = feeStatus[x.status] ?? [x.status, 'neutral'];
                return (
                    <div key={x.id} className="flex flex-wrap items-center gap-3 p-4 text-sm">
                        <div className="min-w-0 flex-1">
                            <p className="font-medium">
                                {money(x.amount)} · {x.client}
                            </p>
                            <p className="text-muted">
                                {x.payer} pays {x.payee}
                                {x.due && ` · due ${x.due}`}
                                {x.reference && ` · ref ${x.reference}`}
                            </p>
                        </div>
                        <Badge tone={tone}>{label}</Badge>
                        {x.statement && (
                            <a href={`/broker/office/fees/${x.id}/statement.pdf`} className="text-primary hover:underline">
                                Statement
                            </a>
                        )}
                        {x.direction === 'pay' &&
                            (x.w9 ? (
                                <a href={`/app/tax-forms/${x.w9}.pdf`} target="_blank" rel="noreferrer" className="text-primary hover:underline">
                                    Payee W-9
                                </a>
                            ) : (
                                <span className="text-xs text-muted">No W-9 from {x.payee} yet</span>
                            ))}
                        {x.direction === 'pay' && x.status === 'due' && paying !== x.id && (
                            <Button size="sm" variant="secondary" onClick={() => setPaying(x.id)}>
                                Mark paid
                            </Button>
                        )}
                        {x.direction === 'receive' && ['due', 'paid'].includes(x.status) && (
                            <Button
                                size="sm"
                                variant="secondary"
                                onClick={() => router.post(`/broker/office/fees/${x.id}/received`, {}, { preserveScroll: true })}
                            >
                                Mark received
                            </Button>
                        )}
                        {paying === x.id && (
                            <form
                                className="flex w-full flex-wrap items-end gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    f.post(`/broker/office/fees/${x.id}/paid`, {
                                        preserveScroll: true,
                                        onSuccess: () => (setPaying(null), f.reset()),
                                    });
                                }}
                            >
                                <Field label="Payment reference (optional)" error={f.errors.reference}>
                                    <Input
                                        value={f.data.reference}
                                        onChange={(e) => f.setData('reference', e.target.value)}
                                        placeholder="Check or wire number"
                                    />
                                </Field>
                                <Button type="submit" size="sm" loading={f.processing}>
                                    Mark paid
                                </Button>
                                <Button type="button" size="sm" variant="ghost" onClick={() => setPaying(null)}>
                                    Cancel
                                </Button>
                            </form>
                        )}
                    </div>
                );
            })}
        </Card>
    );
}

function FormTab({ form, history, waiting }: { form: Props['form']; history: Props['formHistory']; waiting: number }) {
    const f = useForm<{ form: File | null }>({ form: null });
    return (
        <div className="space-y-4">
            <Card className="p-6" data-testid="office-form">
                <h2 className="font-semibold">Your referral form</h2>
                <p className="mt-1 text-sm text-muted">
                    Referrals to your teams are signed on this form, and you countersign each agreement. Replace it any time: new agreements use the
                    newest version; signed ones keep theirs.
                </p>
                {form ? (
                    <p className="mt-3 text-sm">
                        <a
                            href={`/broker/office/forms/${form.id}.pdf`}
                            className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                        >
                            <FileText className="size-4" aria-hidden /> {form.name}
                        </a>{' '}
                        <span className="text-muted">
                            version {form.version}, {form.date}, uploaded by {source[form.source] ?? form.source}
                        </span>
                    </p>
                ) : (
                    <p className="mt-3 text-sm font-medium text-warning">
                        Not uploaded yet.
                        {waiting > 0 && ` ${waiting} ${waiting === 1 ? 'team is' : 'teams are'} waiting to send your teams referrals.`}
                    </p>
                )}
                <form
                    className="mt-4 flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        f.post('/broker/office/form', { preserveScroll: true, forceFormData: true, onSuccess: () => f.reset() });
                    }}
                >
                    <Field label={form ? 'Replace with a newer form (PDF)' : 'Upload your referral form (PDF)'} error={f.errors.form}>
                        <Input type="file" accept="application/pdf" onChange={(e) => f.setData('form', e.target.files?.[0] ?? null)} />
                    </Field>
                    <Button type="submit" loading={f.processing} disabled={!f.data.form}>
                        <Upload /> Upload
                    </Button>
                </form>
            </Card>
            {history.length > 0 && (
                <Card className="p-6">
                    <h2 className="font-semibold">History</h2>
                    <ul className="mt-3 space-y-2 text-sm">
                        {history.map((h) => (
                            <li key={h.id}>
                                <a href={`/broker/office/forms/${h.id}.pdf`} className="text-primary hover:underline">
                                    Version {h.version}: {h.name}
                                </a>{' '}
                                <span className="text-muted">
                                    {h.date}, {h.by ?? source[h.source] ?? h.source}
                                    {h.status === 'active' ? ' · current' : ''}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
        </div>
    );
}
