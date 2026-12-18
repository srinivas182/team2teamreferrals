import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, ExternalLink, Globe, Link2, Phone, Star } from 'lucide-react';
import {
    Credentials,
    Ratings,
    RecordFacts,
    TrackRecord,
    type Credential,
    type Reviews,
    type TrustRecord,
} from '@/components/directory/ProfileRecord';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/field';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { Seo } from '@/types/seo';

type Props = {
    team: {
        featured?: boolean;
        name: string;
        slug: string;
        specialties: string[];
        languages: string[];
        bio: string | null;
        website: string | null;
        phone: string | null;
        serviceArea: string | null;
        foundedYear: number | null;
        logo: string | null;
    };
    cities: string[];
    groups: string[];
    video?: { provider: string; embed: string; url: string } | null;
    social?: Record<string, string>;
    people?: { name: string; role: string; title: string | null; bio: string | null; photo: string | null }[];
    google?: {
        url: string;
        rating: number | null;
        count: number;
        reviews: { author: string; authorUrl: string; stars: number; text: string; when: string }[];
    } | null;
    licenses: string[];
    serviceScore: number | null;
    record: {
        closed: number;
        rating: number | null;
        ratings: number;
        thanks: { from: string; note: string }[];
        topGiverIn: string[];
        builder: boolean;
        badges: { key: string; name: string; group: string | null }[];
        trust?: TrustRecord | null;
    };
    response: { hours: number | null; count: number };
    lastYear: { received: number; closed: number };
    reviews: Reviews;
    credentials: Credential[];
    viewer: 'guest' | 'member' | 'self';
    sendUrl: string | null;
    started: string;
    status?: string;
    seo: Seo;
};

const done: Record<string, string> = {
    'profile-lead-check-email': 'Almost there: check your email and confirm, and we’ll pass your referral on.',
    'profile-lead-confirmed': 'Thank you! Your referral has been passed on. Want referrals sent your way too? Join Team to Team Referrals.',
    'profile-lead-duplicate': 'This client was already referred to this team recently, so we didn’t send it twice.',
};

