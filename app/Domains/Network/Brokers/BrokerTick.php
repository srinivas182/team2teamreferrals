<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Network\Seats\Seats;
use Illuminate\Console\Command;

/** Daily: broker reminders (days 3 and 6), expired links (day 7), cities released after 14 days without approval, and reminders to brokers who haven't countersigned a referral agreement. */
final class BrokerTick extends Command
{
    protected $signature = 't2t:brokers:tick';

    protected $description = 'Remind brokers, expire old approval links and release cities held too long';

    public function handle(Brokers $brokers, Seats $seats, \App\Domains\Referrals\BrokerAgreements $agreements): int
    {
        $brokers->tick($seats);
        $agreements->remindBrokers();

        return self::SUCCESS;
    }
}
