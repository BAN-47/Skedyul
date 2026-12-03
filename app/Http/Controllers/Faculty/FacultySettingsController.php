<?php

namespace App\Http\Controllers\Faculty;

use App\Http\Controllers\Controller;
use App\Models\Faculty;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ProfileImageStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use App\Rules\NoCodeSymbols;

class FacultySettingsController extends Controller
{
    private function currentFaculty(): Faculty
    {
        return Faculty::where('fac_usr_id', Auth::id())->firstOrFail();
    }

    public function settings()
    {
        $faculty = $this->currentFaculty()->load(['department', 'program']);
        $user = Auth::user();
        $preferenceKey = fn (string $key): string => 'faculty_notif_user_' . $user->usr_id . '_' . $key;
        $notificationPreferences = collect([
            'faculty_notif_schedule_updates',
            'faculty_notif_new_assignments',
            'faculty_notif_reminders',
            'faculty_notif_system_announcements',
        ])->mapWithKeys(fn (string $key) => [
            $key => (bool) SystemSetting::get($preferenceKey($key), match ($key) {
                'faculty_notif_system_announcements' => '0',
                default => '1',
            }),
        ])->all();

        return view('faculty.faculty_settings', [
            'faculty' => $faculty,
            'user' => $user,
            'sessionTimeout' => (int) SystemSetting::get('usr_session_timeout_minutes', $user->usr_session_timeout_minutes ?? 30),
            'maxLoginAttempts' => (int) SystemSetting::get('usr_max_login_attempts', $user->usr_max_login_attempts ?? 5),
            'notificationPreferences' => $notificationPreferences,
        ]);
    }

    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $faculty = $this->currentFaculty();
        $filename = $faculty->fac_id . '_' . Str::uuid() . '.' . $request->file('avatar')->getClientOriginalExtension();
        abort_unless(ProfileImageStorage::store($request->file('avatar'), 'faculty_profile', $filename), 500, 'Could not save the profile photo.');

        $oldImage = $faculty->fac_profile_image;
        $faculty->update(['fac_profile_image' => $filename]);
        ProfileImageStorage::delete($oldImage, 'faculty_profile');

