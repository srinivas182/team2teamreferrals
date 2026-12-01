import { useForm, usePage } from '@inertiajs/react';
import { Check, MapPin } from 'lucide-react';
import { useState } from 'react';
import { ClaimCard, needsCard, type ClaimBilling } from '@/components/billing/ClaimCard';
import { BrokerFields } from '@/components/brokers/BrokerFields';
import { CityPicker, type CityOption } from '@/components/CityPicker';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/field';
import { PortalLayout } from '@/layouts/PortalLayout';
import { money, firstFree, freeDays } from '@/lib/utils';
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
        pricing: { seat_price: number; free_days?: number; trial_months?: number; sharing_reward: boolean };
    };
    city?: { id: number; name: string } | null;
    openCities?: string | null;
    billing: ClaimBilling;
    broker: { onFile: boolean; brokerageName: string | null; brokerName: string | null; status: string | null } | null;
    states: { code: string; name: string }[];
    seo: Seo;
};

const unitWord: Record<string, string> = { city: 'city', county: 'county', metro: 'metro area', state: 'state' };

export default function Apply({ group, city: claimed, openCities, billing, broker, states, seo }: Props) {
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
                    <ClaimCard billing={billing} error={errors.card} />
                    {errors.group && <Alert tone="danger">{errors.group}</Alert>}
                    <Button
                        disabled={!city || group.visibility === 'invite_only' || needsCard(billing)}
                        loading={form.processing}
                        onClick={() => form.post(`/app/groups/${group.slug}/apply`)}
                    >
                        Apply for this {unitWord[group.territory]}
                    </Button>
                </Card>
                <Card className="h-fit p-6">
                    <h2 className="font-semibold">{group.name}</h2>
                    <p className="text-sm text-muted">{group.industry}</p>
                    <ul className="mt-4 space-y-2 text-sm">
                        {[
                            ...(billing.free
                                ? ['Free to join: no card and no monthly platform fee']
                                : [
                                      `Platform fee ${money(group.pricing.seat_price)} per ${unitWord[group.territory]} per month`,
                                      firstFree(freeDays(group.pricing)),
                                      billing.stripeKey ? 'Card saved now, charged only after the free days' : 'No card needed during the free days',
                                      ...(billing.rule ? [billing.rule] : []),
                                      ...(billing.smallGroup
                                          ? [`No platform fee for anyone while the group has fewer than ${billing.smallGroupTeams} teams`]
                                          : []),
                                  ]),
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
