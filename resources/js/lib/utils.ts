import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/** Merge class names, letting later Tailwind classes win. */
export const cn = (...inputs: ClassValue[]) => twMerge(clsx(inputs));

/** US dollars with no cents, e.g. $3,638. */
export const money = (n: number) => n.toLocaleString('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 });

/** "1 month", "3 months": a free trial's length in words. */
export const months = (n: number) => `${n} ${n === 1 ? 'month' : 'months'}`;

/** "1 day", "60 days": free days in words. */
export const days = (n: number) => `${n} ${n === 1 ? 'day' : 'days'}`;

/** "First 60 days free". */
export const firstFree = (n: number) => `First ${days(n)} free`;

/** A group's free days, reading an older monthly trial as 30 days a month (as SharingReward::settings does). */
export const freeDays = (p: { free_days?: number; trial_months?: number }) =>
    p.free_days ?? (p.trial_months !== undefined ? p.trial_months * 30 : 60);

/** The exact platform fee rule shown on the join, invitation and waitlist offer pages (kept in step with SharingReward::text). */
export const feeRuleText = (p: { seat_price: number; window_days?: number; min_referrals?: number }) => {
    const min = p.min_referrals ?? 1;
    const n = min === 1 ? 'at least one referral' : `at least ${min} referrals`;
    return `No platform fee while you share: send ${n} in any ${p.window_days ?? 60} days that the other team accepts and contacts, and you pay nothing. Otherwise the platform fee is $${p.seat_price} a month, charged only for the days you weren’t covered.`;
};
