import { Link } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Send } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';

export type MinimumRow = {
    group: string;
    slug: string;
    required: number;
    sent: number;
    needed: number;
    checked: boolean;
    inactive: boolean;
    startsOn: string | null;
};
export type Missed = { client: string; reason: 'minimum' | 'card' | 'payment'; city: string; group: string; date: string };

const why: Record<Missed['reason'], string> = {
    minimum: 'inactive: minimum referrals not sent',
    card: 'no card on file',
    payment: 'payment overdue',
};

/** Each network's monthly referral minimum, and the leads the team missed while it couldn't take them. */
export function MinimumCard({ rows, missed }: { rows: MinimumRow[]; missed: Missed[] }) {
    if (rows.length === 0 && missed.length === 0) return null;
    return (
        <Card className="p-6" data-testid="referral-minimum">
            <h2 className="font-semibold">Monthly referral minimum</h2>
            <ul className="mt-3 space-y-3">
                {rows.map((r) => (
                    <li key={r.slug} className="flex flex-wrap items-center gap-3 text-sm">
                        {r.inactive || (r.checked && r.needed > 0) ? (
                            <AlertTriangle className="size-5 text-warning" aria-hidden />
                        ) : (
                            <CheckCircle2 className="size-5 text-success" aria-hidden />
                        )}
                        <div className="min-w-0 flex-1">
                            <p className="font-medium">{r.group}</p>
                            <p className="text-muted">
                                {r.inactive
                                    ? 'Your team is inactive here: new leads go to other teams. The network’s owner can reactivate you.'
                                    : !r.checked
                                      ? `Sent ${r.sent} this month. The minimum of ${r.required} a month applies from ${r.startsOn ?? 'next month'}.`
                                      : r.needed > 0
                                        ? `Sent ${r.sent} of ${r.required} this month. Send ${r.needed} more by the end of the month to keep getting leads.`
                                        : `Sent ${r.sent} of ${r.required} this month. You’re all set.`}
                            </p>
                        </div>
                        {(r.inactive || r.needed > 0) && (
                            <Button asChild size="sm" variant="secondary">
                                <Link href="/app/send">
                                    <Send /> Send
                                </Link>
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            {missed.length > 0 && (
                <div className="mt-5 border-t border-line pt-4" data-testid="missed-leads">
                    <p className="text-sm font-medium">
                        You missed {missed.length} {missed.length === 1 ? 'lead' : 'leads'} in the last 60 days
                    </p>
                    <ul className="mt-2 space-y-1 text-sm text-muted">
                        {missed.map((m, i) => (
                            <li key={i}>
                                {m.date} · {m.client} · {m.city} ({m.group}) · {why[m.reason]}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </Card>
    );
}
