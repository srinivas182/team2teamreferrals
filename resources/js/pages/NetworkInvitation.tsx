import { Link, router, usePage } from '@inertiajs/react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type Invite = { token: string; email: string; network: string; role: 'co_owner' | 'assistant'; roleName: string };

/** Accept an invitation to help run a network, as a co-owner or network assistant. */
export default function NetworkInvitation({ invite, seo }: { invite: Invite | null; seo: Seo }) {
    const { auth, errors } = usePage<SharedProps & { errors: Record<string, string> }>().props;
    return (
        <PublicLayout>
            <SeoHead seo={seo} />
            <section className="mx-auto max-w-xl px-5 py-16">
                {!invite ? (
                    <Alert tone="info">This invitation has expired or was already used. Ask the network owner for a new one.</Alert>
                ) : (
                    <Card className="p-8">
                        <h1 className="font-display text-3xl font-extrabold">Help run {invite.network}</h1>
                        <p className="mt-2 text-muted">
                            You’re invited as <strong>{invite.roleName.toLowerCase()}</strong>.{' '}
                            {invite.role === 'co_owner'
                                ? 'You’ll be able to do everything the owner can.'
                                : 'You’ll see every city, invite pros to open cities and decide applications.'}
                        </p>
                        {errors.invite && (
                            <Alert tone="danger" className="mt-4">
                                {errors.invite}
                            </Alert>
                        )}
                        <div className="mt-8">
                            {auth.user ? (
                                <Button size="lg" className="w-full" onClick={() => router.post(`/network-invites/${invite.token}/accept`)}>
                                    Accept invitation
                                </Button>
                            ) : (
                                <div className="grid gap-2 sm:grid-cols-2">
                                    <Button size="lg" asChild>
                                        <Link href="/register">Create account</Link>
                                    </Button>
                                    <Button size="lg" variant="secondary" asChild>
                                        <Link href="/login">Sign in</Link>
                                    </Button>
                                </div>
                            )}
                            <p className="mt-3 text-center text-xs text-muted">
                                Sent to {invite.email}. Accept with an account that uses this email.
                            </p>
                        </div>
                    </Card>
                )}
            </section>
        </PublicLayout>
    );
}
