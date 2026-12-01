import { Card } from '@/components/ui/card';
import { money } from '@/lib/utils';

/** One seat's platform fee status (SharingReward::seatStatus). */
export type FeeSeat = {
    seat: string;
    group: string;
    on: boolean;
    fee: number;
    feeFree: boolean;
    reason: 'free' | 'small_group' | 'annual' | 'referrals' | 'free_days' | 'paused' | 'off' | 'paying';
    until: string | null;
    sent: number;
    waiting: number;
    needed: number;
    windowDays: number;
    minReferrals: number;
    smallGroupTeams: number;
    paused: boolean;
    pausedUntil: string | null;
};

const referrals = (n: number) => (n === 1 ? '1 qualified referral' : `${n} qualified referrals`);

/** What to tell the team about one seat: the headline and what to do next. */
export function feeMessage(s: FeeSeat): { title: string; detail: string } {
    const need = referrals(s.minReferrals);
    switch (s.reason) {
        case 'free':
            return { title: 'No platform fee', detail: 'This network is free to join.' };
        case 'small_group':
            return { title: 'No platform fee', detail: `Nobody pays while the group has fewer than ${s.smallGroupTeams} teams.` };
        case 'annual':
            return { title: 'Yearly plan', detail: 'Your platform fee is paid for the year.' };
        case 'free_days':
            return {
                title: `No platform fee until ${s.until}`,
                detail: s.on
                    ? `Your free days. Send ${need} before then and you stay at $0.`
                    : `Your free days. After that the fee is ${money(s.fee)} a month.`,
            };
        case 'referrals':
            return {
                title: `No platform fee until ${s.until} ✓`,
                detail: `${referrals(s.sent)} in the last ${s.windowDays} days. Send ${s.minReferrals === 1 ? 'another' : need} by ${s.until} to keep it at $0.`,
            };
        case 'paused':
            return {
                title: `${money(s.fee)} a month: waiver paused until ${s.pausedUntil ?? 'later'}`,
                detail: '3 referrals you sent in the last 90 days were marked not a real client. Your seat and the referrals you receive are not affected.',
            };
        case 'off':
            return { title: `${money(s.fee)} a month platform fee`, detail: 'Billed monthly.' };
        default:
            return {
                title: `${money(s.fee)} a month platform fee applies`,
                detail: `No qualified referral in the last ${s.windowDays} days. Send ${need} and the fee stops from that day.`,
            };
    }
}

/** The team's platform fee, seat by seat, with what keeps it at $0. */
export function FeeStatus({ seats }: { seats: FeeSeat[] }) {
    if (seats.length === 0) return null;
    // Free networks: no fee, so nothing about qualifying referrals or days covered.
    const anyFee = seats.some((x) => x.reason !== 'free' && x.reason !== 'small_group');
    return (
        <Card className="space-y-3 p-6" data-testid="fee-status">
            <h2 className="font-semibold">Platform fee</h2>
            <ul className="space-y-3 text-sm">
                {seats.map((s) => {
                    const m = feeMessage(s);
                    return (
                        <li key={`${s.group}-${s.seat}`}>
                            <span className="text-muted">
                                {s.group} · {s.seat}
                            </span>
                            <span className={s.feeFree ? 'block font-medium text-success' : 'block font-medium'}>{m.title}</span>
                            <span className="block text-muted">{m.detail}</span>
                            {s.waiting > 0 && s.on && s.reason !== 'free' && s.reason !== 'small_group' && (
                                <span className="block text-xs text-muted">
                                    {s.waiting} {s.waiting === 1 ? 'referral is' : 'referrals are'} waiting on the other team and count for now.
                                </span>
                            )}
                        </li>
                    );
                })}
            </ul>
            {anyFee && (
                <p className="text-xs text-muted">
                    A referral qualifies once the other team accepts it and contacts the client. You’re only charged for days you weren’t covered.
                </p>
            )}
        </Card>
    );
}
