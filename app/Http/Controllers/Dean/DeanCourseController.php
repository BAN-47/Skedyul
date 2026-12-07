<?php

namespace App\Http\Controllers\Dean;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Dean;
use App\Models\Departments;
use App\Services\CourseDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class DeanCourseController extends Controller
{
    public function index(Request $request)
    {
        $dean = Dean::query()->where('dean_usr_id', Auth::id())->first();
        $collegeId = $dean?->dean_college_id;

        // A dean only sees programs and courses belonging to their assigned college.
        $programs = $collegeId
            ? Departments::query()
            ->where('dept_college_id', $collegeId)
            ->orderBy('dept_name')
            ->get()
            : collect();

        $yearLevels = [
            1 => '1st Year',
            2 => '2nd Year',
            3 => '3rd Year',
            4 => '4th Year',
        ];
        $semesters = [
            1 => '1st Semester',
            2 => '2nd Semester',
        ];

        $selectedProgramId = (string) $request->query('program_id', '');
        $selectedYearLevel = (string) $request->query('year_level', '');
        $selectedSemester = (string) $request->query('semester', '');

        if (!$programs->contains(fn($program) => (string) $program->dept_id === $selectedProgramId)) {
            $selectedProgramId = '';
        }
        if (!array_key_exists((int) $selectedYearLevel, $yearLevels)) {
            $selectedYearLevel = '';
        }
        if (!array_key_exists((int) $selectedSemester, $semesters)) {
            $selectedSemester = '';
        }

        $courses = collect();
        $referencedCourses = collect();
        if ($collegeId && $selectedProgramId !== '' && $selectedYearLevel !== '' && $selectedSemester !== '') {
            $courses = Course::query()
                ->with('program')
                ->where('course_college_id', $collegeId)
                ->where('course_dept_id', $selectedProgramId)
                ->where('course_year_level', (int) $selectedYearLevel)
                ->where('course_semester', (int) $selectedSemester)
                ->where(fn($query) => $query->where('course_is_active', true)->orWhereNull('course_is_active'))
                ->orderBy('course_code')
                ->get();

            // Fetch referenced courses for this program/term
            $referencedCourses = Course::query()
                ->with(['program', 'department'])
                ->whereIn('course_id', function ($query) use ($selectedProgramId, $selectedYearLevel, $selectedSemester) {
                    $query->select('course_id')
                        ->from('course_references')
                        ->where('dept_id', $selectedProgramId)
                        ->where('year_level', (int) $selectedYearLevel)
                        ->where('semester', (int) $selectedSemester);
                })
                ->orderBy('course_code')
                ->get();

            // Attach the matching reference row id to each referenced course
            $referenceIds = \App\Models\CourseReference::query()
                ->where('dept_id', $selectedProgramId)
                ->where('year_level', (int) $selectedYearLevel)
                ->where('semester', (int) $selectedSemester)
                ->get()
                ->keyBy('course_id');

            $referencedCourses->each(function ($course) use ($referenceIds) {
                $course->setAttribute('reference_id', $referenceIds->get($course->course_id)?->id);
            });
        }

        $previewId = (string) $request->query('course_import_preview', '');
        $courseImportPreview = $previewId !== ''
            ? Cache::store('database')->get('course_import_preview:' . $previewId)
            : null;
        if (
            !is_array($courseImportPreview)
            || (string) ($courseImportPreview['id'] ?? '') !== $previewId
            || (string) ($courseImportPreview['user_id'] ?? '') !== (string) Auth::id()
            || (string) ($courseImportPreview['college_id'] ?? '') !== (string) $collegeId
            || now()->timestamp - (int) ($courseImportPreview['created_at'] ?? 0) > 1800
        ) {
            $courseImportPreview = null;
        }

        return view('dean.courses', compact(
            'collegeId',
            'programs',
            'yearLevels',
            'semesters',
            'selectedProgramId',
            'selectedYearLevel',
            'selectedSemester',
            'courses',
            'referencedCourses',
            'courseImportPreview'
        ));
    }

    /** Create a new course inside one of the dean's own programs. */
    public function store(Request $request)
    {
        $dean = Dean::query()->where('dean_usr_id', Auth::id())->firstOrFail();
        $collegeId = $dean->dean_college_id;
        abort_unless($collegeId, 403, 'Your dean account is not assigned to a college.');

        $data = $request->validate([
            'course_dept_id'     => ['required', 'uuid', Rule::exists('department', 'dept_id')->where('dept_college_id', $collegeId)],
            'course_code'        => [
                'required', 'string', 'max:50',
                Rule::unique('course', 'course_code')->where('course_dept_id', $request->input('course_dept_id')),
            ],
            'course_name'        => ['required', 'string', 'max:255'],
            'course_units'       => ['required', 'numeric', 'min:0'],
            'lecture_units'      => ['required', 'numeric', 'min:0', 'max:12'],
            'lab_units'          => ['required', 'numeric', 'min:0', 'max:4'],
            'course_year_level'  => ['nullable', 'integer', 'min:1', 'max:4'],
            'course_semester'    => ['nullable', 'integer', 'in:1,2'],
        ]);

        try {
            Course::create([
                'course_college_id'    => $collegeId,
                'course_dept_id'       => $data['course_dept_id'],
                'course_code'          => $data['course_code'],
                'course_name'          => $data['course_name'],
                'course_units'         => $data['course_units'],
                'course_lecture_hours' => $data['lecture_units'],
                'course_lab_hours'     => $data['lab_units'] * 3,
                'course_year_level'    => $data['course_year_level'] ?? null,
                'course_semester'      => $data['course_semester'] ?? null,
                'course_is_active'     => true,
            ]);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Unable to add the course right now. Please try again.');
        }

        return back()->with('success', 'Course added successfully.');
    }

    /** All colleges with their departments, for the "Fetch Course" cascading dropdowns. */
    public function colleges()
    {
        return response()->json(
            \App\Models\College::with('programs')
                ->orderBy('college_name')
                ->get(['college_id', 'college_name'])
        );
    }

    /** Courses owned by a department (any college), used by the fetch modal. */
    public function departmentCourses(string $deptId)
    {
        return response()->json(
            Course::query()
                ->where('course_dept_id', $deptId)
                ->where(fn ($q) => $q->where('course_is_active', true)->orWhereNull('course_is_active'))
                ->orderBy('course_code')
                ->get(['course_id', 'course_code', 'course_name', 'course_units', 'course_year_level', 'course_semester'])
        );
    }

    /** Reference a course from another department into one of the dean's programs. */
    public function storeReference(Request $request)
    {
        $dean = Dean::query()->where('dean_usr_id', Auth::id())->firstOrFail();
        $collegeId = $dean->dean_college_id;
        abort_unless($collegeId, 403, 'Your dean account is not assigned to a college.');

        $data = $request->validate([
            'course_id'  => 'required|uuid|exists:course,course_id',
            'dept_id'    => ['required', Rule::exists('department', 'dept_id')->where('dept_college_id', $collegeId)],
            'year_level' => 'required|integer|min:1|max:4',
            'semester'   => 'required|integer|in:1,2',
        ]);

        $exists = \App\Models\CourseReference::query()
            ->where('course_id', $data['course_id'])
            ->where('dept_id', $data['dept_id'])
            ->where('year_level', $data['year_level'])
            ->where('semester', $data['semester'])
            ->exists();

        if ($exists) {
            return back()->with('error', 'That course is already referenced for this program and term.');
        }

        \App\Models\CourseReference::create([
            'id'         => (string) \Illuminate\Support\Str::uuid(),
            'course_id'  => $data['course_id'],
            'dept_id'    => $data['dept_id'],
            'year_level' => $data['year_level'],
            'semester'   => $data['semester'],
        ]);

        return back()->with('success', 'Course fetched into your program.');
    }

    /** Remove a reference (never deletes the owner's course). */
    public function destroyReference(string $id)
    {
        $dean = Dean::query()->where('dean_usr_id', Auth::id())->firstOrFail();
        $collegeId = $dean->dean_college_id;
        abort_unless($collegeId, 403, 'Your dean account is not assigned to a college.');

        $reference = \App\Models\CourseReference::query()
            ->where('id', $id)
            ->whereHas('department', fn ($q) => $q->where('dept_college_id', $collegeId))
            ->firstOrFail();

        $reference->delete();

        return back()->with('success', 'Course reference removed.');
    }

    public function update(Request $request, string $course, CourseDeletionService $courseDeletion)
    {
        $dean = Dean::query()->where('dean_usr_id', Auth::id())->firstOrFail();
        $collegeId = $dean->dean_college_id;
        abort_unless($collegeId, 403, 'Your dean account is not assigned to a college.');

        $courseRecord = Course::query()
            ->where('course_college_id', $collegeId)
            ->findOrFail($course);

        $validated = $request->validate([
            'program_id' => [
                'required',
                Rule::exists('department', 'dept_id')->where('dept_college_id', $collegeId),
            ],
            'course_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('course', 'course_code')
                    ->where('course_dept_id', $request->input('program_id'))
                    ->ignore($courseRecord->course_id, 'course_id'),
            ],
            'course_name' => ['required', 'string', 'max:255'],
            'course_units' => ['required', 'numeric', 'min:0'],
            'lecture_units' => ['required', 'numeric', 'min:0', 'max:12'],
            'lab_units' => ['required', 'numeric', 'min:0', 'max:4'],
            'year_level' => ['nullable', 'integer', 'min:1', 'max:4'],
            'semester' => ['nullable', 'integer', 'in:1,2'],
        ]);

        $program = Departments::query()
            ->where('dept_id', $validated['program_id'])
            ->where('dept_college_id', $collegeId)
            ->firstOrFail();

        if ((string) $courseRecord->course_dept_id !== (string) $program->dept_id
            && $courseDeletion->hasCurrentAssignments($courseRecord)) {
            return back()->withInput()->with(
                'error',
                'Move this course only after removing its study loads, schedules, and section assignments.'
            );
        }

        try {
            $courseRecord->update([
                'course_college_id' => $program->dept_college_id,
                'course_dept_id' => $program->dept_id,
                'course_code' => $validated['course_code'],
                'course_name' => $validated['course_name'],
                'course_units' => $validated['course_units'],
                'course_lecture_hours' => $validated['lecture_units'],
                'course_lab_hours' => $validated['lab_units'] * 3,
                'course_year_level' => $validated['year_level'] ?? null,
                'course_semester' => $validated['semester'] ?? null,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Unable to update the course right now. Please try again.');
        }

        return redirect()->route('dean.courses', $this->listFilters($request))
            ->with('success', 'Course updated successfully.');
    }

    public function destroy(Request $request, string $course, CourseDeletionService $courseDeletion)
    {
        $dean = Dean::query()->where('dean_usr_id', Auth::id())->firstOrFail();
        $collegeId = $dean->dean_college_id;
        abort_unless($collegeId, 403, 'Your dean account is not assigned to a college.');

        $courseRecord = Course::query()
            ->where('course_college_id', $collegeId)
            ->findOrFail($course);

        try {
            if (!$courseDeletion->deleteIfUnused($courseRecord)) {
                return redirect()->route('dean.courses', $this->listFilters($request))
                    ->with('error', 'This course is still used by schedules, study loads, or archives and cannot be deleted.');
            }
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('dean.courses', $this->listFilters($request))
                ->with('error', 'Unable to delete the course right now. Please try again.');
        }

        return redirect()->route('dean.courses', $this->listFilters($request))
            ->with('success', 'Course permanently deleted.');
    }

    private function listFilters(Request $request): array
    {
        return array_filter([
            'program_id' => $request->input('filter_program_id'),
            'year_level' => $request->input('filter_year_level'),
            'semester' => $request->input('filter_semester'),
        ], fn ($value) => $value !== null && $value !== '');
    }
}
