import { Link } from '@inertiajs/react';
import { Award, Copy, Mail, Send, Trophy } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/field';

export type Habits = {
    sentThisMonth: number;
    sentAllTime: number;
    acceptedAllTime: number;
    feesReceived: number;
    feesExpected: number;
    topReferrer: boolean;
    rank: { group: string; place: number; of: number } | null;
    forward: string | null;
    showFees: boolean;
    defaultFee: { type: 'percent' | 'flat'; value: number } | null;
};

const usd = (cents: number) => (cents / 100).toLocaleString('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 });

/** Dashboard: what your team has sent and earned, where it stands this month, and the quickest ways to send more. */
export function ReferralHabitsCard({ h }: { h: Habits }) {
    const [copied, setCopied] = useState(false);
    return (
        <Card className="p-6" data-testid="referral-habits">
            <div className="flex flex-wrap items-center gap-3">
                <h2 className="font-semibold">Your referrals</h2>
                {h.topReferrer && (
                    <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-500/20 dark:text-amber-200">
                        <Award className="size-3.5" aria-hidden /> Top Referrer
                    </span>
                )}
                <Button asChild size="sm" className="ml-auto">
                    <Link href="/app/send">
                        <Send /> Send a referral
                    </Link>
                </Button>
            </div>
            <dl className="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                {[
                    ['Sent this month', String(h.sentThisMonth)],
                    ['Sent all time', String(h.sentAllTime)],
                    ['Accepted', String(h.acceptedAllTime)],
                    ...(h.showFees ? [['Fees received', usd(h.feesReceived)]] : []),
                ].map(([l, v]) => (
                    <div key={l}>
                        <dt className="text-xs text-muted">{l}</dt>
                        <dd className="font-display text-2xl font-bold tabular">{v}</dd>
                    </div>
                ))}
            </dl>
            {h.showFees && h.feesExpected > 0 && (
                <p className="mt-2 text-sm text-muted">
                    {usd(h.feesExpected)} more on the way.{' '}
                    <Link href="/app/earnings" className="font-medium text-primary">
                        Earnings
                    </Link>
                </p>
            )}
            {h.rank && (
                <p className="mt-3 flex items-center gap-2 text-sm">
                    <Trophy className="size-4 text-primary" aria-hidden />
                    You’re #{h.rank.place} of {h.rank.of} in {h.rank.group} this month.{' '}
                    <Link href="/app/leaderboards" className="font-medium text-primary">
                        Leaderboard
                    </Link>
                </p>
            )}
            {h.forward && (
                <div className="mt-4 rounded-lg border border-line p-3 text-sm">
                    <p className="flex items-center gap-2 font-medium">
                        <Mail className="size-4 text-primary" aria-hidden /> Refer by email
                    </p>
                    <p className="mt-1 text-muted">
                        Forward any email about a client to your address and we’ll draft the referral for you to check and send.
                    </p>
                    <div className="mt-2 flex items-center gap-2">
                        <code className="min-w-0 truncate rounded bg-bg px-2 py-1 text-xs">{h.forward}</code>
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => {
                                void navigator.clipboard?.writeText(h.forward ?? '');
                                setCopied(true);
                            }}
                        >
                            <Copy /> {copied ? 'Copied' : 'Copy'}
                        </Button>
                    </div>
                </div>
            )}
        </Card>
    );
}

/**
 * What referring could earn in a year: referrals a month × how many close × average deal × fee. Starts from the
 * network's default fee when it has one. An estimate only: fees are agreed between the two sides.
 */
export function EarningsCalculator({ defaultFee }: { defaultFee: Habits['defaultFee'] }) {
    const [perMonth, setPerMonth] = useState('2');
    const [closeRate, setCloseRate] = useState('30');
    const [deal, setDeal] = useState('10000');
    const [fee, setFee] = useState(defaultFee?.type === 'percent' ? String(defaultFee.value / 100) : '25');
    const flat = defaultFee?.type === 'flat';
    const n = (v: string) => Math.max(0, Number(v) || 0);
    const closes = n(perMonth) * 12 * (n(closeRate) / 100);
    const each = flat ? (defaultFee?.value ?? 0) / 100 : n(deal) * (n(fee) / 100);
    const yearly = closes * each;
    return (
        <Card className="p-6" data-testid="earnings-calculator">
            <h2 className="font-semibold">What could referring earn you?</h2>
            <p className="mt-1 text-sm text-muted">
                An estimate. Fees are agreed between the two sides and, in real estate, paid brokerage to brokerage.
            </p>
            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                <Field label="Referrals you send a month">
                    <Input type="number" min="0" inputMode="numeric" value={perMonth} onChange={(e) => setPerMonth(e.target.value)} />
                </Field>
                <Field label="How many close (%)">
                    <Input type="number" min="0" max="100" inputMode="numeric" value={closeRate} onChange={(e) => setCloseRate(e.target.value)} />
                </Field>
                {!flat && (
                    <>
                        <Field label="The other side’s average earnings per deal ($)" hint="For example, the commission on a sale">
                            <Input type="number" min="0" inputMode="numeric" value={deal} onChange={(e) => setDeal(e.target.value)} />
                        </Field>
                        <Field label="Referral fee (%)">
                            <Input type="number" min="0" max="100" inputMode="decimal" value={fee} onChange={(e) => setFee(e.target.value)} />
                        </Field>
                    </>
                )}
            </div>
            <p className="mt-4 text-sm">
                About{' '}
                <strong className="font-display text-2xl tabular">
                    {yearly.toLocaleString('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 })}
                </strong>{' '}
                a year, from {Math.round(closes)} closed {Math.round(closes) === 1 ? 'referral' : 'referrals'}.
            </p>
        </Card>
    );
}
