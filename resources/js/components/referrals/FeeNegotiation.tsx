import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { CheckCircle2, MessageSquare, Send } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogContent } from '@/components/ui/dialog';
import { Input } from '@/components/ui/field';
import { cn } from '@/lib/utils';

export type Fee = {
    terms: string;
    custom: boolean;
    label: string | null;
    type: string | null;
    value: number | null;
    range: { min: number; max: number };
    example: { commission: number; amount: number } | null;
    proposal: {
        text: string;
        label: string;
        value: number;
        type: string;
        mine: boolean;
        byName: string;
        note: string | null;
        at: string | null;
        exampleAmount: number | null;
    } | null;
    history: { type: string; at: string; who: string; fee: string; note: string | null }[];
    canChange: boolean;
};

const money = (cents: number) => `$${Math.round(cents / 100).toLocaleString('en-US')}`;
const pct = (bp: number) => `${Number((bp / 100).toFixed(2))}%`;
const when = (iso: string) =>
    new Date(iso.replace(' ', 'T')).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });

/** The fee, shown big: requested (before acceptance) or agreed (after). */
export function FeeBadge({ fee, heading, className }: { fee: Fee; heading: string; className?: string }) {
    if (!fee.label) return null;
    return (
        <div
            className={cn('rounded-xl border-2 border-amber-400 bg-gradient-to-br from-amber-50 to-surface p-4 dark:from-amber-950/40', className)}
            data-testid="fee-badge"
        >
            <div className="text-xs font-semibold tracking-wide text-amber-800 uppercase dark:text-amber-300">{heading}</div>
            <div className="mt-1 text-4xl leading-none font-extrabold text-amber-700 tabular dark:text-amber-300">{fee.label}</div>
            <p className="mt-2 text-sm text-amber-900 dark:text-amber-200">
                {fee.type === 'percent'
                    ? 'of the receiving agent’s gross commission, paid brokerage to brokerage.'
                    : 'per referral that closes, paid brokerage to brokerage.'}
                {fee.type === 'percent' && ` Network range ${pct(fee.range.min)}–${pct(fee.range.max)}.`}
            </p>
        </div>
    );
}

/**
 * Negotiating the fee before the receiving team accepts: either side proposes a percentage inside the network's
 * range; the other side accepts it, counters, or keeps the current fee. Both sides are told in the app and by email.
 */
