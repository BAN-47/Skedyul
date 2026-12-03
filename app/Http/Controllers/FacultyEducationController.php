<?php

namespace App\Http\Controllers;

use App\Models\Faculty;
use App\Services\ProfileImageStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use App\Rules\NoCodeSymbols;

class FacultyEducationController extends Controller
{
    public function edit(Request $request, string $facultyId)
    {
        abort_unless($request->hasValidSignature(), 403);
        $faculty = Faculty::where('fac_id', $facultyId)->whereHas('user', fn ($query) => $query->where('usr_is_active', true))->firstOrFail();

        return view('faculty.education', compact('faculty'));
    }

    public function update(Request $request, string $facultyId)
    {
        abort_unless($request->hasValidSignature(), 403);
        $faculty = Faculty::where('fac_id', $facultyId)
            ->whereHas('user', fn ($query) => $query->where('usr_is_active', true))
            ->firstOrFail();
        $isFullTime = $faculty->fac_employment_type === 'full_time';
        $requireFullDegreeName = static function ($attribute, $value, $fail): void {
            if (!is_string($value) || count(preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY)) < 3) {
                $fail('Enter the full degree name, not only its abbreviation (for example, “Bachelor of Science in Information Systems”).');
            }
        };

        $data = $request->validate([
            'fac_bachelors_degree' => ['required', 'string', 'max:255', new NoCodeSymbols(), $requireFullDegreeName],
            'fac_bachelors_abbr' => ['required', 'string', 'max:40', new NoCodeSymbols()],
            'fac_masters_degree' => [
                $isFullTime ? 'required' : 'nullable',
                'string',
                'max:255',
                new NoCodeSymbols(),
                $requireFullDegreeName,
            ],
            'fac_masters_abbr' => [
                $isFullTime || $request->filled('fac_masters_degree') ? 'required' : 'nullable',
                'string',
                'max:40',
                new NoCodeSymbols(),
            ],
            'fac_doctorate_degree' => ['nullable', 'string', 'max:255', new NoCodeSymbols(), $requireFullDegreeName],
            'fac_doctorate_abbr' => [
                $request->filled('fac_doctorate_degree') ? 'required' : 'nullable',
                'string',
                'max:60',
                new NoCodeSymbols(),
            ],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $profilePhoto = $data['profile_photo'] ?? null;
        unset($data['profile_photo']);

        if ($profilePhoto) {
            $filename = $faculty->fac_id.'_'.Str::uuid().'.'.$profilePhoto->getClientOriginalExtension();
            abort_unless(
                ProfileImageStorage::store($profilePhoto, 'faculty_profile', $filename),
                500,
                'Could not save the profile photo.'
            );
            $data['fac_profile_image'] = $filename;
        }

        $faculty->update($data);
        Auth::login($faculty->user);

        return redirect()->route('faculty.dashboard');
    }
}
