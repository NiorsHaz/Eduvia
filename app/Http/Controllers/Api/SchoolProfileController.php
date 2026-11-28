<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolProfile;
use Illuminate\Http\Request;

class SchoolProfileController extends Controller
{
    public function show()
    {
        // Reading must not answer 201, even when it had to create the default row.
        return response()->json(SchoolProfile::currentOrCreate());
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'legal_name' => 'required|string|max:180',
            'short_name' => 'nullable|string|max:80',
            'school_type' => 'required|in:public,private,charter,international',
            'education_levels' => 'nullable|string|max:120',
            'languages' => 'nullable|string|max:120',
            'currency' => 'required|string|size:3',
            'timezone' => 'required|string|max:60',
            'founded_on' => 'nullable|date',
            'legal_identifier' => 'nullable|string|max:60',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:120',
            'website' => 'nullable|string|max:180',
            'logo_path' => 'nullable|string|max:255',
            'mission' => 'nullable|string|max:2000',
        ]);

        $profile = SchoolProfile::currentOrCreate();
        $profile->fill($data);
        $profile->updated_by = $request->user()->id;
        $profile->save();

        activity('settings')
            ->performedOn($profile)
            ->withProperties(['changed' => array_keys($profile->getChanges())])
            ->log('school_profile.updated');

        return $profile->fresh();
    }

    /** Signed-out identity for the login screen: name and logo, nothing else. */
    public function publicIdentity()
    {
        return SchoolProfile::identity();
    }
}