export function FeeNegotiation({ id, fee, other }: { id: string; fee: Fee; other: string }) {
    const errors = usePage<{ errors: Record<string, string> }>().props.errors;
    const [open, setOpen] = useState(false);
    const [value, setValue] = useState(fee.value && fee.type === 'percent' ? String(fee.value / 100) : '');
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const p = fee.proposal;
    const theirs = p && !p.mine;
    const propose = () =>
        router.post(
            `/app/referrals/${id}/fee`,
            { type: 'percent', value, note: note || null },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setOpen(false);
                    setNote('');
                },
            },
        );
    return (
        <Card className={cn('space-y-4 p-6', theirs && fee.canChange && 'border-2 border-amber-400')} data-testid="fee-negotiation">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold">Referral fee</h2>
                {theirs && fee.canChange ? (
                    <Badge tone="warning">New proposal · needs your answer</Badge>
                ) : p?.mine ? (
                    <Badge tone="info">Waiting for {other}</Badge>
                ) : null}
            </div>
            {theirs ? (
                <div>
                    <p className="font-medium">{p.byName || other} proposed a different referral fee</p>
                    <div className="mt-3 flex flex-wrap items-center gap-4">
                        <div className="rounded-xl bg-bg px-4 py-2 text-center">
                            <div className="text-xs text-muted">Current</div>
                            <div className="text-2xl font-extrabold text-subtle tabular line-through">{fee.label}</div>
                        </div>
                        <span className="text-xl text-subtle" aria-hidden>
                            →
                        </span>
                        <div className="rounded-xl border-2 border-amber-400 bg-amber-50 px-5 py-2 text-center dark:bg-amber-950/40">
                            <div className="text-xs font-semibold text-amber-800 dark:text-amber-300">Proposed</div>
                            <div className="text-3xl font-extrabold text-amber-700 tabular dark:text-amber-300" data-testid="proposed-fee">
                                {p.label}
                            </div>
                        </div>
                        {fee.example && p.exampleAmount !== null && (
                            <p className="max-w-56 text-sm text-muted">
                                On a {money(fee.example.commission)} commission: <strong className="text-ink">{money(p.exampleAmount)}</strong>{' '}
                                instead of {money(fee.example.amount)}.
                            </p>
                        )}
                    </div>
                    {p.note && (
                        <div className="mt-3 rounded-lg bg-bg p-3 text-sm">
                            <div className="text-xs text-muted">Their note</div>“{p.note}”
                        </div>
                    )}
                    {fee.canChange && (
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Button onClick={() => router.post(`/app/referrals/${id}/fee/accept`, {}, { preserveScroll: true })}>
                                Accept {p.label}
                            </Button>
                            <Button variant="secondary" onClick={() => setOpen(true)}>
                                Counter with another %
                            </Button>
                            <Button variant="ghost" onClick={() => router.post(`/app/referrals/${id}/fee/decline`, {}, { preserveScroll: true })}>
                                Keep {fee.label}
                            </Button>
                        </div>
                    )}
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-4">
                    <FeeBadge fee={fee} heading={fee.canChange ? 'Referral fee requested' : 'Agreed referral fee'} className="min-w-64 flex-1" />
                    {p?.mine && (
                        <p className="max-w-64 text-sm text-muted">
                            You proposed <strong className="text-ink">{p.label}</strong>. {other} can accept it, counter, or keep {fee.label}.
                        </p>
                    )}
                </div>
            )}
            {fee.canChange && !theirs && !open && (
                <Button variant="secondary" size="sm" onClick={() => setOpen(true)} data-testid="propose-fee">
                    Propose a different %
                </Button>
            )}
            {fee.canChange && open && (
                <div className="space-y-2 rounded-lg bg-bg p-3 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <strong>{theirs ? 'Counter with another %' : 'Propose a different %'}</strong>
                        <span className="text-muted">
                            {other} is told by email and can accept or reply. Range {pct(fee.range.min)}–{pct(fee.range.max)}.
                        </span>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Input
                            aria-label="Proposed fee %"
                            type="number"
                            step="0.5"
                            min={fee.range.min / 100}
                            max={fee.range.max / 100}
                            className="w-28"
                            value={value}
                            onChange={(e) => setValue(e.target.value)}
                        />
                        <span>%</span>
                        <Input
                            aria-label="Note"
                            placeholder="Optional note"
                            className="min-w-48 flex-1"
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                        />
                        <Button size="sm" loading={busy} disabled={!value} onClick={propose}>
                            <Send /> {theirs ? 'Send counter' : 'Send proposal'}
                        </Button>
                        <Button size="sm" variant="ghost" onClick={() => setOpen(false)}>
                            Cancel
                        </Button>
                    </div>
                    {errors.value && <p className="text-danger">{errors.value}</p>}
                </div>
            )}
            {fee.history.length > 0 && (
                <details className="text-sm" open={fee.history.length > 1}>
                    <summary className="cursor-pointer font-medium">Fee history</summary>
                    <ol className="mt-2 space-y-1.5" data-testid="fee-history">
                        {fee.history.map((h, i) => (
                            <li key={i} className="flex gap-2">
                                <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-subtle" aria-hidden />
                                <span>
                                    <strong>
                                        {h.type === 'sent'
                                            ? `${h.who} asked`
                                            : h.type === 'fee_proposed'
                                              ? `${h.who} proposed`
                                              : h.type === 'fee_agreed'
                                                ? `${h.who} accepted`
                                                : `${h.who} kept`}
                                    </strong>{' '}
                                    {h.fee.split(' of ')[0]}
                                    {h.note ? ` · “${h.note}”` : ''} <span className="text-muted">· {when(h.at)}</span>
                                </span>
                            </li>
                        ))}
                    </ol>
                </details>
            )}
            {!fee.canChange && fee.label && <p className="text-xs text-muted">The agreement is signed at this fee, so it can’t change.</p>}
        </Card>
    );
}

/**
 * Accepting a referral: a confirmation that states the agreed fee, big, with an example, then signs (typed name)
 * and accepts in one step. The client is assigned to the team on confirm.
 */
