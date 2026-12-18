import { useForm, usePage } from '@inertiajs/react';
import { Check, FileText, MapPin } from 'lucide-react';
import { useState } from 'react';
import { ClaimCard, type ClaimBilling } from '@/components/billing/ClaimCard';
import { BrokerFields } from '@/components/brokers/BrokerFields';
import { CityPicker, type CityOption } from '@/components/CityPicker';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/field';
import { PortalLayout } from '@/layouts/PortalLayout';
import { money, firstFree } from '@/lib/utils';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type Props = {
    group: {
        slug: string;
        name: string;
        visibility: string;
        industry: string;
        territory: string;
        licenseRequired: boolean;
        terms: Record<string, string>;
        pricing: { seat_price: number; free_days?: number; trial_months?: number };
    };
    city?: { id: number; name: string } | null;
    openCities?: string | null;
    billing: ClaimBilling;
    broker: { onFile: boolean; brokerageName: string | null; brokerName: string | null; status: string | null } | null;
    agreement?: {
        ask: boolean;
        ownOnFile: boolean;
        choice: string | null;
        acceptedBy: string | null;
        acceptedAt: string | null;
        standardUrl: string;
    } | null;
    states: { code: string; name: string }[];
    seo: Seo;
};

const unitWord: Record<string, string> = { city: 'city', county: 'county', metro: 'metro area', state: 'state' };

