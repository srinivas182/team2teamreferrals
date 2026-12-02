<?php

declare(strict_types=1);

namespace App\Domains\Billing;

use Illuminate\Console\Command;

final class CheckCards extends Command
{
    protected $signature = 't2t:billing:card-check';

    protected $description = 'Remind cities whose Platform Usage Fee started with no card, pause their new leads after the card days, resume them once a card is added';

    public function handle(UsageFee $fee): int
    {
        $fee->cardCheck();
        $fee->extensionCheck();

        return self::SUCCESS;
    }
}
