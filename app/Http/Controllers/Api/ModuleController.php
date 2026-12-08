<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolModule;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    public function index()
    {
        $configured = (array) config('modules.modules', []);
        $stored = SchoolModule::query()->get()->keyBy('module');

        return collect($configured)->map(function ($label, $module) use ($stored) {
            $row = $stored->get($module);

            return [
                'module' => $module,
                'label' => $label,
                'enabled' => $row ? (bool) $row->enabled : true,
            ];
        })->values();
    }

    public function update(Request $request, string $module)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);

        $row = SchoolModule::query()->firstOrNew(['module' => $module]);
        $row->enabled = $data['enabled'];
        $row->enabled_at = $data['enabled'] ? now() : $row->enabled_at;
        $row->save();

        return ['module' => $module, 'enabled' => (bool) $row->enabled];
    }
}
