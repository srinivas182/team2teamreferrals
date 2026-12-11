import { useForm } from '@inertiajs/react';
import { CheckCircle2, FileText, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input, Select } from '@/components/ui/field';

export type W9Summary = {
    id: number;
    legalName: string;
    businessName: string | null;
    tinType: 'ssn' | 'ein' | null;
    tin: string | null;
    source: 'form' | 'upload';
    signedName: string | null;
    date: string;
} | null;

type Props = {
    title: string;
    intro: string;
    form: W9Summary;
    classes: Record<string, string>;
    /** Where the filled-in form posts; null when only uploading is allowed (a team owner giving the brokerage's W-9). */
    fillUrl: string | null;
    uploadUrl: string;
    canAct: boolean;
    defaultName?: string;
};

const blank = {
    legal_name: '',
    business_name: '',
    tax_class: 'individual',
    tin_type: 'ssn',
    tin: '',
    address: '',
    city: '',
    state: '',
    zip: '',
    backup_withholding: false,
    signed_name: '',
    certify: false,
};

/** A payee's W-9: what's on file (masked), and filling in a substitute W-9 or uploading one. */
export function W9Panel({ title, intro, form: current, classes, fillUrl, uploadUrl, canAct, defaultName = '' }: Props) {
    const [mode, setMode] = useState<'none' | 'fill' | 'upload'>('none');
    const fill = useForm({ ...blank, legal_name: defaultName });
    const up = useForm<{ legal_name: string; file: File | null }>({ legal_name: defaultName, file: null });
    const e = fill.errors as Record<string, string>;
    const set = (k: keyof typeof blank, v: string | boolean) => fill.setData(k, v as never);

    return (
        <Card className="p-5">
            <h2 className="font-semibold">{title}</h2>
            <p className="mt-1 text-sm text-muted">{intro}</p>
            {current ? (
                <div
                    className="mt-4 flex flex-wrap items-center gap-3 rounded-lg border border-green-200 bg-green-50 p-3 text-sm dark:border-green-500/30 dark:bg-green-500/10"
                    data-testid="w9-on-file"
                >
                    <CheckCircle2 className="size-5 text-success" aria-hidden />
                    <div className="flex-1">
                        <div className="font-medium">
                            W-9 on file: {current.legalName}
                            {current.businessName ? ` (${current.businessName})` : ''}
                        </div>
                        <div className="text-muted">
                            {current.tin ? `${current.tinType?.toUpperCase()} ${current.tin} · ` : ''}
                            {current.source === 'form' ? `signed by ${current.signedName}` : 'uploaded'} on {current.date}
                        </div>
                    </div>
                    <a
                        className="inline-flex items-center gap-1 font-medium text-primary"
                        href={`/app/tax-forms/${current.id}.pdf`}
                        target="_blank"
                        rel="noreferrer"
                    >
                        <FileText className="size-4" /> View
                    </a>
                </div>
            ) : (
                <p
                    className="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-500/40 dark:bg-amber-500/10"
                    data-testid="w9-missing"
                >
                    No W-9 on file yet. Add it now so a referral fee isn’t held up when it’s due.
                </p>
            )}
            {canAct && (
                <div className="mt-4 flex flex-wrap gap-2">
                    {fillUrl && (
                        <Button
                            size="sm"
                            variant={mode === 'fill' ? 'primary' : 'secondary'}
                            onClick={() => setMode(mode === 'fill' ? 'none' : 'fill')}
                        >
                            {current ? 'Fill in a new W-9' : 'Fill in the W-9 here'}
                        </Button>
                    )}
                    <Button
                        size="sm"
                        variant={mode === 'upload' ? 'primary' : 'secondary'}
                        onClick={() => setMode(mode === 'upload' ? 'none' : 'upload')}
                    >
                        Upload a signed W-9 (PDF)
                    </Button>
                </div>
            )}
            {mode === 'fill' && fillUrl && (
                <form
                    className="mt-4 grid gap-3 sm:grid-cols-2"
                    onSubmit={(ev) => {
                        ev.preventDefault();
                        fill.post(fillUrl, { preserveScroll: true, onSuccess: () => (fill.reset(), setMode('none')) });
                    }}
                >
                    <Field label="Name as shown on the income tax return" error={e.legal_name} className="sm:col-span-2">
                        <Input value={fill.data.legal_name} onChange={(v) => set('legal_name', v.target.value)} autoComplete="name" />
                    </Field>
                    <Field label="Business name, if different (optional)" error={e.business_name} className="sm:col-span-2">
                        <Input value={fill.data.business_name} onChange={(v) => set('business_name', v.target.value)} autoComplete="organization" />
                    </Field>
                    <Field label="Federal tax classification" error={e.tax_class}>
                        <Select value={fill.data.tax_class} onChange={(v) => set('tax_class', v.target.value)}>
                            {Object.entries(classes).map(([k, l]) => (
                                <option key={k} value={k}>
                                    {l}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Tax ID" error={e.tin_type}>
                        <Select value={fill.data.tin_type} onChange={(v) => set('tin_type', v.target.value)}>
                            <option value="ssn">Social security number (SSN)</option>
                            <option value="ein">Employer identification number (EIN)</option>
                        </Select>
                    </Field>
                    <Field
                        label={fill.data.tin_type === 'ssn' ? 'SSN' : 'EIN'}
                        hint="Stored encrypted. Others only ever see the last 4 digits."
                        error={e.tin}
                        className="sm:col-span-2"
                    >
                        <Input
                            value={fill.data.tin}
                            onChange={(v) => set('tin', v.target.value)}
                            inputMode="numeric"
                            autoComplete="off"
                            placeholder={fill.data.tin_type === 'ssn' ? '123-45-6789' : '12-3456789'}
                        />
                    </Field>
                    <Field label="Address" error={e.address} className="sm:col-span-2">
                        <Input value={fill.data.address} onChange={(v) => set('address', v.target.value)} autoComplete="street-address" />
                    </Field>
                    <Field label="City" error={e.city}>
                        <Input value={fill.data.city} onChange={(v) => set('city', v.target.value)} autoComplete="address-level2" />
                    </Field>
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="State" error={e.state}>
                            <Input
                                value={fill.data.state}
                                maxLength={2}
                                onChange={(v) => set('state', v.target.value.toUpperCase())}
                                autoComplete="address-level1"
                            />
                        </Field>
                        <Field label="ZIP" error={e.zip}>
                            <Input value={fill.data.zip} onChange={(v) => set('zip', v.target.value)} autoComplete="postal-code" />
                        </Field>
                    </div>
                    <div className="space-y-2 rounded-lg border p-3 text-sm sm:col-span-2">
                        <p className="font-medium">Certification</p>
                        <p className="text-muted">
                            Under penalties of perjury, I certify that: (1) the number shown is my correct taxpayer identification number (or I am
                            waiting for a number to be issued to me); (2) I am not subject to backup withholding because (a) I am exempt, or (b) I
                            have not been notified by the IRS that I am subject to backup withholding as a result of a failure to report all interest
                            or dividends, or (c) the IRS has notified me that I am no longer subject to backup withholding; (3) I am a U.S. citizen or
                            other U.S. person; and (4) any FATCA code entered is correct.
                        </p>
                        <label className="flex items-start gap-2">
                            <input
                                type="checkbox"
                                className="mt-1"
                                checked={fill.data.backup_withholding}
                                onChange={(v) => set('backup_withholding', v.target.checked)}
                            />
                            <span>The IRS has told me I am currently subject to backup withholding (this crosses out item 2).</span>
                        </label>
                        <Field label="Type your full name to sign" error={e.signed_name}>
                            <Input value={fill.data.signed_name} onChange={(v) => set('signed_name', v.target.value)} />
                        </Field>
                        <label className="flex items-start gap-2">
                            <input type="checkbox" className="mt-1" checked={fill.data.certify} onChange={(v) => set('certify', v.target.checked)} />
                            <span>I certify the above and agree to sign electronically.</span>
                        </label>
                        {e.certify && <p className="text-sm text-danger">Tick the box to certify and sign.</p>}
                    </div>
                    <div className="flex items-center gap-3 sm:col-span-2">
                        <Button type="submit" disabled={fill.processing}>
                            <ShieldCheck /> Sign and save W-9
                        </Button>
                        <span className="text-xs text-muted">Shared only with the teams and brokerages that pay you referral fees.</span>
                    </div>
                </form>
            )}
            {mode === 'upload' && (
                <form
                    className="mt-4 grid gap-3 sm:grid-cols-2"
                    onSubmit={(ev) => {
                        ev.preventDefault();
                        up.post(uploadUrl, { preserveScroll: true, forceFormData: true, onSuccess: () => (up.reset(), setMode('none')) });
                    }}
                >
                    <Field label="Name on the W-9" error={up.errors.legal_name}>
                        <Input value={up.data.legal_name} onChange={(v) => up.setData('legal_name', v.target.value)} />
                    </Field>
                    <Field label="Signed W-9 (PDF)" error={up.errors.file}>
                        <Input type="file" accept="application/pdf" onChange={(v) => up.setData('file', v.target.files?.[0] ?? null)} />
                    </Field>
                    <div className="sm:col-span-2">
                        <Button type="submit" disabled={up.processing}>
                            Upload W-9
                        </Button>
                    </div>
                </form>
            )}
        </Card>
    );
}
