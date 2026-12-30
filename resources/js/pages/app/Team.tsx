import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Search, Star, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input, Select, Textarea } from '@/components/ui/field';
import { PortalLayout } from '@/layouts/PortalLayout';
import { statusMessage } from '@/lib/status';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type Props = {
    specialties?: string[];
    languages?: string[];
    specialtyOptions?: string[];
    languageOptions?: string[];
    showDealValue?: boolean;
    socialOk?: boolean;
    quickReplies?: string[];
    sharing?: { mode: 'everyone' | 'turns' | 'leader'; minutes: number | null };
    routing?: Routing;
    routingOptions?: { areas: { id: number; name: string }[]; types: { key: string; label: string; options: string[] }[] };
    team: {
        id: string;
        name: string;
        bio: string | null;
        website: string | null;
        phone: string | null;
        social: Record<string, string>;
        serviceArea: string | null;
        foundedYear: number | null;
        logo: string | null;
    };
    role: string;
    canEdit: boolean;
    canManage: boolean;
    canInvite?: boolean;
    members: Member[];
    introVideo?: string | null;
    google?: { placeId: string | null; ready: boolean; url?: string; rating?: number | null; count?: number };
    teamTrained: boolean;
    invites: { id: number; email: string; role: string; expires: string }[];
    roles: Record<string, string>;
    status?: string;
    seo: Seo;
};

type Member = {
    id: string;
    name: string;
    email: string;
    role: string;
    trained: boolean;
    title?: string | null;
    bio?: string | null;
    photo?: string | null;
    onProfile?: boolean;
};

const socials = ['linkedin', 'facebook', 'instagram', 'youtube', 'tiktok', 'x'] as const;
const socialLabel: Record<string, string> = {
    linkedin: 'LinkedIn',
    facebook: 'Facebook',
    instagram: 'Instagram',
    youtube: 'YouTube',
    tiktok: 'TikTok',
    x: 'X',
};

