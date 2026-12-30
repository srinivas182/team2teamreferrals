import { useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Clock, FileText, Landmark, MailWarning, XCircle } from 'lucide-react';
import { useState } from 'react';
import { BrokerFields } from '@/components/brokers/BrokerFields';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/field';
import { PortalLayout } from '@/layouts/PortalLayout';
import { statusMessage } from '@/lib/status';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type Brokerage = {
    brokerageName: string;
    brokerName: string;
    brokerEmail: string;
    license: string;
    licenseState: string;
    status: 'draft' | 'pending' | 'approved' | 'declined' | 'expired' | 'replaced' | 'withdrawn';
    sentAt: string | null;
    expiresAt: string | null;
    decidedAt: string | null;
    declineReason: string | null;
    signedName: string | null;
};

type Props = {
    team: string;
    isOwner: boolean;
    required: boolean;
    gated: boolean;
    everApproved: boolean;
    holdDays: number;
    linkDays: number;
    brokerage: Brokerage | null;
    form: { brokerage: string; name: string | null; version: number | null; uploadedAt: string | null; by: string | null } | null;
    waiting: number;
    agreement?: {
        choice: string | null;
        usesStandard: boolean;
        acceptedBy: string | null;
        acceptedAt: string | null;
        standardUrl: string;
        version: number;
    };
    states: { code: string; name: string }[];
    seo: Seo;
};

const empty = { brokerage_name: '', broker_name: '', broker_email: '', broker_license: '', license_state: '' };

