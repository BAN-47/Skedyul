<?php

namespace App\Http\Controllers\Chair;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Dept_Chair;
use App\Models\Faculty;
use App\Models\Schedule;
use App\Models\Schedule_Submission;
use App\Models\Section;
use App\Models\Semester;
use App\Models\Course;
use App\Models\CourseReference;
use App\Models\Departments;
use App\Services\ScheduleAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PbsController extends Controller
{
    public function __construct(private ScheduleAssignmentService $scheduler) {}

    /**
     * Resolve the logged-in department chair's assigned program.
     * Each program (BSIS, BSIT, BSCE, …) has its own chair.
     */
    private function chairProgramId(): ?string
    {
        $user = Auth::user();
        if (!$user) {
            return null;
        }

        $chair = Dept_Chair::where('dc_usr_id', $user->usr_id)->first();

        return $chair?->dc_dept_id;
    }

    private function chairCollegeId(): ?string
    {
        $chair = Dept_Chair::with('program')
            ->where('dc_usr_id', Auth::id())
            ->first();

        return $chair?->program?->dept_college_id ?? $chair?->dc_college_id;
    }

    /** Selected semester row, defaulting to the official active semester. */
    private function activeSemester(?string $selectedId = null): ?object
    {
        $semesterQuery = DB::table('semester as s')
            ->leftJoin('academic_year as ay', 'ay.ay_id', '=', 's.sem_ay_id')
            ->select('s.*', 'ay.ay_academic_year', 'ay.ay_year_label', 'ay.ay_is_active');
        $sem = $selectedId
            ? (clone $semesterQuery)->where('s.sem_id', $selectedId)->first()
            : null;
        $sem ??= (clone $semesterQuery)->where('s.sem_is_active', true)->first();
        $sem ??= (clone $semesterQuery)->orderByDesc('s.sem_start_date')->first();
        if (!$sem) {
            return null;
        }

        $year = $sem->ay_academic_year ?? $sem->ay_year_label ?? null;
        if (!$year) {
            $activeAy = DB::table('academic_year')->where('ay_is_active', true)->first();
            $year = $activeAy->ay_academic_year ?? $activeAy->ay_year_label ?? '';
        }
        $semName = $sem->sem_name ?? '';
        $yearDisp = $year !== '' ? str_replace('-', ' - ', $year) : '';
        $sem->label = trim($semName . ($yearDisp !== '' ? ', AY ' . $yearDisp : ''));
        $officialSemesterName = DB::table('semester')->where('sem_is_active', true)->value('sem_name');
        if (isset($sem->ay_is_active) && !(bool) $sem->ay_is_active) {
            $sem->label .= ' (Archived · View only)';
        } elseif ((bool) $sem->sem_is_active) {
            $sem->label .= ' (Current)';
        } elseif ((bool) ($sem->ay_is_active ?? false)
            && $semName === '2nd Semester'
            && $officialSemesterName === '1st Semester'
            && (bool) ($sem->sem_is_plotting_enabled ?? false)) {
            $sem->label .= ' (Advance plotting)';
        } elseif ((bool) ($sem->ay_is_active ?? false)
            && $semName === '2nd Semester'
            && $officialSemesterName === '1st Semester') {
            $sem->label .= ' (Upcoming · View only)';
        } else {
            $sem->label .= ' (View only)';
        }
        $sem->ay_academic_year = $year;
        return $sem;
    }

    /**
     * PBS page — scoped to the chair's program only.
     * BSIS chair sees only BSIS programs/sections (BSIS 1-A, BSIS 2-B, …).
     * Semester defaults to the official active semester, or the latest term if none is active.
     */
    public function index(Request $request)
    {
        $progId = $this->chairProgramId();
        $dept = Departments::find($progId);
        $collegeId = $dept?->dept_college_id;
        $allDepartments = $collegeId ? Departments::where('dept_college_id', $collegeId)->orderBy('dept_code')->get() : collect();

        // Default to logged-in chair's department unless they select another one.
        $selectedDeptId = $request->query('department', $progId);

        if (!$progId) {
            return response()->view('chair.PBS', [
                'schedules'        => collect(),
                'subjects'         => collect(),
                'faculty'          => collect(),
                'sections'         => collect(),
                'programs'         => collect(),
                'departments'      => collect(),
                'academicYears'    => collect(),
                'semesters'        => collect(),
                'rooms'            => collect(),
                'filters'          => [],
                'selectedDate'     => $request->query('date'),
                'chairProgram'     => null,
                'chairDepartment'  => null,
                'activeSemester'   => $this->activeSemester(),
                'reuseSourceSemesterId' => null,
                'reuseDestinationSemester' => null,
                'canReuseSchedules' => false,
                'canPlotSelectedSemester' => false,
                'selectedSection'  => null,
                'pbsSubmission'    => null,
                'canSubmitPbs'     => false,
                'signoff'          => app(\App\Services\ScheduleSignoffService::class)->names(),
                'error'            => 'Your account is not linked to a department. Contact the system administrator.',
            ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                ->header('Pragma', 'no-cache');
        }

        $filters = $request->only(['section']);
        $filters['department'] = $selectedDeptId;

        $requestedAcademicYearId = $request->query('academic_year');
        $activeSem = $this->activeSemester($request->query('semester'));
        if ($requestedAcademicYearId && (string) ($activeSem?->sem_ay_id ?? '') !== (string) $requestedAcademicYearId) {
            $firstSemesterId = DB::table('semester')
                ->where('sem_ay_id', $requestedAcademicYearId)
                ->orderByRaw("CASE WHEN sem_name = '1st Semester' THEN 0 ELSE 1 END")
                ->orderBy('sem_start_date')
                ->value('sem_id');
            $activeSem = $firstSemesterId ? $this->activeSemester((string) $firstSemesterId) : $activeSem;
        }
        $selectedAcademicYearId = $activeSem?->sem_ay_id ?? $requestedAcademicYearId;
        $canPlotSelectedSemester = $activeSem && $this->semesterIsWritable($activeSem->sem_id);
        $filters['semester'] = $activeSem->sem_id ?? null;
        $shiftKey = $request->query('shift', 'day') === 'night' ? 'evening' : 'day';
        $sectionShiftFilter = in_array($request->query('section_shift', 'all'), ['all', 'day', 'evening'], true)
            ? $request->query('section_shift', 'all')
            : 'all';
        $sectionYearFilter = in_array($request->query('section_year', 'all'), ['all', '1', '2', '3', '4'], true)
            ? $request->query('section_year', 'all')
            : 'all';

        // Use each section's saved attributes for the selected year. Section
        // identity itself stays stable while archived schedules keep their year.
        $sectionQuery = Section::query()->whereIn('sec_dept_id', $allDepartments->pluck('dept_id'));
        if ($selectedAcademicYearId && Schema::hasTable('section_academic_year')) {
            $sectionQuery->whereHas('academicYearDetails', fn ($query) => $query->where('say_ay_id', $selectedAcademicYearId))
                ->with(['academicYearDetails' => fn ($query) => $query->where('say_ay_id', $selectedAcademicYearId)]);
        } elseif ($selectedAcademicYearId) {
            $sectionQuery->where('sec_ay_id', $selectedAcademicYearId);
        }
        $sections = $sectionQuery->orderBy('sec_name')->get();
        if ($selectedAcademicYearId && Schema::hasTable('section_academic_year')) {
            $sections->each(function (Section $section) {
                $detail = $section->academicYearDetails->first();
                if ($detail) {
                    $section->sec_name = $detail->say_sec_name;
                    $section->sec_year_level = $detail->say_year_level;
                    $section->sec_no_of_student = $detail->say_no_of_student;
                    $section->sec_max_capacity = $detail->say_max_capacity;
                    $section->sec_status = $detail->say_status;
                    $section->sec_is_evening = $detail->say_is_evening;
                }
            });
        }

        $schedules = collect();
        if (!empty($filters['section'])) {
            $sectionOk = $sections->contains('sec_id', $filters['section']);
            if ($sectionOk) {
                $schedules = Schedule::query()
                    ->where('sch_sec_id', $filters['section'])
                    ->when(
                        !empty($filters['semester']),
                        fn($q) => $q->where('sch_sem_id', $filters['semester']),
                        fn($q) => $q->whereRaw('1 = 0')
                    )
                    ->where('sch_is_active', true)
                    ->when(
                        $shiftKey === 'evening',
                        fn($q) => $q->whereRaw("sch_start_time::time < TIME '22:00' AND sch_end_time::time > TIME '16:00'"),
                        fn($q) => $q->whereRaw("sch_start_time::time < TIME '16:00' AND sch_end_time::time > TIME '07:00'")
                    )
                    ->with(['subject', 'faculty', 'section', 'room', 'semester'])
                    ->orderBy('sch_day')
                    ->orderBy('sch_start_time')
                    ->get();
            }
        }

        $programs = Departments::where('dept_id', $progId)->get();

        $selectedSection = null;
        if (!empty($filters['section'])) {
            $selectedSection = $sections->firstWhere('sec_id', $filters['section']);
        }
        $reuseSourceSemesterId = $activeSem && ! (bool) ($activeSem->sem_is_active ?? false)
            ? (string) $activeSem->sem_id
            : null;
        $reuseDestinationSemester = app(\App\Services\ScheduleReuseService::class)
            ->destinationSemesterForSource($reuseSourceSemesterId);

        $canSubmitPbs = $selectedSection
            && (string) $selectedSection->sec_dept_id === (string) $progId;
        $pbsSubmission = $canSubmitPbs && $activeSem
            ? Schedule_Submission::query()
            ->where('schsub_type', 'pbs')
            ->where('schsub_dept_id', $progId)
            ->where('schsub_sem_id', $activeSem->sem_id)
            ->where('schsub_sec_id', $selectedSection->sec_id)
            ->first()
            : null;

        $summaryShift = $selectedSection?->sec_is_evening ? 'evening' : $shiftKey;
        $summarySchedules = $schedules;
        if ($selectedSection?->sec_is_evening) {
            $summarySchedules = Schedule::query()
                ->where('sch_sec_id', $selectedSection->sec_id)
                ->when(
                    !empty($filters['semester']),
                    fn($query) => $query->where('sch_sem_id', $filters['semester']),
                    fn($query) => $query->whereRaw('1 = 0')
                )
                ->where('sch_is_active', true)
                ->with(['subject', 'faculty', 'section', 'room', 'semester'])
                ->orderBy('sch_day')
                ->orderBy('sch_start_time')
                ->get();
        }

        // Category browsing is global; without a category, scope the subject
        // list to the selected section and active semester.
        // course_year_level: 1–4 | course_semester: 1 = 1st sem, 2 = 2nd sem
        $selectedCategory = $request->query('category');

        $subjectsQuery = Course::with('program')
            ->where('course_is_active', true)
            ->orderBy('course_code');

        if (!empty($selectedCategory)) {
            $subjectsQuery->where('course_category', $selectedCategory);
        } else {
            if ($selectedSection?->sec_dept_id) {
                $subjectsQuery->where('course_dept_id', $selectedSection->sec_dept_id);
            }
            if (!empty($selectedSection?->sec_year_level)) {
                $subjectsQuery->where('course_year_level', (int) $selectedSection->sec_year_level);
            }

            $semNum = null;
            $semName = strtolower((string) ($activeSem->sem_name ?? ''));
            if (str_contains($semName, '2nd') || str_contains($semName, 'second')) {
                $semNum = 2;
            } elseif (str_contains($semName, '1st') || str_contains($semName, 'first')) {
                $semNum = 1;
            }
            if ($semNum !== null) {
                $subjectsQuery->where('course_semester', $semNum);
            }
        }

        $subjects = $subjectsQuery->get();

        // Keep the original course record for global category browsing, then add
        // one picker entry for each shared-course link in this chair's college.
        // The link supplies the target department/year/semester used by sections.
        $allSubjects = Course::with('program')->where('course_is_active', true)
            ->orderBy('course_code')->get();
        $referenceLinks = CourseReference::with('course.program')
            ->whereIn('dept_id', $allDepartments->pluck('dept_id'))
            ->get();
        foreach ($referenceLinks as $link) {
            if (!$link->course || !$link->course->course_is_active) {
                continue;
            }
            $referenceSubject = clone $link->course;
            $referenceSubject->course_dept_id = $link->dept_id;
            $referenceSubject->course_year_level = $link->year_level;
            $referenceSubject->course_semester = $link->semester;
            $referenceSubject->picker_is_reference = true;
            $allSubjects->push($referenceSubject);
        }

        // Get ALL unique categories in DB (global, no semester filter)
        $categories = Course::query()
            ->whereNotNull('course_category')
            ->where('course_category', '!=', '')
            ->distinct()
            ->orderBy('course_category')
            ->pluck('course_category');

        $prog = $programs->first();
        // Include faculty linked to user accounts across every college. Assignment
        // validation below still enforces the active-account scheduling rule.
        $faculty = Faculty::query()
            ->where(function ($query) {
                $query->whereHas('user')->orWhere('fac_is_placeholder', true);
            })
            ->orderBy('fac_last_name')
            ->orderBy('fac_first_name')
            ->get();

        $officialSemesterName = DB::table('semester')->where('sem_is_active', true)->value('sem_name');

        return response()->view('chair.PBS', [
            'schedules'        => $schedules,
            'subjects'         => $subjects,
            'allSubjects'      => $allSubjects,
            'faculty'          => $faculty,
            'sections'         => $sections,
            'programs'         => $allDepartments,
            'departments'      => $allDepartments,
            'allDepartments'   => $allDepartments,
            'selectedDeptId'   => $selectedDeptId,
            'sectionShiftFilter' => $sectionShiftFilter,
            'sectionYearFilter' => $sectionYearFilter,
            'categories'       => $categories,
            'selectedCategory' => $selectedCategory,
            'academicYears' => AcademicYear::query()->orderByDesc('ay_academic_year')->get(),
            'reuseSourceSemesterId' => $reuseSourceSemesterId,
            'reuseDestinationSemester' => $reuseDestinationSemester,
            'canReuseSchedules' => (bool) $reuseDestinationSemester,
            'selectedAcademicYearId' => $selectedAcademicYearId,
            // Labels like "2026-2027 1st Sem"
            'semesters'     => DB::table('semester as s')
                ->leftJoin('academic_year as ay', 'ay.ay_id', '=', 's.sem_ay_id')
                ->when($selectedAcademicYearId, fn ($query) => $query->where('s.sem_ay_id', $selectedAcademicYearId))
                ->where(function ($query) use ($officialSemesterName) {
                    $query->where('s.sem_is_active', true)
                        ->orWhereNull('s.sem_ay_id')
                        ->orWhere('ay.ay_is_active', false)
                        ->orWhere(function ($previousSemester) use ($officialSemesterName) {
                            $previousSemester->where('ay.ay_is_active', true)
                                ->where('s.sem_name', '1st Semester')
                                ->where('s.sem_is_active', false)
                                ->whereRaw('? = ?', [$officialSemesterName, '2nd Semester']);
                        })
                        ->orWhere(function ($advance) {
                            $advance->where('ay.ay_is_active', true)
                                ->where('s.sem_name', '2nd Semester')
                                ->where('s.sem_is_plotting_enabled', true);
                        });
                })
                ->orderByDesc('s.sem_start_date')
                ->select([
                    's.sem_id',
                    's.sem_name',
                    's.sem_is_active',
                    's.sem_is_plotting_enabled',
                    's.sem_start_date',
                    's.sem_ay_id',
                    'ay.ay_academic_year',
                    'ay.ay_year_label',
                    'ay.ay_is_active',
                ])
                ->get()
                ->map(function ($sem) use ($officialSemesterName) {
                    $label = trim((string) ($sem->sem_name ?? ''));
                    if (!empty($sem->sem_is_active)) {
                        $label .= ' (Current)';
                    } elseif (isset($sem->ay_is_active) && !(bool) $sem->ay_is_active) {
                        $label .= ' (Archived · View only)';
                    } elseif ($sem->sem_name === '1st Semester' && $officialSemesterName === '2nd Semester') {
                        $label .= ' (Archived · View only)';
                    } elseif ((bool) ($sem->ay_is_active ?? false)
                        && $sem->sem_name === '2nd Semester'
                        && $officialSemesterName === '1st Semester'
                        && !empty($sem->sem_is_plotting_enabled)) {
                        $label .= ' (Advance plotting)';
                    } elseif ((bool) ($sem->ay_is_active ?? false)
                        && $sem->sem_name === '2nd Semester'
                        && $officialSemesterName === '1st Semester') {
                        $label .= ' (Upcoming · View only)';
                    } else {
                        $label .= ' (View only)';
                    }
                    $sem->label = $label !== '' ? $label : $sem->sem_name;
                    return $sem;
                }),
            'rooms'         => DB::table('room')->where('room_is_available', true)
                ->orderBy('room_name')->get(),
            'filters'       => $filters,
            'selectedDate'  => $request->query('date'),
            'chairProgram'     => $allDepartments->first(),
            'chairDepartment'  => $allDepartments->first(),
            'activeSemester'   => $activeSem,
            'canPlotSelectedSemester' => (bool) $canPlotSelectedSemester,
            'selectedSection'  => $selectedSection,
            'pbsSubmission'    => $pbsSubmission,
            'canSubmitPbs'     => (bool) $canSubmitPbs,
            'selectedShift'    => $shiftKey,
            'summaryShift'     => $summaryShift,
            'summarySchedules' => $summarySchedules,
            'signoff'          => app(\App\Services\ScheduleSignoffService::class)->names(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    private function validated(Request $request, bool $multipleDays = false): array
    {
        $data = $request->validate([
            'subj_id'    => 'required|uuid|exists:course,course_id',
            'fac_id'     => 'required|uuid|exists:faculty,fac_id',
            'sec_id'     => 'required|uuid|exists:section,sec_id',
            'room_id'    => 'required|uuid|exists:room,room_id',
            'sem_id'     => 'required|uuid|exists:semester,sem_id',
            'day'        => $multipleDays ? 'prohibited' : 'required|string|in:Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday',
            'shift'      => 'required|string|in:day,evening',
            'days'       => $multipleDays ? 'required|array|min:1' : 'prohibited',
            'days.*'     => 'required|string|in:Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday',
            'workload_override' => 'sometimes|boolean',
            'workload_override_reason' => 'required_if:workload_override,true,1|nullable|string|max:1000',
            'start_time' => ['required', 'date_format:H:i', 'regex:/^\d{2}:[03]0$/', 'after_or_equal:07:00', 'before:22:00'],
            'end_time'   => ['required', 'date_format:H:i', 'regex:/^\d{2}:[03]0$/', 'after:start_time', 'before_or_equal:22:00'],
        ]);

        $collegeId = $this->chairCollegeId();
        $section = Section::with('program')->findOrFail($data['sec_id']);
        if (!$collegeId || (string) $section->program?->dept_college_id !== (string) $collegeId) {
            abort(403, 'You can only schedule sections within your college.');
        }
        if (!$this->semesterIsWritable($data['sem_id'])) {
            abort(403, 'This semester is archived or not enabled for plotting.');
        }

        return $data;
    }

    private function semesterIsWritable(string $semesterId): bool
    {
        $semester = DB::table('semester as s')
            ->leftJoin('academic_year as ay', 'ay.ay_id', '=', 's.sem_ay_id')
            ->where('s.sem_id', $semesterId)
            ->first(['s.sem_name', 's.sem_is_active', 's.sem_is_plotting_enabled', 's.sem_ay_id', 'ay.ay_is_active']);

        $officialSemesterName = DB::table('semester')->where('sem_is_active', true)->value('sem_name');

        return $semester && (((bool) $semester->sem_is_active && (bool) $semester->ay_is_active)
            || (!empty($semester->ay_is_active)
                && $semester->sem_name === '2nd Semester'
                && $officialSemesterName === '1st Semester'
                && (bool) $semester->sem_is_plotting_enabled));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        $result = $this->scheduler->assignMultiple($data);

        return response()->json($result, $result['success'] ? 201 : 422);
    }

    public function update(Request $request, string $id)
    {
        $departmentId = $this->chairProgramId();
        if (!$departmentId || !Schedule::whereKey($id)
            ->whereHas('section', fn($query) => $query->where('sec_dept_id', $departmentId))
            ->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'You can only update schedules within your department.',
            ], 403);
        }

        $data = $this->validated($request);
        $schedule = Schedule::find($id);
        if (!$schedule || (string) $schedule->sch_sem_id !== (string) $data['sem_id']) {
            return response()->json([
                'success' => false,
                'message' => 'The schedule is not part of the selected semester.',
            ], 404);
        }
        $result = $this->scheduler->update($id, $data);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function destroy(Request $request, string $id)
    {
        $data = $request->validate([
            'sem_id' => 'required|uuid|exists:semester,sem_id',
        ]);
        if (!$this->semesterIsWritable($data['sem_id'])) {
            return response()->json(['success' => false, 'message' => 'Archived semesters are read-only.'], 403);
        }
        $schedule = Schedule::find($id);
        if (!$schedule || (string) $schedule->sch_sem_id !== (string) $data['sem_id']) {
            return response()->json([
                'success' => false,
                'message' => 'The schedule is not part of the selected semester.',
            ], 404);
        }

        $departmentId = $this->chairProgramId();
        $schedule = Schedule::with('section.program')->find($id);
        if (!$departmentId || !$schedule?->section || (string) $schedule->section->sec_dept_id !== (string) $departmentId) {
            return response()->json([
                'success' => false,
                'message' => 'You can only delete schedules within your department.',
            ], 403);
        }

        return response()->json($this->scheduler->delete($id));
    }

    public function clear(Request $request)
    {
        $data = $request->validate([
            'section' => 'required|uuid|exists:section,sec_id',
            'semester' => 'required|uuid|exists:semester,sem_id',
        ]);
        if (!$this->semesterIsWritable($data['semester'])) {
            return response()->json(['success' => false, 'message' => 'Archived semesters are read-only.'], 403);
        }
        $sectionId = $data['section'];

        $departmentId = $this->chairProgramId();
        $owns = $departmentId && Section::where('sec_id', $sectionId)
            ->where('sec_dept_id', $departmentId)
            ->exists();
        if (!$owns) {
            return response()->json([
                'success' => false,
                'message' => 'You can only clear schedules within your department.',
            ], 403);
        }

        $query = Schedule::where('sch_sec_id', $sectionId)
            ->where('sch_sem_id', $data['semester']);

        $schedules = $query->get(['sch_id', 'sch_load_id', 'sch_fac_id', 'sch_sem_id']);
        $ids = $schedules->pluck('sch_load_id');

        Schedule::whereIn('sch_id', $schedules->pluck('sch_id'))->delete();
        \App\Models\Study_Load::whereIn('sl_id', $ids)->delete();
        $schedules->unique(fn($schedule) => $schedule->sch_fac_id . '|' . $schedule->sch_sem_id)
            ->each(fn($schedule) => $this->scheduler->syncWorkload($schedule->sch_fac_id, $schedule->sch_sem_id));

        return response()->json(['success' => true, 'message' => 'Cleared.']);
    }

    /**
     * Save number of students for the selected section (sec_no_of_student).
     * Chair may update sections within their college.
     */
    public function updateStudents(Request $request)
    {
        $data = $request->validate([
            'sec_id'            => 'required|uuid|exists:section,sec_id',
            'sec_no_of_student' => 'required|integer|min:0|max:500',
            'academic_year_id'  => 'nullable|uuid|exists:academic_year,ay_id',
        ]);

        $collegeId = $this->chairCollegeId();
        $section = Section::where('sec_id', $data['sec_id'])->first();

        if (!$section) {
            return response()->json(['success' => false, 'message' => 'Section not found.'], 404);
        }

        if (!$collegeId || !Departments::where('dept_id', $section->sec_dept_id)->where('dept_college_id', $collegeId)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'You can only update sections within your college.',
            ], 403);
        }

        DB::transaction(function () use ($section, $data): void {
            $section->sec_no_of_student = $data['sec_no_of_student'];
            $section->save();

            // PBS reads the selected year's student count from this table.
            // Keep it in sync or the old value (often 0) returns after reload.
            if (!Schema::hasTable('section_academic_year')) {
                return;
            }

            $academicYearId = $data['academic_year_id']
                ?? DB::table('academic_year')->where('ay_is_active', true)->value('ay_id');
            if (!$academicYearId) {
                return;
            }

            $detailQuery = DB::table('section_academic_year')
                ->where('say_sec_id', $section->sec_id)
                ->where('say_ay_id', $academicYearId);
            if ($detailQuery->exists()) {
                $detailQuery->update([
                    'say_no_of_student' => $data['sec_no_of_student'],
                    'updated_at' => now(),
                ]);
                return;
            }

            DB::table('section_academic_year')->insert([
                'say_id' => (string) \Illuminate\Support\Str::uuid(),
                'say_sec_id' => $section->sec_id,
                'say_ay_id' => $academicYearId,
                'say_dept_id' => $section->sec_dept_id,
                'say_sec_name' => $section->sec_name,
                'say_year_level' => $section->sec_year_level,
                'say_no_of_student' => $data['sec_no_of_student'],
                'say_max_capacity' => $section->sec_max_capacity,
                'say_status' => $section->sec_status ?? 'active',
                'say_is_evening' => (bool) $section->sec_is_evening,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Number of students saved for ' . ($section->sec_name ?? 'section') . '.',
            'sec_no_of_student' => (int) $section->sec_no_of_student,
        ]);
    }

    /**
     * Fetch schedules for a department+section+shift (AJAX for PBS grid).
     */
    public function fetchSchedules(Request $request)
    {
        $progId = $this->chairProgramId();
        if (!$progId) {
            return response()->json(['success' => false, 'message' => 'Not linked to a department.'], 403);
        }

        $data = $request->validate([
            'department' => 'required|uuid|exists:department,dept_id',
            'section'    => 'required|uuid|exists:section,sec_id',
            'semester'   => 'required|uuid|exists:semester,sem_id',
            'shift'      => 'required|in:day,evening',
        ]);

        $dept = Departments::find($data['department']);
        $section = Section::find($data['section']);

        if (!$dept || !$section) {
            return response()->json(['success' => false, 'message' => 'Department or section not found.'], 404);
        }

        if ($section->sec_dept_id !== $dept->dept_id) {
            return response()->json(['success' => false, 'message' => 'Section does not belong to selected department.'], 403);
        }

        // Use the assigned department's college as the source of truth, just
        // like the PBS page and export. Existing chair rows may have a stale
        // dc_college_id value.
        $chairCollegeId = $this->chairCollegeId();
        if (!$chairCollegeId || (string) $chairCollegeId !== (string) $dept->dept_college_id) {
            return response()->json(['success' => false, 'message' => 'Not authorized for this department.'], 403);
        }

        $activeSem = $this->activeSemester($data['semester']);
        if (!$activeSem) {
            return response()->json(['success' => false, 'message' => 'No active semester set.'], 422);
        }

        $shiftKey = $request->input('shift');

        $schedules = Schedule::query()
            ->where('sch_sec_id', $data['section'])
            ->when(
                $activeSem,
                fn($q) => $q->where('sch_sem_id', $activeSem->sem_id),
                fn($q) => $q->whereRaw('1 = 0')
            )
            ->where('sch_is_active', true)
            ->when(
                $shiftKey === 'evening',
                fn($q) => $q->whereRaw("sch_start_time::time < TIME '22:00' AND sch_end_time::time > TIME '16:00'"),
                fn($q) => $q->whereRaw("sch_start_time::time < TIME '16:00' AND sch_end_time::time > TIME '07:00'")
            )
            ->with(['subject', 'faculty', 'section', 'room', 'semester'])
            ->orderBy('sch_day')
            ->orderBy('sch_start_time')
            ->get()
            ->map(function ($sch) {
                return [
                    'id'           => $sch->sch_id,
                    'course_code'  => $sch->subject?->course_code ?? '',
                    'course_name'  => $sch->subject?->course_name ?? '',
                    'faculty_name' => \App\Services\FacultyNameFormatter::format($sch->faculty) ?: 'Unassigned',
                    'room_name'    => $sch->room?->room_name ?? '',
                    'day'          => $sch->sch_day,
                    'start_time'   => $sch->sch_start_time ? substr($sch->sch_start_time, 0, 5) : '',
                    'end_time'     => $sch->sch_end_time ? substr($sch->sch_end_time, 0, 5) : '',
                    'shift'        => $sch->sch_shift,
                ];
            });

        return response()->json([
            'success'   => true,
            'schedules' => $schedules,
            'section'   => [
                'id'          => $section->sec_id,
                'name'        => $section->sec_name,
                'year_level'  => $section->sec_year_level,
            ],
        ]);
    }
}
