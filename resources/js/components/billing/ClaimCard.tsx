import { Check } from 'lucide-react';
import { CityValue } from '@/components/billing/CityValue';
import { days, money } from '@/lib/utils';

export type ClaimBilling = {
    stripeKey: string | null;
    card: { brand: string; last4: string; payer: string } | null;
    freeDays: number;
    price: number;
    founding: number;
    unit: string;
    feeOn: boolean;
    needsBroker: boolean;
    rule: string;
    extensionDays: number;
    start?: 'accepted' | 'closed';
    quietFree?: boolean;
    advance?: boolean;
};

/**
 * What claiming a seat costs (applying, accepting an invitation or a waitlist offer): free to join with no card, $0
 * during the free days and until the team's first closed referral (or first lead, by network) in that city, then the flat Platform Usage Fee. A card is only
 * asked for when the fee is about to start.
 */
export function ClaimCard({ billing }: { billing: ClaimBilling }) {
    const points = billing.feeOn
        ? [
              'Free to join. No card needed.',
              `Your first ${days(billing.freeDays)} are free.`,
              billing.start === 'accepted'
                  ? `$0 until you accept your first lead in this ${billing.unit}.`
                  : `$0 until your first closed referral in this ${billing.unit}.`,
              ...(billing.extensionDays > 0
                  ? [
                        `No ${billing.start === 'accepted' ? 'lead' : 'closed referral'} in your free days? You get ${days(billing.extensionDays)} more.`,
                    ]
                  : []),
              `Then ${money(billing.price)} a month per ${billing.unit}${billing.founding < billing.price ? ` (founding members ${money(billing.founding)}, locked)` : ''}. A flat fee billed on the 1st${billing.advance === false ? '' : ' for the month ahead'}, the same however many deals you close, never a share of your commission.`,
              ...(billing.quietFree
                  ? [
                        `Any month with no accepted referral in your ${billing.unit} is free${billing.advance === false ? '' : ' (credited on your next invoice)'}.`,
                    ]
                  : []),
          ]
        : ['Free to join. No card needed.', 'This network has no Platform Usage Fee.'];
    return (
        <section
            aria-labelledby="pay"
            className="space-y-2 rounded-lg border border-green-200 bg-green-50 p-4 text-left dark:border-green-500/30 dark:bg-green-500/10"
            data-testid="claim-offer"
        >
            <h2 id="pay" className="font-semibold">
                You pay nothing today
            </h2>
            <ul className="space-y-1.5 text-sm">
                {points.map((t) => (
                    <li key={t} className="flex gap-2">
                        <Check className="mt-0.5 size-4 shrink-0 text-success" aria-hidden />
                        {t}
                    </li>
                ))}
            </ul>
            {billing.feeOn && <CityValue unit={billing.unit} compact />}
            {billing.feeOn && <p className="text-xs text-muted">We’ll ask for a card when your fee is about to start.</p>}
        </section>
    );
}
