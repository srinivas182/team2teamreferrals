<?php

use App\Domains\Network\Groups\GroupCities;
use App\Domains\Network\Groups\Models\Group;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

it('opens residential real estate to exactly the Alpha squad cities, adding the few the platform lacks', function () {
    Artisan::call('t2t:locations:import'); // the full US list, as on the live site
    Artisan::call('t2t:catalogue:sync');
    $g = Group::where('slug', 'residential-agent-alliance')->firstOrFail();
    $this->artisan('t2t:network:cities', ['network' => $g->slug, 'file' => 'database/data/networks/residential-alpha.csv'])->assertSuccessful()->doesntExpectOutputToContain('Not found');
    expect(GroupCities::limited($g))->toBeTrue()
        ->and(DB::table('group_cities')->where('group_id', $g->id)->count())->toBe(367);
    $city = fn (string $st, string $name) => DB::table('cities')->join('states', 'states.id', '=', 'cities.state_id')->where('states.code', $st)->where('cities.name', $name)->value('cities.id');
    foreach ([['NY', 'New York'], ['FL', 'Delray Beach'], ['FL', 'Coral Springs'], ['NV', 'Summerlin'], ['TX', 'Austin'], ['DC', 'Washington']] as [$st, $name]) {
        expect(DB::table('group_cities')->where(['group_id' => $g->id, 'city_id' => $city($st, $name)])->exists())->toBeTrue("{$name} missing");
    }
    expect(DB::table('group_cities')->where(['group_id' => $g->id, 'city_id' => $city('TX', 'Round Rock')])->exists())->toBeFalse()
        ->and(DB::table('group_cities')->where(['group_id' => $g->id, 'city_id' => $city('TX', 'Del Rio')])->exists())->toBeFalse();
    // Running it again changes nothing; --add keeps what's there.
    $this->artisan('t2t:network:cities', ['network' => $g->slug, 'file' => 'database/data/networks/residential-alpha.csv', '--add' => true])->assertSuccessful();
    expect(DB::table('group_cities')->where('group_id', $g->id)->count())->toBe(367)
        ->and(DB::table('cities')->where('name', 'Coral Springs')->count())->toBe(1);
});

it('refuses an unknown network or file', function () {
    $this->artisan('t2t:network:cities', ['network' => 'nope', 'file' => 'database/data/networks/residential-alpha.csv'])->assertFailed();
});
