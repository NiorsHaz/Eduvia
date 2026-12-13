<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class PlatformController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_platform_admin) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        $token = $user->createToken('platform')->plainTextToken;

        return ['token' => $token];
    }

    public function schools()
    {
        return School::query()->orderBy('id')->get()->map(function (School $school) {
            return [
                'id' => $school->id,
                'name' => $school->name,
                'slug' => $school->slug,
                'status' => $school->status,
                'trial_ends_at' => $school->trial_ends_at,
                'modules' => collect(config('modules.modules', []))->map(function ($label, $module) use ($school) {
                    return [
                        'module' => $module,
                        'label' => $label,
                        'enabled' => $school->hasModule($module),
                    ];
                })->values(),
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

        PlatformAuditLog::create([
            'user_id' => $request->user()?->id,
            'action' => 'school.updated',
            'target_type' => School::class,
            'target_id' => $school->id,
            'metadata' => $data,
            'ip_address' => $request->ip(),
        ]);

        return $school->fresh();
    }

    public function toggleModule(Request $request, int $school, string $module)
    {
        if (! array_key_exists($module, (array) config('modules.modules', []))) {
            abort(404, 'Unknown module.');
        }

        $data = $request->validate(['enabled' => 'required|boolean']);

        $school = School::findOrFail($school);

        $school->setModuleEnabled($module, $data['enabled']);

        PlatformAuditLog::create([
            'user_id' => $request->user()?->id,
            'action' => 'module.toggled',
            'target_type' => School::class,
            'target_id' => $school->id,
            'metadata' => ['module' => $module, 'enabled' => $data['enabled']],
            'ip_address' => $request->ip(),
        ]);

        return ['module' => $module, 'enabled' => $data['enabled']];
    }

    public function auditLogs()
    {
        return PlatformAuditLog::query()
            ->with('user:id,name,email')
            ->latest('created_at')
            ->paginate(50);
    }
}
