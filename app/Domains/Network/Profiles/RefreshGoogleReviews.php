<?php

declare(strict_types=1);

namespace App\Domains\Network\Profiles;

use Illuminate\Console\Command;

/** Daily: refresh the Google rating and reviews shown on team profiles. */
final class RefreshGoogleReviews extends Command
{
    protected $signature = 't2t:profiles:google-reviews';

    protected $description = 'Refresh the Google reviews shown on team profiles';

    public function handle(GoogleReviews $reviews): int
    {
        $this->info($reviews->refreshDue().' team profiles refreshed.');

        return self::SUCCESS;
    }
}