        return response()->json([
            'success' => true,
            'url' => ProfileImageStorage::url($filename, 'faculty_profile'),
        ]);
    }

    public function removeAvatar()
    {
        $faculty = $this->currentFaculty();
        $oldImage = $faculty->fac_profile_image;
        $faculty->update(['fac_profile_image' => null]);

        ProfileImageStorage::delete($oldImage, 'faculty_profile');

        return response()->json(['success' => true]);
    }

    public function updatePersonalInfo(Request $request)
    {
        $user    = $request->user();
        $faculty = Faculty::where('fac_usr_id', $user->usr_id)->firstOrFail();

        $data = $request->validate([
            'fac_first_name'     => ['required', 'string', 'max:255', new NoCodeSymbols()],
            'fac_last_name'      => ['required', 'string', 'max:255', new NoCodeSymbols()],
            'fac_middle_name'    => ['nullable', 'string', 'max:255', new NoCodeSymbols()],
            'fac_suffix'         => ['nullable', 'string', 'max:50', new NoCodeSymbols()],
            'fac_employee_id'    => [
                'nullable',
                'string',
                'max:50',
                new NoCodeSymbols(),
                Rule::unique('faculty', 'fac_employee_id')->ignore($faculty->fac_id, 'fac_id')
            ],
            'fac_gender'         => ['nullable', 'in:Male,Female,Prefer not to say'],
            'fac_civil_status'   => ['nullable', 'in:Single,Married,Widowed'],
            'fac_dob'            => ['nullable', 'date'],
            'fac_nationality'    => ['nullable', 'string', 'max:100', new NoCodeSymbols()],
            'fac_bachelors_degree' => ['nullable', 'string', 'max:255', new NoCodeSymbols()],
            'fac_masters_degree'   => ['nullable', 'string', 'max:255', new NoCodeSymbols()],
            'fac_doctorate_degree' => ['nullable', 'string', 'max:255', new NoCodeSymbols()],
            'fac_bachelors_abbr' => [$request->filled('fac_bachelors_degree') ? 'required' : 'nullable', 'string', 'max:40', new NoCodeSymbols()],
            'fac_masters_abbr' => [$request->filled('fac_masters_degree') ? 'required' : 'nullable', 'string', 'max:40', new NoCodeSymbols()],
            'fac_doctorate_abbr' => [$request->filled('fac_doctorate_degree') ? 'required' : 'nullable', 'string', 'max:60', new NoCodeSymbols()],
        ]);

        DB::transaction(function () use ($user, $faculty, $data) {
            $faculty->update([
                'fac_first_name'       => $data['fac_first_name'],
                'fac_middle_name'      => $data['fac_middle_name'] ?? null,
                'fac_last_name'        => $data['fac_last_name'],
                'fac_suffix'           => $data['fac_suffix'] ?? null,
                'fac_bachelors_degree' => $data['fac_bachelors_degree'] ?? null,
                'fac_masters_degree'   => $data['fac_masters_degree'] ?? null,
                'fac_doctorate_degree' => $data['fac_doctorate_degree'] ?? null,
                'fac_bachelors_abbr' => $data['fac_bachelors_abbr'] ?? null,
                'fac_masters_abbr' => $data['fac_masters_abbr'] ?? null,
                'fac_doctorate_abbr' => $data['fac_doctorate_abbr'] ?? null,
            ]);

            $user->update([
                'usr_first_name'  => $data['fac_first_name'],
                'usr_middle_name' => $data['fac_middle_name'] ?? null,
                'usr_last_name'   => $data['fac_last_name'],
                'usr_suffix'      => $data['fac_suffix'] ?? null,
            ]);
        });

        return response()->json(['message' => 'Personal information saved.']);
    }

    public function updateContact(Request $request)
    {
        $user    = $request->user();
        $faculty = Faculty::where('fac_usr_id', $user->usr_id)->firstOrFail();

        $data = $request->validate([
            'usr_email'        => [
                'required',
                'email',
                'max:255',
                new NoCodeSymbols(),
                Rule::unique('USER', 'usr_email')->ignore($user->usr_id, 'usr_id')
            ],
            'fac_phone_number' => ['nullable', 'string', 'max:50', new NoCodeSymbols()],
            'fac_address'      => ['nullable', 'string', 'max:255', new NoCodeSymbols()],
            'fac_bio'          => ['nullable', 'string', 'max:2000', new NoCodeSymbols()],
        ]);

        DB::transaction(function () use ($user, $faculty, $data) {
            $user->update(['usr_email' => $data['usr_email']]);
            $faculty->update([
                'fac_phone_number' => $data['fac_phone_number'] ?? null,
                'fac_address'      => $data['fac_address'] ?? null,
                'fac_bio'          => $data['fac_bio'] ?? null,
            ]);
        });

        return response()->json(['message' => 'Contact details saved.']);
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'string', new NoCodeSymbols()],
            'new_password' => ['required', 'string', 'min:8', 'confirmed', new NoCodeSymbols()],
        ]);

        $user = Auth::user();

        if (!Hash::check($request->current_password, $user->getAuthPassword())) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->update(['usr_password_hash' => Hash::make($request->new_password)]);

        return response()->json(['success' => true]);
    }

    public function updateSecuritySettings(Request $request)
    {
        $validated = $request->validate([
            'usr_session_timeout_minutes' => 'required|integer|in:15,30,60,999999',
            'usr_max_login_attempts' => 'required|integer|in:3,5,10',
        ]);

        foreach ($validated as $key => $value) {
            SystemSetting::set($key, $value, Auth::id());
        }

        return response()->json(['success' => true]);
    }

    public function updateNotificationPreferences(Request $request)
    {
        $validated = $request->validate([
            'faculty_notif_schedule_updates' => 'required|boolean',
            'faculty_notif_new_assignments' => 'required|boolean',
            'faculty_notif_reminders' => 'required|boolean',
            'faculty_notif_system_announcements' => 'required|boolean',
        ]);

        $userId = (string) $request->user()->usr_id;
        foreach ($validated as $key => $value) {
            SystemSetting::set('faculty_notif_user_' . $userId . '_' . $key, $value ? '1' : '0', $userId);
        }

        return response()->json(['success' => true]);
    }
}
