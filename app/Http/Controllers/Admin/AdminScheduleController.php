<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseReference;
use App\Models\Faculty;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\Section;
use App\Services\ScheduleAssignmentService;
use App\Services\UnassignedFacultyService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AdminScheduleController extends Controller
{
    private const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function __construct(private ScheduleAssignmentService $scheduler) {}

    public function index(Request $request)
    {
        $academicYear = DB::table('academic_year')
            ->where('ay_is_active', true)
            ->first();

        $academicYears = DB::table('academic_year')
            ->select('ay_id', 'ay_is_active', 'ay_academic_year', 'ay_year_label')
            ->selectRaw("COALESCE(ay_academic_year, ay_year_label, 'Academic year unavailable') as year_label")
            ->orderByDesc('year_label')
            ->get();
        $requestedYearId = (string) $request->query('year', '');
        $selectedYear = $academicYears->firstWhere('ay_id', $requestedYearId)
            ?? $academicYears->firstWhere('ay_id', $academicYear->ay_id ?? null)
            ?? $academicYears->first();
        $selectedYearId = (string) ($selectedYear->ay_id ?? '');
        $isPastPeriod = ! $academicYear || $selectedYearId !== (string) $academicYear->ay_id;

        $semesters = $selectedYearId !== ''
            ? DB::table('semester')
                ->where('sem_ay_id', $selectedYearId)
                ->orderByRaw("CASE WHEN sem_is_active THEN 0 WHEN sem_name LIKE '1st%' THEN 1 WHEN sem_name LIKE '2nd%' THEN 2 ELSE 3 END")
                ->orderBy('sem_start_date')
                ->get()
            : collect();

        $requestedSemesterId = (string) $request->query('semester', '');
        $semester = $semesters->firstWhere('sem_id', $requestedSemesterId)
            ?? $semesters->firstWhere('sem_is_active', true)
            ?? $semesters->first();
        $semesterId = (string) ($semester->sem_id ?? '');
        $canManage = ! $isPastPeriod && $semesterId !== '' && $this->semesterIsWritable($semesterId);
        $selectedShift = $request->query('shift') === 'evening' ? 'evening' : 'day';

        $faculties = Faculty::query()
            ->with('user')
            ->orderBy('fac_last_name')
            ->orderBy('fac_first_name')
            ->get();
        $placeholder = app(UnassignedFacultyService::class)->faculty();
        if ($placeholder && ! $faculties->contains('fac_id', $placeholder->fac_id)) {
            $faculties->push($placeholder);
        }

        $requestedFacultyId = (string) $request->query('faculty', '');
        $selectedFaculty = $faculties->firstWhere('fac_id', $requestedFacultyId);
        $historical = $this->emptyHistoricalData();
        if ($isPastPeriod) {
            $historical = $this->historicalData($selectedYearId, $semesterId, $selectedShift);
            $faculties = $historical['facultyMembers'];
            $selectedFaculty = $faculties->firstWhere('fac_id', $requestedFacultyId);
            $historical['archives'] = $selectedFaculty
                ? $historical['records']->where('fac_id', $selectedFaculty->fac_id)->values()
                : collect();
            $historical['courseRows'] = $this->historicalCourseRows($historical['archives']);
            $historical['summaryUnits'] = $historical['courseRows']->sum('course_units');
            $historical['summaryHours'] = $historical['courseRows']->sum('scheduled_hours');
            $historical['summaryPreparations'] = $historical['courseRows']->pluck('course_code')->filter()->unique()->count();
        }

        $sections = collect();
        if (! $isPastPeriod && $academicYear) {
            $sectionQuery = Section::query();
            if (Schema::hasTable('section_academic_year')) {
                $sectionQuery->whereHas(
                    'academicYearDetails',
                    fn ($query) => $query->where('say_ay_id', $academicYear->ay_id)
                )->with([
                    'academicYearDetails' => fn ($query) => $query->where('say_ay_id', $academicYear->ay_id),
                    'program.department',
                ]);
            } else {
                $sectionQuery->where('sec_ay_id', $academicYear->ay_id)->with('program');
            }
            $sections = $sectionQuery->orderBy('sec_name')->get();
            $sections->each(function (Section $section): void {
                $detail = $section->academicYearDetails->first();
                if ($detail) {
                    $section->sec_name = $detail->say_sec_name;
                    $section->sec_year_level = $detail->say_year_level;
                    $section->sec_is_evening = $detail->say_is_evening;
                    $section->sec_no_of_student = $detail->say_no_of_student;
                }
            });
        }

        $schedules = collect();
        if (! $isPastPeriod && $semesterId !== '' && $selectedFaculty) {
            $schedules = Schedule::query()
                ->where(function ($query) use ($selectedFaculty) {
                    $query->where('sch_fac_id', $selectedFaculty->fac_id)
                        ->orWhereHas('studyLoad', fn ($loadQuery) => $loadQuery->where('sl_fac_id', $selectedFaculty->fac_id));
                })
                ->where('sch_sem_id', $semesterId)
                ->where('sch_is_active', true)
                ->with([
                    'subject',
                    'studyLoad.subject',
                    'studyLoad.section',
                    'faculty',
                    'section.academicYearDetails' => fn ($query) => $query->where('say_ay_id', $academicYear->ay_id),
                    'room',
                ])
                ->orderBy('sch_day')
                ->orderBy('sch_start_time')
                ->get()
                ->filter(fn (Schedule $schedule) => $this->scheduleOverlapsShift($schedule, $request->query('shift', 'day')))
                ->values();

            $schedules->each(function (Schedule $schedule): void {
                $detail = $schedule->section?->academicYearDetails?->first();
                if ($detail) {
                    $schedule->section->sec_name = $detail->say_sec_name;
                    $schedule->section->sec_year_level = $detail->say_year_level;
                    $schedule->section->sec_is_evening = $detail->say_is_evening;
                    $schedule->section->sec_no_of_student = $detail->say_no_of_student;
                }
            });
        }

        $gridStart = $selectedShift === 'evening' ? 16 * 60 : 7 * 60;
        $gridEnd = $selectedShift === 'evening' ? 22 * 60 : 16 * 60;
        $slotMinutes = 30;
        $occupied = [];
        foreach ($schedules as $schedule) {
            $start = $this->minutes((string) $schedule->sch_start_time);
            $end = $this->minutes((string) $schedule->sch_end_time);
            $dayIndex = array_search($schedule->sch_day, self::DAYS, true);
            if ($dayIndex === false) {
                continue;
            }
            for ($minute = max($start, $gridStart); $minute < min($end, $gridEnd); $minute += $slotMinutes) {
                $occupied[$dayIndex.'-'.intdiv($minute - $gridStart, $slotMinutes)] = true;
            }
        }

        $summary = $schedules
            ->groupBy(function (Schedule $schedule) {
                $course = $schedule->subject ?? $schedule->studyLoad?->subject;
                $courseId = $schedule->sch_course_id ?? $schedule->studyLoad?->sl_course_id;
                $sectionId = $schedule->sch_sec_id ?? $schedule->studyLoad?->sl_sec_id;
                return ScheduleAssignmentService::isOjt($course)
                    ? $courseId
                    : $courseId.'|'.$sectionId;
            })
            ->map(function ($meetings) {
                $first = $meetings->first();
                $course = $first->subject ?? $first->studyLoad?->subject;
                $isOjt = ScheduleAssignmentService::isOjt($course);
                $hourRows = $isOjt
                    ? $meetings->unique(fn (Schedule $meeting) => implode('|', [
                        $meeting->sch_day,
                        $meeting->sch_start_time,
                        $meeting->sch_end_time,
                    ]))
                    : $meetings;

                return (object) [
                    'course_code' => $course?->course_code,
                    'course_name' => $course?->course_name,
                    'units' => ScheduleAssignmentService::courseUnits($course),
                    'section_name' => $isOjt
                        ? $meetings->pluck('section.sec_name')->filter()->unique()->sort()->implode(', ')
                        : $first->section?->sec_name,
                    'hours' => $hourRows->sum(fn (Schedule $meeting) => (self::minutes((string) $meeting->sch_end_time) - self::minutes((string) $meeting->sch_start_time)) / 60
                    ),
                ];
            })
            ->values();
        $summaryStats = [
            'preparations' => $summary->filter(fn ($row) => $row->course_code !== 'REC')
                ->pluck('course_code')->filter()->unique()->count(),
            'units' => (float) $summary->sum('units'),
            'hours_week' => (float) $summary->sum('hours'),
            'load_limit' => ! $isPastPeriod && $selectedFaculty
                ? ScheduleAssignmentService::facultyMaxHours($selectedFaculty, $selectedShift)
                : null,
            'designation' => ! $isPastPeriod && $selectedFaculty
                ? ($selectedFaculty->fac_special_position ?: $selectedFaculty->fac_rank)
                : null,
            'production' => null,
            'extension' => null,
            'research' => null,
        ];

        $courseRecords = Course::query()
            ->with('program')
            ->where(fn ($query) => $query->where('course_is_active', true)->orWhereNull('course_is_active'))
            ->orderBy('course_code')
            ->get();
        $semesterName = strtolower((string) ($semester->sem_name ?? ''));
        $semesterNumber = str_contains($semesterName, '2nd') || str_contains($semesterName, 'second')
            ? 2
            : (str_contains($semesterName, '1st') || str_contains($semesterName, 'first') ? 1 : null);
        $coursePickerOptions = collect();
        foreach ($courseRecords as $course) {
            $coursePickerOptions->push((object) [
                'course' => $course,
                'department_id' => (string) ($course->course_dept_id ?? ''),
                'college_id' => (string) ($course->course_college_id ?? $course->program?->dept_college_id ?? ''),
                'year_level' => (string) ($course->course_year_level ?? ''),
                'semester' => (string) ($course->course_semester ?? ''),
            ]);
        }
        if (Schema::hasTable('course_references')) {
            $referenceLinks = CourseReference::query()
                ->with(['course.program', 'department'])
                ->whereHas('course', fn ($query) => $query->where('course_is_active', true))
                ->get();
            foreach ($referenceLinks as $link) {
                if (! $link->course) {
                    continue;
                }
                $coursePickerOptions->push((object) [
                    'course' => $link->course,
                    'department_id' => (string) $link->dept_id,
                    'college_id' => (string) ($link->department?->dept_college_id ?? ''),
                    'year_level' => (string) ($link->year_level ?? ''),
                    'semester' => (string) ($link->semester ?? ''),
                ]);
            }
        }
        $coursePickerOptions = $coursePickerOptions
            ->unique(fn ($option) => implode('|', [
                $option->course->course_id,
                $option->department_id,
                $option->year_level,
                $option->semester,
            ]))
            ->values();
        $rooms = Room::query()->orderBy('room_name')->get();

        return view('admin.schedules', [
            'academicYear' => $selectedYear,
            'academicYears' => $academicYears,
            'semesters' => $semesters,
            'semester' => $semester,
            'faculties' => $faculties,
            'selectedFaculty' => $selectedFaculty,
            'sections' => $sections,
            'courses' => $courseRecords,
            'coursePickerOptions' => $coursePickerOptions,
            'selectedSemesterNumber' => $semesterNumber,
            'rooms' => $rooms,
            'schedules' => $schedules,
            'summary' => $summary,
            'summaryStats' => $summaryStats,
            'selectedShift' => $selectedShift,
            'canManage' => $canManage,
            'isPastPeriod' => $isPastPeriod,
            'archiveTableAvailable' => $historical['archiveTableAvailable'],
            'archives' => $historical['archives'],
            'courseRows' => $historical['courseRows'],
            'summaryUnits' => $historical['summaryUnits'],
            'summaryHours' => $historical['summaryHours'],
            'summaryPreparations' => $historical['summaryPreparations'],
            'days' => self::DAYS,
            'gridStart' => $gridStart,
            'gridEnd' => $gridEnd,
            'slotMinutes' => $slotMinutes,
            'slotCount' => intdiv($gridEnd - $gridStart, $slotMinutes),
            'occupied' => $occupied,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, $request->has('days'));
        if (! empty($data['sec_ids'])) {
            $this->ensureCurrentYearOjtSections($data['sec_ids'], $data['sem_id'], $data['subj_id']);
        } else {
            $this->ensureCurrentYearSection($data['sec_id'] ?? null, $data['sem_id']);
        }

        $result = ! empty($data['sec_ids'])
            ? $this->scheduler->assignMultipleSections($data)
            : (! empty($data['days'])
                ? $this->scheduler->assignMultiple($data)
                : $this->scheduler->assign($data));
        $result = $this->appendExistingSectionMeetings($result, $data);

        return response()->json($result, $result['success'] ? 200 : ($result['status'] ?? 422));
    }

    public function update(Request $request, string $id)
    {
        $data = $this->validated($request);
        $this->ensureCurrentYearSection($data['sec_id'] ?? null, $data['sem_id']);
        $schedule = Schedule::query()
            ->whereKey($id)
            ->where('sch_sem_id', $data['sem_id'])
            ->where('sch_is_active', true)
            ->first();
        if (! $schedule) {
            return response()->json(['success' => false, 'message' => 'This active schedule was not found in the selected semester.'], 404);
        }

        $result = $this->scheduler->update($id, $data);
        $result = $this->appendExistingSectionMeetings($result, $data, $id);

        return response()->json($result, $result['success'] ? 200 : ($result['status'] ?? 422));
    }

    public function destroy(Request $request, string $id)
    {
        $data = $request->validate([
            'sem_id' => ['required', 'uuid', 'exists:semester,sem_id'],
        ]);
        if (! $this->semesterIsWritable($data['sem_id'])) {
            return response()->json(['success' => false, 'message' => 'Only writable semesters in the current academic year can be changed.'], 403);
        }

        $schedule = Schedule::query()
            ->whereKey($id)
            ->where('sch_sem_id', $data['sem_id'])
            ->where('sch_is_active', true)
            ->first();
        if (! $schedule) {
            return response()->json(['success' => false, 'message' => 'This active schedule was not found in the selected semester.'], 404);
        }

        $result = $this->scheduler->delete($id);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    private function validated(Request $request, bool $multipleDays = false): array
    {
        $data = $request->validate([
            'subj_id' => ['required', 'uuid', 'exists:course,course_id'],
            'fac_id' => ['required', 'uuid', 'exists:faculty,fac_id'],
            'sem_id' => ['required', 'uuid', 'exists:semester,sem_id'],
            'sec_id' => ['nullable', 'uuid', 'exists:section,sec_id'],
            'sec_ids' => $multipleDays ? ['sometimes', 'array', 'min:1'] : ['prohibited'],
            'sec_ids.*' => $multipleDays ? ['required', 'uuid', 'exists:section,sec_id'] : ['prohibited'],
            'room_id' => ['nullable', 'uuid', 'exists:room,room_id'],
            'day' => $multipleDays
                ? ['prohibited']
                : ['required', 'string', 'in:'.implode(',', self::DAYS)],
            'days' => $multipleDays ? ['required', 'array', 'min:1'] : ['prohibited'],
            'days.*' => ['required', 'string', 'in:'.implode(',', self::DAYS)],
            'shift' => ['required', 'string', 'in:day,evening'],
            'start_time' => ['required', 'date_format:H:i', 'regex:/^\d{2}:[03]0$/', 'after_or_equal:07:00', 'before:22:00'],
            'end_time' => ['required', 'date_format:H:i', 'regex:/^\d{2}:[03]0$/', 'after:start_time', 'before_or_equal:22:00'],
            'ojt_is_evening' => ['sometimes', 'boolean'],
            'workload_override' => ['sometimes', 'boolean'],
            'workload_override_reason' => ['required_if:workload_override,true,1', 'nullable', 'string', 'max:1000'],
        ]);

        if (! $this->semesterIsWritable($data['sem_id'])) {
            throw ValidationException::withMessages([
                'sem_id' => 'Only writable semesters in the current academic year can be changed.',
            ]);
        }

        if (! empty($data['sec_ids'])) {
            if (! ScheduleAssignmentService::isOjt(Course::findOrFail($data['subj_id']))) {
                throw ValidationException::withMessages([
                    'sec_ids' => 'Multiple sections can only be selected for an OJT course.',
                ]);
            }
        }

        return $data;
    }

    /** Add the section-wide meetings that caused an Admin overextension warning. */
    private function appendExistingSectionMeetings(array $result, array $data, ?string $excludeScheduleId = null): array
    {
        if (($result['success'] ?? false)
            || empty($data['sec_id'])
            || ! str_contains(strtolower((string) ($result['message'] ?? '')), 'overextension:')) {
            return $result;
        }

        $query = Schedule::query()
            ->with(['faculty.user', 'studyLoad.faculty.user'])
            ->where('sch_course_id', $data['subj_id'])
            ->where('sch_sec_id', $data['sec_id'])
            ->where('sch_sem_id', $data['sem_id'])
            ->where('sch_is_active', true);
        if ($excludeScheduleId) {
            $query->where('sch_id', '!=', $excludeScheduleId);
        }

        $meetings = $query->orderBy('sch_day')->orderBy('sch_start_time')->get();
        if ($meetings->isEmpty()) {
            return $result;
        }

        $details = $meetings->map(function (Schedule $meeting): string {
            $faculty = $meeting->faculty ?? $meeting->studyLoad?->faculty;
            $facultyName = \App\Services\FacultyNameFormatter::format($faculty) ?: 'Unassigned';
            $start = Carbon::parse($meeting->sch_start_time)->format('g:i A');
            $end = Carbon::parse($meeting->sch_end_time)->format('g:i A');
            return "{$meeting->sch_day}, {$start}–{$end} ({$facultyName})";
        })->implode('; ');

        $result['message'] .= ' Existing active meeting(s) counted for this section: '.$details.'.';
        return $result;
    }

    private function ensureCurrentYearSection(?string $sectionId, string $semesterId): void
    {
        if (! $sectionId) {
            return;
        }

        $yearId = DB::table('semester')->where('sem_id', $semesterId)->value('sem_ay_id');
        $query = Section::query()->whereKey($sectionId);
        if (Schema::hasTable('section_academic_year')) {
            $query->whereHas('academicYearDetails', fn ($details) => $details->where('say_ay_id', $yearId));
        } else {
            $query->where('sec_ay_id', $yearId);
        }
        if (! $query->exists()) {
            throw ValidationException::withMessages([
                'sec_id' => 'Choose a section registered for the selected academic year.',
            ]);
        }
    }

    private function ensureCurrentYearOjtSections(array $sectionIds, string $semesterId, string $courseId): void
    {
        if (! ScheduleAssignmentService::isOjt(Course::findOrFail($courseId))) {
            throw ValidationException::withMessages([
                'sec_ids' => 'Multiple sections can only be selected for an OJT course.',
            ]);
        }

        $yearId = DB::table('semester')->where('sem_id', $semesterId)->value('sem_ay_id');
        $sectionQuery = DB::table('section')
            ->whereIn('sec_id', array_unique($sectionIds));
        if (Schema::hasTable('section_academic_year')) {
            $sectionQuery
                ->join('section_academic_year as say', function ($join) use ($yearId) {
                    $join->on('say.say_sec_id', '=', 'section.sec_id')
                        ->where('say.say_ay_id', $yearId);
                })
                ->where('say.say_year_level', 4);
        } else {
            $sectionQuery
                ->where('sec_ay_id', $yearId)
                ->where('sec_year_level', 4);
        }

        if ($sectionQuery->distinct()->count('section.sec_id') !== count(array_unique($sectionIds))) {
            throw ValidationException::withMessages([
                'sec_ids' => 'Choose only Year 4 sections registered for the selected academic year.',
            ]);
        }
    }

    private function semesterIsWritable(string $semesterId): bool
    {
        $columns = ['s.sem_name', 's.sem_is_active', 'ay.ay_is_active'];
        if (Schema::hasColumn('semester', 'sem_is_plotting_enabled')) {
            $columns[] = 's.sem_is_plotting_enabled';
        }

        $semester = DB::table('semester as s')
            ->join('academic_year as ay', 'ay.ay_id', '=', 's.sem_ay_id')
            ->where('s.sem_id', $semesterId)
            ->first($columns);
        if (! $semester || ! (bool) $semester->ay_is_active) {
            return false;
        }
        if ((bool) $semester->sem_is_active) {
            return true;
        }

        return $semester->sem_name === '2nd Semester'
            && DB::table('semester')->where('sem_is_active', true)->value('sem_name') === '1st Semester'
            && (bool) ($semester->sem_is_plotting_enabled ?? false);
    }

    private function scheduleOverlapsShift(Schedule $schedule, string $shift): bool
    {
        $start = substr((string) $schedule->sch_start_time, 0, 5);
        $end = substr((string) $schedule->sch_end_time, 0, 5);

        return $shift === 'evening'
            ? $start < '22:00' && $end > '16:00'
            : $start < '16:00' && $end > '07:00';
    }

    private function emptyHistoricalData(): array
    {
        return [
            'archives' => collect(),
            'records' => collect(),
            'courseRows' => collect(),
            'facultyMembers' => collect(),
            'summaryUnits' => 0,
            'summaryHours' => 0,
            'summaryPreparations' => 0,
            'archiveTableAvailable' => Schema::hasTable('schedule_archives'),
        ];
    }

    private function historicalData(string $yearId, string $semesterId, string $shift): array
    {
        $data = $this->emptyHistoricalData();
        if (! $data['archiveTableAvailable'] || $yearId === '' || $semesterId === '') {
            return $data;
        }

        $records = DB::query()
            ->fromSub($this->archiveRecords(), 'archive_records')
            ->where('ay_id', $yearId)
            ->where('sem_id', $semesterId)
            ->orderBy('day')
            ->orderBy('start_time')
            ->get();

        $data['facultyMembers'] = $records
            ->whereNotNull('fac_id')
            ->unique('fac_id')
            ->sortBy('faculty_name')
            ->values()
            ->map(fn ($record) => (object) [
                'fac_id' => $record->fac_id,
                'faculty_name' => trim((string) $record->faculty_name),
            ]);
        $data['records'] = $records->filter(function ($record) use ($shift) {
            if (! $record->start_time || ! $record->end_time) {
                return false;
            }
            $start = substr((string) $record->start_time, 0, 5);
            $end = substr((string) $record->end_time, 0, 5);

            return $shift === 'evening'
                ? $start < '22:00' && $end > '16:00'
                : $start < '16:00' && $end > '07:00';
        })->values();

        return $data;
    }

    private function historicalCourseRows($records)
    {
        return $records
            ->groupBy(fn ($record) => ($record->course_code ?? '').'|'.($record->section_name ?? ''))
            ->map(function ($meetings) {
                $first = $meetings->first();
                $scheduledHours = $meetings->sum(function ($record) {
                    return Carbon::parse($record->start_time)
                        ->diffInMinutes(Carbon::parse($record->end_time)) / 60;
                });

                return (object) [
                    'course_code' => $first->course_code,
                    'course_name' => $first->course_name,
                    'course_units' => (float) ($first->course_units ?? 0),
                    'section_name' => $first->section_name,
                    'student_count' => (int) ($first->student_count ?? 0),
                    'scheduled_hours' => $scheduledHours,
                    'room_name' => $meetings->pluck('room_name')->filter()->unique()->implode(', '),
                ];
            })
            ->values();
    }

    private function archiveRecords()
    {
        return $this->snapshotQuery()->unionAll($this->pastScheduleQuery());
    }

    private function snapshotQuery()
    {
        $sectionName = Schema::hasColumn('schedule_archives', 'sar_sec_name')
            ? 'COALESCE(sa.sar_sec_name, sec.sec_name)'
            : 'sec.sec_name';
        $studentCount = Schema::hasColumn('schedule_archives', 'sar_sec_no_of_student')
            ? 'COALESCE(sa.sar_sec_no_of_student, sec.sec_no_of_student)'
            : 'sec.sec_no_of_student';

        return DB::table('schedule_archives as sa')
            ->where('sa.sar_is_active', true)
            ->leftJoin('semester as sem', 'sem.sem_id', '=', 'sa.sar_sem_id')
            ->leftJoin('academic_year as ay', 'ay.ay_id', '=', 'sa.sar_ay_id')
            ->leftJoin('faculty as fac', 'fac.fac_id', '=', 'sa.sar_fac_id')
            ->leftJoin('course as course', 'course.course_id', '=', 'sa.sar_course_id')
            ->leftJoin('section as sec', 'sec.sec_id', '=', 'sa.sar_sec_id')
            ->leftJoin('room as room', 'room.room_id', '=', 'sa.sar_room_id')
            ->selectRaw("
                sa.sar_id as record_id,
                COALESCE(sa.sar_ay_id, sem.sem_ay_id) as ay_id,
                COALESCE(ay.ay_academic_year, ay.ay_year_label, 'Academic year unavailable') as year_label,
                sa.sar_sem_id as sem_id,
                COALESCE(sem.sem_name, 'Semester unavailable') as semester_name,
                sa.sar_fac_id as fac_id,
                TRIM(COALESCE(fac.fac_first_name, '') || ' ' || COALESCE(fac.fac_last_name, '')) as faculty_name,
                course.course_code as course_code,
                course.course_name as course_name,
                course.course_units as course_units,
                {$sectionName} as section_name,
                {$studentCount} as student_count,
                room.room_name as room_name,
                sa.sar_day as day,
                sa.sar_start_time as start_time,
                sa.sar_end_time as end_time,
                sa.sar_shift as shift,
                sa.sar_status as status,
                sa.sar_archived_at as archived_at,
                'Archived snapshot' as source
            ");
    }

    private function pastScheduleQuery()
    {
        $sectionName = Schema::hasTable('section_academic_year')
            ? 'COALESCE(say.say_sec_name, sec.sec_name)'
            : 'sec.sec_name';
        $studentCount = Schema::hasTable('section_academic_year')
            ? 'COALESCE(say.say_no_of_student, sec.sec_no_of_student)'
            : 'sec.sec_no_of_student';

        $query = DB::table('schedule as sch')
            ->join('semester as sem', 'sem.sem_id', '=', 'sch.sch_sem_id')
            ->join('academic_year as ay', 'ay.ay_id', '=', 'sem.sem_ay_id')
            ->leftJoin('faculty as fac', 'fac.fac_id', '=', 'sch.sch_fac_id')
            ->leftJoin('course as course', 'course.course_id', '=', 'sch.sch_course_id')
            ->leftJoin('section as sec', 'sec.sec_id', '=', 'sch.sch_sec_id')
            ->leftJoin('room as room', 'room.room_id', '=', 'sch.sch_room_id')
            ->where('sch.sch_is_active', true)
            ->where('ay.ay_is_active', false)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('schedule_archives as sa')
                    ->whereColumn('sa.sar_sch_id', 'sch.sch_id');
            });
        if (Schema::hasTable('section_academic_year')) {
            $query->leftJoin('section_academic_year as say', function ($join) {
                $join->on('say.say_sec_id', '=', 'sch.sch_sec_id')
                    ->on('say.say_ay_id', '=', 'ay.ay_id');
            });
        }

        return $query->selectRaw("
                sch.sch_id as record_id,
                ay.ay_id as ay_id,
                COALESCE(ay.ay_academic_year, ay.ay_year_label, 'Academic year unavailable') as year_label,
                sem.sem_id as sem_id,
                sem.sem_name as semester_name,
                sch.sch_fac_id as fac_id,
                TRIM(COALESCE(fac.fac_first_name, '') || ' ' || COALESCE(fac.fac_last_name, '')) as faculty_name,
                course.course_code as course_code,
                course.course_name as course_name,
                course.course_units as course_units,
                {$sectionName} as section_name,
                {$studentCount} as student_count,
                room.room_name as room_name,
                sch.sch_day as day,
                sch.sch_start_time as start_time,
                sch.sch_end_time as end_time,
                sch.sch_shift as shift,
                sch.sch_status as status,
                sch.sch_updated_at as archived_at,
                'Preserved schedule' as source
            ");
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $hours * 60 + $minutes;
    }
}
