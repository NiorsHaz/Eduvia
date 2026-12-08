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

        $school->setModuleEnabled($module, $data['enabled']);

        return ['module' => $module, 'enabled' => $data['enabled']];
    }
}
