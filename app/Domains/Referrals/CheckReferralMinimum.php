<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use Illuminate\Console\Command;

/** Daily: referral minimum reminders (the 21st, 2 days before month end) and, on the 1st, last month's check. */
final class CheckReferralMinimum extends Command
{
    protected $signature = 't2t:referrals:minimum';

    protected $description = 'Remind teams behind on the monthly referral minimum, and make teams that missed it inactive in that network';

    public function handle(ReferralMinimum $minimum): int
    {
        $minimum->tick();

        return self::SUCCESS;
    }
}
