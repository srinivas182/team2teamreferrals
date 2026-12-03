import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PostShell, type Post } from '@/components/social/PostCard';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Textarea } from '@/components/ui/field';
import { PortalLayout } from '@/layouts/PortalLayout';
import { statusMessage } from '@/lib/status';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type Props = {
    group: { slug: string; name: string; eligible: boolean };
    posts: Post[];
    statuses: Record<string, string>;
    accounts: Record<string, { connected: boolean; name: string | null }>;
    status?: string;
    seo: Seo;
};

function Draft({ post, base }: { post: Post; base: string }) {
    const [caption, setCaption] = useState(post.caption);
    const [rejecting, setRejecting] = useState(false);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    return (
        <div className="space-y-2">
            <label htmlFor={`caption-${post.id}`} className="text-sm font-medium">
                Caption
            </label>
            <Textarea id={`caption-${post.id}`} rows={8} value={caption} maxLength={2000} onChange={(e) => setCaption(e.target.value)} />
            <p className="text-xs text-muted">{caption.length} / 2000 · the same caption goes on Facebook, Instagram and YouTube.</p>
            {(errors.caption || errors.post) && <p className="text-sm text-danger">{errors.caption ?? errors.post}</p>}
            <div className="flex flex-wrap gap-2">
                <Button disabled={!post.ready || busy} onClick={() => router.post(`${base}/${post.id}/approve`, { caption }, opts)}>
                    Approve and post
                </Button>
                {caption !== post.caption && (
                    <Button variant="secondary" disabled={busy} onClick={() => router.put(`${base}/${post.id}`, { caption }, opts)}>
                        Save caption
                    </Button>
                )}
                <Button variant="ghost" disabled={busy} onClick={() => setRejecting(!rejecting)}>
                    Reject
                </Button>
            </div>
            {rejecting && (
                <div className="space-y-2 rounded-md border border-line p-3">
                    <label htmlFor={`reason-${post.id}`} className="text-sm">
                        Reason (optional, for your records)
                    </label>
                    <Textarea id={`reason-${post.id}`} rows={2} value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} />
                    <Button size="sm" variant="danger" disabled={busy} onClick={() => router.post(`${base}/${post.id}/reject`, { reason }, opts)}>
                        Reject this post
                    </Button>
                </div>
            )}
        </div>
    );
}

/** A network owner's celebration posts: preview, edit the caption, approve or reject. */
export default function Social({ group, posts, statuses, accounts, status, seo }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const base = `/app/group/${group.slug}/social`;
    const waiting = posts.filter((p) => p.status === 'draft');
    const others = posts.filter((p) => p.status !== 'draft');
    const notConnected = Object.values(accounts).every((a) => !a.connected);
    return (
        <PortalLayout title={`${group.name}: social posts`} user={{ name: auth.user?.name ?? '', team: '' }}>
            <SeoHead seo={seo} />
            <div className="max-w-6xl space-y-5">
                {status && <Alert tone="success">{statusMessage(status)}</Alert>}
                <Card className="space-y-1 p-4 text-sm">
                    <p>
                        Celebration posts for your network are drafted automatically: the top referral senders and top closers each month, and
                        milestones as your network grows. Approve one and it goes out on the Team to Team Referrals pages on Facebook, Instagram and
                        YouTube Shorts.
                    </p>
                    <p className="text-muted">
                        Teams that turned off public posts are never named. Posts never show client details or referral fees. Drafts you don’t approve
                        within 14 days expire.
                    </p>
                    {notConnected && (
                        <p className="text-muted">The platform’s pages are being connected; approved posts wait in the queue until then.</p>
                    )}
                </Card>
                {!group.eligible && (
                    <Alert tone="info">
                        In this industry, rankings by referral counts aren’t posted publicly (they could look like a reward for referrals), so no
                        posts are drafted.
                    </Alert>
                )}

                <section aria-labelledby="waiting" className="space-y-3">
                    <h2 id="waiting" className="text-sm font-semibold">
                        Waiting for your approval ({waiting.length})
                    </h2>
                    {waiting.length === 0 && (
                        <Card className="p-4 text-sm text-muted">Nothing to approve right now. New posts are drafted early each month.</Card>
                    )}
                    {waiting.map((p) => (
                        <PostShell key={p.id} post={p} statuses={statuses}>
                            <Draft post={p} base={base} />
                        </PostShell>
                    ))}
                </section>

                {others.length > 0 && (
                    <section aria-labelledby="history" className="space-y-3">
                        <h2 id="history" className="text-sm font-semibold">
                            Earlier posts
                        </h2>
                        {others.map((p) => (
                            <PostShell key={p.id} post={p} statuses={statuses}>
                                <p className="text-sm whitespace-pre-line text-muted">{p.caption}</p>
                            </PostShell>
                        ))}
                    </section>
                )}
            </div>
        </PortalLayout>
    );
}
