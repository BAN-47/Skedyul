<?php

namespace App\Http\Controllers\Chair;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\College;
use App\Models\Course;
use App\Models\Departments;
use App\Models\Dept_Chair;
use App\Models\Designation;
use App\Models\Faculty;
use App\Models\Section;
use App\Models\Semester;
use App\Models\Study_Load;
use App\Models\User;
use App\Models\Workload;
use App\Models\WorkloadOverride;
use App\Services\AuditActivityLogger;
use App\Services\ScheduleAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Chair "Manage Faculty" — faculty account CRUD (create / edit / activate),
 * designation assignment, and a read-only teaching-load summary per faculty.
 *
 * Room + day/time belong to the PBS / PBT schedule plotters, not here.
 */
class ChairFacultyController extends Controller
{
    const NEAR_MAX_BUFFER = 3;

    public function index(Request $request)
    {
        $deptChair = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();

        $department = College::find($deptChair->dc_college_id);
        $program    = Departments::find($deptChair->dc_dept_id);

        $validated = $request->validate([
            'semester' => ['nullable', 'uuid', 'exists:semester,sem_id'],
            'search'   => ['nullable', 'string', 'max:255'],
            'status'   => ['nullable', Rule::in(['active', 'inactive'])],
            'type'     => ['nullable', Rule::in(['full_time', 'part_time'])],
        ]);

        $semester = !empty($validated['semester'])
            ? Semester::with('academicYear')->findOrFail($validated['semester'])
            : null;
        $semester ??= Semester::with('academicYear')->where('sem_is_active', true)->first();
        $semester ??= Semester::with('academicYear')->orderByDesc('sem_start_date')->first();
        $academicYear = $semester?->academicYear;

        $semesters = Semester::with('academicYear')
            ->orderByDesc('sem_start_date')
            ->get()
            ->map(function (Semester $option) {
                $year = $option->academicYear?->ay_academic_year
                    ?? $option->academicYear?->ay_year_label
                    ?? '';
                $yearLabel = $year !== '' ? str_replace('-', ' - ', $year) : '';
                $option->label = trim(
                    ($option->sem_name ?? '')
                    . ($yearLabel !== '' ? ', AY ' . $yearLabel : '')
                    . ($option->sem_is_active ? ' (Current)' : '')
                );

                return $option;
            });

        $facultyQuery = $this->facultyForChair($deptChair)->with(['user', 'program']);

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);
            $facultyQuery->where(function (Builder $query) use ($search) {
                $query->where('fac_first_name', 'like', "%{$search}%")
                    ->orWhere('fac_middle_name', 'like', "%{$search}%")
                    ->orWhere('fac_last_name', 'like', "%{$search}%")
                    ->orWhere('fac_employee_id', 'like', "%{$search}%")
                    ->orWhere('fac_rank', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $user) => $user->where('usr_email', 'like', "%{$search}%"));
            });
        }

        if (!empty($validated['status'])) {
            $isActive = $validated['status'] === 'active';
            $facultyQuery->whereHas(
                'user',
                fn (Builder $user) => $user->where('usr_is_active', $isActive)
            );
        }

        if (!empty($validated['type'])) {
            $facultyQuery->where('fac_employment_type', $validated['type']);
        }

        $faculty     = $facultyQuery->orderBy('fac_last_name')->orderBy('fac_first_name')->get();
        $designations = Designation::orderBy('name')->get();

        // Sections + subjects are only needed if load assignment is re-enabled here.
        // Scope to the active academic year only (see SectionController for why
        // the active-semester record must not be used to filter sections).
        $academicYear = AcademicYear::where('ay_is_active', true)->first();
        $sections = Section::where('sec_dept_id', $deptChair->dc_dept_id)
            ->when($academicYear, fn ($q) => $q->where('sec_ay_id', $academicYear->ay_id))
            ->orderBy('sec_name')
            ->get();

        $subjects = Course::where('course_college_id', $deptChair->dc_college_id)
            ->when($deptChair->dc_dept_id, fn ($q) => $q->where('course_dept_id', $deptChair->dc_dept_id))
            ->where('course_is_active', true)
            ->orderBy('course_code')
            ->get();

        $facultyLoad = $this->buildFacultyLoad($faculty, $semester, $deptChair);

        $facultyStats = [
            'total'            => $facultyLoad->count(),
            'near_limit_day'   => $facultyLoad->where('day.near_limit', true)->count(),
            'attention'        => $facultyLoad->whereIn('status', ['Near Limit', 'Over Limit'])->count(),
            'over_limit'       => $facultyLoad->where('status', 'Over Limit')->count(),
            'workload_overrides' => $facultyLoad->sum('workload_override_count'),
        ];

        $managedFacultyQuery = $this->facultyForChair($deptChair);
        $accountStats = [
            'total'    => (clone $managedFacultyQuery)->count(),
            'active'   => (clone $managedFacultyQuery)
                ->whereHas('user', fn (Builder $q) => $q->where('usr_is_active', true))
                ->count(),
            'inactive' => (clone $managedFacultyQuery)->where(function (Builder $q) {
                $q->whereHas('user', fn (Builder $u) => $u->where('usr_is_active', false))
                    ->orWhereDoesntHave('user');
            })->count(),
        ];

        return view('chair.manage_faculty', compact(
            'deptChair',
            'department',
            'program',
            'academicYear',
            'semester',
            'semesters',
            'faculty',
            'facultyLoad',
            'facultyStats',
            'accountStats',
            'sections',
            'subjects',
            'designations'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'first_name'      => ['required', 'string', 'max:150', 'not_regex:/[<>]/', 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'middle_name'     => ['nullable', 'string', 'max:150', 'not_regex:/[<>]/', 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'last_name'       => ['required', 'string', 'max:150', 'not_regex:/[<>]/', 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'suffix'          => ['nullable', 'string', 'max:20', 'not_regex:/[<>]/'],
            'email'           => ['required', 'email', 'max:255', 'not_regex:/[<>]/'],
            'employee_id'     => ['nullable', 'string', 'max:255', 'not_regex:/[<>]/', Rule::unique('faculty', 'fac_employee_id')],
            'phone_number'    => ['required', 'string', 'max:20', 'regex:/^\+[1-9]\d{7,14}$/'],
            'rank'            => ['nullable', 'string', 'max:255', 'not_regex:/[<>]/'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time'])],
            'special_position' => ['nullable', 'string', 'exists:designations,name'],
            'address'         => ['nullable', 'string', 'max:255', 'not_regex:/[<>]/'],
            'password'        => ['required', 'string', 'min:8', 'confirmed', 'not_regex:/[<>]/'],
        ]);

        $data['email'] = mb_strtolower(trim($data['email']));
        if (User::query()->whereRaw('LOWER(usr_email) = ?', [$data['email']])->exists()) {
            return back()->withInput()->withErrors([
                'email' => 'This email is already registered. Use a different email address.',
            ]);
        }

        $chair    = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();
        $position = $data['special_position'] ?? null;

        if ($position && Designation::isLimitReached($position)) {
            return back()->withInput()->withErrors([
                'special_position' => "The designation '{$position}' has reached its maximum faculty limit.",
            ]);
        }
        $designation = $position ? Designation::where('name', $position)->firstOrFail() : null;

        $user = DB::transaction(function () use ($data, $chair, $position, $designation): User {
            $name = trim(implode(' ', array_filter([
                $data['first_name'],
                $data['middle_name'] ?? null,
                $data['last_name'],
                $data['suffix'] ?? null,
            ])));

            $user = User::create([
                'usr_name'          => $name,
                'usr_first_name'    => $data['first_name'],
                'usr_middle_name'   => $data['middle_name'] ?? null,
                'usr_last_name'     => $data['last_name'],
                'usr_suffix'        => $data['suffix'] ?? null,
                'usr_email'         => $data['email'],
                'usr_password_hash' => Hash::make($data['password']),
                'usr_role'          => 'faculty',
                'usr_is_active'     => true,
            ]);

            Faculty::create([
                'fac_usr_id'                     => $user->usr_id,
                'fac_college_id'                 => $chair->dc_college_id,
                'fac_dept_id'                    => $chair->dc_dept_id,
                'fac_first_name'                 => $data['first_name'],
                'fac_middle_name'                => $data['middle_name'] ?? null,
                'fac_last_name'                  => $data['last_name'],
                'fac_suffix'                     => $data['suffix'] ?? null,
                'fac_employee_id'                => $data['employee_id'] ?? null,
                'fac_phone_number'               => $data['phone_number'],
                'fac_address'                    => $data['address'] ?? null,
                'fac_rank'                       => $data['rank'] ?? null,
                'fac_employment_type'            => $data['employment_type'],
                'fac_special_position'           => $position,
                'fac_special_position_max_hours' => $designation?->day_cap,
            ]);

            return $user;
        });

        AuditActivityLogger::record(
            $request->user(),
            'Created faculty account',
            'faculty',
            'Created faculty account for ' . $user->usr_name . '.',
            $request->ip(),
            $user->usr_id
        );

        return redirect()->route('chair.faculty.index', array_filter([
            'semester' => $request->input('semester'),
        ]))->with('success', 'Faculty account created successfully.');
    }

    public function update(Request $request, string $facultyId)
    {
        $chair   = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();
        $faculty = $this->facultyForChair($chair)->with('user')->whereKey($facultyId)->firstOrFail();
        $user    = $faculty->user;
        abort_if(!$user, 404, 'The faculty account is not linked to a user.');

        $data = $request->validate([
            'first_name'      => ['required', 'string', 'max:150', 'not_regex:/[<>]/', 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'middle_name'     => ['nullable', 'string', 'max:150', 'not_regex:/[<>]/', 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'last_name'       => ['required', 'string', 'max:150', 'not_regex:/[<>]/', 'regex:/^[\p{L}\s\-\'\.]+$/u'],
            'suffix'          => ['nullable', 'string', 'max:20', 'not_regex:/[<>]/'],
            'email'           => ['required', 'email', 'max:255', 'not_regex:/[<>]/'],
            'employee_id'     => [
                'nullable', 'string', 'max:255', 'not_regex:/[<>]/',
                Rule::unique('faculty', 'fac_employee_id')->ignore($faculty->fac_id, 'fac_id'),
            ],
            'phone_number'    => ['required', 'string', 'max:20', 'regex:/^\+[1-9]\d{7,14}$/'],
            'rank'            => ['nullable', 'string', 'max:255', 'not_regex:/[<>]/'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time'])],
            'special_position' => ['nullable', 'string', 'exists:designations,name'],
            'address'         => ['nullable', 'string', 'max:255', 'not_regex:/[<>]/'],
            'usr_is_active'   => ['required', 'boolean'],
            'password'        => ['nullable', 'string', 'min:8', 'confirmed', 'not_regex:/[<>]/'],
        ]);

        $data['email'] = mb_strtolower(trim($data['email']));
        if (User::query()
            ->whereRaw('LOWER(usr_email) = ?', [$data['email']])
            ->where('usr_id', '!=', $user->usr_id)
            ->exists()) {
            return back()->withInput()->withErrors([
                'email' => 'This email is already registered. Use a different email address.',
            ]);
        }

        $position = $data['special_position'] ?? null;
        if ($position && Designation::isLimitReached($position, $faculty->fac_id)) {
            return back()->withInput()->withErrors([
                'special_position' => "The designation '{$position}' has reached its maximum faculty limit.",
            ]);
        }
        $designation = $position ? Designation::where('name', $position)->firstOrFail() : null;

        DB::transaction(function () use ($data, $faculty, $user, $position, $designation): void {
            $name = trim(implode(' ', array_filter([
                $data['first_name'],
                $data['middle_name'] ?? null,
                $data['last_name'],
                $data['suffix'] ?? null,
            ])));

            $user->fill([
                'usr_name'        => $name,
                'usr_first_name'  => $data['first_name'],
                'usr_middle_name' => $data['middle_name'] ?? null,
                'usr_last_name'   => $data['last_name'],
                'usr_suffix'      => $data['suffix'] ?? null,
                'usr_email'       => $data['email'],
                'usr_is_active'   => (bool) $data['usr_is_active'],
            ]);
            if (!empty($data['password'])) {
                $user->usr_password_hash = Hash::make($data['password']);
            }
            $user->save();

            $faculty->update([
                'fac_first_name'                 => $data['first_name'],
                'fac_middle_name'                => $data['middle_name'] ?? null,
                'fac_last_name'                  => $data['last_name'],
                'fac_suffix'                     => $data['suffix'] ?? null,
                'fac_employee_id'                => $data['employee_id'] ?? null,
                'fac_phone_number'               => $data['phone_number'],
                'fac_address'                    => $data['address'] ?? null,
                'fac_rank'                       => $data['rank'] ?? null,
                'fac_employment_type'            => $data['employment_type'],
                'fac_special_position'           => $position,
                'fac_special_position_max_hours' => $designation?->day_cap,
            ]);
        });

        AuditActivityLogger::record(
            $request->user(),
            'Updated faculty account',
            'faculty',
            'Updated faculty account for ' . $user->usr_name . '.',
            $request->ip(),
            $faculty->fac_id
        );

        return redirect()->route('chair.faculty.index', array_filter([
            'semester' => $request->input('semester'),
        ]))->with('success', 'Faculty account updated successfully.');
    }

    public function destroy(Request $request, string $facultyId)
    {
        $chair   = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();
        $faculty = $this->facultyForChair($chair)->with('user')->whereKey($facultyId)->firstOrFail();

        if ($faculty->studyLoads()->exists() || $faculty->schedules()->exists()) {
            return back()->with('error', "Remove this faculty member's study loads and schedules before deleting the account.");
        }

        try {
            DB::transaction(function () use ($faculty): void {
                $faculty->delete();
                $faculty->user?->delete();
            });
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if ($sqlState === '23503' || str_contains(strtolower($exception->getMessage()), 'foreign key')) {
                return back()->with('error', 'Cannot delete this faculty account because related records still depend on it.');
            }

            throw $exception;
        }

        AuditActivityLogger::record(
            $request->user(),
            'Deleted faculty account',
            'faculty',
            'Deleted faculty account ' . $faculty->full_name . '.',
            $request->ip(),
            $faculty->fac_id
        );

        return redirect()->route('chair.faculty.index', array_filter([
            'semester' => $request->input('semester'),
        ]))->with('success', 'Faculty account deleted successfully.');
    }

    public function assign(Request $request)
    {
        $data = $request->validate([
            'subj_id' => 'required|uuid|exists:course,course_id',
            'fac_id'  => 'required|uuid|exists:faculty,fac_id',
            'sec_id'  => 'required|uuid|exists:section,sec_id',
            'sem_id'  => 'required|uuid|exists:semester,sem_id',
            'shift'   => 'nullable|string|in:day,evening',
        ]);

        $data['shift'] = $data['shift'] ?? 'day';

        $faculty = Faculty::findOrFail($data['fac_id']);
        $subject = Course::findOrFail($data['subj_id']);

        $subjectHours = ScheduleAssignmentService::courseHours($subject);

        $isPartTime = $faculty->fac_employment_type === 'part_time';
        $maxHours   = ScheduleAssignmentService::facultyMaxHours($faculty, $data['shift']);

        $exists = Study_Load::where([
            'sl_fac_id'    => $data['fac_id'],
            'sl_course_id' => $data['subj_id'],
            'sl_sec_id'    => $data['sec_id'],
            'sl_sem_id'    => $data['sem_id'],
        ])->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'This faculty is already assigned that subject for this section and semester.',
            ], 422);
        }

        $scheduler = app(ScheduleAssignmentService::class);
        $currentHours = $scheduler->facultyHoursForLimit(
            $faculty,
            $data['fac_id'],
            $data['sem_id'],
            $data['shift']
        );

        if (($currentHours + $subjectHours) > $maxHours) {
            $label = $isPartTime ? 'part-time' : 'full-time';
            return response()->json([
                'success' => false,
                'message' => "Teaching-hour limit exceeded ({$label} max {$maxHours} hours"
                    . ($isPartTime ? ' shared across Day and Evening' : '') . "). "
                    . "Currently {$currentHours} hours; adding {$subjectHours} hours would total "
                    . ($currentHours + $subjectHours) . ' hours.',
            ], 422);
        }

        try {
            $load = DB::transaction(function () use ($data, $subjectHours) {
                $load = Study_Load::create([
                    'sl_id'          => (string) Str::uuid(),
                    'sl_fac_id'      => $data['fac_id'],
                    'sl_course_id'   => $data['subj_id'],
                    'sl_shift'       => $data['shift'],
                    'sl_sec_id'      => $data['sec_id'],
                    'sl_sem_id'      => $data['sem_id'],
                    'sl_assigned_by' => Auth::id(),
                    'sl_assigned_at' => now(),
                ]);

                $newTotal = app(ScheduleAssignmentService::class)
                    ->facultyHours($data['fac_id'], $data['sem_id']);

                $semester = Semester::find($data['sem_id']);

                $wl = \App\Models\Workload::firstOrNew([
                    'wl_fac_id' => $data['fac_id'],
                    'wl_sem_id' => $data['sem_id'],
                ]);

                if (!$wl->exists) {
                    $wl->wl_id = (string) Str::uuid();
                }
                $wl->wl_ay_id = $semester?->sem_ay_id
                    ?? AcademicYear::where('ay_is_active', true)->value('ay_id');
                $wl->wl_total_hours = $newTotal;
                $wl->wl_type = $wl->wl_type ?? 'regular';
                $wl->save();

                return $load;
            });
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Could not save the assignment. Please try again or contact an administrator.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => "Subject assigned (+{$subjectHours} teaching hours).",
            'load_id' => $load->sl_id,
        ]);
    }

    public function unassign($id)
    {
        $load = Study_Load::findOrFail($id);
        $facId = $load->sl_fac_id;
        $semId = $load->sl_sem_id;

        DB::transaction(function () use ($load, $facId, $semId) {
            // Delete orphaned overrides when the study load is unassigned
            WorkloadOverride::where('wlo_load_id', $load->sl_id)->delete();

            $load->delete();

            $newTotal = app(ScheduleAssignmentService::class)->facultyHours($facId, $semId);

            \App\Models\Workload::where('wl_fac_id', $facId)
                ->where('wl_sem_id', $semId)
                ->update(['wl_total_hours' => $newTotal]);
        });

        return response()->json(['success' => true, 'message' => 'Subject unassigned.']);
    }

    public function updateSpecialPosition(Request $request, string $facultyId)
    {
        $chair   = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();
        $faculty = $this->facultyForChair($chair)->whereKey($facultyId)->firstOrFail();

        $data = $request->validate([
            'special_position' => ['nullable', 'string', 'exists:designations,name'],
        ]);

        $position = $data['special_position'] ?? null;
        if ($position && Designation::isLimitReached($position, $faculty->fac_id)) {
            return back()->withErrors([
                'special_position' => "The designation '{$position}' has reached its maximum faculty limit.",
            ]);
        }

        $designation = $position ? Designation::where('name', $position)->first() : null;

        $faculty->fac_special_position           = $position;
        $faculty->fac_special_position_max_hours = $designation?->day_cap;
        $faculty->save();

        return back()->with('success', $position
            ? "{$faculty->full_name}'s special position and {$designation->day_cap}-hour limit were saved."
            : "{$faculty->full_name}'s special position was removed.");
    }

    private function facultyForChair(Dept_Chair $chair): Builder
    {
        return Faculty::query()
            ->where('fac_is_placeholder', false)
            ->when(
                $chair->dc_dept_id,
                fn (Builder $query) => $query->where('fac_dept_id', $chair->dc_dept_id),
                fn (Builder $query) => $query->where('fac_college_id', $chair->dc_college_id)
            );
    }

    /**
     * Read-only load / cap summary per faculty for the selected term.
     */
    private function buildFacultyLoad($faculty, ?Semester $semester, Dept_Chair $deptChair)
    {
        $facultyIds = $faculty->pluck('fac_id');

        $studyLoads = Study_Load::whereIn('sl_fac_id', $facultyIds)
            ->when(
                $semester,
                fn ($q) => $q->where('sl_sem_id', $semester->sem_id),
                fn ($q) => $q->whereRaw('1 = 0')
            )
            ->with(['subject', 'section', 'schedules'])
            ->get()
            ->groupBy('sl_fac_id');

        $workloadOverrides = $semester
            ? WorkloadOverride::with('approvedBy')
                ->where('wlo_semester_id', $semester->sem_id)
                ->whereIn('wlo_fac_id', $facultyIds)
                ->orderByDesc('created_at')
                ->get()
                ->groupBy('wlo_fac_id')
            : collect();

        return $faculty->map(function (Faculty $f) use ($studyLoads, $workloadOverrides, $deptChair) {
            $allLoads         = $studyLoads->get($f->fac_id, collect());
            $activeLoadIds    = $allLoads->pluck('sl_id')->map(fn($id) => (string) $id)->all();
            
            // Filter overrides to only those matching current active study loads for this faculty
            $facultyOverrides = $workloadOverrides->get($f->fac_id, collect())->filter(
                fn ($override) => in_array((string) $override->wlo_load_id, $activeLoadIds, true)
            );

            $shifts = collect(['day', 'evening'])->mapWithKeys(function (string $shift) use ($f, $allLoads) {
                $loads = $allLoads->filter(
                    fn ($load) => ($load->section?->sec_is_evening ? 'evening' : ($load->sl_shift ?? 'day')) === $shift
                );

                $totalUnits      = $loads->sum(fn ($sl) => (float) ($sl->subject?->course_units ?? 0));
                $isPartTime      = $f->fac_employment_type === 'part_time';
                $shiftHours      = ScheduleAssignmentService::scheduledHoursForLoads($loads);
                $combinedHours   = ScheduleAssignmentService::scheduledHoursForLoads($allLoads);
                $hoursAgainst    = $isPartTime ? $combinedHours : $shiftHours;
                $subjectCodes    = $loads->map(fn ($sl) => $sl->subject?->course_code)->filter()->unique()->implode(', ');
                $maxHours        = ScheduleAssignmentService::facultyMaxHours($f, $shift);
                $remaining       = max(0, $maxHours - $hoursAgainst);
                $nearMaxBuffer   = min(self::NEAR_MAX_BUFFER, max(1, $maxHours * 0.2));

                if ($hoursAgainst > $maxHours) {
                    $statusLabel = 'Over Limit'; $statusBadge = 'badge-red';
                } elseif ($hoursAgainst >= $maxHours) {
                    $statusLabel = 'Full'; $statusBadge = 'badge-red';
                } elseif ($hoursAgainst >= $maxHours - $nearMaxBuffer) {
                    $statusLabel = 'Near Max'; $statusBadge = 'badge-amber';
                } elseif ($hoursAgainst <= 0) {
                    $statusLabel = $isPartTime ? 'Part-time' : 'Available';
                    $statusBadge = $isPartTime ? 'badge-teal' : 'badge-blue';
                } elseif ($isPartTime) {
                    $statusLabel = 'Part-time'; $statusBadge = 'badge-teal';
                } else {
                    $statusLabel = 'OK'; $statusBadge = 'badge-green';
                }

                return [$shift => [
                    'total_units'    => $totalUnits,
                    'total_hours'    => $shiftHours,
                    'limit_hours'    => $hoursAgainst,
                    'remaining'      => $remaining,
                    'max_hours'      => $maxHours,
                    'is_part_time'   => $isPartTime,
                    'status_label'   => $statusLabel,
                    'status_badge'   => $statusBadge,
                    'subjects'       => $subjectCodes !== '' ? $subjectCodes : '—',
                    // Near the cap (within buffer) but not yet over it.
                    'near_limit'     => in_array($statusLabel, ['Near Max', 'Full'], true),
                ]];
            });

            $day       = $shifts['day'];
            $evening   = $shifts['evening'];
            $isPartTime = $f->fac_employment_type === 'part_time';
            $totalHours = $day['total_hours'] + $evening['total_hours'];

            $overLimit = in_array('Over Limit', [$day['status_label'], $evening['status_label']], true);
            $nearLimit = $overLimit
                || in_array('Near Max', [$day['status_label'], $evening['status_label']], true)
                || in_array('Full', [$day['status_label'], $evening['status_label']], true);
            $status = $overLimit ? 'Over Limit' : ($nearLimit ? 'Near Limit' : ($totalHours > 0 ? 'Within Limit' : 'No Load'));

            return [
                'id'                => $f->fac_id,
                'name'              => $f->full_name,
                'first_name'        => $f->fac_first_name,
                'middle_name'       => $f->fac_middle_name,
                'last_name'         => $f->fac_last_name,
                'suffix'            => $f->fac_suffix,
                'employee_id'       => $f->fac_employee_id,
                'phone_number'      => $f->fac_phone_number,
                'address'           => $f->fac_address,
                'email'             => $f->user?->usr_email,
                'profile_image'     => $f->fac_profile_image,
                'rank'              => $f->fac_rank,
                'is_active'         => (bool) ($f->user?->usr_is_active ?? false),
                'can_manage'        => $deptChair->dc_dept_id
                    ? $f->fac_dept_id === $deptChair->dc_dept_id
                    : $f->fac_college_id === $deptChair->dc_college_id,
                'employment'        => $f->fac_employment_type,
                'special_position'  => $f->fac_special_position,
                'special_position_max_hours' => $f->fac_special_position
                    ? Designation::where('name', $f->fac_special_position)->value('day_cap') : null,
                'subjects'          => collect([$day['subjects'], $evening['subjects']])
                    ->reject(fn ($c) => $c === '—')->unique()->implode(', ') ?: '—',
                'total_units'       => $day['total_units'] + $evening['total_units'],
                'total_hours'       => $totalHours,
                'day'               => $day,
                'evening'           => $evening,
                'status'            => $status,
                'status_color'      => $overLimit ? 'rose' : ($nearLimit ? 'amber' : ($totalHours > 0 ? 'emerald' : 'slate')),
                'workload_override_count' => $facultyOverrides->count(),
                'workload_overrides' => $facultyOverrides->map(fn (WorkloadOverride $o) => [
                    'designation' => $o->wlo_designation,
                    'hours_after' => $o->wlo_hours_after,
                    'cap_hours'   => $o->wlo_cap_hours,
                    'reason'      => $o->wlo_reason,
                    'approved_by' => $o->approvedBy?->usr_name ?? 'Unknown',
                    'created_at'  => $o->created_at,
                ])->values(),
            ];
        })->values();
    }
}