/** A team's public "refer to me" profile: who they are, their record, and a way to refer a client. */
export default function TeamPublic({
    team,
    cities,
    groups,
    video = null,
    social = {},
    people = [],
    google = null,
    licenses,
    serviceScore,
    record,
    viewer,
    sendUrl,
    started,
    status,
    seo,
    response,
    lastYear,
    reviews,
    credentials,
}: Props) {
    const form = useForm({
        referrer_name: '',
        referrer_email: '',
        referrer_business: '',
        client_name: '',
        client_phone: '',
        client_email: '',
        need: '',
        consent: false,
        website_url: '',
        started,
        // Set when the visitor came from one of the team's website widgets, so the team sees where referrals start.
        via: typeof window === 'undefined' ? '' : (new URLSearchParams(window.location.search).get('via') ?? '').replace(/[^a-z]/g, ''),
    });
    return (
        <PublicLayout>
            <SeoHead seo={seo} />
            <section className="border-b border-line bg-gradient-to-b from-cobalt-50/70 to-bg dark:from-navy-900/60">
                <div className="mx-auto max-w-4xl px-5 pt-12 pb-10 sm:px-8">
                    <div className="flex items-center gap-5">
                        {team.logo ? (
                            <img src={team.logo} alt="" className="size-20 rounded-2xl border border-line bg-surface object-cover shadow-sm" />
                        ) : (
                            <span
                                className="inline-flex size-20 shrink-0 items-center justify-center rounded-2xl bg-primary font-display text-2xl font-bold text-on-primary shadow-sm"
                                aria-hidden
                            >
                                {team.name
                                    .split(/\s+/)
                                    .slice(0, 2)
                                    .map((w) => w[0])
                                    .join('')
                                    .toUpperCase()}
                            </span>
                        )}
                        <div>
                            <h1 className="font-display text-4xl leading-tight font-bold">{team.name}</h1>
                            <p className="text-muted">
                                {groups.join(' · ')} · {cities.join(', ')}
                            </p>
                        </div>
                    </div>
                    <div className="mt-4 flex flex-wrap gap-2">
                        {team.featured && (
                            <Badge tone="warning" data-testid="featured-badge">
                                ★ Featured member
                            </Badge>
                        )}
                        {licenses.map((l) => (
                            <Badge key={l} tone="success">
                                <BadgeCheck className="size-3" aria-hidden /> {l} license verified
                            </Badge>
                        ))}
                        {record.badges.map((b) => (
                            <Badge key={b.key + (b.group ?? '')} tone="sender">
                                {b.name}
                            </Badge>
                        ))}
                        {serviceScore !== null && <Badge tone="info">Service score {serviceScore}</Badge>}
                    </div>
                    {team.bio && <p className="mt-5 max-w-3xl text-lg">{team.bio}</p>}
                    {team.specialties.length > 0 && <p className="mt-3 text-sm">Specialties: {team.specialties.join(', ')}</p>}
                    {team.languages.length > 0 && <p className="mt-1 text-sm">Languages: {team.languages.join(', ')}</p>}
                    {(team.serviceArea || team.foundedYear) && (
                        <p className="mt-3 text-sm text-muted">
                            {team.serviceArea ? `Serving ${team.serviceArea}` : ''}
                            {team.serviceArea && team.foundedYear ? ' · ' : ''}
                            {team.foundedYear ? `In business since ${team.foundedYear}` : ''}
                        </p>
                    )}
                    <div className="mt-4 flex flex-wrap gap-2">
                        {team.phone && (
                            <a
                                href={`tel:${team.phone}`}
                                className="inline-flex h-10 items-center gap-2 rounded-md border border-line bg-surface px-4 text-sm font-semibold hover:border-primary"
                            >
                                <Phone className="size-4" aria-hidden /> {team.phone}
                            </a>
                        )}
                        {team.website && (
                            <a
                                href={team.website}
                                rel="noopener noreferrer"
                                target="_blank"
                                className="inline-flex h-10 items-center gap-2 rounded-md border border-line bg-surface px-4 text-sm font-semibold hover:border-primary"
                            >
                                <Globe className="size-4" aria-hidden /> Website
                            </a>
                        )}
                        {Object.entries(social).map(([k, url]) => (
                            <a
                                key={k}
                                href={url}
                                rel="noopener noreferrer me"
                                target="_blank"
                                className="inline-flex h-10 items-center gap-2 rounded-md border border-line bg-surface px-4 text-sm font-semibold hover:border-primary"
                            >
                                <Link2 className="size-4" aria-hidden /> {SOCIAL[k] ?? k}
                            </a>
                        ))}
                    </div>
                </div>
            </section>
            <section className="mx-auto max-w-4xl px-5 py-10 sm:px-8">
                {video && (
                    <div className="mb-8 overflow-hidden rounded-xl border border-line bg-black shadow-sm" data-testid="intro-video">
                        <div className="relative aspect-video">
                            <iframe
                                src={video.embed}
                                title={`${team.name}: intro video`}
                                className="absolute inset-0 size-full"
                                loading="lazy"
                                allow="accelerometer; encrypted-media; fullscreen; picture-in-picture"
                                allowFullScreen
                                referrerPolicy="strict-origin-when-cross-origin"
                            />
                        </div>
                    </div>
                )}
                <TrackRecord trust={record.trust} rating={record.rating} ratings={record.ratings} closed={record.closed} />
                <RecordFacts response={response} lastYear={lastYear} foundedYear={team.foundedYear} />
                <Credentials items={credentials} />
                <Ratings reviews={reviews} />
                {google && <GoogleReviewsBlock google={google} />}
                {people.length > 0 && (
                    <div className="mt-10" data-testid="meet-the-team">
                        <h2 className="font-display text-2xl font-bold">Meet the team</h2>
                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            {people.map((p) => (
                                <Card key={p.name} className="flex gap-4 p-4">
                                    {p.photo ? (
                                        <img src={p.photo} alt={p.name} className="size-16 shrink-0 rounded-full object-cover" loading="lazy" />
                                    ) : (
                                        <span
                                            className="inline-flex size-16 shrink-0 items-center justify-center rounded-full bg-cobalt-50 font-display text-lg font-bold text-primary dark:bg-cobalt-500/10"
                                            aria-hidden
                                        >
                                            {p.name
                                                .split(/\s+/)
                                                .slice(0, 2)
                                                .map((w) => w[0])
                                                .join('')}
                                        </span>
                                    )}
                                    <div className="min-w-0">
                                        <h3 className="font-semibold">{p.name}</h3>
                                        <p className="text-sm text-muted">{p.title || p.role}</p>
                                        {p.bio && <p className="mt-2 text-sm">{p.bio}</p>}
                                    </div>
                                </Card>
                            ))}
                        </div>
                    </div>
                )}
                {record.thanks.map((t) => (
                    <blockquote key={t.note} className="mt-4 rounded-md bg-bg p-4 text-sm">
                        “{t.note}” <span className="text-muted">· {t.from}</span>
                    </blockquote>
                ))}

                <Card id="refer" className="mt-8 scroll-mt-20 p-6">
                    <h2 className="font-display text-xl font-bold">Refer a client to {team.name}</h2>
                    {status && done[status] && (
                        <Alert tone="success" className="mt-3">
                            {done[status]}
                        </Alert>
                    )}
                    {viewer === 'member' && sendUrl && (
                        <div className="mt-3">
                            <p className="text-sm text-muted">You’re a member: send it through the network so it’s tracked, agreed and credited.</p>
                            <Button className="mt-3" onClick={() => router.visit(sendUrl)}>
                                Send a referral
                            </Button>
                        </div>
                    )}
                    {viewer === 'self' && <p className="mt-3 text-sm text-muted">This is how others see your profile.</p>}
                    {viewer === 'guest' && status !== 'profile-lead-check-email' && (
                        <div className="mt-4 grid gap-3 sm:grid-cols-2">
                            <Field label="Your name" error={form.errors.referrer_name}>
                                <Input value={form.data.referrer_name} onChange={(e) => form.setData('referrer_name', e.target.value)} />
                            </Field>
                            <Field label="Your email" error={form.errors.referrer_email}>
                                <Input
                                    type="email"
                                    value={form.data.referrer_email}
                                    onChange={(e) => form.setData('referrer_email', e.target.value)}
                                />
                            </Field>
                            <Field label="Your business (optional)">
                                <Input value={form.data.referrer_business} onChange={(e) => form.setData('referrer_business', e.target.value)} />
                            </Field>
                            <Field label="Client’s name" error={form.errors.client_name}>
                                <Input value={form.data.client_name} onChange={(e) => form.setData('client_name', e.target.value)} />
                            </Field>
                            <Field label="Client’s phone" error={form.errors.client_phone}>
                                <Input type="tel" value={form.data.client_phone} onChange={(e) => form.setData('client_phone', e.target.value)} />
                            </Field>
                            <Field label="or client’s email" error={form.errors.client_email}>
                                <Input type="email" value={form.data.client_email} onChange={(e) => form.setData('client_email', e.target.value)} />
                            </Field>
                            <div className="sm:col-span-2">
                                <Field label="What do they need?" error={form.errors.need}>
                                    <Input value={form.data.need} onChange={(e) => form.setData('need', e.target.value)} />
                                </Field>
                            </div>
                            {/* Hidden from people; bots fill it in. */}
                            <input
                                type="text"
                                name="website_url"
                                tabIndex={-1}
                                autoComplete="off"
                                className="hidden"
                                aria-hidden
                                value={form.data.website_url}
                                onChange={(e) => form.setData('website_url', e.target.value)}
                            />
                            <label className="flex items-start gap-2 text-sm sm:col-span-2">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={form.data.consent}
                                    onChange={(e) => form.setData('consent', e.target.checked)}
                                />{' '}
                                The client agreed to be contacted by {team.name}.
                            </label>
                            {form.errors.consent && <p className="text-sm text-danger sm:col-span-2">{form.errors.consent}</p>}
                            <Button
                                className="sm:col-span-2"
                                loading={form.processing}
                                onClick={() => form.post(`/t/${team.slug}/refer`, { preserveScroll: true })}
                            >
                                Send referral
                            </Button>
                            <p className="text-xs text-muted sm:col-span-2">We’ll email you a link to confirm before anything is passed on.</p>
                        </div>
                    )}
                </Card>
            </section>
        </PublicLayout>
    );
}

