import { Card } from '@/components/ui/card';
import { money } from '@/lib/utils';

/** One city's Platform Usage Fee status (UsageFee::seatStatus). */
export type FeeSeat = {
    seat: string;
    group: string;
    fee: number;
    reason: 'off' | 'no_lead' | 'starts' | 'annual' | 'paying';
    freeUntil: string | null;
    startsOn: string | null;
    leadOn: string | null;
    extended?: boolean;
    annual: boolean;
    cardNeeded?: boolean;
    cardPaused?: boolean;
    cardBy?: string | null;
    cardMissing?: boolean;
};

/** What to tell the team about one city: the headline and a line of detail. */
export function feeMessage(s: FeeSeat): { title: string; detail: string; free: boolean } {
    if (s.cardPaused) {
        return { title: 'New leads paused: add a card', detail: 'New leads for this city go to another team until you add a card.', free: false };
    }
    if (s.cardNeeded) {
        return {
            title: `Add a card by ${s.cardBy ?? 'soon'}`,
            detail: `Your ${money(s.fee)} a month fee has started. Without a card, new leads for this city pause after that date.`,
            free: false,
        };
    }
    switch (s.reason) {
        case 'off':
            return { title: '$0: free to use', detail: 'This network has no Platform Usage Fee.', free: true };
        case 'no_lead':
            return {
                title: s.extended ? `$0: ${s.freeUntil ? `extended to ${s.freeUntil}` : 'extended'}` : '$0 until your first lead',
                detail: s.extended
                    ? `No lead in your free days, so you have more free days, until ${s.freeUntil}. After that it stays free until you accept your first lead here. Then ${money(s.fee)} a month.`
                    : s.freeUntil
                      ? `Free until at least ${s.freeUntil}, and after that until you accept your first lead here. Then ${money(s.fee)} a month.`
                      : `You pay nothing until you accept your first lead here. Then ${money(s.fee)} a month.`,
                free: true,
            };
        case 'starts':
            return {
                title: `${money(s.fee)} a month from ${s.startsOn}`,
                detail: `You got your first lead here on ${s.leadOn}. Your free days run until then.`,
                free: true,
            };
        case 'annual':
            return { title: 'Yearly plan', detail: 'Your Platform Usage Fee is paid for the year.', free: false };
        default:
            return { title: `${money(s.fee)} a month`, detail: `Since ${s.startsOn}, billed monthly.`, free: false };
    }
}

/** The team's Platform Usage Fee, city by city. */
export function FeeStatus({ seats }: { seats: FeeSeat[] }) {
    if (seats.length === 0) return null;
    return (
        <Card className="space-y-3 p-6" data-testid="fee-status">
            <h2 className="font-semibold">Platform Usage Fee</h2>
            <ul className="space-y-3 text-sm">
                {seats.map((s) => {
                    const m = feeMessage(s);
                    return (
                        <li key={`${s.group}-${s.seat}`}>
                            <span className="text-muted">
                                {s.group} · {s.seat}
                            </span>
                            <span className={m.free ? 'block font-medium text-success' : 'block font-medium'}>{m.title}</span>
                            <span className="block text-muted">{m.detail}</span>
                        </li>
                    );
                })}
            </ul>
            <p className="text-xs text-muted">A flat monthly fee for using the platform. Never a share of your commission or referral fees.</p>
        </Card>
    );
}
