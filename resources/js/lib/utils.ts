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

/** A group's free days, reading an older monthly trial as 30 days a month (as UsageFee::settings does). */
export const freeDays = (p: { free_days?: number; trial_months?: number }) =>
    p.free_days ?? (p.trial_months !== undefined ? p.trial_months * 30 : 60);

/** The Platform Usage Fee rule shown before a team joins (kept in step with UsageFee::text). */
export const feeRuleText = (p: { seat_price: number; free_days?: number; extension_days?: number; usage_fee?: boolean }) =>
    p.usage_fee === false
        ? 'Free to use: this network has no Platform Usage Fee.'
        : `Free to join, no card needed. Your first ${p.free_days ?? 60} days are free, and you pay nothing until you accept your first lead in your city.${(p.extension_days ?? 30) > 0 ? ` No lead in that time? You get ${p.extension_days ?? 30} more free days.` : ''} After that the Platform Usage Fee is $${p.seat_price} a month per city.`;
