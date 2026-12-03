import { router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, CircleDashed } from 'lucide-react';
import { useState } from 'react';
import { PostShell, type Post } from '@/components/social/PostCard';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/field';
import { AdminLayout } from '@/layouts/AdminLayout';
import { statusMessage } from '@/lib/status';
import type { Seo } from '@/types/seo';

type Account = { connected: boolean; name: string | null };
type Props = {
    posts: Post[];
    counts: Record<string, number>;
    statuses: Record<string, string>;
    filter: string;
    accounts: { facebook: Account; instagram: Account; youtube: Account };
    settings: {
        paused: boolean;
        dailyCap: number;
        gapMinutes: number;
        metaAppId: string | null;
        metaSecret: string | null;
        pageWanted: string | null;
        googleClientId: string | null;
        googleSecret: string | null;
        googleFromCalendar: boolean;
        metaReady: boolean;
        googleReady: boolean;
    };
    redirects: { meta: string; youtube: string };
    status?: string;
    seo: Seo;
};

function Connection({ label, a, hint }: { label: string; a: Account; hint?: string }) {
    return (
        <li className="flex items-center gap-2 text-sm">
            {a.connected ? <CheckCircle2 className="size-4 text-success" aria-hidden /> : <CircleDashed className="size-4 text-muted" aria-hidden />}
            <span className="font-medium">{label}</span>
            <span className="text-muted">{a.connected ? (a.name ?? 'Connected') : (hint ?? 'Not connected')}</span>
        </li>
    );
}

function Actions({ post }: { post: Post }) {
    const [reason, setReason] = useState('');
    const act = (a: string) => router.post(`/admin/social/posts/${post.id}/${a}`, { reason }, { preserveScroll: true });
    return (
        <div className="flex flex-wrap items-center gap-2">
            {(post.status === 'approved' || post.status === 'draft') && (
                <Button size="sm" variant="secondary" onClick={() => act('pause')}>
                    Pause
                </Button>
            )}
            {post.status === 'paused' && (
                <Button size="sm" variant="secondary" onClick={() => act('resume')}>
                    Resume
                </Button>
            )}
            {post.status === 'failed' && (
                <Button size="sm" variant="secondary" onClick={() => act('retry')}>
                    Try again
                </Button>
            )}
            {['draft', 'approved', 'paused', 'published', 'failed'].includes(post.status) && (
                <>
                    <Input
                        aria-label="Reason for pulling"
                        placeholder="Reason (optional)"
                        className="h-9 w-56"
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                    />
                    <Button size="sm" variant="danger" onClick={() => act('pull')}>
                        {post.status === 'published' ? 'Pull and take down' : 'Pull'}
                    </Button>
                </>
            )}
        </div>
    );
}

