import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Send, Trash2, X } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/field';

export type Helpers = {
    people: { id: string; name: string; email: string; role: 'owner' | 'assistant' }[];
    pending: { id: number; name: string; email: string; role: 'co_owner' | 'assistant'; expires: string }[];
};
const roleName = { owner: 'Owner', co_owner: 'Co-owner', assistant: 'Network assistant' } as const;

/** The people who run a network: owners and co-owners (full powers) and network assistants (city board, invitations, applications). */
export function NetworkPeople({ slug, helpers, meId }: { slug: string; helpers: Helpers; meId?: string }) {
    const [form, setForm] = useState({ first_name: '', last_name: '', email: '', role: 'assistant' });
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const owners = helpers.people.filter((p) => p.role === 'owner').length;
    const send = () => {
        setBusy(true);
        router.post(`/app/group/${slug}/helpers`, form, {
            preserveScroll: true,
            onError: (e) => setErrors(e),
            onSuccess: () => {
                setErrors({});
                setForm({ first_name: '', last_name: '', email: '', role: 'assistant' });
            },
            onFinish: () => setBusy(false),
        });
    };

    return (
        <Card className="mt-6 space-y-4 p-6" data-testid="network-people">
            <div>
                <h2 className="font-semibold">People who run this network</h2>
                <p className="text-sm text-muted">
                    A co-owner can do everything you can. A network assistant sees every city, invites pros to open cities and decides applications,
                    but can’t change pricing, rules or people.
                </p>
            </div>
            <ul className="divide-y divide-line rounded-lg border border-line">
                {helpers.people.map((p) => (
                    <li key={p.id} className="flex flex-wrap items-center gap-3 p-3 text-sm">
                        <span className="font-medium">{p.name}</span>
                        <span className="text-muted">{p.email}</span>
                        <Badge tone={p.role === 'owner' ? 'info' : 'neutral'}>{roleName[p.role]}</Badge>
                        {p.id !== meId && !(p.role === 'owner' && owners <= 1) && (
                            <Button
                                size="sm"
                                variant="ghost"
                                className="ml-auto"
                                aria-label={`Remove ${p.name}`}
                                onClick={() =>
                                    confirm(`Remove ${p.name}?`) && router.delete(`/app/group/${slug}/helpers/${p.id}`, { preserveScroll: true })
                                }
                            >
                                <Trash2 /> Remove
                            </Button>
                        )}
                    </li>
                ))}
                {helpers.pending.map((p) => (
                    <li key={`i${p.id}`} className="flex flex-wrap items-center gap-3 p-3 text-sm">
                        <span className="font-medium">{p.name}</span>
                        <span className="text-muted">{p.email}</span>
                        <Badge tone="warning">Invited · {roleName[p.role]}</Badge>
                        <Button
                            size="sm"
                            variant="ghost"
                            className="ml-auto"
                            aria-label={`Cancel invitation for ${p.name}`}
                            onClick={() => router.delete(`/app/group/${slug}/helper-invites/${p.id}`, { preserveScroll: true })}
                        >
                            <X /> Cancel
                        </Button>
                    </li>
                ))}
            </ul>
            <form
                className="grid gap-2 sm:grid-cols-[1fr_1fr_1.5fr_auto_auto]"
                onSubmit={(e) => {
                    e.preventDefault();
                    send();
                }}
            >
                <Input
                    required
                    placeholder="First name"
                    aria-label="Helper first name"
                    value={form.first_name}
                    onChange={(e) => setForm({ ...form, first_name: e.target.value })}
                />
                <Input
                    required
                    placeholder="Last name"
                    aria-label="Helper last name"
                    value={form.last_name}
                    onChange={(e) => setForm({ ...form, last_name: e.target.value })}
                />
                <Input
                    required
                    type="email"
                    placeholder="Email"
                    aria-label="Helper email"
                    value={form.email}
                    onChange={(e) => setForm({ ...form, email: e.target.value })}
                />
                <Select aria-label="Role" value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })}>
                    <option value="assistant">Network assistant</option>
                    <option value="co_owner">Co-owner</option>
                </Select>
                <Button type="submit" loading={busy}>
                    <Send /> Invite
                </Button>
            </form>
            {(errors.email || errors.helper) && <p className="text-sm text-danger">{errors.email || errors.helper}</p>}
        </Card>
    );
}
