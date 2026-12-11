import { usePage } from '@inertiajs/react';
import { SeoHead } from '@/components/seo/SeoHead';
import { W9Panel, type W9Summary } from '@/components/tax/W9Panel';
import { Alert } from '@/components/ui/alert';
import { PortalLayout } from '@/layouts/PortalLayout';
import { statusMessage } from '@/lib/status';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

type Props = {
    team: string;
    canAct: boolean;
    teamForm: W9Summary;
    brokerage: { name: string; broker: string; form: W9Summary } | null;
    classes: Record<string, string>;
    status?: string;
    seo: Seo;
};

/** Tax form (W-9): who gets paid referral fees gives a W-9 once, so the paying side can file a 1099 if it has to. */
const uploadTo = (owner: 'team' | 'brokerage') => `/app/tax-form/${owner}/upload`;

export default function TaxForm({ team, canAct, teamForm, brokerage, classes, status, seo }: Props) {
    const { auth } = usePage<SharedProps>().props;
    return (
        <PortalLayout title="Tax form (W-9)" user={{ name: auth.user?.name ?? '', team }}>
            <SeoHead seo={seo} />
            {status && (
                <Alert tone="success" className="mb-4 max-w-3xl">
                    {statusMessage(status)}
                </Alert>
            )}
            <div className="max-w-3xl space-y-5">
                <p className="text-sm text-muted">
                    When a referral you sent closes, the team that received it pays you the referral fee directly. A business that pays you $2,000 or
                    more in a year (for 2026) may need to send you a 1099-NEC, so it needs your W-9 first. Add it once here; it’s shared only with the
                    teams and brokerages that pay you. Team to Team never pays or holds referral fees.
                </p>
                {brokerage && (
                    <W9Panel
                        title={`Real estate: ${brokerage.name}’s W-9`}
                        intro={`In real estate, referral fees are paid brokerage to brokerage, so the W-9 is ${brokerage.name}’s (its EIN, or the owner’s SSN for a sole proprietor). ${brokerage.broker} can fill it in from the broker office, or you can upload the brokerage’s signed W-9 here.`}
                        form={brokerage.form}
                        classes={classes}
                        fillUrl={null}
                        uploadUrl={uploadTo('brokerage')}
                        canAct={canAct}
                        defaultName={brokerage.name}
                    />
                )}
                <W9Panel
                    title={brokerage ? 'Other industries: your team’s W-9' : 'Your W-9'}
                    intro="Outside real estate, referral fees are paid to your team directly: use your business’s EIN, or your SSN if you’re a sole proprietor."
                    form={teamForm}
                    classes={classes}
                    fillUrl="/app/tax-form"
                    uploadUrl={uploadTo('team')}
                    canAct={canAct}
                    defaultName={team}
                />
                {!canAct && <p className="text-sm text-muted">Only the team owner or an assistant can add the W-9.</p>}
            </div>
        </PortalLayout>
    );
}
