import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';

type Fee = { type: string; value: number } | null;

/**
 * The network's referral fee: the default stated in each agreement, and the range (in %) a sender may ask for and
 * the two teams may agree on for one referral. Owners set it on their overview; HQ on the network page.
 */
export function FeeDefault({ slug, fee, dueDays, range }: { slug: string; fee: Fee; dueDays: number; range?: { min: number; max: number } }) {
    const [type, setType] = useState(fee?.type ?? 'percent');
    const [value, setValue] = useState(fee ? String(fee.value / 100) : '');
    const [days, setDays] = useState(String(dueDays));
    const [min, setMin] = useState(String((range?.min ?? 500) / 100));
    const [max, setMax] = useState(String((range?.max ?? 5000) / 100));
    const box = 'h-9 rounded-md border border-line bg-surface px-2';
    return (
        <Card className="p-6" data-testid="fee-default">
            <h2 className="font-semibold">Referral fee</h2>
            <p className="mt-1 text-sm text-muted">
                The sender asks for a percentage inside this range when sending; the receiving team can accept it or propose another one inside the
                range before accepting. The default fills the send form.
            </p>
            <div className="mt-3 flex flex-wrap items-center gap-2 text-sm">
                <span className="font-medium">Allowed range</span>
                <input
                    aria-label="Lowest fee %"
                    type="number"
                    min="0.5"
                    max="90"
                    step="0.5"
                    className={`${box} w-20`}
                    value={min}
                    onChange={(e) => setMin(e.target.value)}
                />
                % to
                <input
                    aria-label="Highest fee %"
                    type="number"
                    min="0.5"
                    max="90"
                    step="0.5"
                    className={`${box} w-20`}
                    value={max}
                    onChange={(e) => setMax(e.target.value)}
                />
                %
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-2 text-sm">
                <span className="font-medium">Default</span>
                <select aria-label="Fee type" className={box} value={type} onChange={(e) => setType(e.target.value)}>
                    <option value="percent">% of the receiving team’s earnings from the referral</option>
                    <option value="flat">Flat amount ($) per referral that closes</option>
                </select>
                <input
                    aria-label="Fee value"
                    type="number"
                    min="0"
                    className={`${box} w-24`}
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                />
                due within
                <input
                    aria-label="Days to pay"
                    type="number"
                    min="1"
                    max="90"
                    className={`${box} w-20`}
                    value={days}
                    onChange={(e) => setDays(e.target.value)}
                />
                days
                <Button
                    size="sm"
                    onClick={() =>
                        router.post(
                            `/app/group/${slug}/fee`,
                            { type: value ? type : null, value: value || null, due_days: days, min: min || null, max: max || null },
                            { preserveScroll: true },
                        )
                    }
                >
                    Save
                </Button>
            </div>
        </Card>
    );
}
