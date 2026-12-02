import { router, useForm, usePage } from '@inertiajs/react';
import { FileText, Upload } from 'lucide-react';
import { useMemo, useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogContent } from '@/components/ui/dialog';
import { Field, Input, Select } from '@/components/ui/field';
import { AdminLayout } from '@/layouts/AdminLayout';
import { statusMessage } from '@/lib/status';
import type { Seo } from '@/types/seo';

type Form = {
    ids: number[];
    city: string | null;
    version: number;
    brokerage: string;
    providedBy: string | null;
    file: string;
    source: string;
    date: string;
    by: string | null;
    industries: string[];
    download: string;
};
type State = { code: string; name: string; teams: number; forms: Form[] };
type Props = {
    industries: { id: number; name: string }[];
    states: State[];
    cities: { id: number; name: string; state: string }[];
    seo: Seo;
};

/** Admin → Referral forms: each state's (or city's) local referral form, which states are open, and a one-step upload. */
export default function ReferralForms({ industries, states, cities, seo }: Props) {
    const { flash } = usePage<{ flash?: { status?: string } }>().props;
    const [show, setShow] = useState<'waiting' | 'all' | 'open'>('waiting');
    const [q, setQ] = useState('');
    const [upload, setUpload] = useState<string | null>(null);
    const stateForm = (s: State) => s.forms.find((f) => f.city === null);
    const list = useMemo(
        () =>
            states
                .filter((s) => (show === 'waiting' ? s.teams > 0 && !stateForm(s) : show === 'open' ? s.forms.length > 0 : true))
                .filter((s) => !q || `${s.name} ${s.code}`.toLowerCase().includes(q.toLowerCase())),
        [states, show, q],
    );
    const open = states.filter((s) => stateForm(s)).length;
    const waiting = states.filter((s) => s.teams > 0 && !stateForm(s)).length;

    return (
        <AdminLayout title="Referral forms">
            <SeoHead seo={seo} />
            {flash?.status && (
                <Alert tone="success" className="mb-4 max-w-4xl">
                    {statusMessage(flash.status)}
                </Alert>
            )}
            <p className="mb-4 max-w-3xl text-sm text-muted">
                Real estate referrals are signed on the receiving side’s own referral form, given by a local broker. A state (or city) with no form
                isn’t open for referrals yet. Brokers can also upload their form when they approve a team.
            </p>
            <div className="mb-4 flex flex-wrap items-center gap-2">
                {(
                    [
                        ['waiting', `Teams waiting for a form (${waiting})`],
                        ['open', `Open (${open})`],
                        ['all', 'All states'],
                    ] as const
                ).map(([k, l]) => (
                    <Button key={k} size="sm" variant={show === k ? 'primary' : 'secondary'} onClick={() => setShow(k)}>
                        {l}
                    </Button>
                ))}
                <Input className="ml-auto max-w-56" placeholder="Find a state" value={q} onChange={(e) => setQ(e.target.value)} />
                <Button size="sm" onClick={() => setUpload('')}>
                    <Upload /> Upload a form
                </Button>
            </div>
            <Card className="overflow-x-auto">
                <table className="w-full min-w-[760px] text-sm">
                    <thead className="text-left text-muted">
                        <tr>
                            {['State', 'Teams', 'Form', 'Cities with their own form', ''].map((h) => (
                                <th key={h} scope="col" className="px-4 py-3 font-medium">
                                    {h}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {list.length === 0 && (
                            <tr>
                                <td colSpan={5} className="px-4 py-10 text-center text-muted">
                                    {show === 'waiting' ? 'No state with teams is waiting for a form.' : 'No states match.'}
                                </td>
                            </tr>
                        )}
                        {list.map((s) => {
                            const f = stateForm(s);
                            const own = s.forms.filter((x) => x.city !== null);
                            return (
                                <tr key={s.code} className="border-t border-line align-top">
                                    <td className="px-4 py-3 font-medium">
                                        {s.name} <span className="text-muted">{s.code}</span>
                                    </td>
                                    <td className="px-4 py-3 tabular-nums">{s.teams}</td>
                                    <td className="px-4 py-3">
                                        {f ? <FormLine f={f} /> : <Badge tone={s.teams > 0 ? 'warning' : 'neutral'}>Not open: no form</Badge>}
                                    </td>
                                    <td className="px-4 py-3">
                                        {own.length === 0 ? (
                                            <span className="text-muted">None</span>
                                        ) : (
                                            <ul className="space-y-2">
                                                {own.map((x) => (
                                                    <li key={x.ids.join()}>
                                                        <span className="font-medium">{x.city}</span>
                                                        <FormLine f={x} />
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <Button size="sm" variant="secondary" onClick={() => setUpload(s.code)}>
                                            {f ? 'Replace or add a city' : 'Upload form'}
                                        </Button>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </Card>
            <UploadDialog state={upload} onClose={() => setUpload(null)} industries={industries} states={states} cities={cities} />
        </AdminLayout>
    );
}

function FormLine({ f }: { f: Form }) {
    return (
        <span className="block">
            <a href={f.download} className="inline-flex items-center gap-1 font-medium text-primary hover:underline">
                <FileText className="size-4" aria-hidden /> {f.brokerage}
            </a>
            <span className="block text-xs text-muted">
                Version {f.version} · {f.date} ·{' '}
                {f.source === 'broker' ? `given by ${f.providedBy ?? 'the broker'}` : `uploaded${f.by ? ` by ${f.by}` : ''}`} ·{' '}
                {f.industries.join(', ')}
            </span>
            <button
                type="button"
                className="text-xs text-danger hover:underline"
                onClick={() => {
                    if (window.confirm('Retire this form? Cities using it close for new referrals until another is uploaded.')) {
                        router.post(`/admin/referral-forms/${f.ids[0]}/retire`, {}, { preserveScroll: true });
                    }
                }}
            >
                Retire
            </button>
        </span>
    );
}

function UploadDialog({
    state,
    onClose,
    industries,
    states,
    cities,
}: {
    state: string | null;
    onClose: () => void;
    industries: Props['industries'];
    states: State[];
    cities: Props['cities'];
}) {
    const form = useForm<{ state: string; city_id: string; brokerage: string; provided_by: string; industries: number[]; file: File | null }>({
        state: '',
        city_id: '',
        brokerage: '',
        provided_by: '',
        industries: industries.map((i) => i.id),
        file: null,
    });
    const [last, setLast] = useState<string | null>(null);
    if (state !== null && state !== last) {
        setLast(state);
        form.setData({ ...form.data, state, city_id: '' });
    }
    const e = form.errors as Record<string, string>;
    return (
        <Dialog open={state !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent title="Upload a referral form" description="The form a local broker uses. It replaces the current one for that place.">
                <form
                    className="space-y-4"
                    onSubmit={(ev) => {
                        ev.preventDefault();
                        form.post('/admin/referral-forms', {
                            forceFormData: true,
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                onClose();
                            },
                        });
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="State" error={e.state}>
                            <Select value={form.data.state} onChange={(ev) => form.setData({ ...form.data, state: ev.target.value, city_id: '' })}>
                                <option value="">Choose…</option>
                                {states.map((s) => (
                                    <option key={s.code} value={s.code}>
                                        {s.name}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="City (optional)" hint="Only if this city uses its own form." error={e.city_id}>
                            <Select value={form.data.city_id} onChange={(ev) => form.setData('city_id', ev.target.value)}>
                                <option value="">The whole state</option>
                                {cities
                                    .filter((c) => c.state === form.data.state)
                                    .map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                            </Select>
                        </Field>
                        <Field label="Brokerage that uses it" error={e.brokerage}>
                            <Input value={form.data.brokerage} onChange={(ev) => form.setData('brokerage', ev.target.value)} />
                        </Field>
                        <Field label="Given by (optional)" error={e.provided_by}>
                            <Input value={form.data.provided_by} onChange={(ev) => form.setData('provided_by', ev.target.value)} />
                        </Field>
                    </div>
                    <Field label="Referral form (PDF, up to 10 MB)" error={e.file}>
                        <Input type="file" accept="application/pdf" onChange={(ev) => form.setData('file', ev.target.files?.[0] ?? null)} />
                    </Field>
                    <fieldset className="space-y-1 text-sm">
                        <legend className="mb-1 font-medium">Use it for</legend>
                        {industries.map((i) => (
                            <label key={i.id} className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={form.data.industries.includes(i.id)}
                                    onChange={(ev) =>
                                        form.setData(
                                            'industries',
                                            ev.target.checked ? [...form.data.industries, i.id] : form.data.industries.filter((x) => x !== i.id),
                                        )
                                    }
                                />
                                {i.name}
                            </label>
                        ))}
                        {e.industries && <p className="text-danger">{e.industries}</p>}
                    </fieldset>
                    <div className="flex gap-2">
                        <Button type="submit" loading={form.processing}>
                            Upload
                        </Button>
                        <Button type="button" variant="ghost" onClick={onClose}>
                            Cancel
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
