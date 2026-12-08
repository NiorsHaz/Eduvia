<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolModule;
use Illuminate\Http\Request;

class PlatformController extends Controller
{
    public function schools()
    {
        return School::query()->orderBy('id')->get()->map(function (School $school) {
            return [
                'id' => $school->id,
                'name' => $school->name,
                'slug' => $school->slug,
                'status' => $school->status,
                'trial_ends_at' => $school->trial_ends_at,
                'modules' => SchoolModule::withoutGlobalScopes()
                    ->where('school_id', $school->id)
                    ->get(['module', 'enabled']),
            ];
        })->values();
    }

    public function updateSchool(Request $request, int $school)
    {
        $school = School::findOrFail($school);

        $data = $request->validate([
            'status' => 'sometimes|string|in:trial,active,read_only,suspended,closed',
            'name' => 'sometimes|string|max:255',
            'trial_ends_at' => 'sometimes|nullable|date',
        ]);

        $school->update($data);

        return $school->fresh();
    }

    public function toggleModule(Request $request, int $school, string $module)
    {
        if (! array_key_exists($module, (array) config('modules.modules', []))) {
            abort(404, 'Unknown module.');
        }

        $data = $request->validate(['enabled' => 'required|boolean']);

        $row = SchoolModule::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school,
            'module' => $module,
        ]);

        $row->enabled = $data['enabled'];
        if ($data['enabled']) {
            $row->enabled_at = now();
        }
        $row->save();

        return ['module' => $module, 'enabled' => (bool) $row->enabled];
    }
}
