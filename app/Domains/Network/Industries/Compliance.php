<?php

declare(strict_types=1);

namespace App\Domains\Network\Industries;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Industries\Models\Industry;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The compliance gate. Every rule here is enforced in code, whatever a screen,
 * an import or an API call asks for.
 */
final class Compliance
{
    public function approve(Industry $industry, User $by, string $note): void
    {
        $industry->forceFill(['compliance_approved_at' => now(), 'compliance_approved_by' => $by->id, 'compliance_note' => $note])->save();
        activity('admin')->causedBy($by)->performedOn($industry)->event('industry-approved')->withProperties(['tier' => $industry->tier->value, 'note' => $note])->log("Compliance-approved {$industry->name} (tier {$industry->tier->value})");
    }

    /** Revoking approval also takes the industry offline. */
    public function revoke(Industry $industry, User $by, string $reason): void
    {
        $industry->forceFill(['compliance_approved_at' => null, 'compliance_approved_by' => null, 'status' => 'draft'])->save();
        activity('admin')->causedBy($by)->performedOn($industry)->event('industry-approval-revoked')->withProperties(['reason' => $reason])->log("Revoked compliance approval for {$industry->name}");
    }

    /** A tier change invalidates the approval: counsel approved the industry under the old rules. */
    public function changeTier(Industry $industry, Tier $tier, User $by): void
    {
        if ($industry->tier === $tier) {
            return;
        }
        $old = $industry->tier;
        $industry->tier = $tier;
        $industry->save();
        if ($industry->isApproved()) {
            $this->revoke($industry, $by, "Tier changed from {$old->value} to {$tier->value}");
        }
        // The industry hub was reviewed for the old tier's rules: take it back to draft for a new review.
        DB::table('industry_content')->where('industry_id', $industry->id)->where('status', 'published')->update(['status' => 'draft', 'updated_at' => now()]);
        \App\Domains\Content\Menus::forget();
        activity('admin')->causedBy($by)->performedOn($industry)->event('industry-tier-changed')->withProperties(['old' => $old->value, 'new' => $tier->value])->log("Changed {$industry->name} to tier {$tier->value}");
    }

    public function goLive(Industry $industry, User $by): void
    {
        if (! $industry->isApproved()) {
            throw new DomainException('An industry can only go live after compliance approval.');
        }
        $industry->forceFill(['status' => 'live'])->save();
        activity('admin')->causedBy($by)->performedOn($industry)->event('industry-live')->log("{$industry->name} is live");
    }

    public function takeOffline(Industry $industry, User $by): void
    {
        $industry->forceFill(['status' => 'draft'])->save();
        activity('admin')->causedBy($by)->performedOn($industry)->event('industry-offline')->log("{$industry->name} taken offline");
    }
}
