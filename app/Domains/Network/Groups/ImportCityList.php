<?php

declare(strict_types=1);

namespace App\Domains\Network\Groups;

use App\Domains\Network\Groups\Models\Group;
use Illuminate\Console\Command;

/** php artisan t2t:network:cities residential-agent-alliance database/data/networks/residential-alpha.csv [--add] */
final class ImportCityList extends Command
{
    protected $signature = 't2t:network:cities {network : network slug} {file : CSV with state, city[, lat, lon, population]} {--add : add to the cities the network already takes, instead of replacing them}';

    protected $description = 'Open a network to a list of cities from a CSV';

    public function handle(): int
    {
        $group = Group::query()->where('slug', (string) $this->argument('network'))->first();
        $file = (string) $this->argument('file');
        $path = is_file($file) ? $file : base_path($file);
        if ($group === null || ! is_file($path)) {
            $this->error($group === null ? 'No such network.' : 'No such file.');

            return self::FAILURE;
        }
        $r = CityListImport::run($group, $path, (bool) $this->option('add'));
        $this->info("{$group->name}: {$r['cities']} cities.".($r['added'] !== [] ? ' Added to the platform: '.implode('; ', $r['added']).'.' : ''));
        if ($r['unmatched'] !== []) {
            $this->warn('Not found: '.implode('; ', $r['unmatched']));
        }
        if ($r['held_outside'] > 0) {
            $this->warn("{$r['held_outside']} held seats are in cities not on the list (they keep them).");
        }

        return self::SUCCESS;
    }
}
