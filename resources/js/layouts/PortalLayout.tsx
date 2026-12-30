import { UsabilityMount } from '@/components/usability/UsabilityMount';
import { AppBanners } from '@/components/pwa/AppBanners';
import { Link, router, usePage } from '@inertiajs/react';
import { AllyWidget } from '@/components/ally/AllyWidget';
import { TourRunner } from '@/components/tour/Tour';
import { FooterCredit } from '@/components/FooterCredit';
import { Bell, ChevronDown, Menu, Plus, Search } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Logo } from '@/components/brand/Logo';
import { ShortcutHelp } from '@/components/ShortcutHelp';
import { ThemeToggle } from '@/components/ThemeToggle';
import { CommandPalette, type CommandItem } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { AccountMenu } from '@/components/AccountMenu';
import { Toaster } from '@/components/ui/toaster';
import { TooltipProvider } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { useTeamLive } from '@/lib/realtime';
import { useShortcuts } from '@/lib/shortcuts';
import { mobileTabs, moreNav, ownerNav, portalNav, primaryNav, type NavGroup, type NavItem } from './nav';
import { Dialog, DialogContent } from '@/components/ui/dialog';
import type { SharedProps } from '@/types/auth';

type Props = { title: string; actions?: ReactNode; children: ReactNode; user?: { name: string; team: string }; isGroupOwner?: boolean };

const matches = (url: string, href: string) => (href === '/app' ? url === '/app' : url === href || url.startsWith(href + '/'));
const allHrefs = [...primaryNav, ...portalNav, ...ownerNav, ...moreNav.flatMap((g) => g.items)].map((n) => n.href);
/** The menu item for this page: the longest matching link wins, so /app/groups/mine lights up "My groups", not "Join new groups". */
const isCurrent = (url: string, href: string) => matches(url, href) && !allHrefs.some((h) => h.length > href.length && matches(url, h));

function NavLink({ item, current }: { item: NavItem; current: boolean }) {
    return (
        <Link
            href={item.href}
            prefetch
            data-tour={`nav-${item.href.split('/').slice(2).join('-') || 'home'}`}
            aria-current={current ? 'page' : undefined}
            className={cn(
                'flex items-center gap-3 rounded-md px-3 py-2 text-[15px] font-medium text-muted hover:bg-bg hover:text-ink',
                current && 'bg-cobalt-50 text-cobalt-700 dark:bg-cobalt-500/15 dark:text-cobalt-200',
            )}
        >
            <item.icon className="size-[18px]" aria-hidden />
            {item.label}
            {item.badge ? <span className="ml-auto rounded-full bg-orange-500 px-2 text-xs font-bold text-navy-900">{item.badge}</span> : null}
        </Link>
    );
}

// Which "More" groups are open, kept while moving between pages (the layout is rebuilt on every page). Changed only by
// clicks, so server rendering always starts with just the current page's group open.
const openGroups = new Set<string>();

/** A "More" group in the sidebar: a button that opens or closes its links. Opens itself when you're on one of its pages. */
function NavSection({ group, items, url, highlight = false }: { group: NavGroup; items: NavItem[]; url: string; highlight?: boolean }) {
    const here = items.some((n) => isCurrent(url, n.href));
    // The highlighted section (My group) starts open; the user can still fold it away.
    const [open, setOpen] = useState(() => here || openGroups.has(group.key) || (highlight && !openGroups.has(`${group.key}:closed`)));
    if (items.length === 0) return null;
    const id = `nav-group-${group.key}`;
    return (
        <div>
            <button
                type="button"
                aria-expanded={open}
                aria-controls={id}
                data-tour={`nav-group-${group.key}`}
                onClick={() => {
                    const next = !open;
                    setOpen(next);
                    if (next) {
                        openGroups.add(group.key);
                        openGroups.delete(`${group.key}:closed`);
                    } else {
                        openGroups.delete(group.key);
                        openGroups.add(`${group.key}:closed`);
                    }
                }}
                className={cn(
                    'flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm hover:bg-bg hover:text-ink',
                    highlight ? 'font-bold text-ink' : 'font-semibold text-muted',
                )}
            >
                <span className="flex-1">{group.label}</span>
                <ChevronDown className={cn('size-4 transition-transform', open && 'rotate-180')} aria-hidden />
            </button>
            <div id={id} hidden={!open} className={cn('space-y-0.5 pb-1 pl-2', highlight && 'ml-3 border-l-2 border-primary/40 pl-1')}>
                {items.map((n) => (
                    <NavLink key={n.href} item={n} current={isCurrent(url, n.href)} />
                ))}
            </div>
        </div>
    );
}

