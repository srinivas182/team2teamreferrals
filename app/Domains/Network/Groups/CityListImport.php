<?php

declare(strict_types=1);

namespace App\Domains\Network\Groups;

use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\PlaceName;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Open a network to a list of cities from a CSV (state, city, lat, lon, population): each row is matched to a city by
 * state and name; a city the platform doesn't have yet is added when the row gives its position. "replace" makes the
 * list the network's only cities; "add" adds them to the cities it already takes.
 */
final class CityListImport
{
    /**
     * @return array{cities: int, added: list<string>, unmatched: list<string>, held_outside: int}
     */
    public static function run(Group $group, string $path, bool $add = false): array
    {
        $fh = fopen($path, 'r');
        if ($fh === false) {
            throw new RuntimeException("Can't read {$path}");
        }
        $head = array_map('strval', (array) fgetcsv($fh, escape: ''));
        $states = DB::table('states')->pluck('id', 'code');
        $ids = [];
        $added = [];
        $unmatched = [];
        while (($row = fgetcsv($fh, escape: '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            /** @var array<string, string> $r */
            $r = array_combine($head, array_map('strval', array_pad($row, count($head), '')));
            $stateId = $states[strtoupper(trim($r['state']))] ?? null;
            $name = trim($r['city']);
            if ($stateId === null || $name === '') {
                $unmatched[] = $name.', '.$r['state'];

                continue;
            }
            $slug = Str::slug($name);
            $id = DB::table('cities')->where(['state_id' => $stateId, 'slug' => $slug])->value('id');
            if ($id === null && is_numeric($r['lat'] ?? null) && is_numeric($r['lon'] ?? null)) {
                $id = DB::table('cities')->insertGetId(['state_id' => $stateId, 'name' => $name, 'slug' => $slug, 'search_name' => PlaceName::normalize($name),
                    'lat' => (float) $r['lat'], 'lon' => (float) $r['lon'], 'population' => (int) ($r['population'] ?? 0), 'is_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
                $added[] = $name.', '.strtoupper($r['state']);
            }
            if ($id === null) {
                $unmatched[] = $name.', '.strtoupper($r['state']);

                continue;
            }
            $ids[] = (int) $id;
        }
        fclose($fh);
        // Cities on the list must be claimable.
        DB::table('cities')->whereIn('id', $ids)->where('is_enabled', false)->update(['is_enabled' => true, 'updated_at' => now()]);
        if ($add && GroupCities::limited($group)) {
            $ids = array_merge(DB::table('group_cities')->where('group_id', $group->id)->pluck('city_id')->map(fn ($v) => (int) $v)->all(), $ids);
        }
        $ids = array_values(array_unique($ids));
        $outside = GroupCities::save($group, true, $ids);
        activity('groups')->performedOn($group)->event('cities-imported')->withProperties(['file' => basename($path), 'cities' => count($ids), 'added' => $added, 'unmatched' => $unmatched])->log('Group cities imported');

        return ['cities' => count($ids), 'added' => $added, 'unmatched' => $unmatched, 'held_outside' => $outside];
    }
}
