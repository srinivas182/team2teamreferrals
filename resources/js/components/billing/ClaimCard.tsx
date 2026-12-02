import { Check } from 'lucide-react';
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
    smallGroup: boolean;
    smallGroupTeams: number;
};

/**
 * What claiming a seat costs (applying, accepting an invitation or a waitlist offer): free to join with no card, $0
 * during the free days and until the team's first lead in that city, then the flat Platform Usage Fee. A card is only
 * asked for when the fee is about to start.
 */
export function ClaimCard({ billing }: { billing: ClaimBilling }) {
    const points = billing.feeOn
        ? [
              'Free to join. No card needed.',
              `Your first ${days(billing.freeDays)} are free.`,
              `$0 until you accept your first lead in this ${billing.unit}.`,
              `Then ${money(billing.price)} a month per ${billing.unit}${billing.founding < billing.price ? ` (founding members ${money(billing.founding)}, locked)` : ''}. A flat fee, never a share of your commission.`,
              ...(billing.smallGroup ? [`Nobody pays while this network has fewer than ${billing.smallGroupTeams} teams.`] : []),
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
            {billing.feeOn && <p className="text-xs text-muted">We’ll ask for a card when your first lead arrives.</p>}
        </section>
    );
}
