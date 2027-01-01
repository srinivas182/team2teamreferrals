import { Link, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, FileText, ShieldCheck, Timer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CityPicker, type CityOption } from '@/components/CityPicker';
import { shows, AnswerInput, type Answer, type FormField } from '@/components/referrals/AnswerInput';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogContent } from '@/components/ui/dialog';
import { Field, Input, Select, Textarea } from '@/components/ui/field';
import { PortalLayout } from '@/layouts/PortalLayout';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type G = {
    slug: string;
    name: string;
    industry: string;
    terms: Record<string, string>;
    form: FormField[];
    consent: string;
    blocked: boolean;
    trainingUrl: string;
    canText: boolean;
    signs?: boolean;
    fee?: { default: number; range: { min: number; max: number } } | null;
};
type AgreementPreview = {
    sections: { title: string; text: string }[];
    form: { name: string; brokerage: string; version: number; url: string };
    hash: string;
    signer: string;
};
type Match = { team: string; teamSlug: string; cityId: number; city: string; miles: number; score: number | null; featured?: boolean };
type Preview = {
    territory: string;
    team: string | null;
    role: string | null;
    backup: string | null;
    holderInactive?: string | null;
    avgAcceptMinutes: number | null;
    needsForm?: boolean;
    matches?: Match[];
    radius?: number;
    radii?: number[];
};

