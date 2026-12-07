<?php

namespace App\Http\Controllers\Chair;

use App\Http\Controllers\Controller;
use App\Models\Dean;
use App\Models\Faculty;
use App\Models\Schedule;
use App\Models\Study_Load;
use App\Models\Course;
use App\Models\CourseReference;
use App\Models\Departments;
use App\Models\College;
use App\Models\Section;
use App\Services\ScheduleAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Models\Semester;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class PbtController extends Controller
{
    public function __construct(private ScheduleAssignmentService $scheduler) {}

    private function chairCollegeId(): ?string
    {
        $chair = \App\Models\Dept_Chair::with('program')
            ->where('dc_usr_id', Auth::id())
            ->first();

        return $chair?->program?->dept_college_id ?? $chair?->dc_college_id;
    }

    public function index(Request $request)
    {
        $filters = $request->only(['program']);

        // Chairs can work across departments within their assigned college.
        $deptId = \App\Models\Dept_Chair::where(
            'dc_usr_id',
            \Illuminate\Support\Facades\Auth::id()
        )->value('dc_dept_id');

        $semesterQuery = DB::table('semester as s')
            ->leftJoin('academic_year as ay', 'ay.ay_id', '=', 's.sem_ay_id')
            ->select('s.*', 'ay.ay_academic_year', 'ay.ay_year_label', 'ay.ay_is_active');
        $activeSem = $request->filled('semester')
            ? (clone $semesterQuery)->where('s.sem_id', $request->query('semester'))->first()
            : null;
        $activeSem ??= (clone $semesterQuery)
            ->where('s.sem_is_active', true)
            ->orderByDesc('s.sem_start_date')
            ->first();
        $activeSem ??= (clone $semesterQuery)
            ->orderByDesc('s.sem_start_date')
            ->first();
        $requestedAcademicYearId = $request->query('academic_year');
        if ($requestedAcademicYearId && (string) ($activeSem->sem_ay_id ?? '') !== (string) $requestedAcademicYearId) {
            $firstSemesterId = DB::table('semester')
                ->where('sem_ay_id', $requestedAcademicYearId)
                ->orderByRaw("CASE WHEN sem_name = '1st Semester' THEN 0 ELSE 1 END")
                ->orderBy('sem_start_date')
                ->value('sem_id');
            $activeSem = $firstSemesterId
                ? (clone $semesterQuery)->where('s.sem_id', $firstSemesterId)->first()
                : $activeSem;
        }
        $selectedAcademicYearId = $activeSem->sem_ay_id ?? $requestedAcademicYearId;
        if ($activeSem) {
            $year = $activeSem->ay_academic_year ?? $activeSem->ay_year_label ?? null;
            if (!$year) {
                $activeAy = DB::table('academic_year')->where('ay_is_active', true)->first();
                $year = $activeAy->ay_academic_year ?? $activeAy->ay_year_label ?? '';
            }
            $yearDisp = $year !== '' ? str_replace('-', ' - ', $year) : '';
            $activeSem->label = trim(($activeSem->sem_name ?? '') . ($yearDisp !== '' ? ', AY ' . $yearDisp : ''));
            $officialSemesterName = DB::table('semester')->where('sem_is_active', true)->value('sem_name');
            if (isset($activeSem->ay_is_active) && !(bool) $activeSem->ay_is_active) {
                $activeSem->label .= ' (Archived · View only)';
            } elseif ((bool) $activeSem->sem_is_active) {
                $activeSem->label .= ' (Current)';
            } elseif (
                (bool) ($activeSem->ay_is_active ?? false)
                && $activeSem->sem_name === '2nd Semester'
                && $officialSemesterName === '1st Semester'
                && (bool) ($activeSem->sem_is_plotting_enabled ?? false)
            ) {
                $activeSem->label .= ' (Advance plotting)';
            } elseif (
                (bool) ($activeSem->ay_is_active ?? false)
                && $activeSem->sem_name === '2nd Semester'
                && $officialSemesterName === '1st Semester'
            ) {
                $activeSem->label .= ' (Upcoming · View only)';
            } else {
                $activeSem->label .= ' (View only)';
            }
        }
        $canPlotSelectedSemester = $activeSem && $this->semesterIsWritable($activeSem->sem_id);
        $filters['semester'] = $activeSem->sem_id ?? null;
        $facultyId = $request->query('faculty');

        $shiftKey = $request->query('shift', 'day') === 'night' ? 'evening' : 'day';

        $semName = strtolower((string) ($activeSem->sem_name ?? ''));
        $semNum = null;
        if (str_contains($semName, '2nd') || str_contains($semName, 'second')) {
            $semNum = 2;
        } elseif (str_contains($semName, '1st') || str_contains($semName, 'first')) {
            $semNum = 1;
        }

        $chairDepartment = $deptId ? Departments::where('dept_id', $deptId)->first() : null;

        // Get all departments in the chair's college for department selector
        $collegeId = $chairDepartment?->dept_college_id;
        $allDepartments = $collegeId ? Departments::where('dept_college_id', $collegeId)->orderBy('dept_code')->get() : collect();

        // Keep the picker inside the chair's college. Chairs can select faculty
        // across departments in that college, but not outside their college.
        $allFaculty = Faculty::query()
            ->where('fac_is_placeholder', false)
            ->whereHas('user')
            ->when(
                $collegeId,
                fn($query) => $query->whereHas('program', fn($program) => $program->where('dept_college_id', $collegeId)),
                fn($query) => $query->whereRaw('1 = 0')
            )
            ->select('faculty.*')
            ->addSelect([
                'is_department_chair' => \App\Models\Dept_Chair::query()
                    ->selectRaw('1')->whereColumn('dc_usr_id', 'faculty.fac_usr_id')->limit(1),
                'is_dean' => Dean::query()
                    ->selectRaw('1')->whereColumn('dean_usr_id', 'faculty.fac_usr_id')->limit(1),
            ])
            ->orderBy('fac_last_name')
            ->orderBy('fac_first_name')
            ->get();
        $placeholderFaculty = app(\App\Services\UnassignedFacultyService::class)->faculty();

        // Reuse the eligible-faculty result for the selected teacher instead
        // of issuing a second remote lookup to Supabase.
        $selectedFaculty = $facultyId
            ? $allFaculty->firstWhere('fac_id', $facultyId)
            : null;

        $schedules = collect();
        if ($selectedFaculty) {
            $schedules = Schedule::query()
                ->where('sch_fac_id', $selectedFaculty->fac_id)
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
                ->with(['subject', 'section', 'room'])
                ->get();
        }

        $summarySchedules = collect();
        if ($selectedFaculty) {
            $summarySchedules = Schedule::query()
                ->where('sch_fac_id', $selectedFaculty->fac_id)
                ->when(
                    !empty($filters['semester']),
                    fn($q) => $q->where('sch_sem_id', $filters['semester']),
                    fn($q) => $q->whereRaw('1 = 0')
                )
                ->where('sch_is_active', true)
                ->whereHas('studyLoad', fn($q) => $q->where('sl_fac_id', $selectedFaculty->fac_id))
                ->with(['subject', 'section', 'room', 'studyLoad.subject', 'studyLoad.section'])
                ->orderBy('sch_day')
                ->orderBy('sch_start_time')
                ->get()
                ->filter(fn ($schedule) => $schedule->studyLoad
                    && ScheduleAssignmentService::workloadShiftForLoad($schedule->studyLoad) === $shiftKey)
                ->values();
        }

        // Every active department chair with a Faculty row can be selected.
        // Schedules store fac_id, so chairs/deans without a Faculty row cannot
        // be scheduled as teachers until that linked row exists.
        $facultyChairs = $allFaculty->filter(fn($f) => (bool) $f->is_department_chair)->values();

        $deans = $allFaculty->filter(fn($f) => (bool) $f->is_dean)->values();

        // Keep chairs and deans in their own groups so every eligible person
        // is visible without listing the same person in multiple groups.
        $otherChairIds = $allFaculty
            ->filter(fn($f) => (bool) $f->is_department_chair)
            ->pluck('fac_id')
            ->all();

        $specialIds = collect($otherChairIds)
            ->merge($deans->pluck('fac_id'))
            ->merge($facultyChairs->pluck('fac_id'))
            ->unique()
            ->all();

        $facultyFullTime = $allFaculty->filter(function ($f) use ($specialIds) {
            if (in_array($f->fac_id, $specialIds, true)) {
                return false;
            }
            $t = strtolower(str_replace([' ', '-'], '_', (string) ($f->fac_employment_type ?? '')));
            return str_contains($t, 'full') || $t === '' || !str_contains($t, 'part');
        })->values();

        $facultyPartTime = $allFaculty->filter(function ($f) use ($specialIds) {
            if (in_array($f->fac_id, $specialIds, true)) {
                return false;
            }
            $t = strtolower(str_replace([' ', '-'], '_', (string) ($f->fac_employment_type ?? '')));
            return str_contains($t, 'part');
        })->values();

        $officialSemesterName = DB::table('semester')->where('sem_is_active', true)->value('sem_name');
        $reuseSourceSemesterId = $activeSem && ! (bool) ($activeSem->sem_is_active ?? false)
            ? (string) $activeSem->sem_id
            : null;
        $reuseDestinationSemester = app(\App\Services\ScheduleReuseService::class)
            ->destinationSemesterForSource($reuseSourceSemesterId);

        $sectionQuery = Section::whereIn('sec_dept_id', $allDepartments->pluck('dept_id'));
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

        $allSubjects = Course::with('program')->where('course_is_active', true)
            ->where(function ($query) {
                $query->where('course_name', '!=', 'Research, Extension and Consultation Time')
                    ->where(function ($regular) {
                        $regular->where('course_code', '!=', 'REC')->orWhereNull('course_code');
                    })
                    ->orWhere('course_name', 'Research, Extension and Consultation Time');
            })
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

        return response()->view('chair.PBT', [
            'schedules'        => $schedules,
            'subjects'         => Course::with('program')->where('course_is_active', true)
                ->where(function ($query) use ($semNum) {
                    $query->where(function ($rec) {
                        $rec->where('course_name', 'Research, Extension and Consultation Time');
                    })->orWhere(function ($regular) use ($semNum) {
                        $regular->where('course_name', '!=', 'Research, Extension and Consultation Time')
                            ->where(function ($query) {
                                $query->where('course_code', '!=', 'REC')
                                    ->orWhereNull('course_code');
                            })
                            ->when($semNum !== null, fn($q) => $q->where('course_semester', $semNum));
                    });
                })
                ->orderBy('course_code')
                ->get(),
            'allSubjects'      => $allSubjects,
            'facultyFullTime'  => $facultyFullTime,
            'facultyPartTime'  => $facultyPartTime,
            'facultyChairs'    => $facultyChairs,
            'deans'            => $deans,
            'placeholderFaculty' => $placeholderFaculty,

            'allDepartments'   => $allDepartments,
            'selectedDeptId'   => $request->query('department', $deptId),
            'sections'         => $sections,
            'categories'       => Course::query()
                ->whereNotNull('course_category')
                ->where('course_category', '!=', '')
                ->distinct()
                ->orderBy('course_category')
                ->pluck('course_category'),
            'programs'         => $allDepartments,
            'departments'      => $allDepartments,
            'chairDepartment'  => $chairDepartment,
            'academicYears'    => DB::table('academic_year')->orderByDesc('ay_academic_year')->get(),
            'selectedAcademicYearId' => $selectedAcademicYearId,
            'reuseSourceSemesterId' => $reuseSourceSemesterId,
            'reuseDestinationSemester' => $reuseDestinationSemester,
            'canReuseSchedules' => (bool) ($reuseDestinationSemester && $selectedFaculty),
            'semesters'        => DB::table('semester as s')
                ->leftJoin('academic_year as ay', 'ay.ay_id', '=', 's.sem_ay_id')
                ->when($selectedAcademicYearId, fn($query) => $query->where('s.sem_ay_id', $selectedAcademicYearId))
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
                    } elseif (
                        (bool) ($sem->ay_is_active ?? false)
                        && $sem->sem_name === '2nd Semester'
                        && $officialSemesterName === '1st Semester'
                        && !empty($sem->sem_is_plotting_enabled)
                    ) {
                        $label .= ' (Advance plotting)';
                    } elseif (
                        (bool) ($sem->ay_is_active ?? false)
                        && $sem->sem_name === '2nd Semester'
                        && $officialSemesterName === '1st Semester'
                    ) {
                        $label .= ' (Upcoming · View only)';
                    } else {
                        $label .= ' (View only)';
                    }
                    $sem->label = $label !== '' ? $label : $sem->sem_name;
                    return $sem;
                }),
            'rooms'            => DB::table('room')->where('room_is_available', true)
                ->orderBy('room_name')->get(),
            'filters'          => $filters,
            'selectedFaculty'  => $selectedFaculty,
            'canPlotSelectedSemester' => (bool) $canPlotSelectedSemester,
            'selectedDate'     => $request->query('date'),
            'loadStats'        => $this->loadStatsFor($selectedFaculty, $filters['semester'] ?? null, $shiftKey),
            'summarySchedules' => $summarySchedules,
            'selectedShift'    => $shiftKey,
            'activeSemester'   => $activeSem ?? null,
            'signoff'          => app(\App\Services\ScheduleSignoffService::class)->names(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    private function getSectionsForDepartment(Request $request, ?string $defaultDeptId)
    {
        $selectedDeptId = $request->query('department', $defaultDeptId);
        $sectionsQuery = DB::table('section')
            ->when($selectedDeptId, fn($q) => $q->where('sec_dept_id', $selectedDeptId))
            ->orderBy('sec_name');

        if ($request->filled('section')) {
            $sectionsQuery->orWhere('sec_id', $request->query('section'));
        }

        return $sectionsQuery->get();
    }

    private function loadStatsFor(?Faculty $faculty, ?string $semId, string $shift = 'day'): array
    {
        if (!$faculty) {
            return [
                'preparations' => null,
                'units' => null,
                'hours_week' => null,
                'designation' => null,
                'load_limit' => null,
                'production' => null,
                'extension' => null,
                'research' => null,
            ];
        }

        $allLoads = Study_Load::where('sl_fac_id', $faculty->fac_id)
            ->when(
                $semId,
                fn($q) => $q->where('sl_sem_id', $semId),
                fn($q) => $q->whereRaw('1 = 0')
            )
            ->with('subject', 'section', 'schedules')
            ->get();

        $shiftForLoad = fn($load) => ScheduleAssignmentService::workloadShiftForLoad($load);
        $loads = $allLoads->filter(fn($load) => $shiftForLoad($load) === $shift)->values();

        // OJT is one shared course even though it has one Study Load per section.
        // Count its units once, while regular courses stay separate per section.
        $units = $loads
            ->unique(fn ($load) => ScheduleAssignmentService::isOjt($load->subject)
                ? 'ojt:' . $load->sl_course_id
                : 'load:' . $load->sl_id)
            ->sum(fn ($load) => ScheduleAssignmentService::courseUnits($load->subject));

        $hoursForLoads = fn ($loads) => ScheduleAssignmentService::scheduledHoursForLoads($loads);
        $hoursPerWeek = $hoursForLoads($loads);
        $totalHoursPerWeek = $faculty->fac_employment_type === 'part_time'
            ? $hoursForLoads($allLoads)
            : null;
        return [
            'preparations' => $loads->filter(fn($l) => ($l->subject->course_code ?? '') !== 'REC')->pluck('sl_course_id')->unique()->count(),
            'units'        => $units ?: null,
            'hours_week'   => $hoursPerWeek ?: null,
            'total_hours_week' => $totalHoursPerWeek ?: null,
            'is_part_time' => $faculty->fac_employment_type === 'part_time',
            'designation'  => $faculty->fac_special_position ?: $faculty->fac_rank,
            'load_limit'   => \App\Services\ScheduleAssignmentService::facultyMaxHours($faculty, $shift),
            'production'   => null,
            'extension'    => null,
            'research'     => null,
        ];
    }


    private function validated(Request $request, bool $multipleDays = false): array
    {
        $data = $request->validate([
            'subj_id'    => 'required|uuid|exists:course,course_id',
            'fac_id'     => 'required|uuid|exists:faculty,fac_id',
            'sem_id'     => 'required|uuid|exists:semester,sem_id',
            'sec_id'     => 'nullable|uuid|exists:section,sec_id',
            'sec_ids'    => 'sometimes|array|min:1',
            'sec_ids.*'  => 'required|uuid|exists:section,sec_id',
            'ojt_is_evening' => 'sometimes|boolean',
            'room_id'    => 'nullable|uuid|exists:room,room_id',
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
        $sectionInCollege = empty($data['sec_id']) || ($collegeId && Section::where('sec_id', $data['sec_id'])
            ->whereHas('program', fn($query) => $query->where('dept_college_id', $collegeId))->exists());
        if (!$sectionInCollege) {
            abort(403, 'PBT schedule sections must remain within your college.');
        }
        if (!$this->semesterIsWritable($data['sem_id'])) {
            abort(403, 'This semester is archived or not enabled for plotting.');
        }
        $course = Course::findOrFail($data['subj_id']);
        $data['sec_id'] = $data['sec_id'] ?? null;
        if (!empty($data['sec_ids'])) {
            if (!ScheduleAssignmentService::isOjt($course)) {
                throw ValidationException::withMessages([
                    'sec_ids' => 'Multiple sections can only be selected for an OJT course.',
                ]);
            }

            $validSectionCount = Section::whereIn('sec_id', $data['sec_ids'])
                ->where('sec_year_level', 4)
                ->whereHas('program', fn ($query) => $query->where('dept_college_id', $collegeId))
                ->count();
            if ($validSectionCount !== count(array_unique($data['sec_ids']))) {
                abort(403, 'Shared OJT sections must be Year 4 sections within your college.');
            }

            return $data;
        }

        if (empty($data['sec_id'])) {
            if ($course->course_code !== 'REC') {
                throw ValidationException::withMessages([
                    'sec_id' => 'A section is required for this course.',
                ]);
            }

            return $data;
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
        $result = !empty($data['sec_ids'])
            ? $this->scheduler->assignMultipleSections($data)
            : $this->scheduler->assignMultiple($data);
        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function update(Request $request, string $id)
    {
        $data = $this->validated($request);
        $collegeId = $this->chairCollegeId();
        if (!$collegeId || !$this->scheduleIsInChairCollege($id, $collegeId)) {
            return response()->json(['success' => false, 'message' => 'You can only update schedules within your college.'], 403);
        }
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

        $collegeId = $this->chairCollegeId();
        if (!$collegeId || !$this->scheduleIsInChairCollege($id, $collegeId)) {
            return response()->json(['success' => false, 'message' => 'You can only delete schedules within your college.'], 403);
        }

        return response()->json($this->scheduler->delete($id));
    }

    public function clear(Request $request)
    {
        $data = $request->validate([
            'faculty' => 'required|uuid|exists:faculty,fac_id',
            'semester' => 'required|uuid|exists:semester,sem_id',
        ]);
        if (!$this->semesterIsWritable($data['semester'])) {
            return response()->json(['success' => false, 'message' => 'Archived semesters are read-only.'], 403);
        }
        $facultyId = $data['faculty'];
        $collegeId = $this->chairCollegeId();
        if (!$collegeId || !Faculty::where('fac_id', $facultyId)->where(function ($query) use ($collegeId) {
            $query->where('fac_college_id', $collegeId)
                ->orWhereHas('program', fn($program) => $program->where('dept_college_id', $collegeId));
        })->exists()) {
            return response()->json(['success' => false, 'message' => 'You can only clear schedules for faculty within your college.'], 403);
        }

        $schedules = Schedule::where('sch_fac_id', $facultyId)
            ->where('sch_sem_id', $data['semester'])
            ->where(function ($query) use ($collegeId) {
                $query->whereHas('section.program', fn($section) => $section->where('dept_college_id', $collegeId))
                    ->orWhereDoesntHave('section');
            })
            ->get(['sch_id', 'sch_load_id', 'sch_fac_id', 'sch_sem_id']);

        Schedule::whereIn('sch_id', $schedules->pluck('sch_id'))->delete();
        Study_Load::whereIn('sl_id', $schedules->pluck('sch_load_id'))->delete();
        $schedules->unique(fn($schedule) => $schedule->sch_fac_id . '|' . $schedule->sch_sem_id)
            ->each(fn($schedule) => $this->scheduler->syncWorkload($schedule->sch_fac_id, $schedule->sch_sem_id));

        return response()->json(['success' => true, 'message' => 'Cleared.']);
    }

    private function scheduleIsInChairCollege(string $scheduleId, string $collegeId): bool
    {
        return Schedule::whereKey($scheduleId)->where(function ($query) use ($collegeId) {
            $query->whereHas('section.program', fn($section) => $section->where('dept_college_id', $collegeId))
                ->orWhere(function ($recSchedule) use ($collegeId) {
                    $recSchedule->whereDoesntHave('section')
                        ->whereHas('faculty', fn($faculty) => $faculty
                            ->where('fac_college_id', $collegeId)
                            ->orWhereHas('program', fn($program) => $program->where('dept_college_id', $collegeId)));
                });
        })->exists();
    }
}
