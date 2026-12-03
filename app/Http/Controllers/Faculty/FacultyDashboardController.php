<?php

namespace App\Http\Controllers\Faculty;

use App\Http\Controllers\Controller;
use App\Models\Faculty;
use App\Models\Schedule;
use App\Models\Study_Load;
use App\Models\Semester;
use App\Services\FacultyPbtApproval;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class FacultyDashboardController extends Controller
{
    public function index()
    {
        $faculty = Faculty::with('program')
            ->where('fac_usr_id', Auth::id())
            ->firstOrFail();

        $activeSemester = Semester::with('academicYear')->where('sem_is_active', true)->first();

        $facultyLoads = Study_Load::where('sl_fac_id', $faculty->fac_id)
            ->when(
                $activeSemester,
                fn($query) => $query->where('sl_sem_id', $activeSemester->sem_id),
                fn($query) => $query->whereRaw('1 = 0')
            )
            ->with(['subject', 'section'])
            ->get();
        $loadShift = fn ($load) => $load->section?->sec_is_evening
            ? 'evening'
            : ($load->sl_shift ?: 'day');
        if ($faculty->fac_employment_type === 'part_time') {
            $dayHours = (float) $facultyLoads->sum(fn($load) => \App\Services\ScheduleAssignmentService::courseHours($load->subject));
            $eveningHours = 0;
            $dayMaxHours = 30;
            $eveningMaxHours = 0;
            $totalHours = $dayHours;
            $maxHours = 30;
        } else {
            $dayHours = (float) $facultyLoads->filter(fn ($load) => $loadShift($load) === 'day')
                ->sum(fn($load) => \App\Services\ScheduleAssignmentService::courseHours($load->subject));
            $eveningHours = (float) $facultyLoads->filter(fn ($load) => $loadShift($load) === 'evening')
                ->sum(fn($load) => \App\Services\ScheduleAssignmentService::courseHours($load->subject));
            $dayMaxHours = \App\Services\ScheduleAssignmentService::facultyMaxHours($faculty, 'day');
            $eveningMaxHours = \App\Services\ScheduleAssignmentService::facultyMaxHours($faculty, 'evening');
            $totalHours = $dayHours + $eveningHours;
            $maxHours = $dayMaxHours + $eveningMaxHours;
        }

        // Keep the dashboard's subject panel semester-specific so faculty can
        // compare both terms in the active academic year.
        $semesterYearId = $activeSemester?->sem_ay_id;
        $dashboardSemesters = $semesterYearId
            ? Semester::where('sem_ay_id', $semesterYearId)
                ->whereIn('sem_name', ['1st Semester', '2nd Semester'])
                ->orderByRaw("CASE WHEN sem_name = '1st Semester' THEN 0 ELSE 1 END")
                ->get()
            : collect();
        $dashboardLoads = $dashboardSemesters->isNotEmpty()
            ? Study_Load::where('sl_fac_id', $faculty->fac_id)
                ->whereIn('sl_sem_id', $dashboardSemesters->pluck('sem_id'))
                ->with(['subject', 'section'])
                ->get()
            : collect();
        $semesterPanels = $dashboardSemesters->map(function ($semester) use ($dashboardLoads, $faculty, $loadShift) {
            $loads = $dashboardLoads->where('sl_sem_id', $semester->sem_id);
            $subjects = $loads->pluck('subject')->filter()->unique('course_id')->values();
            if ($faculty->fac_employment_type === 'part_time') {
                $dayHours = (float) $loads->sum(fn ($load) => \App\Services\ScheduleAssignmentService::courseHours($load->subject));
                $eveningHours = 0.0;
                $maxHours = 30.0;
            } else {
                $dayHours = (float) $loads->filter(fn ($load) => $loadShift($load) === 'day')
                    ->sum(fn ($load) => \App\Services\ScheduleAssignmentService::courseHours($load->subject));
                $eveningHours = (float) $loads->filter(fn ($load) => $loadShift($load) === 'evening')
                    ->sum(fn ($load) => \App\Services\ScheduleAssignmentService::courseHours($load->subject));
                $maxHours = \App\Services\ScheduleAssignmentService::facultyMaxHours($faculty, 'day')
                    + \App\Services\ScheduleAssignmentService::facultyMaxHours($faculty, 'evening');
            }

            return [
                'name' => $semester->sem_name,
                'subjects' => $subjects,
                'totalHours' => $dayHours + $eveningHours,
                'maxHours' => $maxHours,
            ];
        });
        $selectedPanel = $semesterPanels->firstWhere('name', $activeSemester?->sem_name);
        $selectedSemesterName = $selectedPanel['name'] ?? $semesterPanels->first()['name'] ?? null;

        $pbtApproved = $activeSemester
            ? app(FacultyPbtApproval::class)->isApproved(
                (string) $faculty->fac_id,
                (string) $activeSemester->sem_id
            )
            : false;
        $scheduleVisible = $pbtApproved || ($activeSemester
            ? app(FacultyPbtApproval::class)->isApprovedByPbs(
                (string) $faculty->fac_id,
                (string) $activeSemester->sem_id
            )
            : false);

        $schedules = $scheduleVisible
            ? Schedule::with(['subject', 'section', 'room'])
            ->where('sch_fac_id', $faculty->fac_id)
            ->where('sch_is_active', true)
            ->where('sch_sem_id', $activeSemester->sem_id)
            ->get()
            : collect();

        $mySubjects = $schedules->unique('sch_subj_id')->map(fn($s) => $s->subject)->filter()->values();
        $mySections = $schedules->pluck('section.sec_name')->filter()->unique()->values();

        $today = Carbon::now()->format('l');
        $greeting = match (true) {
            now()->hour < 12 => 'Good morning',
            now()->hour < 18 => 'Good afternoon',
            default => 'Good evening',
        };
        $semesterLabel = $activeSemester
            ? trim($activeSemester->sem_name . ' ' . ($activeSemester->academicYear?->ay_academic_year ?? ''))
            : 'No active semester';
        $todaySchedule = $schedules->where('sch_day', $today)->sortBy('sch_start_time')->values();
        $weekDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $weeklyScheduleCounts = collect($weekDays)->map(fn($day) => [
            'day' => substr($day, 0, 3),
            'count' => $schedules->where('sch_day', $day)->count(),
        ]);

        return view('faculty.faculty_dashboard', compact(
            'faculty',
            'totalHours',
            'maxHours',
            'dayHours',
            'dayMaxHours',
            'eveningHours',
            'eveningMaxHours',
            'weeklyScheduleCounts',
            'mySubjects',
            'mySections',
            'todaySchedule',
            'today',
            'greeting',
            'semesterLabel',
            'activeSemester',
            'semesterPanels',
            'selectedSemesterName'
        ));
    }
}