export default function Send({
    groups,
    refresher,
    prefill = null,
    seo,
}: {
    groups: G[];
    refresher: string | null;
    prefill?: {
        group: string;
        cityId: number;
        cityName: string;
        fromProfile?: string | null;
        draft?: string;
        notes?: string;
        review?: Record<string, string>;
        aiUsed?: boolean;
        answers?: Record<string, string>;
    } | null;
    seo: Seo;
}) {
    const { auth, flash } = usePage<SharedProps & { flash: { duplicate?: boolean } }>().props;
    const form = useForm({
        group: prefill?.group ?? groups[0]?.slug ?? '',
        city_id: prefill?.cityId ?? 0,
        from_profile: prefill?.fromProfile ?? null,
        answers: (prefill?.answers ?? {}) as Record<string, Answer>,
        consent: false,
        notes: prefill?.notes ?? '',
        draft: prefill?.draft ?? null,
        confirm_duplicate: false,
        text_client: false,
        client_city_id: null as number | null,
        agreement_name: '',
        agreement_consent: false,
        agreement_hash: '',
        fee_percent: null as number | null,
    });
    // Real estate: the agreement the sender reads and signs before sending.
    const [agreement, setAgreement] = useState<AgreementPreview | null>(null);
    const [agreementError, setAgreementError] = useState<string | null>(null);
    const [loadingAgreement, setLoadingAgreement] = useState(false);
    // Nearby search: how far to look, and the client's own city once a nearby team's city is chosen instead.
    const [radius, setRadius] = useState(60);
    const [clientCity, setClientCity] = useState<{ label: string; miles: number } | null>(null);
    // Fields a draft couldn't fill with confidence.
    const check = (key: string): string | undefined => {
        const why = prefill?.review?.[key];
        return why === 'missing' ? 'Check: not found in the draft' : why === 'several' ? 'Check: several found; the first is filled in' : undefined;
    };
    const [preview, setPreview] = useState<Preview | null>(null);
    // The picker's label, so choosing a nearby match updates it without losing anything typed.
    const [cityLabel, setCityLabel] = useState(prefill?.cityName ?? '');
    const g = groups.find((x) => x.slug === form.data.group);
    const e = form.errors as Record<string, string>;
    useEffect(() => {
        if (!form.data.city_id || !form.data.group) return;
        fetch(`/app/send/preview?group=${form.data.group}&city_id=${form.data.city_id}&radius=${radius}`, { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : null))
            .then(setPreview)
            .catch(() => setPreview(null));
    }, [form.data.city_id, form.data.group, radius]);
    if (groups.length === 0) {
        return (
            <PortalLayout title="Send a referral" user={{ name: auth.user?.name ?? '', team: '' }}>
                <Card className="max-w-xl p-6 text-muted">
                    Join a network first; you can send referrals once you’re approved.{' '}
                    <Link href="/app/groups" className="font-medium text-primary">
                        Find your network
                    </Link>
                </Card>
            </PortalLayout>
        );
    }
    // Real estate: the receiving team's brokerage has no referral form yet. Save this referral and ask them for it.
    const saveAndWait = () => {
        form.transform((d) => ({ group: d.group, city_id: d.city_id, answers: d.answers, notes: d.notes }));
        form.post('/app/send/wait', { preserveScroll: true });
    };
    const notifyAndSave = () => {
        form.transform((d) => ({ group: d.group, city_id: d.city_id, answers: d.answers, notes: d.notes }));
        form.post('/app/send/form-request', { preserveScroll: true });
    };
    // Bring the first problem into view (the agreement window closes first, so nothing is hidden behind it).
    const showFirstError = () =>
        window.setTimeout(() => document.querySelector('[aria-invalid="true"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 50);
    const submit = (confirm = false) => {
        form.transform((d) => ({ ...d, confirm_duplicate: confirm }));
        form.post('/app/send', {
            preserveScroll: true,
            onSuccess: () => setAgreement(null),
            onError: (errs) => {
                // A problem with the signature itself stays in the window; anything else is on the form, so close it.
                if (errs.agreement || errs.agreement_name || errs.agreement_consent) return;
                setAgreement(null);
                setAgreementError('Your referral wasn’t sent. Fix the highlighted fields, then review and sign again.');
                showFirstError();
            },
        });
    };
    // Required questions still empty: check before the agreement opens, so the sender isn't asked to sign an incomplete referral.
    const missing = () =>
        (g?.form ?? [])
            .filter((f) => f.required && shows(f, form.data.answers))
            .filter((f) => {
                const v = form.data.answers[f.key];
                return v === undefined || v === null || (typeof v === 'string' && v.trim() === '') || (Array.isArray(v) && v.length === 0);
            });
    // Real estate: fetch the agreement for this city's team and client, to read and sign first.
    const review = () => {
        const empty = missing();
        if (empty.length > 0) {
            form.clearErrors();
            empty.forEach((f) => form.setError(`answers.${f.key}` as keyof typeof form.data, `${f.label} is required.`));
            setAgreementError(
                empty.length === 1 ? `Please answer “${empty[0]?.label}” first.` : `Please answer the ${empty.length} highlighted questions first.`,
            );
            showFirstError();
            return;
        }
        setLoadingAgreement(true);
        setAgreementError(null);
        const client = String(form.data.answers.client_name ?? '');
        fetch(
            `/app/send/agreement?group=${form.data.group}&city_id=${form.data.city_id}&client_name=${encodeURIComponent(client)}${form.data.fee_percent !== null ? `&fee_percent=${form.data.fee_percent}` : ''}`,
            {
                headers: { Accept: 'application/json' },
            },
        )
            .then(async (r) => {
                const body = await r.json();
                if (!r.ok)
                    throw new Error(
                        Object.values((body.errors ?? {}) as Record<string, string[]>)[0]?.[0] ?? body.message ?? 'Couldn’t load the agreement.',
                    );
                return body as AgreementPreview;
            })
            .then((a) => {
                setAgreement(a);
                form.setData({ ...form.data, agreement_hash: a.hash, agreement_name: form.data.agreement_name || a.signer });
            })
            .catch((err: Error) => setAgreementError(err.message))
            .finally(() => setLoadingAgreement(false));
    };
    return (
        <PortalLayout title="Send a referral" user={{ name: auth.user?.name ?? '', team: '' }}>
            <SeoHead seo={seo} />
            {refresher && (
                <Alert tone="info" className="mb-4 max-w-3xl">
                    First referral? Take the{' '}
                    <Link href={`/app/training/${refresher}/refresher`} className="font-medium underline">
                        one-minute refresher
                    </Link>{' '}
                    on consent, deadlines and fees.
                </Alert>
            )}
            {prefill?.draft && (
                <Alert tone="info" className="mb-4 max-w-5xl">
                    Draft from your{' '}
                    {prefill.aiUsed ? 'forwarded message, read by AI' : 'forwarded message (AI was unavailable: the original text is in the notes)'}.
                    Check the highlighted fields, then confirm consent and send. Nothing is sent until you do.
                </Alert>
            )}
            <div className="grid max-w-5xl gap-6 lg:grid-cols-[1.4fr_1fr]">
                <Card className="space-y-4 p-6">
                    <Field label="Network" error={e.group} hint={check('group')}>
                        <Select
                            value={form.data.group}
                            onChange={(ev) => {
                                setPreview(null);
                                form.setData({ ...form.data, group: ev.target.value, answers: {} });
                            }}
                        >
                            {groups.map((x) => (
                                <option key={x.slug} value={x.slug}>
                                    {x.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    {g?.blocked && (
                        <Alert tone="danger">
                            Finish your network training to send referrals here.{' '}
                            <Link href={g.trainingUrl} className="font-medium underline">
                                Start training
                            </Link>
                        </Alert>
                    )}
                    <Field label={`Where does your ${g?.terms.client ?? 'client'} need help?`} error={e.city_id} hint={check('city')}>
                        <CityPicker
                            key={cityLabel}
                            initial={cityLabel}
                            onPick={(c: CityOption) => {
                                setPreview(null);
                                setRadius(60);
                                setClientCity(null);
                                // Keep the chosen city in the box, so it's clear what was picked.
                                setCityLabel(c.label);
                                form.setData((d) => ({ ...d, city_id: c.id, client_city_id: null }));
                            }}
                        />
                    </Field>
                    {g?.form
                        .filter((f) => shows(f, form.data.answers))
                        .map((f) => (
                            <Field
                                key={f.key}
                                label={`${f.label}${f.required ? '' : ' (optional)'}`}
                                error={e[`answers.${f.key}`]}
                                hint={check(f.key) ?? f.help}
                            >
                                <AnswerInput
                                    f={f}
                                    value={form.data.answers[f.key]}
                                    onChange={(v) => form.setData('answers', { ...form.data.answers, [f.key]: v })}
                                />
                            </Field>
                        ))}
                    {g?.fee && (
                        <Field
                            label="Referral fee you’re asking for"
                            error={e.fee_percent}
                            hint={`Network default ${g.fee.default}%. Allowed ${g.fee.range.min}%–${g.fee.range.max}%. The receiving team can accept it or ask to change it before they accept.`}
                        >
                            <div className="flex items-center gap-2">
                                <Input
                                    aria-label="Referral fee %"
                                    type="number"
                                    step="0.5"
                                    min={g.fee.range.min}
                                    max={g.fee.range.max}
                                    className="w-28 text-lg font-bold"
                                    value={form.data.fee_percent ?? g.fee.default}
                                    onChange={(ev) => form.setData('fee_percent', ev.target.value === '' ? null : Number(ev.target.value))}
                                    data-testid="fee-percent"
                                />
                                <span className="font-semibold">% of the receiving agent’s commission</span>
                            </div>
                        </Field>
                    )}
                    <Field label="Note for the receiving pro (optional)" error={e.notes}>
                        <Textarea rows={2} value={form.data.notes} onChange={(ev) => form.setData('notes', ev.target.value)} />
                    </Field>
                    <label className="flex items-start gap-2 rounded-md bg-bg p-3 text-sm">
                        <input
                            type="checkbox"
                            className="mt-1"
                            checked={form.data.consent}
                            onChange={(ev) => form.setData('consent', ev.target.checked)}
                        />
                        <span>
                            <strong>My {g?.terms.client ?? 'client'} agreed.</strong> {g?.consent}
                        </span>
                    </label>
                    {e.consent && <p className="text-sm text-danger">{e.consent}</p>}
                    {g?.canText && (
                        <label className="flex items-start gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="mt-1"
                                checked={form.data.text_client}
                                onChange={(ev) => form.setData('text_client', ev.target.checked)}
                            />
                            <span>
                                Also text my {g.terms.client} to confirm (recommended: stronger proof of consent, and they get a link to follow their
                                introduction).
                            </span>
                        </label>
                    )}
                    {flash.duplicate ? (
                        <Alert tone="info">
                            <AlertTriangle className="mr-1 inline size-4" aria-hidden /> This {g?.terms.client ?? 'client'} was referred in this
                            network in the last 90 days. Send anyway?
                            <div className="mt-2">
                                <Button size="sm" loading={form.processing} onClick={() => submit(true)}>
                                    Yes, send it
                                </Button>
                            </div>
                        </Alert>
                    ) : g?.signs && preview?.team && preview.needsForm ? (
                        <Alert tone="info" data-testid="no-form">
                            <p className="font-medium">{preview.team}’s referral form isn’t in place yet.</p>
                            <p className="mt-1 text-sm">
                                Referrals to them are signed on their brokerage’s own form. Notify them and we’ll save your referral; we’ll tell you
                                as soon as you can send it.
                            </p>
                            <div className="mt-3">
                                <Button size="sm" loading={form.processing} disabled={!form.data.city_id} onClick={notifyAndSave}>
                                    Notify and save
                                </Button>
                            </div>
                        </Alert>
                    ) : (
                        <Button
                            size="lg"
                            disabled={!form.data.city_id || !form.data.consent || g?.blocked}
                            loading={form.processing || loadingAgreement}
                            onClick={() => (g?.signs ? review() : submit(false))}
                        >
                            {g?.signs ? 'Review agreement and send' : 'Send referral'} <ArrowRight />
                        </Button>
                    )}
                    {agreementError && <p className="text-sm text-danger">{agreementError}</p>}
                    {e.agreement && <p className="text-sm text-danger">{e.agreement}</p>}
                    {e.no_form && <p className="text-sm text-danger">{e.no_form}</p>}
                </Card>
                <Card className="h-fit space-y-3 p-6">
                    <h2 className="font-semibold">Who will receive it</h2>
                    {!preview ? (
                        <p className="text-sm text-muted">Pick a city to see the verified pro there.</p>
                    ) : preview.team ? (
                        <>
                            <p className="text-lg font-semibold">{preview.team}</p>
                            {clientCity && form.data.client_city_id && (
                                <p className="rounded-md bg-bg p-2 text-sm">
                                    Your client is in {clientCity.label}, {clientCity.miles} miles away. The team will see that.
                                </p>
                            )}
                            {preview.holderInactive && (
                                <p className="rounded-md bg-bg p-2 text-sm" data-testid="holder-inactive">
                                    {preview.holderInactive} is inactive in this network right now. Your referral goes to their backup, {preview.team}
                                    .
                                </p>
                            )}
                            <p className="text-sm text-muted">
                                {preview.territory} ·{' '}
                                {preview.role === 'backup' ? 'backup pro (the holder isn’t taking referrals right now)' : 'seat holder'}
                            </p>
                            {preview.avgAcceptMinutes !== null && (
                                <p className="flex items-center gap-2 text-sm">
                                    <Timer className="size-4 text-primary" aria-hidden /> Accepts in about {preview.avgAcceptMinutes} min on average
                                </p>
                            )}
                            {preview.backup && <p className="text-sm text-muted">Backup: {preview.backup}</p>}
                            <p className="flex items-center gap-2 text-sm text-muted">
                                <ShieldCheck className="size-4 text-success" aria-hidden /> Verified and network trained
                            </p>
                        </>
                    ) : (
                        <div className="space-y-2">
                            <p className="text-sm text-muted" data-testid="no-receiver">
                                {preview.holderInactive
                                    ? `${preview.holderInactive} is inactive in this network right now, and there’s no backup team for ${preview.territory}.`
                                    : `No verified pro can take referrals in ${preview.territory} yet.`}
                            </p>
                            {(preview.matches ?? []).length > 0 && (
                                <>
                                    <p className="text-sm font-medium">Nearby pros in this network</p>
                                    {(preview.matches ?? []).map((m) => (
                                        <div key={m.cityId} className="flex flex-wrap items-center gap-2 rounded-md border border-line p-2 text-sm">
                                            <span className="flex-1">
                                                <strong>{m.team}</strong>
                                                {m.featured && <span className="ml-1 text-xs font-semibold text-amber-600">★ Featured</span>} ·{' '}
                                                {m.city} · {m.miles} miles
                                                {m.score !== null ? ` · service ${m.score}` : ''}
                                            </span>
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                onClick={() => {
                                                    setPreview(null);
                                                    setClientCity({ label: clientCity?.label ?? (cityLabel || preview.territory), miles: m.miles });
                                                    setCityLabel(m.city);
                                                    form.setData((d) => ({ ...d, city_id: m.cityId, client_city_id: d.client_city_id ?? d.city_id }));
                                                }}
                                            >
                                                Use {m.city.split(',')[0]}
                                            </Button>
                                        </div>
                                    ))}
                                    <p className="text-xs text-muted">Check your client is happy to work with a pro from a nearby city.</p>
                                </>
                            )}
                            {(preview.matches ?? []).length === 0 && (
                                <p className="text-sm text-muted">No teams in this network within {preview.radius ?? radius} miles.</p>
                            )}
                            {(() => {
                                const next = (preview.radii ?? [60, 100, 150]).find((r) => r > (preview.radius ?? radius));
                                return next ? (
                                    <Button size="sm" variant="ghost" onClick={() => setRadius(next)}>
                                        Search within {next} miles
                                    </Button>
                                ) : null;
                            })()}
                            <div className="border-t border-line pt-2">
                                <p className="text-sm">
                                    Or save it and wait. We’ll tell you as soon as a team can take referrals in {preview.territory}.
                                </p>
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    className="mt-2"
                                    loading={form.processing}
                                    onClick={saveAndWait}
                                    data-testid="save-and-wait"
                                >
                                    Save and wait
                                </Button>
                            </div>
                        </div>
                    )}
                </Card>
            </div>
            <Dialog open={agreement !== null} onOpenChange={(o) => !o && setAgreement(null)}>
                <DialogContent
                    title="Referral agreement"
                    description="Read it, then sign to send. The receiving agent signs it to accept, and both brokers countersign."
                >
                    {agreement && (
                        <form
                            className="space-y-4"
                            data-testid="send-agreement"
                            onSubmit={(ev) => {
                                ev.preventDefault();
                                submit(false);
                            }}
                        >
                            <ol className="max-h-80 space-y-3 overflow-y-auto rounded-lg border border-line p-4 text-sm leading-relaxed">
                                {agreement.sections.map((c, i) => (
                                    <li key={c.title}>
                                        <strong>
                                            {i + 1}. {c.title}.
                                        </strong>{' '}
                                        {c.text}
                                    </li>
                                ))}
                            </ol>
                            <a
                                href={agreement.form.url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline"
                            >
                                <FileText className="size-4" aria-hidden /> Read the referral form ({agreement.form.brokerage}, version{' '}
                                {agreement.form.version})
                            </a>
                            <Field label="Type your full name to sign" error={e.agreement_name}>
                                <Input
                                    value={form.data.agreement_name}
                                    onChange={(ev) => form.setData('agreement_name', ev.target.value)}
                                    autoComplete="name"
                                />
                            </Field>
                            <label className="flex items-start gap-3 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={form.data.agreement_consent}
                                    onChange={(ev) => form.setData('agreement_consent', ev.target.checked)}
                                />
                                <span>
                                    I’ve read the agreement and the referral form, and I sign electronically. We record the time, IP address and
                                    device.
                                </span>
                            </label>
                            {e.agreement && <p className="text-sm text-danger">{e.agreement}</p>}
                            <Button
                                type="submit"
                                disabled={!form.data.agreement_consent || !form.data.agreement_name.trim()}
                                loading={form.processing}
                            >
                                Sign and send <ArrowRight />
                            </Button>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </PortalLayout>
    );
}
