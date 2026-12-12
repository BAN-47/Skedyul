<?php

namespace App\Http\Controllers;

use App\Mail\RegistrationReceivedMail;
use App\Models\Designation;
use App\Models\Departments;
use App\Models\Faculty;
use App\Models\FacultyAccountReview;
use App\Models\Notification;
use App\Models\User;
use App\Services\ScheduleAssignmentService;
use App\Services\MiddleInitialFormatter;
use App\Services\CaptchaChallenge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class RegistrationController extends Controller
{
    public function create()
    {
        return view('login_register_page', [
            'colleges' => [],
            'departments' => [],
            'showRegister' => true,
            'recaptchaSiteKey' => CaptchaChallenge::siteKey(),
        ]);
    }

    public function store(Request $request)
    {
        if (!CaptchaChallenge::verify($request)) {
            throw ValidationException::withMessages(['g-recaptcha-response' => 'Please complete the reCAPTCHA verification and try again.']);
        }

        $forbiddenCodeSymbolsRule = 'not_regex:/[<>\x5B\x5D\x7B\x7D\x28\x29\x2F\x5C\x3B\x3A\x22\x27\x60\x7C]/u';

        $data = $request->validate([
            'usr_first_name' => ['required', 'string', 'max:150', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'usr_middle_name' => ['nullable', 'string', 'max:150', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'usr_last_name' => ['required', 'string', 'max:150', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'usr_suffix' => ['nullable', 'string', 'max:20', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'usr_employee_id' => ['required', 'string', 'max:255', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\p{N}-]+$/u'],
            'usr_email' => ['required', 'email', 'max:255', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\p{N}._@+-]+$/u'],
            'password' => ['required', 'string', 'min:8', 'confirmed', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\p{N}!@#$%^&*._+\-=]+$/u'],
            'password_confirmation' => ['required', 'string', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\p{N}!@#$%^&*._+\-=]+$/u'],
            'usr_gender' => ['required', $forbiddenCodeSymbolsRule, Rule::in(['Male', 'Female', 'Other'])],
            'usr_civil_status' => ['nullable', $forbiddenCodeSymbolsRule, Rule::in(['Single', 'Married', 'Widowed', 'Separated'])],
            'usr_dob' => ['required', 'date', $forbiddenCodeSymbolsRule, 'after_or_equal:1950-01-01', 'before_or_equal:' . now()->subDay()->toDateString()],
            'usr_nationality' => ['required', 'string', 'max:255', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'role_phone_number' => ['required', 'string', 'max:20', $forbiddenCodeSymbolsRule, 'regex:/^\+[1-9]\d{1,3}\d{7,10}$/'],
            'role_address' => ['nullable', 'string', 'max:255', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\p{N}\s#.,\'\/-]+$/u'],
            'college_id' => ['required', 'uuid', $forbiddenCodeSymbolsRule, 'exists:college,college_id'],
            'dept_id' => ['required', 'uuid', $forbiddenCodeSymbolsRule, 'exists:department,dept_id'],
            'usr_rank_title' => ['required', 'string', 'max:255', $forbiddenCodeSymbolsRule, 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'employment_type' => ['required', $forbiddenCodeSymbolsRule, Rule::in(['full_time', 'part_time'])],
            'special_position' => [
                'nullable',
                $forbiddenCodeSymbolsRule,
                Rule::in(Designation::pluck('name')->toArray()),
            ],
            'faculty_id_photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'password.confirmed' => 'The password confirmation does not match.',
            'password_confirmation.regex' => 'Unnecessary symbols are not allowed. Only letters, numbers, and required symbols may be used.',
            'password.regex' => 'Unnecessary symbols are not allowed. Only letters, numbers, and required symbols may be used.',
            'usr_email.regex' => 'Unnecessary symbols are not allowed. Email addresses may contain letters, numbers, dots, @, underscores, plus signs, and hyphens.',
            'regex' => 'Unnecessary symbols are not allowed. Only letters, numbers, and symbols required for this input may be used.',
            'not_regex' => 'Unnecessary symbols are not allowed. Only letters, numbers, and symbols required for this input may be used.',
        ]);

        // Store people names in readable title case even when a user types in
        // all caps or all lowercase. Keep suffixes and initials legible too.
        foreach (['usr_first_name', 'usr_last_name', 'usr_suffix'] as $nameField) {
            if (isset($data[$nameField])) {
                $data[$nameField] = mb_convert_case(mb_strtolower(trim($data[$nameField])), MB_CASE_TITLE, 'UTF-8');
            }
        }
        $data['usr_middle_name'] = MiddleInitialFormatter::format($data['usr_middle_name'] ?? null);

        $email = mb_strtolower(trim($data['usr_email']));
        if (User::whereRaw('LOWER(usr_email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages([
                'usr_email' => 'This email is already registered.',
            ]);
        }

        $employeeId = trim($data['usr_employee_id'] ?? '');
        if ($employeeId !== '' && Faculty::whereRaw('LOWER(fac_employee_id) = ?', [mb_strtolower($employeeId)])->exists()) {
            throw ValidationException::withMessages([
                'usr_employee_id' => 'This employee ID is already registered to a faculty account.',
            ]);
        }

        $departmentBelongsToCollege = Departments::where('dept_id', $data['dept_id'])
            ->where('dept_college_id', $data['college_id'])
            ->exists();
        if (!$departmentBelongsToCollege) {
            throw ValidationException::withMessages([
                'dept_id' => 'Select a department or program that belongs to the chosen college.',
            ]);
        }

        $position = $data['special_position'] ?? null;
        if ($position && Designation::isLimitReached($position)) {
            throw ValidationException::withMessages([
                'special_position' => "The designation '{$position}' has reached its maximum faculty limit.",
            ]);
        }

        $privateDisk = (string) config('filesystems.private_uploads_disk', 'local');
        $photoPath = $request->file('faculty_id_photo')->store('faculty-id-verification', $privateDisk);
        $fullName = trim(implode(' ', array_filter([
            $data['usr_first_name'],
            $data['usr_middle_name'] ?? null,
            $data['usr_last_name'],
            $data['usr_suffix'] ?? null,
        ])));

        try {
            DB::transaction(function () use ($data, $email, $photoPath) {
                $fullName = trim(implode(' ', array_filter([
                    $data['usr_first_name'],
                    $data['usr_middle_name'] ?? null,
                    $data['usr_last_name'],
                    $data['usr_suffix'] ?? null,
                ])));

                $user = User::create([
                    'usr_id' => (string) Str::uuid(),
                    'usr_name' => $fullName,
                    'usr_first_name' => $data['usr_first_name'],
                    'usr_middle_name' => $data['usr_middle_name'] ?? null,
                    'usr_last_name' => $data['usr_last_name'],
                    'usr_suffix' => $data['usr_suffix'] ?? null,
                    'usr_email' => $email,
                    'usr_password_hash' => Hash::make($data['password']),
                    // Public registration always requests the faculty role.
                    'usr_role' => 'faculty',
                    'usr_is_active' => false,
                ]);

                Faculty::create([
                    'fac_usr_id' => $user->usr_id,
                    'fac_college_id' => $data['college_id'],
                    'fac_dept_id' => $data['dept_id'],
                    'fac_first_name' => $data['usr_first_name'],
                    'fac_middle_name' => $data['usr_middle_name'] ?? null,
                    'fac_last_name' => $data['usr_last_name'],
                    'fac_suffix' => $data['usr_suffix'] ?? null,
                    'fac_employee_id' => $data['usr_employee_id'] ?? null,
                    'fac_gender' => $data['usr_gender'] ?? null,
                    'fac_civil_status' => $data['usr_civil_status'] ?? null,
                    'fac_dob' => $data['usr_dob'] ?? null,
                    'fac_nationality' => $data['usr_nationality'] ?? null,
                    'fac_phone_number' => $data['role_phone_number'],
                    'fac_address' => $data['role_address'] ?? null,
                    'fac_employment_type' => $data['employment_type'],
                    'fac_rank' => $data['usr_rank_title'] ?? null,
                    'fac_special_position' => $data['special_position'] ?? null,
                    'fac_special_position_max_hours' => isset($data['special_position'])
                        ? Designation::where('name', $data['special_position'])->value('day_cap')
                        : null,
                ]);

                FacultyAccountReview::create([
                    'fvr_id' => (string) Str::uuid(),
                    'fvr_usr_id' => $user->usr_id,
                    'fvr_id_photo_path' => $photoPath,
                    'fvr_status' => 'pending',
                ]);

                $adminIds = User::where('usr_role', 'system_admin')
                    ->where('usr_is_active', true)
                    ->pluck('usr_id');

                foreach ($adminIds as $adminId) {
                    Notification::create([
                        'notif_usr_id' => $adminId,
                        'notif_title' => 'New faculty account pending approval',
                        'notif_message' => $fullName . ' submitted a registration for review.',
                        'notif_type' => 'new_user',
                        'notif_is_read' => false,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            Storage::disk($privateDisk)->delete($photoPath);
            throw $exception;
        }

        try {
            Mail::to($email)->send(new RegistrationReceivedMail($fullName, $email));
        } catch (Throwable $exception) {
            Log::warning('Registration confirmation email failed.', ['email' => $email, 'exception' => $exception->getMessage()]);
        }

        return redirect()->route('login')->with('registration_submitted', true);
    }
}