export default function Apply({ group, city: claimed, openCities, billing, broker, agreement = null, states, seo }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const [city, setCity] = useState<CityOption | null>(
        claimed ? { id: claimed.id, name: claimed.name, state: '', county: null, population: 0, label: claimed.name } : null,
    );
    const form = useForm({
        city_id: claimed?.id ?? 0,
        license_number: '',
        brokerage_name: '',
        broker_name: '',
        broker_email: '',
        broker_license: '',
        license_state: '',
        agreement: '' as '' | 'standard' | 'own',
        agreement_consent: false,
        agreement_file: null as File | null,
    });
    const askBroker = broker !== null && !broker.onFile;
    const errors = form.errors as Record<string, string>;
    return (
        <PortalLayout title={`Apply to ${group.name}`} user={{ name: auth.user?.name ?? '', team: '' }}>
            <SeoHead seo={seo} />
            <div className="grid max-w-5xl gap-6 lg:grid-cols-[1fr_320px]">
                <Card className="space-y-5 p-6">
                    {group.visibility === 'invite_only' && <Alert tone="info">This group is invite only. Ask its owner for an invitation.</Alert>}
                    {openCities && <Alert tone="info">{openCities}</Alert>}
                    <Field
                        label="Your city"
                        hint={
                            group.territory === 'city'
                                ? 'Each city has one seat in this network.'
                                : `Seats here cover a whole ${unitWord[group.territory]}; we’ll find yours from your city.`
                        }
                        error={errors.city ?? errors.city_id}
                    >
                        <CityPicker
                            onPick={(c) => {
                                setCity(c);
                                form.setData('city_id', c.id);
                            }}
                        />
                    </Field>
                    {city && (
                        <p className="flex items-center gap-2 text-sm text-muted">
                            <MapPin className="size-4" aria-hidden /> {city.name}
                        </p>
                    )}
                    {group.licenseRequired && (
                        <Field
                            label="License number"
                            hint="For the state your seat is in. We check the format now and verify it before you go live."
                            error={errors.license_number}
                        >
                            <Input value={form.data.license_number} onChange={(e) => form.setData('license_number', e.target.value)} />
                        </Field>
                    )}
                    {broker !== null && (
                        <section aria-labelledby="broker" className="space-y-3 rounded-lg border border-line p-4">
                            <h2 id="broker" className="font-semibold">
                                Your brokerage
                            </h2>
                            {askBroker ? (
                                <>
                                    <p className="text-sm text-muted">
                                        Once your seat is approved, we email your broker a link to approve your team. You can start as soon as they
                                        do.
                                    </p>
                                    <BrokerFields
                                        data={form.data as unknown as Record<string, string>}
                                        setData={(k, v) => form.setData(k as keyof typeof form.data, v as never)}
                                        errors={errors}
                                        states={states}
                                    />
                                </>
                            ) : (
                                <p className="text-sm text-muted">
                                    {broker.brokerageName} · {broker.brokerName}
                                    {broker.status === 'approved'
                                        ? ' (approved your team)'
                                        : ' (we’ll ask them to approve once your seat is approved)'}
                                </p>
                            )}
                        </section>
                    )}
                    {agreement && (
                        <section aria-labelledby="agreement" className="space-y-3 rounded-lg border border-line p-4" data-testid="agreement-choice">
                            <h2 id="agreement" className="font-semibold">
                                Referral agreement
                            </h2>
                            {agreement.ask ? (
                                <>
                                    <p className="text-sm text-muted">
                                        Referrals sent to your team are signed by both agents and both brokers on one agreement. Use the Team to Team
                                        standard broker-to-broker agreement, or upload your brokerage’s own form. Either way you can start right away.
                                    </p>
                                    <a
                                        href={agreement.standardUrl}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-2 text-sm font-medium text-primary"
                                    >
                                        <FileText className="size-4" aria-hidden /> Read the standard agreement (PDF)
                                    </a>
                                    <div className="space-y-2" role="radiogroup" aria-label="Referral agreement">
                                        <label className="flex items-start gap-2 rounded-md border border-line p-3 text-sm has-[:checked]:border-primary">
                                            <input
                                                type="radio"
                                                name="agreement"
                                                className="mt-1"
                                                checked={form.data.agreement === 'standard'}
                                                onChange={() => form.setData('agreement', 'standard')}
                                            />
                                            <span>
                                                <strong>Use the standard agreement</strong>
                                                <span className="block text-muted">Recommended. You can upload your brokerage’s own form later.</span>
                                            </span>
                                        </label>
                                        {form.data.agreement === 'standard' && (
                                            <label className="ml-6 flex items-start gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    className="mt-1"
                                                    checked={form.data.agreement_consent}
                                                    onChange={(e) => form.setData('agreement_consent', e.target.checked)}
                                                />
                                                <span>
                                                    I’ve read the standard agreement and agree that referrals to my team are signed on it until our
                                                    brokerage uploads its own form.
                                                </span>
                                            </label>
                                        )}
                                        <label className="flex items-start gap-2 rounded-md border border-line p-3 text-sm has-[:checked]:border-primary">
                                            <input
                                                type="radio"
                                                name="agreement"
                                                className="mt-1"
                                                checked={form.data.agreement === 'own'}
                                                onChange={() => form.setData('agreement', 'own')}
                                            />
                                            <span>
                                                <strong>Upload our brokerage’s own form</strong>
                                                <span className="block text-muted">Your broker is told and can replace it.</span>
                                            </span>
                                        </label>
                                        {form.data.agreement === 'own' && (
                                            <div className="ml-6">
                                                <Field label="Brokerage referral form (PDF)" error={errors.agreement_file}>
                                                    <Input
                                                        type="file"
                                                        accept="application/pdf"
                                                        onChange={(e) => form.setData('agreement_file', e.target.files?.[0] ?? null)}
                                                    />
                                                </Field>
                                            </div>
                                        )}
                                    </div>
                                    {(errors.agreement || errors.agreement_consent) && (
                                        <p className="text-sm text-danger">{errors.agreement ?? errors.agreement_consent}</p>
                                    )}
                                </>
                            ) : (
                                <p className="text-sm text-muted">
                                    {agreement.ownOnFile ? (
                                        'Your brokerage’s own referral form is on file.'
                                    ) : (
                                        <>
                                            Team to Team standard agreement
                                            {agreement.acceptedBy ? `, accepted by ${agreement.acceptedBy} on ${agreement.acceptedAt}` : ''}.{' '}
                                            <a href={agreement.standardUrl} target="_blank" rel="noreferrer" className="font-medium text-primary">
                                                Read it
                                            </a>
                                        </>
                                    )}
                                </p>
                            )}
                        </section>
                    )}
                    <ClaimCard billing={billing} />
                    {errors.group && <Alert tone="danger">{errors.group}</Alert>}
                    <Button
                        disabled={!city || group.visibility === 'invite_only'}
                        loading={form.processing}
                        onClick={() => form.post(`/app/groups/${group.slug}/apply`, { forceFormData: true })}
                    >
                        Apply for this {unitWord[group.territory]}
                    </Button>
                </Card>
                <Card className="h-fit p-6">
                    <h2 className="font-semibold">{group.name}</h2>
                    <p className="text-sm text-muted">{group.industry}</p>
                    <ul className="mt-4 space-y-2 text-sm">
                        {[
                            'Free to join, no card needed',
                            ...(billing.feeOn
                                ? [
                                      `${firstFree(billing.freeDays)}, and $0 until your first ${billing.start === 'accepted' ? 'lead' : 'closed referral'}`,
                                      `Then ${money(billing.price)} per ${unitWord[group.territory]} per month, flat`,
                                  ]
                                : ['No Platform Usage Fee in this network']),
                            ...(billing.feeOn && billing.quietFree ? ['Any month with no accepted referral is free'] : []),
                            ...(billing.needsBroker ? ['Your broker approves your team by email before you start'] : []),
                            'If the seat is taken, you can back it up or join the waitlist',
                        ].map((t) => (
                            <li key={t} className="flex gap-2">
                                <Check className="size-4 shrink-0 text-success" aria-hidden />
                                {t}
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
        </PortalLayout>
    );
}
