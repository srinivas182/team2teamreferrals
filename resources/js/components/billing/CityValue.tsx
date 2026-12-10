import { MapPinned } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * What the Platform Usage Fee buys, said plainly wherever the fee is explained, so expectations are set before anyone
 * joins: the fee is for owning the city in the network, not for leads, and not every lead closes.
 */
export const CITY_VALUE_TITLE = 'You’re paying to own your city, not for leads.';

export function cityValueText(unit = 'city'): string {
    return `Your fee makes you the only verified pro in your ${unit} in this network, so every referral for your ${unit} comes to you. Not every lead closes, and that’s normal: your ${unit} stays yours either way.`;
}

export function CityValue({ unit = 'city', className, compact = false }: { unit?: string; className?: string; compact?: boolean }) {
    return (
        <div
            className={cn('flex gap-3 rounded-lg border-2 border-primary/30 bg-primary/5 text-left', compact ? 'p-3 text-sm' : 'p-4', className)}
            data-testid="city-value"
        >
            <MapPinned className={cn('shrink-0 text-primary', compact ? 'mt-0.5 size-4' : 'mt-0.5 size-5')} aria-hidden />
            <p>
                <strong className="font-bold text-ink">{CITY_VALUE_TITLE.replace('city', unit)}</strong>{' '}
                <span className="text-muted">{cityValueText(unit)}</span>
            </p>
        </div>
    );
}
