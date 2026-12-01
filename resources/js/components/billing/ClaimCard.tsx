import { useState } from 'react';
import { CardForm } from '@/components/billing/CardForm';
import { days, money } from '@/lib/utils';

export type ClaimBilling = {
    stripeKey: string | null;
    card: { brand: string; last4: string; payer: string } | null;
    freeDays: number;
    price: number;
    unit: string;
    firstCharge: string;
    free: boolean;
    needsBroker: boolean;
    reward: boolean;
    rule: string | null;
    smallGroup: boolean;
    smallGroupTeams: number;
};

/** True when payments are on and there's no card yet: the claim button waits for one. */
export const needsCard = (b: ClaimBilling) => !b.free && b.stripeKey !== null && b.card === null;

/**
 * The card step when claiming a seat (applying, accepting an invitation or a waitlist offer): what it costs and when
 * the first charge is, the card on file (reused) or Stripe's card form. Nothing is charged today.
 */
export function ClaimCard({ billing, error }: { billing: ClaimBilling; error?: string }) {
    const [changing, setChanging] = useState(false);
    if (!billing.stripeKey || billing.free) return null;
    return (
        <section aria-labelledby="pay" className="space-y-2 rounded-lg border border-line p-4 text-left">
            <h2 id="pay" className="font-semibold">
                Payment card
            </h2>
            <p className="text-sm text-muted">
                Nothing is charged today. Your first {days(billing.freeDays)} are free. After that the platform fee is {money(billing.price)} per{' '}
                {billing.unit} per month, billed to this card{billing.reward ? ' only for the days you aren’t sending referrals' : ''}. The earliest
                charge would be on {billing.firstCharge}. Cancel any time before then and you pay nothing.
            </p>
            {billing.reward && (
                <p className="text-sm" data-testid="sharing-reward-text">
                    {billing.rule}
                </p>
            )}
            {billing.smallGroup && (
                <p className="text-sm" data-testid="small-group-text">
                    While this group has fewer than {billing.smallGroupTeams} teams, nobody pays the platform fee.
                </p>
            )}
            {billing.card && !changing ? (
                <p className="flex flex-wrap items-center gap-3 text-sm">
                    <span>
                        {billing.card.payer === 'company' ? 'Your company’s card' : 'Your card'}: {billing.card.brand.toUpperCase()} ending{' '}
                        {billing.card.last4}
                    </span>
                    {billing.card.payer === 'team' && (
                        <button type="button" className="font-medium text-primary" onClick={() => setChanging(true)}>
                            Use a different card
                        </button>
                    )}
                </p>
            ) : (
                <CardForm
                    setupUrl="/app/billing/team/setup-intent"
                    saveUrl="/app/billing/team/card"
                    stripeKey={billing.stripeKey}
                    keepPage
                    label="Add a card"
                    onDone={() => setChanging(false)}
                />
            )}
            {error && <p className="text-sm text-danger">{error}</p>}
        </section>
    );
}
