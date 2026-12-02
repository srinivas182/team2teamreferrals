import { useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, FileText, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input, Textarea } from '@/components/ui/field';
import { PublicLayout } from '@/layouts/PublicLayout';
import { statusMessage } from '@/lib/status';
import type { Seo } from '@/types/seo';

type Props = {
    token: string;
    agreement: {
        role: 'receiving' | 'sending';
        brokerName: string;
        brokerage: string;
        summary: { client: string; city: string; sender: string; receiver: string; network: string; ref: string };
        sections: { title: string; text: string }[];
        form: string | null;
        revised: boolean;
        signatures: { who: string; name: string | null; at: string | null }[];
    } | null;
    seo: Seo;
};

/** A broker's page from the email: the referral agreement and its form, then countersign, reject, or (receiving broker) give a revised form. */
export default function BrokerAgreement({ token, agreement: a, seo }: Props) {
    const { flash } = usePage<{ flash?: { status?: string } }>().props;
    const [mode, setMode] = useState<'sign' | 'reject' | 'revise'>('sign');
    const sign = useForm({ signed_name: '', consent: false });
    const no = useForm({ reason: '' });
    const revise = useForm<{ signed_name: string; consent: boolean; form: File | null }>({ signed_name: '', consent: false, form: null });
    const done = ['agreement-countersigned', 'agreement-rejected', 'agreement-revised'].includes(flash?.status ?? '');

    return (
        <PublicLayout>
            <SeoHead seo={seo} />
            <div className="mx-auto max-w-3xl px-4 py-10 sm:py-14">
                {done ? (
                    <Card className="p-8 text-center">
                        <CheckCircle2 className="mx-auto size-10 text-success" aria-hidden />
                        <p className="mt-3 text-lg font-semibold">{statusMessage(flash?.status ?? '')}</p>
                        <p className="mt-1 text-sm text-muted">You can close this page.</p>
                    </Card>
                ) : a === null ? (
                    <Card className="p-8 text-center">
                        <h1 className="text-xl font-semibold">This link has expired or was already used</h1>
                        <p className="mt-2 text-sm text-muted">If the agreement still needs you, the agents can ask for a new link.</p>
                    </Card>
                ) : (
                    <div className="space-y-6">
                        <div>
                            <p className="text-sm font-semibold tracking-wide text-primary uppercase">Referral agreement</p>
                            <h1 className="mt-1 font-display text-2xl font-bold sm:text-3xl">
                                {a.summary.client} · {a.summary.city}
                            </h1>
                            <p className="mt-2 text-muted">
                                Dear {a.brokerName}, please read the referral agreement{' '}
                                {a.role === 'receiving' ? `your agent at ${a.summary.receiver} accepted` : `your agent at ${a.summary.sender} sent`}{' '}
                                and countersign it for {a.brokerage}.
                            </p>
                        </div>

                        <Card className="p-6" data-testid="broker-agreement">
                            <ol className="space-y-3 text-sm leading-relaxed">
                                {a.sections.map((c, i) => (
                                    <li key={c.title}>
                                        <strong>
                                            {i + 1}. {c.title}.
                                        </strong>{' '}
                                        {c.text}
                                    </li>
                                ))}
                            </ol>
                            {a.form && (
                                <a href={a.form} className="mt-4 inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline">
                                    <FileText className="size-4" aria-hidden /> Read the referral form
                                    {a.revised ? ' (the receiving broker’s revised form)' : ''}
                                </a>
                            )}
                            <ul className="mt-4 space-y-1 border-t border-line pt-3 text-sm">
                                {a.signatures.map((s) => (
                                    <li key={s.who}>
                                        <span className="text-muted">{s.who}: </span>
                                        {s.name ? `${s.name}, ${new Date(s.at ?? '').toLocaleString()}` : 'not yet'}
                                    </li>
                                ))}
                            </ul>
                        </Card>

                        <div className="flex flex-wrap gap-2">
                            <Button variant={mode === 'sign' ? 'primary' : 'secondary'} size="sm" onClick={() => setMode('sign')}>
                                Countersign
                            </Button>
                            {a.role === 'receiving' && (
                                <Button variant={mode === 'revise' ? 'primary' : 'secondary'} size="sm" onClick={() => setMode('revise')}>
                                    Use my own form
                                </Button>
                            )}
                            <Button variant={mode === 'reject' ? 'danger' : 'ghost'} size="sm" onClick={() => setMode('reject')}>
                                Reject
                            </Button>
                        </div>

                        {mode === 'sign' && (
                            <Card className="p-6">
                                <h2 className="flex items-center gap-2 font-semibold">
                                    <ShieldCheck className="size-5 text-primary" aria-hidden /> Countersign
                                </h2>
                                <form
                                    className="mt-4 space-y-4"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        sign.post(`/broker/agreement/${token}/approve`, { preserveScroll: true });
                                    }}
                                >
                                    <Field label="Type your full name to sign" error={sign.errors.signed_name}>
                                        <Input
                                            value={sign.data.signed_name}
                                            onChange={(e) => sign.setData('signed_name', e.target.value)}
                                            autoComplete="name"
                                        />
                                    </Field>
                                    <label className="flex items-start gap-3 text-sm">
                                        <input
                                            type="checkbox"
                                            className="mt-1"
                                            checked={sign.data.consent}
                                            onChange={(e) => sign.setData('consent', e.target.checked)}
                                        />
                                        <span>
                                            I am the broker for {a.brokerage}. I countersign this referral agreement and agree to sign electronically.
                                            We record the time, IP address and device with my signature.
                                        </span>
                                    </label>
                                    {sign.errors.consent && <p className="text-sm text-danger">{sign.errors.consent}</p>}
                                    <Button type="submit" loading={sign.processing}>
                                        Countersign
                                    </Button>
                                </form>
                            </Card>
                        )}

                        {mode === 'revise' && (
                            <Card className="p-6">
                                <h2 className="font-semibold">Use your own referral form</h2>
                                <p className="mt-1 text-sm text-muted">
                                    Upload the form you want for this referral. Uploading it is your signature; both agents then sign it again. They
                                    can keep working with the client meanwhile.
                                </p>
                                <form
                                    className="mt-4 space-y-4"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        revise.post(`/broker/agreement/${token}/revise`, { forceFormData: true, preserveScroll: true });
                                    }}
                                >
                                    <Field label="Your referral form (PDF, up to 10 MB)" error={revise.errors.form}>
                                        <Input
                                            type="file"
                                            accept="application/pdf"
                                            onChange={(e) => revise.setData('form', e.target.files?.[0] ?? null)}
                                        />
                                    </Field>
                                    <Field label="Type your full name to sign" error={revise.errors.signed_name}>
                                        <Input
                                            value={revise.data.signed_name}
                                            onChange={(e) => revise.setData('signed_name', e.target.value)}
                                            autoComplete="name"
                                        />
                                    </Field>
                                    <label className="flex items-start gap-3 text-sm">
                                        <input
                                            type="checkbox"
                                            className="mt-1"
                                            checked={revise.data.consent}
                                            onChange={(e) => revise.setData('consent', e.target.checked)}
                                        />
                                        <span>I am the broker for {a.brokerage} and sign this referral on my form, electronically.</span>
                                    </label>
                                    {revise.errors.consent && <p className="text-sm text-danger">{revise.errors.consent}</p>}
                                    <Button type="submit" loading={revise.processing}>
                                        Upload and sign
                                    </Button>
                                </form>
                            </Card>
                        )}

                        {mode === 'reject' && (
                            <Card className="p-6">
                                <h2 className="font-semibold">Reject</h2>
                                <form
                                    className="mt-4 space-y-4"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        no.post(`/broker/agreement/${token}/reject`, { preserveScroll: true });
                                    }}
                                >
                                    <Field label="Tell both teams why" error={no.errors.reason}>
                                        <Textarea rows={3} value={no.data.reason} onChange={(e) => no.setData('reason', e.target.value)} />
                                    </Field>
                                    <Button type="submit" variant="danger" loading={no.processing}>
                                        Reject the agreement
                                    </Button>
                                </form>
                            </Card>
                        )}
                        <p className="text-xs text-muted">
                            Team to Team Referrals provides the software only. It is not a party to this agreement and receives no part of any fee.
                        </p>
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
