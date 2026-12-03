import { ExternalLink } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';

export type Target = { platform: string; label: string; status: string; url: string | null; error: string | null; attempts: number };
export type Post = {
    id: string;
    kind: string;
    kindLabel: string;
    period: string;
    headline: string;
    caption: string;
    status: string;
    note: string | null;
    ready: boolean;
    media: { square: string | null; portrait: string | null; story: string | null; reel: string | null };
    teams: { name: string; place: string; value: number; unit: string }[];
    created: string;
    approvedAt: string | null;
    publishedAt: string | null;
    targets: Target[];
    group?: string;
    groupSlug?: string;
};

export const STATUS_TONE: Record<string, BadgeTone> = {
    draft: 'warning',
    approved: 'info',
    paused: 'neutral',
    published: 'success',
    failed: 'danger',
    rejected: 'neutral',
    pulled: 'neutral',
    expired: 'neutral',
};

const VIEWS = [
    { key: 'square', label: 'Facebook' },
    { key: 'portrait', label: 'Instagram' },
    { key: 'reel', label: 'Reel' },
    { key: 'story', label: 'Story' },
] as const;

/** The post's artwork in each format, switchable; the reel plays inline. */
export function Preview({ post }: { post: Post }) {
    const views = VIEWS.filter((v) => post.media[v.key]);
    const [view, setView] = useState<(typeof VIEWS)[number]['key']>(views[0]?.key ?? 'square');
    if (!post.ready) {
        return (
            <div className="flex aspect-square w-full items-center justify-center rounded-xl border border-dashed border-line bg-bg p-6 text-center text-sm text-muted">
                Making the images and reel… this takes about a minute.
            </div>
        );
    }
    const src = post.media[view];
    return (
        <div className="space-y-2">
            <div role="tablist" aria-label="Format" className="flex flex-wrap gap-1">
                {views.map((v) => (
                    <button
                        key={v.key}
                        role="tab"
                        aria-selected={view === v.key}
                        onClick={() => setView(v.key)}
                        className={cn(
                            'rounded-full px-3 py-1 text-xs font-semibold',
                            view === v.key ? 'bg-primary text-on-primary' : 'border border-line bg-surface text-muted hover:text-ink',
                        )}
                    >
                        {v.label}
                    </button>
                ))}
            </div>
            <div className="flex justify-center overflow-hidden rounded-xl bg-navy-900">
                {view === 'reel' && src ? (
                    <video key={src} src={src} controls playsInline muted loop autoPlay className="max-h-[32rem] w-auto" aria-label="Reel preview" />
                ) : (
                    src && (
                        <img
                            src={src}
                            alt={`${post.kindLabel}, ${post.period}`}
                            className={cn('w-auto', view === 'story' ? 'max-h-[32rem]' : 'max-h-[28rem]')}
                            loading="lazy"
                        />
                    )
                )}
            </div>
            {src && (
                <a href={src} download className="inline-block text-xs font-medium text-primary hover:underline">
                    Download this format
                </a>
            )}
        </div>
    );
}

export function Targets({ targets }: { targets: Target[] }) {
    if (targets.length === 0) return null;
    return (
        <ul className="flex flex-wrap gap-2 text-xs">
            {targets.map((t) => (
                <li key={t.platform} className="flex items-center gap-1 rounded-full border border-line px-2.5 py-1" title={t.error ?? undefined}>
                    <span className="font-medium">{t.label}</span>
                    <span className={cn(t.status === 'published' ? 'text-success' : t.status === 'failed' ? 'text-danger' : 'text-muted')}>
                        {t.status === 'pending' ? (t.attempts > 0 ? `retrying (${t.attempts}/3)` : 'queued') : t.status}
                    </span>
                    {t.url && (
                        <a href={t.url} target="_blank" rel="noopener noreferrer" aria-label={`Open on ${t.label}`} className="text-primary">
                            <ExternalLink className="size-3" />
                        </a>
                    )}
                </li>
            ))}
        </ul>
    );
}

export function PostShell({ post, statuses, children }: { post: Post; statuses: Record<string, string>; children: ReactNode }) {
    return (
        <Card className="grid gap-5 p-4 md:grid-cols-[minmax(0,22rem)_1fr] md:p-5">
            <Preview post={post} />
            <div className="min-w-0 space-y-3">
                <div className="flex flex-wrap items-center gap-2">
                    <h2 className="font-semibold">
                        {post.kindLabel} · {post.period}
                    </h2>
                    <Badge tone={STATUS_TONE[post.status] ?? 'neutral'}>{statuses[post.status] ?? post.status}</Badge>
                    {post.group && <span className="text-sm text-muted">{post.group}</span>}
                </div>
                {post.teams.length > 0 && (
                    <ol className="space-y-0.5 text-sm">
                        {post.teams.map((t, i) => (
                            <li key={i}>
                                <span className="font-medium">
                                    {i + 1}. {t.name}
                                </span>
                                {t.place && <span className="text-muted"> · {t.place}</span>}
                                <span className="text-muted tabular">
                                    {' '}
                                    · {t.value} {t.unit}
                                </span>
                            </li>
                        ))}
                    </ol>
                )}
                {post.note && <p className="text-sm text-muted">{post.note}</p>}
                {children}
                <Targets targets={post.targets} />
                <p className="text-xs text-muted">
                    Drafted {post.created}
                    {post.approvedAt && ` · approved ${post.approvedAt}`}
                    {post.publishedAt && ` · published ${post.publishedAt}`}
                </p>
            </div>
        </Card>
    );
}