export default function Team({
    specialties = [],
    languages = [],
    specialtyOptions = [],
    languageOptions = [],
    showDealValue = false,
    socialOk = true,
    quickReplies = [],
    sharing = { mode: 'everyone', minutes: null },
    routing = { rules: [], fallback: null },
    routingOptions = { areas: [], types: [] },
    introVideo = null,
    google = { placeId: null, ready: false },
    team,
    canEdit,
    canManage,
    canInvite = false,
    members,
    teamTrained,
    invites,
    roles,
    status,
    seo,
}: Props) {
    const { auth } = usePage<SharedProps>().props;
    const form = useForm<{
        name: string;
        bio: string;
        website: string;
        phone: string;
        service_area: string;
        founded_year: string;
        social: Record<string, string>;
        intro_video: string;
        logo: File | null;
    }>({
        name: team.name,
        bio: team.bio ?? '',
        website: team.website ?? '',
        phone: team.phone ?? '',
        service_area: team.serviceArea ?? '',
        founded_year: team.foundedYear ? String(team.foundedYear) : '',
        social: { ...team.social },
        intro_video: introVideo ?? '',
        logo: null,
    });
    const invite = useForm({ email: '', role: 'member' });
    const [editing, setEditing] = useState<string | null>(null);
    const e = form.errors as Record<string, string>;
    return (
        <PortalLayout title="Team" user={{ name: auth.user?.name ?? '', team: team.name }}>
            <SeoHead seo={seo} />
            {status && (
                <Alert tone="success" className="mb-4 max-w-5xl">
                    {statusMessage(status)}
                </Alert>
            )}
            <div className="grid max-w-5xl gap-6 lg:grid-cols-[1.3fr_1fr]">
                <Card className="space-y-4 p-6">
                    <div className="flex items-center gap-3">
                        <h2 className="font-semibold">Team profile</h2>
                        <a href="/app/team/preview" className="ml-auto text-sm font-medium text-primary">
                            Preview your public profile
                        </a>
                    </div>
                    <fieldset disabled={!canEdit} className="space-y-4">
                        <div className="flex items-center gap-4">
                            {team.logo ? (
                                <img src={team.logo} alt="" className="size-16 rounded-lg object-cover" />
                            ) : (
                                <div className="flex size-16 items-center justify-center rounded-lg bg-bg text-xs text-muted">Logo</div>
                            )}
                            <Field label="Logo" hint="Square, JPG, PNG or WebP, up to 2 MB." error={e.logo}>
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    onChange={(ev) => form.setData('logo', ev.target.files?.[0] ?? null)}
                                />
                            </Field>
                        </div>
                        <Field label="Team name" error={e.name}>
                            <Input value={form.data.name} onChange={(ev) => form.setData('name', ev.target.value)} />
                        </Field>
                        <Field label="About your team" hint="What clients and other pros should know. Shown on your public profile." error={e.bio}>
                            <Textarea rows={4} value={form.data.bio} onChange={(ev) => form.setData('bio', ev.target.value)} />
                        </Field>
                        <Field label="Areas you serve" hint="In plain words, e.g. “Austin and Travis County”." error={e.service_area}>
                            <Input value={form.data.service_area} onChange={(ev) => form.setData('service_area', ev.target.value)} />
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field label="Website" error={e.website}>
                                <Input type="url" value={form.data.website} onChange={(ev) => form.setData('website', ev.target.value)} />
                            </Field>
                            <Field label="Phone" error={e.phone}>
                                <Input value={form.data.phone} onChange={(ev) => form.setData('phone', ev.target.value)} />
                            </Field>
                            <Field label="Founded" error={e.founded_year}>
                                <Input
                                    type="number"
                                    value={form.data.founded_year}
                                    onChange={(ev) => form.setData('founded_year', ev.target.value)}
                                />
                            </Field>
                        </div>
                        <Field
                            label="Intro video"
                            hint="A YouTube, Vimeo or Loom link. It plays on your public profile; a 1–2 minute hello works best."
                            error={e.intro_video}
                        >
                            <Input
                                type="url"
                                placeholder="https://www.youtube.com/watch?v=…"
                                value={form.data.intro_video}
                                onChange={(ev) => form.setData('intro_video', ev.target.value)}
                            />
                        </Field>
                        <p className="text-sm font-medium">Social links (shown on your public profile)</p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {socials.map((k) => (
                                <Field key={k} label={socialLabel[k] ?? k} error={e[`social.${k}`]}>
                                    <Input
                                        type="url"
                                        placeholder="https://"
                                        value={form.data.social[k] ?? ''}
                                        onChange={(ev) => form.setData('social', { ...form.data.social, [k]: ev.target.value })}
                                    />
                                </Field>
                            ))}
                        </div>
                        {canEdit && (
                            <Button loading={form.processing} onClick={() => form.post('/app/team', { forceFormData: true, preserveScroll: true })}>
                                Save profile
                            </Button>
                        )}
                    </fieldset>
                    {!canEdit && <p className="text-sm text-muted">Only the team leader and assistants can edit the profile.</p>}
                </Card>
                <div className="space-y-6">
                    <Card className="p-6">
                        <div className="flex items-center gap-2">
                            <h2 className="font-semibold">Members</h2>
                            {canEdit && members.length > 1 && (
                                <Link href="/app/team/performance" className="text-sm font-medium text-primary hover:underline">
                                    See how each member is doing
                                </Link>
                            )}
                            {canEdit && (
                                <Link href="/app/team/report" className="text-sm font-medium text-primary hover:underline">
                                    Team report
                                </Link>
                            )}
                            {teamTrained && (
                                <Badge tone="success" className="ml-auto">
                                    Network trained
                                </Badge>
                            )}
                        </div>
                        <ul className="mt-3 divide-y divide-line">
                            {members.map((m) => (
                                <li key={m.id} className="flex items-center gap-3 py-3 text-sm">
                                    {m.photo ? (
                                        <img src={m.photo} alt="" className="size-9 rounded-full object-cover" />
                                    ) : (
                                        <span
                                            className="inline-flex size-9 items-center justify-center rounded-full bg-bg text-xs font-semibold text-muted"
                                            aria-hidden
                                        >
                                            {m.name
                                                .split(/\s+/)
                                                .slice(0, 2)
                                                .map((w) => w[0])
                                                .join('')}
                                        </span>
                                    )}
                                    <div className="min-w-0 flex-1">
                                        <div className="font-medium">{m.name}</div>
                                        <div className="truncate text-muted">{m.title || m.email}</div>
                                        {(canEdit || m.email === auth.user?.email) && (
                                            <button
                                                type="button"
                                                className="text-xs font-medium text-primary hover:underline"
                                                onClick={() => setEditing(editing === m.id ? null : m.id)}
                                            >
                                                {editing === m.id ? 'Close' : 'Edit profile card'}
                                            </button>
                                        )}
                                        {editing === m.id && <MemberCard member={m} onDone={() => setEditing(null)} />}
                                    </div>
                                    <Badge tone={m.role === 'leader' ? 'sender' : 'neutral'}>{roles[m.role]}</Badge>
                                    {m.trained ? (
                                        <Badge tone="success">Trained</Badge>
                                    ) : canManage ? (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => router.post(`/app/team/members/${m.id}/remind-training`, {}, { preserveScroll: true })}
                                        >
                                            Remind
                                        </Button>
                                    ) : (
                                        <Badge tone="warning">Training to do</Badge>
                                    )}
                                    {canManage && m.role !== 'leader' && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Remove ${m.name}`}
                                            onClick={() => router.delete(`/app/team/members/${m.id}`, { preserveScroll: true })}
                                        >
                                            <Trash2 />
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Card>
                    {(canManage || canInvite) && (
                        <Card className="space-y-3 p-6">
                            <h2 className="font-semibold">Invite to your team</h2>
                            <Field label="Email" error={invite.errors.email}>
                                <Input type="email" value={invite.data.email} onChange={(ev) => invite.setData('email', ev.target.value)} />
                            </Field>
                            {canManage ? (
                                <Field
                                    label="Role"
                                    hint="Assistants can edit the profile, help with referrals and invite members; members work referrals."
                                >
                                    <Select value={invite.data.role} onChange={(ev) => invite.setData('role', ev.target.value)}>
                                        <option value="member">Member</option>
                                        <option value="assistant">Assistant</option>
                                    </Select>
                                </Field>
                            ) : (
                                <p className="text-sm text-muted">You can invite members. Only your team leader can add assistants.</p>
                            )}
                            <Button
                                variant="secondary"
                                loading={invite.processing}
                                onClick={() => invite.post('/app/team/invites', { preserveScroll: true, onSuccess: () => invite.reset('email') })}
                            >
                                <UserPlus /> Send invitation
                            </Button>
                            {invites.length > 0 && (
                                <ul className="mt-2 space-y-2 border-t border-line pt-3 text-sm">
                                    {invites.map((i) => (
                                        <li key={i.id} className="flex items-center gap-2">
                                            <span className="flex-1 truncate">{i.email}</span>
                                            <Badge>{roles[i.role]}</Badge>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => router.delete(`/app/team/invites/${i.id}`, { preserveScroll: true })}
                                            >
                                                Cancel
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    )}
                </div>
                {canEdit && (
                    <Card className="mt-6 max-w-5xl space-y-3 p-6">
                        <h2 className="font-semibold">Specialties and languages</h2>
                        <p className="text-sm text-muted">Shown on your profile and in the member directory.</p>
                        {(
                            [
                                ['specialties', specialtyOptions, specialties],
                                ['languages', languageOptions, languages],
                            ] as [string, string[], string[]][]
                        ).map(([key, opts, chosen]) => (
                            <div key={key} className="flex flex-wrap gap-1.5" role="group" aria-label={key}>
                                {opts.map((o) => (
                                    <button
                                        key={o}
                                        aria-pressed={chosen.includes(o)}
                                        className={`h-8 rounded-full border px-3 text-xs ${chosen.includes(o) ? 'border-primary bg-primary/10 text-primary' : 'border-line'}`}
                                        onClick={() =>
                                            router.post(
                                                '/app/team',
                                                { name: team.name, [key]: chosen.includes(o) ? chosen.filter((c) => c !== o) : [...chosen, o] },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {o}
                                    </button>
                                ))}
                            </div>
                        ))}
                    </Card>
                )}
                {canEdit && (
                    <Card className="mt-6 max-w-5xl p-6">
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={showDealValue}
                                onChange={(e) =>
                                    router.post('/app/team', { name: team.name, show_deal_value: e.target.checked }, { preserveScroll: true })
                                }
                            />{' '}
                            Show the total value of our closed referrals on our profile
                        </label>
                        <label className="mt-3 flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={socialOk}
                                onChange={(e) => router.post('/app/team', { name: team.name, social_ok: e.target.checked }, { preserveScroll: true })}
                            />{' '}
                            Team to Team Referrals may name our team in its public celebration posts (Facebook, Instagram, YouTube)
                        </label>
                    </Card>
                )}
                {canEdit && <GoogleCard google={google} teamName={team.name} />}
                <LeadSharingCard sharing={sharing} canManage={canManage} />
                {members.length > 1 && <RoutingCard routing={routing} options={routingOptions} members={members} canManage={canManage} />}
                {canEdit && (
                    <Card id="quick-replies" className="mt-6 max-w-5xl space-y-3 p-6">
                        <h2 className="font-semibold">Quick replies</h2>
                        <p className="text-sm text-muted">One-tap phrases for referral messages, one per line (up to 10).</p>
                        <Textarea rows={5} defaultValue={quickReplies.join('\n')} id="qr" aria-label="Quick replies" />
                        <Button
                            variant="secondary"
                            size="sm"
                            onClick={() =>
                                router.post(
                                    '/app/team/quick-replies',
                                    { replies: (document.getElementById('qr') as HTMLTextAreaElement).value.split('\n') },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Save quick replies
                        </Button>
                    </Card>
                )}
            </div>
        </PortalLayout>
    );
}

const SHARING = [
    {
        mode: 'everyone',
        title: 'Open to everyone (first to accept)',
        tip: 'Everyone in the team is told about each new referral. Whoever accepts first gets it. If nobody has accepted in the time below, you are told and can accept it or assign it.',
    },
    {
        mode: 'turns',
        title: 'Take turns (round robin)',
        tip: 'Each new referral goes to one person at a time, in order: the next referral starts with the next person. They have the time below to accept, then it moves on. After everyone has had a turn it is open to the whole team and you are told.',
    },
    {
        mode: 'leader',
        title: 'Leader assigns',
        tip: 'Only you (and assistants) are told about new referrals. You accept each one or assign it to a teammate. Members never see referrals you haven’t given them.',
    },
] as const;

const WINDOWS: [number, string][] = [
    [15, '15 minutes'],
    [30, '30 minutes'],
    [60, '1 hour'],
    [120, '2 hours'],
    [180, '3 hours'],
    [240, '4 hours'],
    [360, '6 hours'],
    [480, '8 hours'],
    [720, '12 hours'],
];

/** How new referrals are shared in the team (one mode at a time), and how long members have to accept. Leader only edits. */
function LeadSharingCard({ sharing, canManage }: { sharing: { mode: string; minutes: number | null }; canManage: boolean }) {
    const form = useForm({ mode: sharing.mode, minutes: sharing.minutes as number | null });
    return (
        <Card id="sharing" className="mt-6 max-w-5xl space-y-4 p-6">
            <div>
                <h2 className="font-semibold">How new referrals are shared</h2>
                <p className="text-sm text-muted">
                    One way at a time. {canManage ? 'Only you, the leader, can change it.' : 'Your team leader sets this.'}
                </p>
            </div>
            <fieldset className="grid gap-3" disabled={!canManage}>
                <legend className="sr-only">How new referrals are shared</legend>
                {SHARING.map((s) => (
                    <label
                        key={s.mode}
                        className={cn(
                            'flex cursor-pointer items-start gap-3 rounded-lg border p-4 text-sm',
                            form.data.mode === s.mode ? 'border-primary bg-cobalt-50/60 dark:bg-cobalt-500/10' : 'border-line',
                        )}
                    >
                        <input
                            type="radio"
                            name="sharing"
                            className="mt-1"
                            checked={form.data.mode === s.mode}
                            onChange={() => form.setData('mode', s.mode)}
                        />
                        <span>
                            <span className="block font-semibold">{s.title}</span>
                            <span className="mt-1 block text-muted">{s.tip}</span>
                        </span>
                    </label>
                ))}
            </fieldset>
            {form.data.mode !== 'leader' && (
                <Field label={form.data.mode === 'turns' ? 'Time each person has on their turn' : 'Time members have to accept before you’re told'}>
                    <Select
                        value={form.data.minutes ?? ''}
                        disabled={!canManage}
                        onChange={(e) => form.setData('minutes', e.target.value ? Number(e.target.value) : null)}
                    >
                        <option value="">Default: 1 hour</option>
                        {WINDOWS.map(([m, label]) => (
                            <option key={m} value={m}>
                                {label}
                            </option>
                        ))}
                    </Select>
                </Field>
            )}
            {canManage && (
                <Button onClick={() => form.post('/app/team/sharing', { preserveScroll: true })} loading={form.processing}>
                    Save
                </Button>
            )}
        </Card>
    );
}

/** One member's card in "Meet the team" on the public profile: title, short bio, photo, and whether to show it. */
function MemberCard({ member, onDone }: { member: Member; onDone: () => void }) {
    const f = useForm<{ title: string; bio: string; on_profile: boolean; photo: File | null; remove_photo: boolean }>({
        title: member.title ?? '',
        bio: member.bio ?? '',
        on_profile: member.onProfile ?? true,
        photo: null,
        remove_photo: false,
    });
    return (
        <div className="mt-2 space-y-2 rounded-lg border border-line p-3">
            <Field label="Title" hint="e.g. Buyer’s agent, Listing specialist" error={f.errors.title}>
                <Input value={f.data.title} maxLength={80} onChange={(e) => f.setData('title', e.target.value)} />
            </Field>
            <Field label="Short bio" error={f.errors.bio}>
                <Textarea rows={3} maxLength={600} value={f.data.bio} onChange={(e) => f.setData('bio', e.target.value)} />
            </Field>
            <Field label="Photo" hint="Square, JPG, PNG or WebP, up to 2 MB." error={f.errors.photo}>
                <input type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => f.setData('photo', e.target.files?.[0] ?? null)} />
            </Field>
            {member.photo && (
                <label className="flex items-center gap-2 text-xs">
                    <input type="checkbox" checked={f.data.remove_photo} onChange={(e) => f.setData('remove_photo', e.target.checked)} /> Remove the
                    photo
                </label>
            )}
            <label className="flex items-center gap-2 text-xs">
                <input type="checkbox" checked={f.data.on_profile} onChange={(e) => f.setData('on_profile', e.target.checked)} /> Show in “Meet the
                team” on our public profile
            </label>
            <Button
                size="sm"
                loading={f.processing}
                onClick={() => f.post(`/app/team/members/${member.id}/profile`, { forceFormData: true, preserveScroll: true, onSuccess: onDone })}
            >
                Save card
            </Button>
        </div>
    );
}

type Routing = { rules: { member: string; seats: number[]; types: string[] }[]; fallback: string | null };

/**
 * Routing rules on top of the sharing mode: referrals for chosen cities, or of a chosen type, go to one member first;
 * the fallback member gets anything nobody accepted on their offer. Leader only.
 */
function RoutingCard({
    routing,
    options,
    members,
    canManage,
}: {
    routing: Routing;
    options: NonNullable<Props['routingOptions']>;
    members: Member[];
    canManage: boolean;
}) {
    const f = useForm<Routing>(routing);
    const errors = f.errors as Record<string, string>;
    const setRule = (i: number, patch: Partial<Routing['rules'][number]>) =>
        f.setData(
            'rules',
            f.data.rules.map((r, j) => (j === i ? { ...r, ...patch } : r)),
        );
    const toggle = <T,>(list: T[], v: T) => (list.includes(v) ? list.filter((x) => x !== v) : [...list, v]);
    return (
        <Card id="routing" className="mt-6 max-w-5xl space-y-4 p-6">
            <div>
                <h2 className="font-semibold">Routing rules</h2>
                <p className="text-sm text-muted">
                    Send referrals for a city, or of a type, to one person first. They have the members’ time above to accept; then the fallback
                    person gets it, then it’s shared the usual way. You and assistants can always accept or assign.
                </p>
            </div>
            <fieldset disabled={!canManage} className="space-y-3">
                {f.data.rules.map((r, i) => (
                    <div key={i} className="space-y-3 rounded-lg border border-line p-4 text-sm" data-testid="routing-rule">
                        <div className="flex flex-wrap items-end gap-3">
                            <Field label="Send to" error={errors[`rules.${i}.member`]}>
                                <Select value={r.member} onChange={(e) => setRule(i, { member: e.target.value })}>
                                    {members.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    f.setData(
                                        'rules',
                                        f.data.rules.filter((_, j) => j !== i),
                                    )
                                }
                            >
                                Remove rule
                            </Button>
                        </div>
                        {options.areas.length > 1 && (
                            <div>
                                <p className="font-medium">When the client is in</p>
                                <div className="mt-1 flex flex-wrap gap-3">
                                    {options.areas.map((a) => (
                                        <label key={a.id} className="flex items-center gap-1.5">
                                            <input
                                                type="checkbox"
                                                checked={r.seats.includes(a.id)}
                                                onChange={() => setRule(i, { seats: toggle(r.seats, a.id) })}
                                            />
                                            {a.name}
                                        </label>
                                    ))}
                                </div>
                            </div>
                        )}
                        {options.types.map((t) => (
                            <div key={t.key}>
                                <p className="font-medium">{t.label}</p>
                                <div className="mt-1 flex flex-wrap gap-3">
                                    {t.options.map((o) => (
                                        <label key={o} className="flex items-center gap-1.5">
                                            <input
                                                type="checkbox"
                                                checked={r.types.includes(`${t.key}=${o}`)}
                                                onChange={() => setRule(i, { types: toggle(r.types, `${t.key}=${o}`) })}
                                            />
                                            {o}
                                        </label>
                                    ))}
                                </div>
                            </div>
                        ))}
                        {errors[`rules.${i}.seats`] && <p className="text-danger">{errors[`rules.${i}.seats`]}</p>}
                    </div>
                ))}
                <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => f.setData('rules', [...f.data.rules, { member: members[0]?.id ?? '', seats: [], types: [] }])}
                >
                    Add a rule
                </Button>
                <Field
                    label="Fallback person"
                    hint="Gets a referral nobody accepted on their offer, before it’s shared the usual way."
                    error={errors.fallback}
                >
                    <Select value={f.data.fallback ?? ''} onChange={(e) => f.setData('fallback', e.target.value || null)}>
                        <option value="">No fallback</option>
                        {members.map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.name}
                            </option>
                        ))}
                    </Select>
                </Field>
            </fieldset>
            {canManage && (
                <Button onClick={() => f.post('/app/team/routing', { preserveScroll: true })} loading={f.processing}>
                    Save routing
                </Button>
            )}
        </Card>
    );
}

type Place = { id: string; name: string; address: string };

/** Link the team's Google Business Profile so its rating and recent reviews show on the public profile. */
function GoogleCard({ google, teamName }: { google: NonNullable<Props['google']>; teamName: string }) {
    const [q, setQ] = useState(teamName);
    const [places, setPlaces] = useState<Place[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [manual, setManual] = useState(google.placeId ?? '');
    const save = (placeId: string | null) => router.post('/app/team', { name: teamName, google_place_id: placeId }, { preserveScroll: true });
    const search = async () => {
        setBusy(true);
        try {
            const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
            const r = await fetch('/app/team/google/search', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
                body: JSON.stringify({ q }),
            });
            setPlaces(r.ok ? ((await r.json()) as { places: Place[] }).places : []);
        } finally {
            setBusy(false);
        }
    };
    return (
        <Card id="google" className="mt-6 max-w-5xl space-y-3 p-6">
            <h2 className="font-semibold">Google reviews</h2>
            <p className="text-sm text-muted">
                Link your Google Business Profile and your Google rating and recent reviews show on your public profile (refreshed daily), with a link
                to all your reviews on Google.
            </p>
            {google.placeId ? (
                <div className="flex flex-wrap items-center gap-3 rounded-lg border border-line p-3 text-sm">
                    <Star className="size-4 text-warning" aria-hidden />
                    <span className="flex-1">
                        Linked
                        {google.rating ? ` · ${google.rating} ★ from ${google.count} Google reviews` : ''}
                        {google.url && (
                            <>
                                {' · '}
                                <a href={google.url} target="_blank" rel="noopener noreferrer" className="font-medium text-primary">
                                    See on Google
                                </a>
                            </>
                        )}
                    </span>
                    <Button variant="ghost" size="sm" onClick={() => save(null)}>
                        Unlink
                    </Button>
                </div>
            ) : null}
            {google.ready ? (
                <div className="space-y-2">
                    <div className="flex gap-2">
                        <Input
                            aria-label="Business name and town"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Business name and town"
                        />
                        <Button variant="secondary" loading={busy} onClick={search}>
                            <Search /> Find
                        </Button>
                    </div>
                    {places && places.length === 0 && (
                        <p className="text-sm text-muted">Nothing found. Try your business name exactly as on Google, plus your town.</p>
                    )}
                    {places?.map((p) => (
                        <div key={p.id} className="flex items-center gap-3 rounded-lg border border-line p-3 text-sm">
                            <span className="flex-1">
                                <span className="font-medium">{p.name}</span> <span className="text-muted">· {p.address}</span>
                            </span>
                            <Button size="sm" onClick={() => save(p.id)}>
                                This is us
                            </Button>
                        </div>
                    ))}
                </div>
            ) : (
                <div className="flex flex-wrap items-end gap-2">
                    <Field label="Google Place ID" hint="Find it with Google’s Place ID Finder (search “Place ID finder”), then paste it here.">
                        <Input value={manual} onChange={(e) => setManual(e.target.value)} placeholder="ChIJ…" />
                    </Field>
                    <Button variant="secondary" onClick={() => save(manual.trim() || null)}>
                        Save
                    </Button>
                </div>
            )}
        </Card>
    );
}
