<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class ModuleCleanupCommand extends Command
{
    protected $signature = 'modules:cleanup {--school= : Limit to one school id}';

    protected $description = 'Archive records belonging to disabled modules';

    public function handle(): int
    {
        $schools = $this->option('school')
            ? School::where('id', $this->option('school'))->get()
            : School::usable()->get();

        $config = (array) config('module_cleanup.modules', []);
        $allModules = array_keys((array) config('modules.modules', []));

        foreach ($schools as $school) {
            app(TenantContext::class)->set($school);

            $enabled = $school->moduleList();
            $disabled = array_diff($allModules, $enabled);

            foreach ($disabled as $module) {
                $models = $config[$module] ?? [];

                foreach ($models as $modelClass) {
                    if (! class_exists($modelClass)) {
                        continue;
                    }

                    $usesSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive($modelClass), true);

                    if ($usesSoftDeletes) {
                        $count = $modelClass::withoutGlobalScopes()
                            ->where('school_id', $school->id)
                            ->whereNull('deleted_at')
                            ->delete();

                        $this->info("  archived {$count} {$modelClass} for {$school->slug}/{$module}");

                        continue;
                    }

                    if (Schema::hasColumn((new $modelClass)->getTable(), 'status')) {
                        $count = $modelClass::withoutGlobalScopes()
                            ->where('school_id', $school->id)
                            ->update(['status' => 'archived']);

                        $this->info("  archived {$count} {$modelClass} for {$school->slug}/{$module}");

                        continue;
                    }

                    $this->line("  skip {$modelClass} (no SoftDeletes or status column)");
                }
            }

            app(TenantContext::class)->clear();
        }

        return self::SUCCESS;
    }
}
