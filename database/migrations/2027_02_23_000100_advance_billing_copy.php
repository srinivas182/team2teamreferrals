<?php

declare(strict_types=1);

use App\Domains\Content\ContentPack;
use Illuminate\Database\Migrations\Migration;

/**
 * The published Terms and the billing help article say the fee is billed in advance and starts after the first closed
 * referral, where they still carry the earlier default wording word for word (an edited page is left alone). Each
 * page change is a new version, so it can be rolled back from Admin → Content.
 */
return new class extends Migration
{
    public function up(): void
    {
        ContentPack::replacePassages('terms', null, [
            'which starts on the later of (a) the end of the seat’s {free_days} free days and (b) the day the team first accepts a referral for that seat. From then on it is billed monthly in arrears (by the day for a part month), or yearly in advance with {annual_months_free} months free, whether or not further referrals arrive.' => 'which starts on the later of (a) the end of the seat’s {free_days} free days and (b) the first day of the month after the team’s first closed referral for that seat. From then on it is billed on the 1st of each month for the month ahead (by the day for a part month), or yearly in advance with {annual_months_free} months free, whether or not further referrals arrive. Days a seat is paused under the network’s rules, and any month the network makes free, are credited on your next invoice.',
            'The Platform Usage Fee is a charge for using the software only: it is never a share of, or contingent on, any commission, referral fee or closing, and no discount or credit is given for sending referrals.' => 'The Platform Usage Fee is a charge for using the software only: it is never a share of any commission or referral fee, once started it is the same however many referrals close, and no discount or credit is given for sending referrals.',
        ]);
        ContentPack::replacePassages('__none__', 'help-billing-and-trial', [
            'a flat {seat_price} a month per city, billed on the 1st, or yearly to get {annual_months_free} months free.</li>' => 'a flat {seat_price} a month per city, billed on the 1st for the month ahead, or yearly to get {annual_months_free} months free. Days your team is paused, or a month the network makes free, are credited on your next invoice.</li>',
        ]);
    }

    public function down(): void
    {
        // Content changes are page versions: roll back from Admin → Content.
    }
};