/** Signed-in member area: sidebar on desktop, bottom tabs on phones, command palette on Ctrl/⌘ K. */
// Main actions in the command palette (switched-off modules left out).
const paletteActions: { label: string; href: string; icon: typeof Plus; module?: string; shortcut?: string }[] = [
    { label: 'Send a referral', href: '/app/send', icon: Plus, shortcut: 'N' },
    { label: 'Forward a lead, record a voice note or scan a card', href: '/app/drafts', icon: Plus, module: 'ai_intake' },
    { label: 'Introduce a client to another industry', href: '/app/introduce', icon: Plus, module: 'cross_industry' },
    { label: 'Invite a pro', href: '/app/invites', icon: Plus },
    { label: 'Share your experience (a testimonial)', href: '/app/testimonial', icon: Plus },
    { label: 'Log a call or move a referral', href: '/app/pipeline', icon: Plus },
    { label: 'Find a member', href: '/app/directory', icon: Search, module: 'community' },
    { label: 'Download my dashboard (PDF)', href: '/app/dashboard/export.pdf', icon: Plus },
];

export function PortalLayout({ title, actions, children, user = { name: 'Member', team: '' }, isGroupOwner = false }: Props) {
    const { url, props } = usePage<SharedProps>();
    // "My group": owners and co-owners get the whole owner menu; network assistants the pages they work on.
    const network = props.auth?.user?.network ?? null;
    const runsNetwork = isGroupOwner || network === 'owner' || network === 'assistant';
    const groupNav = useMemo(() => (isGroupOwner || network === 'owner' ? ownerNav : ownerNav.filter((n) => n.assistant)), [isGroupOwner, network]);
    const unread = props.notifications?.unread ?? 0;
    const latest = props.notifications?.latest ?? [];
    const [palette, setPalette] = useState(false);
    const [help, setHelp] = useState(false);
    useTeamLive();
    const counts = (props as unknown as { referralUnread?: { inbox: number; sent: number; waiting?: number } }).referralUnread ?? {
        inbox: 0,
        sent: 0,
    };
    const withBadge = (n: NavItem): NavItem => ({
        ...n,
        badge:
            n.href === '/app/inbox' ? counts.inbox + (counts.waiting ?? 0) || undefined : n.href === '/app/sent' ? counts.sent || undefined : n.badge,
    });

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setPalette((p) => !p);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    // Menu entries for switched-off modules are hidden (the pages themselves answer 404).

    const { modules } = usePage<{ modules?: Record<string, boolean> }>().props;

    const role = (props as { teamRole?: string | null }).teamRole ?? null;
    const brokerage = (props as { brokerage?: boolean }).brokerage === true;
    const shown = (n: NavItem) => (!n.module || modules?.[n.module] !== false) && (!n.leaders || role === 'leader') && (!n.brokerage || brokerage);
    const [more, setMore] = useState(false);

    const shortcuts = useMemo(
        () => [
            { keys: 'n', label: 'New referral', href: '/app/send' },

            { keys: 'g h', label: 'Go to Home', href: '/app' },

            { keys: 'g d', label: 'Go to Dashboard', href: '/app/dashboard' },

            { keys: 'g i', label: 'Go to Inbox', href: '/app/inbox' },

            { keys: 'g p', label: 'Go to Pipeline', href: '/app/pipeline' },

            ...(modules?.community !== false ? [{ keys: 'g f', label: 'Go to Feed', href: '/app/feed' }] : []),

            ...(modules?.events !== false ? [{ keys: 'g e', label: 'Go to Events', href: '/app/events' }] : []),

            ...(isGroupOwner || network === 'owner' ? [{ keys: 'g o', label: 'Go to Owner dashboard', href: '/app/owner/dashboard' }] : []),
        ],

        [modules, isGroupOwner, network],
    );

    useShortcuts(
        shortcuts,
        useCallback(() => setPalette(true), []),
        useCallback(() => setHelp(true), []),
    );

    const commands = useMemo<CommandItem[]>(
        () => [
            ...paletteActions
                .filter((a) => !a.module || modules?.[a.module] !== false)
                .map((a) => ({ group: 'Actions', label: a.label, icon: a.icon, shortcut: a.shortcut, onSelect: () => router.visit(a.href) })),
            ...[...portalNav, ...(runsNetwork ? groupNav : [])]
                .filter((n) => (!n.module || modules?.[n.module] !== false) && (!n.leaders || role === 'leader') && (!n.brokerage || brokerage))
                .map((n) => ({
                    group: 'Go to',
                    label: n.label,
                    icon: n.icon,
                    onSelect: () => router.visit(n.href),
                })),
        ],
        [runsNetwork, groupNav, modules, role, brokerage],
    );

    return (
        <TooltipProvider>
            <a
                href="#main"
                className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2"
            >
                Skip to content
            </a>
            <div className="min-h-screen bg-bg lg:grid lg:grid-cols-[264px_1fr]">
                <aside className="sticky top-0 hidden h-screen flex-col border-r border-line bg-surface lg:flex">
                    <div className="px-5 py-4">
                        <Link href="/app" aria-label="Home">
                            <Logo className="h-8 w-[140px]" />
                        </Link>
                    </div>
                    <div className="px-3">
                        <Link
                            href="/app/send"
                            className="flex h-11 items-center justify-center gap-2 rounded-md bg-primary font-semibold text-on-primary hover:bg-primary-hover"
                        >
                            <Plus className="size-[18px]" aria-hidden />
                            Send referral
                        </Link>
                    </div>
                    <nav className="mt-4 menu-scroll flex-1 space-y-0.5 px-3 pb-4" aria-label="Portal">
                        {primaryNav.filter(shown).map((n) => (
                            <NavLink key={n.href} item={withBadge(n)} current={isCurrent(url, n.href)} />
                        ))}
                        {runsNetwork && (
                            <div className="mt-4 rounded-lg bg-primary/5 py-1 dark:bg-primary/10" data-testid="my-group-nav">
                                <NavSection group={{ key: 'my-group', label: 'My group', items: groupNav }} items={groupNav} url={url} highlight />
                            </div>
                        )}
                        <div className="px-3 pt-5 pb-1 text-xs font-semibold text-subtle">More</div>
                        {moreNav.map((g) => (
                            <NavSection key={g.key} group={g} items={g.items.filter(shown)} url={url} />
                        ))}
                    </nav>
                    <div className="border-t border-line p-3">
                        <AccountMenu name={user.name} detail={user.team || undefined} />
                    </div>
                </aside>
                <div className="flex min-h-[calc(100dvh-6rem)] min-w-0 flex-col pb-24 lg:min-h-screen lg:pb-0">
                    {(props as { demo?: boolean }).demo && (
                        <div role="status" className="bg-orange-500 px-4 py-2 text-center text-sm font-medium text-navy-900">
                            You’re exploring the live demo. Nothing is sent, and everything resets every hour.{' '}
                            <button type="button" className="underline" onClick={() => router.post('/logout')}>
                                Leave the demo
                            </button>
                        </div>
                    )}
                    <header className="sticky top-[env(safe-area-inset-top,0px)] z-30 flex h-16 items-center gap-3 border-b border-line bg-surface/90 px-4 backdrop-blur sm:px-6">
                        <Link href="/app" className="lg:hidden" aria-label="Home">
                            <Logo markOnly className="h-8 w-9" />
                        </Link>
                        <button
                            onClick={() => setPalette(true)}
                            className="flex h-10 min-w-0 flex-1 items-center gap-2 rounded-md border border-line bg-bg px-3 text-left text-sm text-subtle sm:max-w-md"
                            data-tour="search"
                        >
                            <Search className="size-4" aria-hidden />
                            <span className="truncate">Search referrals, teams, cities…</span>
                            <kbd className="ml-auto hidden rounded border border-line px-1.5 text-xs sm:inline">Ctrl K</kbd>
                        </button>
                        <div className="ml-auto flex items-center gap-1">
                            <ThemeToggle />
                            <Popover>
                                <PopoverTrigger
                                    className="relative rounded-md p-2 text-muted hover:bg-bg hover:text-ink"
                                    aria-label={unread ? `Notifications, ${unread} unread` : 'Notifications'}
                                    data-tour="notifications"
                                >
                                    <Bell className="size-5" />
                                    {unread > 0 && (
                                        <span className="absolute -top-0.5 -right-0.5 min-w-5 rounded-full bg-orange-500 px-1 text-center text-[11px] leading-5 font-bold text-navy-900 tabular">
                                            {unread > 99 ? '99+' : unread}
                                        </span>
                                    )}
                                </PopoverTrigger>
                                <PopoverContent>
                                    <div className="flex items-center border-b border-line px-4 py-3">
                                        <span className="font-semibold">Notifications</span>
                                        {unread > 0 && (
                                            <button
                                                className="ml-auto text-sm font-medium text-primary"
                                                onClick={() => router.post('/app/notifications/read-all', {}, { preserveScroll: true })}
                                            >
                                                Mark all read
                                            </button>
                                        )}
                                    </div>
                                    {latest.length === 0 ? (
                                        <p className="px-4 py-8 text-center text-sm text-muted">
                                            You’re all caught up. New referrals and updates appear here.
                                        </p>
                                    ) : (
                                        <ul className="max-h-96 divide-y divide-line overflow-y-auto">
                                            {latest.map((n) => (
                                                <li key={n.id}>
                                                    <button
                                                        onClick={() => router.post(`/app/notifications/${n.id}/read`)}
                                                        className={cn(
                                                            'block w-full px-4 py-3 text-left hover:bg-bg',
                                                            !n.read && 'bg-cobalt-50/60 dark:bg-cobalt-500/10',
                                                        )}
                                                    >
                                                        <div className="text-sm font-medium">{n.title}</div>
                                                        <div className="line-clamp-2 text-sm text-muted">{n.body}</div>
                                                        <div className="mt-1 text-xs text-subtle">{n.ago}</div>
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    <div className="flex border-t border-line text-sm">
                                        <Link href="/app/notifications" className="flex-1 px-4 py-3 text-center font-medium text-primary hover:bg-bg">
                                            See all
                                        </Link>
                                        <Link
                                            href="/app/settings/notifications"
                                            className="flex-1 border-l border-line px-4 py-3 text-center text-muted hover:bg-bg"
                                        >
                                            Settings
                                        </Link>
                                    </div>
                                </PopoverContent>
                            </Popover>
                        </div>
                    </header>
                    <main id="main" className="flex flex-1 flex-col px-4 py-6 sm:px-6 lg:px-8">
                        <AppBanners />
                        <div className="mb-6 flex flex-wrap items-center gap-3">
                            <h1 className="font-display text-2xl font-bold display sm:text-[28px]">{title}</h1>
                            <div className="ml-auto flex gap-2">{actions}</div>
                        </div>
                        {(props as { brokerPending?: boolean }).brokerPending && !url.startsWith('/app/brokerage') && (
                            <div
                                role="status"
                                data-testid="broker-pending"
                                className="mb-4 flex flex-wrap items-center gap-2 rounded-lg border border-warning/40 bg-warning/10 px-4 py-2.5 text-sm"
                            >
                                <span className="flex-1">
                                    Your broker hasn’t approved your team yet. You can use everything; new referrals for your city go to your backup
                                    until they do.
                                </span>
                                <Link href="/app/brokerage" className="font-medium text-primary">
                                    Brokerage →
                                </Link>
                            </div>
                        )}
                        {children}
                        {/* Grows to fill a short page, so the footer always sits at the bottom of the screen. */}
                        <div aria-hidden className="min-h-12 flex-1" />
                        <footer className="border-t border-line pt-4 pb-20 text-center text-xs text-muted lg:pb-4">
                            <FooterCredit />
                        </footer>
                    </main>
                    <AllyWidget />
                    <UsabilityMount />
                    <TourRunner />
                </div>
                <nav
                    className="fixed inset-x-0 bottom-0 z-40 grid grid-cols-5 border-t border-line bg-surface pb-[env(safe-area-inset-bottom,0px)] lg:hidden"
                    aria-label="Portal"
                >
                    {mobileTabs.map((t) => (
                        <Link
                            key={t.href}
                            href={t.href}
                            aria-current={isCurrent(url, t.href) ? 'page' : undefined}
                            className={cn(
                                'flex flex-col items-center gap-1 py-2 text-xs font-medium text-muted',
                                isCurrent(url, t.href) && 'text-primary',
                            )}
                        >
                            {t.label === 'Send' ? (
                                <span className="-mt-5 flex size-12 items-center justify-center rounded-full bg-primary text-on-primary shadow-md">
                                    <Plus className="size-6" aria-hidden />
                                </span>
                            ) : (
                                <t.icon className="size-5" aria-hidden />
                            )}
                            {t.label}
                        </Link>
                    ))}
                    <button
                        type="button"
                        onClick={() => setMore(true)}
                        aria-haspopup="dialog"
                        className="flex flex-col items-center gap-1 py-2 text-xs font-medium text-muted"
                        data-tour="nav-more"
                    >
                        <Menu className="size-5" aria-hidden />
                        More
                    </button>
                </nav>
                <Dialog open={more} onOpenChange={setMore}>
                    <DialogContent title="More">
                        <nav aria-label="More" className="space-y-4" onClick={(e) => (e.target as HTMLElement).closest('a') && setMore(false)}>
                            {[
                                { key: 'everyday', label: 'Everyday', items: primaryNav.filter((n) => !mobileTabs.some((t) => t.href === n.href)) },
                                ...moreNav,
                                ...(runsNetwork ? [{ key: 'owner', label: 'My group', items: groupNav }] : []),
                            ].map((g) => {
                                const items = g.items.filter(shown);
                                return items.length === 0 ? null : (
                                    <section key={g.key} aria-labelledby={`more-${g.key}`}>
                                        <h2 id={`more-${g.key}`} className="px-3 pb-1 text-xs font-semibold text-subtle">
                                            {g.label}
                                        </h2>
                                        <div className="grid grid-cols-2 gap-0.5">
                                            {items.map((n) => (
                                                <NavLink key={n.href} item={withBadge(n)} current={isCurrent(url, n.href)} />
                                            ))}
                                        </div>
                                    </section>
                                );
                            })}
                        </nav>
                        <div className="mt-4 border-t border-line pt-3">
                            <AccountMenu name={user.name} detail={user.team || undefined} />
                        </div>
                    </DialogContent>
                </Dialog>
            </div>
            <CommandPalette open={palette} onOpenChange={setPalette} items={commands} remote />
            <ShortcutHelp open={help} onOpenChange={setHelp} shortcuts={shortcuts} />
            <Toaster />
        </TooltipProvider>
    );
}