/** The team's brokerage, where its broker's approval stands, and changing brokerage (real estate networks). */
export default function Brokerage({
    team,
    isOwner,
    required,
    gated,
    everApproved,
    holdDays,
    linkDays,
    brokerage,
    form: rf,
    agreement,
    states,
    seo,
}: Props) {
    const { auth, flash } = usePage<SharedProps & { flash?: { status?: string } }>().props;
    const b = brokerage;
    const [changing, setChanging] = useState(b === null || b.status === 'declined' || b.status === 'withdrawn');
    const form = useForm<Record<string, string>>(empty);
    const resend = useForm({});
    const upload = useForm<{ form: File | null }>({ form: null });
    const accept = useForm({ consent: false });
    const errors = form.errors as Record<string, string>;
    const submit = () => form.post('/app/brokerage', { preserveScroll: true, onSuccess: () => setChanging(false) });

    type Key = 'none' | 'draft' | 'pending' | 'expired' | 'declined' | 'withdrawn' | 'approved';
    const state: Key = b === null || b.status === 'replaced' ? 'none' : b.status;
    const banner: Record<Key, { icon: typeof Clock; tone: string; title: string; text: string }> = {
        none: {
            icon: Landmark,
            tone: 'border-blue-200 bg-blue-50 dark:border-blue-500/30 dark:bg-blue-500/10',
            title: 'Give your brokerage',
            text: `Real estate networks need your broker to approve your team before you can send or receive referrals. Enter your brokerage and broker below and we’ll email them.`,
        },
        draft: {
            icon: Clock,
            tone: 'border-blue-200 bg-blue-50 dark:border-blue-500/30 dark:bg-blue-500/10',
            title: 'Saved',
            text: 'We’ll email your broker as soon as your seat is approved.',
        },
        pending: {
            icon: Clock,
            tone: 'border-amber-300 bg-amber-50 dark:border-amber-500/40 dark:bg-amber-500/10',
            title: 'Waiting for your broker',
            text: `We emailed ${b?.brokerName} on ${b?.sentAt}. The link is valid until ${b?.expiresAt}.${!everApproved && required ? ` Your city is held for ${holdDays} days from when your seat was approved.` : ''}`,
        },
        expired: {
            icon: MailWarning,
            tone: 'border-amber-300 bg-amber-50 dark:border-amber-500/40 dark:bg-amber-500/10',
            title: 'Your broker hasn’t replied',
            text: `The link we sent ${b?.brokerName} expired on ${b?.expiresAt}. Send it again, or give a different brokerage.`,
        },
        declined: {
            icon: XCircle,
            tone: 'border-red-200 bg-red-50 dark:border-red-500/30 dark:bg-red-500/10',
            title: 'Your broker declined',
            text: `${b?.brokerName} said: “${b?.declineReason ?? ''}”. Check the details, or give a different brokerage.`,
        },
        withdrawn: {
            icon: XCircle,
            tone: 'border-red-200 bg-red-50 dark:border-red-500/30 dark:bg-red-500/10',
            title: 'Your broker withdrew their approval',
            text: `${b?.brokerName} said: “${b?.declineReason ?? ''}”. New referrals pause until a broker approves your team again; the ones you already accepted carry on.`,
        },
        approved: {
            icon: CheckCircle2,
            tone: 'border-green-200 bg-green-50 dark:border-green-500/30 dark:bg-green-500/10',
            title: 'Approved by your broker',
            text: `${b?.signedName ?? b?.brokerName} approved your team on ${b?.decidedAt}.`,
        },
    };
    const s = banner[state];
    const Icon = s.icon;

    return (
        <PortalLayout title="Brokerage" user={{ name: auth.user?.name ?? '', team }}>
            <SeoHead seo={seo} />
            {flash?.status && (
                <Alert tone="success" className="mb-4 max-w-3xl">
                    {statusMessage(flash.status)}
                </Alert>
            )}
            <div className="max-w-3xl space-y-6">
                <div className={`flex gap-4 rounded-xl border p-5 ${s.tone}`} data-testid="broker-status">
                    <Icon className="mt-0.5 size-6 shrink-0" aria-hidden />
                    <div>
                        <h2 className="font-semibold">{s.title}</h2>
                        <p className="mt-1 text-sm">{s.text}</p>
                        {gated && (
                            <p className="mt-2 text-sm text-muted">
                                You can use Team to Team as normal meanwhile: set up your team, invite members, send referrals. Until your broker
                                approves, new referrals for your city go to your backup team; referrals you already accepted keep going.
                            </p>
                        )}
                        {isOwner && (state === 'pending' || state === 'expired') && (
                            <Button
                                className="mt-3"
                                variant="secondary"
                                loading={resend.processing}
                                onClick={() => resend.post('/app/brokerage/resend', { preserveScroll: true })}
                            >
                                Send the link again
                            </Button>
                        )}
                        {(resend.errors as Record<string, string>).resend && (
                            <p className="mt-2 text-sm text-danger">{(resend.errors as Record<string, string>).resend}</p>
                        )}
                    </div>
                </div>

                {b && b.status !== 'replaced' && (
                    <Card className="p-6">
                        <h2 className="font-semibold">Your brokerage</h2>
                        <dl className="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-muted">Brokerage</dt>
                                <dd className="font-medium">{b.brokerageName}</dd>
                            </div>
                            <div>
                                <dt className="text-muted">Broker</dt>
                                <dd className="font-medium">{b.brokerName}</dd>
                            </div>
                            <div>
                                <dt className="text-muted">Broker’s email</dt>
                                <dd className="font-medium">{b.brokerEmail}</dd>
                            </div>
                            <div>
                                <dt className="text-muted">Licence</dt>
                                <dd className="font-medium">
                                    {b.license} ({b.licenseState})
                                </dd>
                            </div>
                        </dl>
                        {isOwner && !changing && (
                            <Button className="mt-4" variant="ghost" onClick={() => setChanging(true)}>
                                {b.status === 'approved' ? 'Changed brokerage?' : 'Change these details'}
                            </Button>
                        )}
                    </Card>
                )}

                {rf && (
                    <Card className="p-6" data-testid="referral-form">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <FileText className="size-5 text-primary" aria-hidden />
                            Referral form
                        </h2>
                        {rf.name ? (
                            <p className="mt-2 text-sm">
                                Referrals to your team are signed on{' '}
                                <a href="/app/brokerage/form.pdf" className="font-medium text-primary hover:underline">
                                    {rf.brokerage}’s referral form
                                </a>{' '}
                                (version {rf.version}, uploaded {rf.uploadedAt} by {rf.by}). Your broker can replace it in their broker office.
                            </p>
                        ) : (
                            <div className="mt-2 space-y-3 text-sm" data-testid="standard-agreement">
                                <p>
                                    Referrals to your team are signed on the{' '}
                                    <a
                                        href={agreement?.standardUrl ?? '/referral-agreement.pdf'}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-medium text-primary hover:underline"
                                    >
                                        Team to Team standard broker-to-broker agreement
                                    </a>{' '}
                                    (version {agreement?.version ?? 1}), because {rf.brokerage} hasn’t uploaded its own form. Nobody has to wait: both
                                    brokers still countersign each one.
                                </p>
                                {agreement?.choice === 'standard' ? (
                                    <p className="text-muted">
                                        Accepted by {agreement.acceptedBy} on {agreement.acceptedAt}.
                                    </p>
                                ) : (
                                    isOwner &&
                                    agreement?.choice !== 'own' && (
                                        <form
                                            className="flex flex-wrap items-center gap-3 rounded-md border border-line p-3"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                accept.post('/app/brokerage/standard', { preserveScroll: true });
                                            }}
                                        >
                                            <label className="flex flex-1 items-start gap-2">
                                                <input
                                                    type="checkbox"
                                                    className="mt-1"
                                                    checked={accept.data.consent}
                                                    onChange={(e) => accept.setData('consent', e.target.checked)}
                                                />
                                                <span>
                                                    I’ve read the standard agreement and agree to use it until our brokerage uploads its own form.
                                                </span>
                                            </label>
                                            <Button type="submit" size="sm" loading={accept.processing} disabled={!accept.data.consent}>
                                                Agree
                                            </Button>
                                            {accept.errors.consent && <p className="w-full text-danger">{accept.errors.consent}</p>}
                                        </form>
                                    )
                                )}
                                {agreement?.choice === 'own' && (
                                    <Alert tone="info">
                                        You chose to use your brokerage’s own form: upload it below. Until then the standard agreement is used.
                                    </Alert>
                                )}
                            </div>
                        )}
                        {isOwner && (
                            <form
                                className="mt-4 flex flex-wrap items-end gap-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    upload.post('/app/brokerage/form', {
                                        preserveScroll: true,
                                        forceFormData: true,
                                        onSuccess: () => upload.reset(),
                                    });
                                }}
                            >
                                <Field
                                    label={rf.name ? 'Upload a newer form (PDF)' : 'Or upload your brokerage’s own referral form (PDF)'}
                                    hint="Your broker is told and can replace it. They still countersign every agreement."
                                    error={upload.errors.form}
                                >
                                    <Input
                                        type="file"
                                        accept="application/pdf"
                                        onChange={(e) => upload.setData('form', e.target.files?.[0] ?? null)}
                                    />
                                </Field>
                                <Button type="submit" loading={upload.processing} disabled={!upload.data.form}>
                                    Upload
                                </Button>
                            </form>
                        )}
                    </Card>
                )}

                {isOwner && changing && (
                    <Card className="p-6">
                        <h2 className="font-semibold">{b?.status === 'approved' ? 'Your new brokerage' : 'Brokerage and broker'}</h2>
                        {b?.status === 'approved' && (
                            <p className="mt-1 text-sm text-muted">
                                Your new broker approves your team the same way. Until then, new referrals pause; the ones you already accepted carry
                                on. We’ll let {b.brokerName} know you’ve moved.
                            </p>
                        )}
                        <form
                            className="mt-4 space-y-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                submit();
                            }}
                        >
                            <BrokerFields data={form.data} setData={(k, v) => form.setData(k, v)} errors={errors} states={states} />
                            <p className="text-xs text-muted">
                                The link we send is valid for {linkDays} days. Approving accepts the Platform Terms once for the brokerage.
                            </p>
                            <div className="flex gap-3">
                                <Button type="submit" loading={form.processing}>
                                    {required ? 'Send to my broker' : 'Save'}
                                </Button>
                                {b && (
                                    <Button type="button" variant="ghost" onClick={() => setChanging(false)}>
                                        Cancel
                                    </Button>
                                )}
                            </div>
                        </form>
                    </Card>
                )}
                {!isOwner && state !== 'approved' && (
                    <p className="text-sm text-muted">Your team owner gives the brokerage and can send the link again.</p>
                )}
            </div>
        </PortalLayout>
    );
}