const SOCIAL: Record<string, string> = {
    linkedin: 'LinkedIn',
    facebook: 'Facebook',
    instagram: 'Instagram',
    youtube: 'YouTube',
    tiktok: 'TikTok',
    x: 'X',
};

/** The team's Google rating and a few recent reviews, with Google's attribution and a link to all of them. */
function GoogleReviewsBlock({ google }: { google: NonNullable<Props['google']> }) {
    return (
        <div className="mt-10" data-testid="google-reviews">
            <div className="flex flex-wrap items-baseline gap-3">
                <h2 className="font-display text-2xl font-bold">Reviews on Google</h2>
                {google.rating !== null && (
                    <span className="inline-flex items-center gap-1 text-sm">
                        <Star className="size-4 fill-warning text-warning" aria-hidden />
                        <strong>{google.rating}</strong> <span className="text-muted">from {google.count} reviews</span>
                    </span>
                )}
                <a
                    href={google.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="ml-auto inline-flex items-center gap-1 text-sm font-medium text-primary"
                >
                    See all on Google <ExternalLink className="size-3.5" aria-hidden />
                </a>
            </div>
            {google.reviews.length > 0 && (
                <div className="mt-4 grid gap-3 sm:grid-cols-2">
                    {google.reviews.map((r, i) => (
                        <Card key={i} className="p-4 text-sm">
                            <div className="flex items-center gap-2">
                                <span aria-label={`${r.stars} out of 5 stars`} className="text-warning">
                                    {'★'.repeat(r.stars)}
                                    <span className="text-line">{'★'.repeat(5 - r.stars)}</span>
                                </span>
                                <span className="text-muted">{r.when}</span>
                            </div>
                            {r.text && <p className="mt-2 line-clamp-6">{r.text}</p>}
                            <p className="mt-2 text-xs text-muted">
                                {r.authorUrl ? (
                                    <a href={r.authorUrl} target="_blank" rel="noopener noreferrer nofollow" className="hover:underline">
                                        {r.author}
                                    </a>
                                ) : (
                                    r.author
                                )}{' '}
                                · on Google
                            </p>
                        </Card>
                    ))}
                </div>
            )}
            <p className="mt-2 text-xs text-muted">Reviews from Google. Team to Team doesn’t check or edit them.</p>
        </div>
    );
}
