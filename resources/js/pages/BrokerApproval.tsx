import { useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input, Textarea } from '@/components/ui/field';
import { PublicLayout } from '@/layouts/PublicLayout';
import { statusMessage } from '@/lib/status';
import type { Seo } from '@/types/seo';

type Props = {
    token: string;
    request: {
        summary: { team: string; leader: string; leaderEmail: string; members: number; seats: string[] };
        brokerageName: string;
        brokerName: string;
        license: string;
        licenseState: string;
        expiresAt: string;
    } | null;
    terms: { company: string; approved: boolean };
    agreement: { title: string; text: string }[];
    version: string;
    needsForm?: boolean;
    seo: Seo;
};

/** The broker's page from the email: the team, the Platform Terms, then approve (typed signature) or decline. */
export default function BrokerApproval({ token, request: r, terms, agreement, version, needsForm = false, seo }: Props) {
    const { flash } = usePage<{ flash?: { status?: string } }>().props;
    const [declining, setDeclining] = useState(false);
    const sign = useForm<{ signed_name: string; consent: boolean; form: File | null }>({ signed_name: '', consent: false, form: null });
    const no = useForm({ reason: '' });
    const done = flash?.status === 'broker-approved' || flash?.status === 'broker-declined';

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
                ) : r === null ? (
                    <Card className="p-8 text-center">
                        <h1 className="text-xl font-semibold">This link has expired or was already used</h1>
                        <p className="mt-2 text-sm text-muted">If the team still needs your approval, ask its leader to send the link again.</p>
                    </Card>
                ) : (
                    <div className="space-y-6">
                        <div>
                            <p className="text-sm font-semibold tracking-wide text-primary uppercase">Broker approval</p>
                            <h1 className="mt-1 font-display text-2xl font-bold sm:text-3xl">Approve {r.summary.team}</h1>
                            <p className="mt-2 text-muted">
                                Dear {r.brokerName}, {r.summary.leader} has named <strong className="text-ink">{r.brokerageName}</strong> as the
                                brokerage for their team on Team to Team Referrals. The team can only send and receive referrals once you approve it.
                            </p>
                        </div>

                        <Card className="p-6">
                            <h2 className="font-semibold">The team</h2>
                            <dl className="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                                <div>
                                    <dt className="text-muted">Team</dt>
                                    <dd className="font-medium">
                                        {r.summary.team} ({r.summary.members} {r.summary.members === 1 ? 'person' : 'people'})
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted">Team leader</dt>
                                    <dd className="font-medium">
                                        {r.summary.leader} · {r.summary.leaderEmail}
                                    </dd>
                                </div>
                                {r.summary.seats.length > 0 && (
                                    <div className="sm:col-span-2">
                                        <dt className="text-muted">Cities</dt>
                                        <dd className="font-medium">{r.summary.seats.join('; ')}</dd>
                                    </div>
                                )}
                                <div>
                                    <dt className="text-muted">Your licence, as the team gave it</dt>
                                    <dd className="font-medium">
                                        {r.license} ({r.licenseState})
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted">Link valid until</dt>
                                    <dd className="font-medium">{r.expiresAt}</dd>
                                </div>
                            </dl>
                        </Card>

                        <Card className="p-6" data-testid="platform-terms">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">Platform Terms</h2>
                                <span className="text-xs text-muted">Version {version}</span>
                            </div>
                            {!terms.approved && (
                                <Alert tone="info" className="mt-3">
                                    This wording is a draft awaiting attorney approval. We’ll send you the approved version.
                                </Alert>
                            )}
                            <p className="mt-3 text-sm text-muted">
                                In short: {terms.company} provides the software only. It never receives or shares any commission or referral fee.
                                Referral fees are paid only brokerage to brokerage, under each referral’s own agreement.
                            </p>
                            <ol className="mt-4 max-h-96 space-y-3 overflow-y-auto rounded-lg border border-line p-4 text-sm leading-relaxed">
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

                        {!declining ? (
                            <Card className="p-6">
                                <h2 className="flex items-center gap-2 font-semibold">
                                    <ShieldCheck className="size-5 text-primary" aria-hidden />
                                    Approve and sign
                                </h2>
                                <form
                                    className="mt-4 space-y-4"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        sign.post(`/broker/${token}/approve`, { preserveScroll: true, forceFormData: true });
                                    }}
                                >
                                    {needsForm && (
                                        <Field
                                            label="Your brokerage’s own referral form (PDF, optional)"
                                            hint="Without one, referrals to your teams are signed on the Team to Team standard broker-to-broker agreement (you still countersign each one). Upload your own here or later in your broker office and it replaces the standard one for new referrals."
                                            error={sign.errors.form}
                                        >
                                            <Input
                                                type="file"
                                                accept="application/pdf"
                                                onChange={(e) => sign.setData('form', e.target.files?.[0] ?? null)}
                                            />
                                        </Field>
                                    )}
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
                                            I am the broker for {r.brokerageName}. I approve {r.summary.team} and accept the Platform Terms above, and
                                            agree to sign electronically. We record the time, IP address and device with my signature.
                                        </span>
                                    </label>
                                    {sign.errors.consent && <p className="text-sm text-danger">{sign.errors.consent}</p>}
                                    <div className="flex flex-wrap gap-3">
                                        <Button type="submit" loading={sign.processing}>
                                            Approve the team
                                        </Button>
                                        <Button type="button" variant="ghost" onClick={() => setDeclining(true)}>
                                            Decline
                                        </Button>
                                    </div>
                                </form>
                            </Card>
                        ) : (
                            <Card className="p-6">
                                <h2 className="font-semibold">Decline</h2>
                                <form
                                    className="mt-4 space-y-4"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        no.post(`/broker/${token}/decline`, { preserveScroll: true });
                                    }}
                                >
                                    <Field label="Tell the team why" hint="For example: not with our brokerage." error={no.errors.reason}>
                                        <Textarea rows={3} value={no.data.reason} onChange={(e) => no.setData('reason', e.target.value)} />
                                    </Field>
                                    <div className="flex gap-3">
                                        <Button type="submit" variant="danger" loading={no.processing}>
                                            Decline the team
                                        </Button>
                                        <Button type="button" variant="ghost" onClick={() => setDeclining(false)}>
                                            Back
                                        </Button>
                                    </div>
                                </form>
                            </Card>
                        )}
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