export function ConfirmAccept({
    id,
    fee,
    client,
    parties,
    signs,
    signerName,
    agreementVersion,
    onReadAgreement,
    open,
    onOpenChange,
}: {
    id: string;
    fee: Fee | null;
    client: string;
    parties: string;
    signs: boolean;
    signerName: string;
    agreementVersion?: number | null;
    onReadAgreement?: () => void;
    open: boolean;
    onOpenChange: (v: boolean) => void;
}) {
    const errors = usePage<{ errors: Record<string, string> }>().props.errors;
    const [name, setName] = useState(signerName);
    const [consent, setConsent] = useState(false);
    const [busy, setBusy] = useState(false);
    const label = fee?.label;
    const confirm = () =>
        router.post(`/app/referrals/${id}/accept`, signs ? { agreement_name: name, agreement_consent: consent } : {}, {
            preserveScroll: false,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => onOpenChange(false),
        });
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent title={`Accept ${client}`} description={parties} className="sm:max-w-xl">
                <div className="space-y-4" data-testid="confirm-accept">
                    {label && (
                        <div className="flex items-center gap-5 rounded-xl border-2 border-amber-400 bg-gradient-to-br from-amber-50 to-surface p-4 dark:from-amber-950/40">
                            <div className="text-5xl font-extrabold text-amber-700 tabular dark:text-amber-300" data-testid="confirm-fee">
                                {label}
                            </div>
                            <div className="text-sm">
                                <div className="font-bold text-amber-800 dark:text-amber-300">Agreed referral fee</div>
                                <p className="text-amber-900 dark:text-amber-200">
                                    {fee?.type === 'percent'
                                        ? 'of the gross commission you receive from this client, paid by your brokerage to the referring brokerage after closing.'
                                        : 'per referral that closes, paid by your brokerage to the referring brokerage.'}
                                </p>
                                {fee?.example && (
                                    <p className="mt-1">
                                        Example: on a <strong>{money(fee.example.commission)}</strong> commission, the fee is{' '}
                                        <strong>{money(fee.example.amount)}</strong>.
                                    </p>
                                )}
                            </div>
                        </div>
                    )}
                    {signs && (
                        <>
                            <p className="text-sm">
                                {onReadAgreement && (
                                    <button type="button" className="font-medium text-primary hover:underline" onClick={onReadAgreement}>
                                        Read the full agreement{agreementVersion ? ` (v${agreementVersion})` : ''}
                                    </button>
                                )}
                                <span className="text-muted"> · Broker-to-broker referral agreement</span>
                            </p>
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={consent}
                                    onChange={(e) => setConsent(e.target.checked)}
                                    aria-label="Agree to sign"
                                />
                                <span>
                                    I agree to sign this referral agreement electronically
                                    {label ? (
                                        <>
                                            {' '}
                                            at <strong>{label}</strong>
                                        </>
                                    ) : null}
                                    , and my typed name is my signature.
                                </span>
                            </label>
                            <Input aria-label="Type your full name" value={name} onChange={(e) => setName(e.target.value)} />
                        </>
                    )}
                    {(errors.agreement || errors.name) && <p className="text-sm text-danger">{errors.agreement || errors.name}</p>}
                    <div className="flex justify-end gap-2">
                        <Button variant="ghost" onClick={() => onOpenChange(false)}>
                            Back
                        </Button>
                        <Button loading={busy} disabled={signs && (!name.trim() || !consent)} onClick={confirm} data-testid="confirm-accept-button">
                            Confirm and accept{label ? ` at ${label}` : ''}
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}

/** Just accepted: the client is yours, the agreed fee, and what to do next. */
export function AcceptedCard({
    client,
    summary,
    fee,
    sender,
    pdf,
    brokers,
    onMessage,
}: {
    client: string;
    summary: string;
    fee: Fee | null;
    sender: string;
    pdf: string | null;
    brokers: boolean;
    onMessage: () => void;
}) {
    const steps: [boolean, string, string][] = [
        [true, 'Agreement signed by both teams', `${sender} signed when sending; you signed now.`],
        [false, `Contact ${client} soon`, `${sender} sees when you make first contact.`],
        ...(brokers ? ([[false, 'Brokers countersign', 'Both brokers have been emailed the agreement.']] as [boolean, string, string][]) : []),
        [false, 'Update the stage as you go', 'Contacted → Showing → Under contract → Won.'],
    ];
    return (
        <Card className="border-t-4 border-t-success p-6" data-testid="accepted-card">
            <Badge tone="success">Accepted · agreement signed</Badge>
            <h2 className="mt-3 text-2xl font-bold">{client} is now your client</h2>
            <p className="text-muted">{summary}</p>
            <div className="mt-4 grid gap-4 sm:grid-cols-2">
                {fee?.label && <FeeBadge fee={fee} heading="Agreed referral fee" />}
                <div className="space-y-1 rounded-xl bg-bg p-4 text-sm">
                    <div className="text-xs font-semibold text-muted uppercase">Agreement</div>
                    {pdf ? (
                        <a href={pdf} className="font-medium text-primary">
                            Download the signed agreement (PDF)
                        </a>
                    ) : (
                        <p>{brokers ? 'The signed PDF is ready once both brokers countersign.' : 'The signed PDF is on this page.'}</p>
                    )}
                </div>
            </div>
            <ol className="mt-4 divide-y divide-line text-sm">
                {steps.map(([done, t, d], i) => (
                    <li key={t} className="flex gap-3 py-2.5">
                        <span
                            className={cn(
                                'flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                done ? 'bg-success/15 text-success' : 'bg-primary/10 text-primary',
                            )}
                        >
                            {done ? '✓' : i + 1}
                        </span>
                        <span>
                            <strong>{t}</strong>
                            <span className="block text-muted">{d}</span>
                        </span>
                    </li>
                ))}
            </ol>
            <div className="mt-3 flex flex-wrap gap-2">
                <Button asChild>
                    <a href="/app/pipeline">Open in Pipeline</a>
                </Button>
                <Button variant="secondary" onClick={onMessage}>
                    <MessageSquare /> Message {sender}
                </Button>
            </div>
        </Card>
    );
}
