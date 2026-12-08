<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    public function index()
    {
        $school = app(TenantContext::class)->school();
        $configured = (array) config('modules.modules', []);

        return collect($configured)->map(function ($label, $module) use ($school) {
            return [
                'module' => $module,
                'label' => $label,
                'enabled' => $school ? $school->hasModule($module) : true,
            ];
        })->values();
    }

    public function update(Request $request, string $module)
    {
        if (! array_key_exists($module, (array) config('modules.modules', []))) {
            abort(404, 'Unknown module.');
        }

        $data = $request->validate(['enabled' => 'required|boolean']);

        $school = app(TenantContext::class)->school();

        if (! $school) {
            abort(404, 'No school resolved.');
        }

        $modules = $school->moduleList();

        if ($data['enabled'] && ! in_array($module, $modules, true)) {
            $modules[] = $module;
        }

        if (! $data['enabled']) {
            $modules = array_values(array_diff($modules, [$module]));
        }

        // If all modules enabled, store null to mean "all".
        $all = array_keys((array) config('modules.modules', []));
        $school->update([
            'enabled_modules' => count($modules) === count($all) ? null : $modules,
        ]);

        return ['module' => $module, 'enabled' => $data['enabled']];
    }
}
