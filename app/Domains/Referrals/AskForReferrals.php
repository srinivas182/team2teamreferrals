<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use Illuminate\Console\Command;

/** Monthly (the 3rd): ask every member who they know who needs a pro elsewhere. */
final class AskForReferrals extends Command
{
    protected $signature = 't2t:referrals:ask';

    protected $description = 'Send the monthly “who do you know?” prompt to every member';

    public function handle(ReferralHabits $habits): int
    {
        $this->info($habits->ask().' member(s) asked.');

        return self::SUCCESS;
    }
}
