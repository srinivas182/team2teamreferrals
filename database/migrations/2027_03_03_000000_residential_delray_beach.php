<?php

declare(strict_types=1);

use App\Domains\Network\Groups\CityListImport;
use App\Domains\Network\Groups\Models\Group;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The master list's "Del Ray" is Delray Beach, FL (not Del Rio, TX): reload the Alpha list with the fix. */
return new class extends Migration
{
    public function up(): void
    {
        $group = Group::query()->where('slug', 'residential-agent-alliance')->first();
        if ($group === null || DB::table('cities')->count() < 10000) {
            return;
        }
        CityListImport::run($group, database_path('data/networks/residential-alpha.csv'));
    }

    public function down(): void {}
};