/** Admin → Social media: connect the platform's pages, set the pace, and control any post. */
export default function SocialAdmin({ posts, counts, statuses, filter, accounts, settings, redirects, status, seo }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const f = useForm({
        paused: settings.paused,
        daily_cap: settings.dailyCap,
        gap_minutes: settings.gapMinutes,
        meta_app_id: settings.metaAppId ?? '',
        meta_app_secret: '',
        page_wanted: settings.pageWanted ?? '',
        google_client_id: settings.googleClientId ?? '',
        google_client_secret: '',
    });
    return (
        <AdminLayout title="Social media">
            <SeoHead seo={seo} />
            <div className="max-w-6xl space-y-5">
                {status && <Alert tone="success">{statusMessage(status)}</Alert>}
                {errors.connect && <Alert tone="danger">{errors.connect}</Alert>}
                {errors.post && <Alert tone="danger">{errors.post}</Alert>}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card className="space-y-3 p-5">
                        <h2 className="font-semibold">Accounts</h2>
                        <ul className="space-y-1.5">
                            <Connection label="Facebook Page" a={accounts.facebook} />
                            <Connection
                                label="Instagram"
                                a={accounts.instagram}
                                hint={accounts.facebook.connected ? 'No Instagram professional account is linked to the Page' : undefined}
                            />
                            <Connection label="YouTube" a={accounts.youtube} />
                        </ul>
                        <div className="flex flex-wrap gap-2">
                            {settings.metaReady ? (
                                <a
                                    href="/admin/social/connect/meta"
                                    className="inline-flex h-9 items-center rounded-md bg-primary px-3 text-sm font-semibold text-on-primary"
                                >
                                    {accounts.facebook.connected ? 'Reconnect Facebook and Instagram' : 'Connect Facebook and Instagram'}
                                </a>
                            ) : (
                                <span className="text-sm text-muted">Add the Meta app keys below to connect Facebook and Instagram.</span>
                            )}
                            {settings.googleReady ? (
                                <a
                                    href="/admin/social/connect/youtube"
                                    className="inline-flex h-9 items-center rounded-md bg-primary px-3 text-sm font-semibold text-on-primary"
                                >
                                    {accounts.youtube.connected ? 'Reconnect YouTube' : 'Connect YouTube'}
                                </a>
                            ) : (
                                <span className="text-sm text-muted">Add the Google client keys below to connect YouTube.</span>
                            )}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {accounts.facebook.connected && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.post('/admin/social/disconnect/meta', {}, { preserveScroll: true })}
                                >
                                    Disconnect Facebook and Instagram
                                </Button>
                            )}
                            {accounts.youtube.connected && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.post('/admin/social/disconnect/youtube', {}, { preserveScroll: true })}
                                >
                                    Disconnect YouTube
                                </Button>
                            )}
                        </div>
                        <details className="text-sm text-muted">
                            <summary className="cursor-pointer font-medium text-ink">Setup steps</summary>
                            <ol className="mt-2 list-decimal space-y-1 pl-5">
                                <li>
                                    Meta: create an app at developers.facebook.com (type Business), add Facebook Login, and add this redirect address:{' '}
                                    <code className="break-all">{redirects.meta}</code>. Request the permissions pages_manage_posts,
                                    pages_read_engagement, pages_show_list, instagram_basic, instagram_content_publish and business_management (App
                                    Review).
                                </li>
                                <li>Link the Instagram professional account to the Facebook Page (in the Page’s settings).</li>
                                <li>
                                    Google: in Google Cloud, turn on the YouTube Data API v3, and add this redirect address to the OAuth client:{' '}
                                    <code className="break-all">{redirects.youtube}</code>. Publishing the consent screen needs Google’s verification
                                    for the youtube.upload scope.
                                </li>
                                <li>Paste the keys below, save, then press Connect and sign in with the account that manages the pages.</li>
                            </ol>
                        </details>
                    </Card>

                    <Card className="p-5">
                        <form
                            className="space-y-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                f.put('/admin/social/settings', { preserveScroll: true });
                            }}
                        >
                            <h2 className="font-semibold">Pace and keys</h2>
                            <label className="flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={f.data.paused} onChange={(e) => f.setData('paused', e.target.checked)} />
                                Pause all posting (approved posts wait)
                            </label>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field label="Posts a day, per platform" error={f.errors.daily_cap}>
                                    <Input
                                        type="number"
                                        min={1}
                                        max={20}
                                        value={f.data.daily_cap}
                                        onChange={(e) => f.setData('daily_cap', Number(e.target.value))}
                                    />
                                </Field>
                                <Field label="Minutes between posts" error={f.errors.gap_minutes}>
                                    <Input
                                        type="number"
                                        min={0}
                                        max={1440}
                                        value={f.data.gap_minutes}
                                        onChange={(e) => f.setData('gap_minutes', Number(e.target.value))}
                                    />
                                </Field>
                                <Field label="Meta app ID" error={f.errors.meta_app_id}>
                                    <Input value={f.data.meta_app_id} onChange={(e) => f.setData('meta_app_id', e.target.value)} />
                                </Field>
                                <Field
                                    label="Meta app secret"
                                    hint={settings.metaSecret ? `Saved ${settings.metaSecret}. Leave blank to keep.` : undefined}
                                    error={f.errors.meta_app_secret}
                                >
                                    <Input
                                        type="password"
                                        autoComplete="off"
                                        value={f.data.meta_app_secret}
                                        onChange={(e) => f.setData('meta_app_secret', e.target.value)}
                                    />
                                </Field>
                                <Field
                                    label="Facebook Page ID (optional)"
                                    hint="If you manage several Pages, which one to post on."
                                    error={f.errors.page_wanted}
                                >
                                    <Input value={f.data.page_wanted} onChange={(e) => f.setData('page_wanted', e.target.value)} />
                                </Field>
                                <div />
                                <Field
                                    label="Google client ID"
                                    hint={settings.googleFromCalendar ? 'Blank: the Google client from Integrations is used.' : undefined}
                                    error={f.errors.google_client_id}
                                >
                                    <Input value={f.data.google_client_id} onChange={(e) => f.setData('google_client_id', e.target.value)} />
                                </Field>
                                <Field
                                    label="Google client secret"
                                    hint={settings.googleSecret ? `Saved ${settings.googleSecret}. Leave blank to keep.` : undefined}
                                    error={f.errors.google_client_secret}
                                >
                                    <Input
                                        type="password"
                                        autoComplete="off"
                                        value={f.data.google_client_secret}
                                        onChange={(e) => f.setData('google_client_secret', e.target.value)}
                                    />
                                </Field>
                            </div>
                            <Button type="submit" loading={f.processing}>
                                Save
                            </Button>
                        </form>
                    </Card>
                </div>

                <Card className="flex flex-wrap items-center gap-2 p-3 text-sm">
                    {[['', 'All'], ...Object.entries(statuses)].map(([k, l]) => (
                        <button
                            key={k}
                            onClick={() => router.get('/admin/social', k ? { status: k } : {}, { preserveScroll: true })}
                            className={`rounded-full px-3 py-1 ${filter === k ? 'bg-primary text-on-primary' : 'border border-line'}`}
                        >
                            {k ? l : 'All'}
                            {k && counts[k] ? ` (${counts[k]})` : ''}
                        </button>
                    ))}
                    <Button
                        size="sm"
                        variant="secondary"
                        className="ml-auto"
                        onClick={() => router.post('/admin/social/draft-now', {}, { preserveScroll: true })}
                    >
                        Draft posts now
                    </Button>
                </Card>

                {posts.length === 0 && <Card className="p-4 text-sm text-muted">No posts here yet.</Card>}
                {posts.map((p) => (
                    <PostShell key={p.id} post={p} statuses={statuses}>
                        <p className="line-clamp-4 text-sm whitespace-pre-line text-muted">{p.caption}</p>
                        <Actions post={p} />
                    </PostShell>
                ))}
            </div>
        </AdminLayout>
    );
}
