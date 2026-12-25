<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\User\Models\User;
use Webkul\Workspace\RealEstate\Estates\EstateListImporter;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Providers\CensusGeocoder;
use Webkul\Workspace\RealEstate\Providers\WayneCountyAssessor;

/**
 * Imports a Wayne County tax-forfeiture estate list into this workspace's Wholesaling pipeline, filling each property
 * from the county assessment roll (free). Previews by default; --apply writes. Run it in one workspace with
 * workspace:tenants run "workspace:import-estate-list ..." --only=<slug>.
 */
class ImportEstateListCommand extends Command
{
    protected $signature = 'workspace:import-estate-list {file=database/imports/wayne-2027-tax-forfeit-estates.csv} {--apply : Write the records} {--no-geocode : Skip map points}';

    protected $description = 'Import a county estate / tax-forfeiture list as wholesaling leads, filled from free public records.';

    public function handle(PropertyStore $store): int
    {
        $file = str_starts_with($this->argument('file'), '/') ? $this->argument('file') : base_path($this->argument('file'));
        if (! is_file($file)) {
            $this->error('No such file: '.$file);

            return self::FAILURE;
        }
        $user = User::query()->whereIn('id', DB::table('users')->where('status', 1)->orderBy('id')->limit(1)->pluck('id'))->first();
        if ($user) {
            auth()->guard('user')->setUser($user);
        }
        $importer = new EstateListImporter($store, app(WayneCountyAssessor::class), $this->option('no-geocode') ? null : app(CensusGeocoder::class));
        try {
            $report = $importer->run($file, (bool) $this->option('apply'), $user);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach ($report['rows'] as $row) {
            $a = $row['assessor'];
            $this->line(sprintf('%s %s | %s | %s', $row['action'], $row['name'], $a ? collect($a)->map(fn ($v, $k) => $k.'='.$v)->implode(' ') : 'not in county roll',
                $row['owner_of_record'] ? 'owner of record: '.implode(' & ', $row['owner_of_record']) : ''));
        }
        $enriched = collect($report['rows'])->filter(fn ($r) => $r['assessor'])->count();
        $this->info(($this->option('apply') ? 'Imported' : 'Preview').": {$report['created']} new, {$report['existing']} already here, {$enriched} of ".count($report['rows']).' matched in the county roll'
            .($this->option('apply') ? ", {$report['geocoded']} mapped." : '. Nothing was written; add --apply.'));

        return self::SUCCESS;
    }
}
