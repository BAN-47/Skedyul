<?php

namespace App\Http\Controllers\Faculty;

use App\Http\Controllers\Controller;
use App\Models\Faculty;
use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\Semester;
use App\Models\Study_Load;
use Illuminate\Http\Request;

class FacultySubjectsController extends Controller
{
    public function index(Request $request)
    {
        $faculty = Faculty::where('fac_usr_id', auth()->id())->firstOrFail();

        $activeSemester = Semester::with('academicYear')->where('sem_is_active', true)->first();

        // Keep the semester switch within the active academic year so faculty
        // can compare their 1st and 2nd semester assignments for that year.
        $activeAcademicYearId = $activeSemester?->sem_ay_id
            ?? AcademicYear::where('ay_is_active', true)->value('ay_id');
        $semesters = Semester::with('academicYear')
            ->where('sem_ay_id', $activeAcademicYearId)
            ->whereIn('sem_name', ['1st Semester', '2nd Semester'])
            ->orderByRaw("CASE WHEN sem_name = '1st Semester' THEN 0 ELSE 1 END")
            ->get();
        $selectedSemester = $semesters->firstWhere('sem_id', $request->query('semester'))
            ?? $semesters->firstWhere('sem_id', $activeSemester?->sem_id)
            ?? $semesters->first();

        $schedules = Schedule::with(['subject', 'section', 'room'])
            ->where('sch_fac_id', $faculty->fac_id)
            ->where('sch_is_active', true)
            ->when($selectedSemester,
                fn ($query) => $query->where('sch_sem_id', $selectedSemester->sem_id),
                fn ($query) => $query->whereRaw('1 = 0'))
            ->get();

        $studyLoads = Study_Load::where('sl_fac_id', $faculty->fac_id)
            ->when($selectedSemester,
                fn ($query) => $query->where('sl_sem_id', $selectedSemester->sem_id),
                fn ($query) => $query->whereRaw('1 = 0'))
            ->with(['subject', 'section'])
            ->get();
        $schedulesByCourse = $schedules->groupBy('sch_course_id');
        $loadsByCourse = $studyLoads->filter(fn ($load) => $load->subject)->groupBy('sl_course_id');
        $courseIds = $loadsByCourse->keys()->merge($schedulesByCourse->keys())->unique();
        $subjects = $courseIds->map(function ($courseId) use ($loadsByCourse, $schedulesByCourse) {
            $loads = $loadsByCourse->get($courseId, collect());
            $courseSchedules = $schedulesByCourse->get($courseId, collect());
            $subject = $loads->first()?->subject ?? $courseSchedules->first()?->subject;
            $sections = $loads->pluck('section')->merge($courseSchedules->pluck('section'))
                ->filter()->unique('sec_id')->values();
            $rooms = $courseSchedules->pluck('room.room_name')->filter()->unique()->values();
            $hasDay = $loads->contains(fn ($load) => ($load->sl_shift ?: ($load->section?->sec_is_evening ? 'evening' : 'day')) === 'day')
                || $courseSchedules->contains(fn ($schedule) => (int) \Illuminate\Support\Carbon::parse($schedule->sch_start_time)->format('H') < 16);
            $hasEvening = $loads->contains(fn ($load) => ($load->sl_shift ?: ($load->section?->sec_is_evening ? 'evening' : 'day')) === 'evening')
                || $courseSchedules->contains(fn ($schedule) => (int) \Illuminate\Support\Carbon::parse($schedule->sch_start_time)->format('H') >= 16);
            return [
                'subject' => $subject,
                'sections' => $sections->pluck('sec_name')->implode(', '),
                'section_count' => $sections->count(),
                'students' => (int) $sections->sum(fn ($section) => $section->sec_no_of_student ?? 0),
                'room' => $rooms->isNotEmpty() ? $rooms->implode(', ') : 'N/A',
                'rooms' => $rooms,
                'has_day' => $hasDay,
                'has_evening' => $hasEvening,
                'schedules' => $courseSchedules->map(fn ($schedule) => [
                    'day' => $schedule->sch_day,
                    'start' => $schedule->sch_start_time,
                    'end' => $schedule->sch_end_time,
                    'room' => $schedule->room->room_name ?? 'N/A',
                ])->values(),
            ];
        })->filter(fn ($entry) => $entry['subject'])->values();
        $countedOjtCourses = [];
        $weeklyContactLoad = (float) $studyLoads->sum(function ($load) use (&$countedOjtCourses) {
            if (\App\Services\ScheduleAssignmentService::isOjt($load->subject)) {
                $courseId = (string) $load->sl_course_id;
                if (isset($countedOjtCourses[$courseId])) return 0;
                $countedOjtCourses[$courseId] = true;
            }
            return \App\Services\ScheduleAssignmentService::courseHours($load->subject);
        });
        $daySubjectCount = $subjects->filter(fn ($entry) => $entry['has_day'])->count();
        $eveningSubjectCount = $subjects->filter(fn ($entry) => $entry['has_evening'])->count();
        $uniqueSections = $studyLoads->pluck('section')->merge($schedules->pluck('section'))
            ->filter()->unique('sec_id');
        $sectionCount = $uniqueSections->count();
        $enrolledStudents = (int) $uniqueSections->sum(fn ($section) => $section->sec_no_of_student ?? 0);
        $maxHours = $faculty->fac_employment_type === 'part_time'
            ? 30
            : \App\Services\ScheduleAssignmentService::facultyMaxHours($faculty, 'day')
                + \App\Services\ScheduleAssignmentService::facultyMaxHours($faculty, 'evening');
        $labSubjectCount = $subjects->filter(fn ($entry) => (float) ($entry['subject']?->subj_lab_hours ?? 0) > 0)->count();
        $labRoomNames = $subjects
            ->filter(fn ($entry) => (float) ($entry['subject']?->subj_lab_hours ?? 0) > 0)
            ->flatMap(fn ($entry) => $entry['rooms'])
            ->unique()
            ->values();

        return view('faculty.subjects', compact(
            'faculty', 'subjects', 'activeSemester', 'selectedSemester', 'semesters', 'weeklyContactLoad',
            'enrolledStudents', 'sectionCount', 'maxHours', 'labSubjectCount', 'labRoomNames',
            'daySubjectCount', 'eveningSubjectCount'
        ));
    }
}
