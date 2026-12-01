import { Field, Input, Select } from '@/components/ui/field';

/** The brokerage and broker form, used to give a brokerage the first time and to change it. */
export function BrokerFields({
    data,
    setData,
    errors,
    states,
}: {
    data: Record<string, string>;
    setData: (k: string, v: string) => void;
    errors: Record<string, string>;
    states: { code: string; name: string }[];
}) {
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Brokerage name" error={errors.brokerage_name} className="sm:col-span-2">
                <Input value={data.brokerage_name} onChange={(e) => setData('brokerage_name', e.target.value)} autoComplete="organization" />
            </Field>
            <Field label="Broker’s name" error={errors.broker_name}>
                <Input value={data.broker_name} onChange={(e) => setData('broker_name', e.target.value)} />
            </Field>
            <Field label="Broker’s email" hint="We send them a link to approve your team." error={errors.broker_email}>
                <Input type="email" value={data.broker_email} onChange={(e) => setData('broker_email', e.target.value)} />
            </Field>
            <Field label="Broker’s licence number" error={errors.broker_license}>
                <Input value={data.broker_license} onChange={(e) => setData('broker_license', e.target.value)} />
            </Field>
            <Field label="Licence state" error={errors.license_state}>
                <Select value={data.license_state} onChange={(e) => setData('license_state', e.target.value)}>
                    <option value="">Choose…</option>
                    {states.map((s) => (
                        <option key={s.code} value={s.code}>
                            {s.name}
                        </option>
                    ))}
                </Select>
            </Field>
        </div>
    );
}
