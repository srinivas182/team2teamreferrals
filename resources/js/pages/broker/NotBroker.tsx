import { Link, router } from '@inertiajs/react';
import { Landmark } from 'lucide-react';
import { SeoHead } from '@/components/seo/SeoHead';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { Seo } from '@/types/seo';

/** The broker office opened while signed in as someone who isn't a broker (often a team login in the same browser). */
export default function NotBroker({ email, seo }: { email: string; seo: Seo }) {
    return (
        <PublicLayout>
            <SeoHead seo={seo} />
            <div className="mx-auto max-w-xl px-5 py-16">
                <Card className="space-y-4 p-6">
                    <h1 className="flex items-center gap-2 font-display text-2xl font-bold">
                        <Landmark className="size-6 text-primary" aria-hidden /> Broker office
                    </h1>
                    <p>
                        You’re signed in as <strong>{email}</strong>, which isn’t a broker’s account here.
                    </p>
                    <p className="text-sm text-muted">
                        The broker office opens with the email address the team gave for its broker. Sign out, then sign in with that email. First
                        time? Use “Forgot password” on the sign-in page to set a password for it.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button onClick={() => router.post('/logout', {}, { onSuccess: () => router.visit('/login') })}>
                            Sign out and sign in as the broker
                        </Button>
                        <Link href="/app" className="inline-flex h-10 items-center rounded-md border border-line px-4 text-sm font-medium">
                            Back to my account
                        </Link>
                    </div>
                </Card>
            </div>
        </PublicLayout>
    );
}
