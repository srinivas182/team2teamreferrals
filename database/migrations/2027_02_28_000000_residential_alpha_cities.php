<?php

declare(strict_types=1);

use App\Domains\Network\Groups\CityListImport;
use App\Domains\Network\Groups\Models\Group;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Residential real estate opens city by city: first the Alpha squad list (367 cities from the master list).
 * Beta, Gamma and Delta follow with: php artisan t2t:network:cities <network> <file>.
 */
return new class extends Migration
{
    public function up(): void
    {
        $group = Group::query()->where('slug', 'residential-agent-alliance')->first();
        // Only on a site with the full US city list loaded (not a fresh or test database).
        if ($group === null || DB::table('cities')->count() < 10000) {
            return;
        }
        CityListImport::run($group, database_path('data/networks/residential-alpha.csv'));
    }

    public function down(): void
    {
        // The list can be changed from the network's Cities page.
    }
};
