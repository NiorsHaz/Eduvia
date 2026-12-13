<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ModuleUsageCommand extends Command
{
    protected $signature = 'modules:usage {--school= : Limit to one school id}';

    protected $description = 'Snapshot record counts per module for billing and quotas';

    public function handle(): int
    {
        $schools = $this->option('school')
            ? School::where('id', $this->option('school'))->get()
            : School::usable()->get();

        $config = (array) config('modules.usage_models', []);

        foreach ($schools as $school) {
            app(TenantContext::class)->set($school);

            foreach ($config as $module => $models) {
                $total = 0;

                foreach ($models as $modelClass) {
                    if (! class_exists($modelClass)) {
                        continue;
                    }

                    $total += $modelClass::withoutGlobalScopes()
                        ->where('school_id', $school->id)
                        ->count();
                }

                DB::table('module_usage')->upsert(
                    [
                        'school_id' => $school->id,
                        'module' => $module,
                        'metric' => 'records',
                        'count' => $total,
                        'period' => now()->toDateString(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    ['school_id', 'module', 'metric', 'period'],
                    ['count' => $total, 'updated_at' => now()]
                );
            }

            app(TenantContext::class)->clear();
        }

        return self::SUCCESS;
    }
}
