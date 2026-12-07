<?php

namespace App\Http\Controllers\Chair;

use App\Http\Controllers\Controller;
use App\Models\College;
use App\Models\Dept_Chair;
use App\Models\Faculty;
use App\Models\Study_Load;
use App\Models\Course;
use App\Models\Departments;
use App\Models\CourseReference;
use App\Services\CourseDeletionService;
use App\Models\Section;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ChairSubjectController extends Controller
{

    public function index(Request $request)
    {
        $deptChair = Dept_Chair::where('dc_usr_id', Auth::id())->first();
        abort_unless($deptChair, 403, 'Your chair account is not assigned to a department.');

        $collegeId = $deptChair->dc_college_id;
        $programId = $deptChair->dc_dept_id ?? $deptChair->dc_prog_id;
        abort_unless($collegeId && $programId, 403, 'Your chair account is not assigned to a department.');

        $program = Departments::query()
            ->where('dept_id', $programId)
            ->where('dept_college_id', $collegeId)
            ->firstOrFail();
        $programName = $program->dept_name ?? $program->prog_name ?? 'Department';
        $programDeptIds = $this->programDepartmentIds($deptChair);

        // Load every shared course link so the year and semester filters below can
        // show links from either semester, even when it is not the active semester.
        $referenced = CourseReference::query()
            ->where('dept_id', $programId)
            ->get();

        $subjects = Course::with(['department', 'program'])
            ->where(function ($q) {
                $q->where('course_is_active', true)
                    ->orWhereNull('course_is_active');
            })
            ->where(function ($q) use ($programDeptIds, $referenced) {
                $q->when($programDeptIds->isNotEmpty(), function ($q) use ($programDeptIds) {
                    $q->orWhereIn('course_dept_id', $programDeptIds->all());
                });
                $q->orWhereIn('course_id', $referenced->pluck('course_id')->all());
            })
            ->orderBy('course_code')
            ->get();

        $subjectIds = $subjects->pluck('course_id');
        $assignedLoads = Study_Load::with('faculty.user')
            ->whereIn('sl_course_id', $subjectIds)
            ->get()
            ->groupBy('sl_course_id');

        $subjects = $subjects->map(function ($subject) use ($assignedLoads) {
            $loads = $assignedLoads->get($subject->course_id, collect());
            $load = $loads->first();

            $subject->assignedFaculty = $load && $load->faculty
                ? ($load->faculty->user->usr_name ?? $load->faculty->full_name ?? 'Assigned')
                : null;
            $subject->hasActiveAssignments = $loads->isNotEmpty();
            
            return $subject;
        });

        $departments = College::orderBy('college_name')->get();
        $programs = Departments::where('dept_college_id', $collegeId)->orderBy('dept_name')->get();

        // Sections for this program (same dept-id set used for subjects)
        $section = Section::query()
            ->when($programDeptIds->isNotEmpty(), function ($q) use ($programDeptIds) {
                $q->whereIn('sec_dept_id', $programDeptIds->all());
            }, function ($q) use ($programId, $collegeId) {
                if ($programId) {
                    $q->where('sec_dept_id', $programId);
                }
            })
            ->orderBy('sec_year_level')
            ->orderBy('sec_name')
            ->get();

        // Join to academic_year so the dropdown can show "2026-2027 1st Sem"
        $semesters = DB::table('semester')
            ->join('academic_year', 'semester.sem_ay_id', '=', 'academic_year.ay_id')
            ->select('semester.*', 'academic_year.ay_academic_year')
            ->orderBy('academic_year.ay_academic_year', 'desc')
            ->orderBy('semester.sem_start_date', 'desc')
            ->get()
            ->map(function ($sem) {
                $ordinal = match (true) {
                    str_contains(strtolower($sem->sem_name), 'first')  => '1st Sem',
                    str_contains(strtolower($sem->sem_name), 'second') => '2nd Sem',
                    str_contains(strtolower($sem->sem_name), 'third')  => '3rd Sem',
                    str_contains(strtolower($sem->sem_name), 'summer') => 'Summer',
                    default => $sem->sem_name,
                };
                $sem->sem_label = "{$sem->ay_academic_year} {$ordinal}";
                $sem->sem_ordinal = $ordinal; // for simple 1st/2nd filter matching
                return $sem;
            });

        // Faculty scoped to chair's college (and program when available)
        $faculty = collect();
        if ($deptChair) {
            $facultyRecords = Faculty::where('fac_college_id', $deptChair->dc_college_id)
                ->when($programId, fn($q) => $q->where('fac_dept_id', $programId))
                ->orderBy('fac_first_name')
                ->get();

            $facultyIds = $facultyRecords->pluck('fac_id');

            $studyLoads = Study_Load::whereIn('sl_fac_id', $facultyIds)->get()->groupBy('sl_fac_id');
            $subjectsById = $subjects->keyBy('course_id');

            $faculty = $facultyRecords->map(function (Faculty $f) use ($studyLoads, $subjectsById) {
                $totalUnits = $studyLoads->get($f->fac_id, collect())->sum(function ($sl) use ($subjectsById) {
                    $s = $subjectsById->get($sl->sl_course_id);
                    return $s ? (float) ($s->subj_units ?? ((float) $s->subj_lecture_hours + (float) $s->subj_lab_hours)) : 0;
                });

                return [
                    'id'    => $f->fac_id,
                    'name'  => trim("{$f->fac_first_name} {$f->fac_last_name}"),
                    'units' => $totalUnits,
                ];
            });
        }

        $yearLevels = [
            1 => '1st Year',
            2 => '2nd Year',
            3 => '3rd Year',
            4 => '4th Year',
        ];

        $previewId = (string) $request->query('course_import_preview', '');
        $courseImportPreview = $previewId !== ''
            ? Cache::store('database')->get('course_import_preview:' . $previewId)
            : null;
        if (
            !is_array($courseImportPreview)
            || (string) ($courseImportPreview['id'] ?? '') !== $previewId
            || (string) ($courseImportPreview['user_id'] ?? '') !== (string) Auth::id()
            || (string) ($courseImportPreview['college_id'] ?? '') !== (string) $collegeId
            || (string) ($courseImportPreview['program_id'] ?? '') !== (string) $programId
            || now()->timestamp - (int) ($courseImportPreview['created_at'] ?? 0) > 1800
        ) {
            $courseImportPreview = null;
        }

        // Plain array for JS — avoid multi-line @json + arrow fn in Blade (parse error)
        // Read year/semester from raw attributes so legacy getAttribute aliases can't hide them.
        $referencesByCourse = $referenced->groupBy('course_id');
        $subjectsForJs = $subjects->flatMap(function ($s) use ($referencesByCourse) {
            $courseReferences = $referencesByCourse->get($s->course_id, collect());
            $entries = $courseReferences->isNotEmpty() ? $courseReferences : collect([null]);

            // A shared course can be linked to several year/semester pairs.
            // Keep one display row for each link so the filters can find each one.
            return $entries->map(function ($reference) use ($s) {
                $isReferenced = $reference !== null;
                $attrs = $s->getAttributes();
                $year = $isReferenced ? $reference->year_level : ($attrs['course_year_level'] ?? null);
                $sem = $isReferenced ? $reference->semester : ($attrs['course_semester'] ?? null);

                return [
                    'id' => $s->course_id,
                    'code' => $s->course_code,
                    'name' => $s->course_name,
                    'lec' => (float) $s->course_lecture_hours,
                    'lab' => (float) $s->course_lab_hours / 3,
                    'total' => (float) $s->course_lecture_hours + ((float) $s->course_lab_hours / 3),
                    'units' => (float) ($s->course_units ?? ((float) $s->course_lecture_hours + (float) $s->course_lab_hours)),
                    'faculty' => $s->assignedFaculty,
                    'dept_id' => $s->course_dept_id,
                    'program_id' => $s->course_dept_id,
                    'has_assignments' => $s->hasActiveAssignments,
                    'is_referenced' => $isReferenced,
                    'reference_id' => $isReferenced ? $reference->id : null,
                    'owner_dept' => $isReferenced ? ($s->program->dept_name ?? 'Other Dept') : null,
                    'year_level' => $year !== null && $year !== '' ? (int) $year : null,
                    'semester' => $sem !== null && $sem !== '' ? (int) $sem : null,
                ];
            });
        })->values()->all();

        return view('chair.subjects', compact(
            'subjects',
            'subjectsForJs',
            'departments',
            'programs',
            'section',
            'faculty',
            'semesters',
            'yearLevels',
            'programName',
            'programId',
            'courseImportPreview'
        ));
    }

    public function store(Request $request)
    {
        $deptChair = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();
        $collegeId = $deptChair->dc_college_id;
        $programId = $deptChair->dc_dept_id ?? $deptChair->dc_prog_id;
        abort_unless($collegeId && $programId, 403, 'Your chair account is not assigned to a department.');

        $program = Departments::where('dept_id', $programId)
            ->where('dept_college_id', $collegeId)
            ->firstOrFail();

        $validated = $request->validate([
            'subj_code' => [
                'required', 'string', 'max:50',
                Rule::unique('course', 'course_code')->where('course_dept_id', $programId),
            ],
            'subj_name' => ['required', 'string', 'max:255'],
            'subj_units' => ['required', 'numeric', 'min:0'],
            'subj_lecture_units' => ['required', 'numeric', 'min:0', 'max:12'],
            'subj_lab_units' => ['required', 'numeric', 'min:0', 'max:4'],
            'subj_year_level' => ['nullable', 'integer', 'min:1', 'max:4'],
            'subj_semester' => ['nullable', 'integer', 'in:1,2'],
        ]);

        try {
            Course::create([
                'course_college_id' => $collegeId,
                'course_dept_id' => $program->dept_id,
                'course_code' => $validated['subj_code'],
                'course_name' => $validated['subj_name'],
                'course_units' => $validated['subj_units'],
                'course_lecture_hours' => $validated['subj_lecture_units'],
                'course_lab_hours' => $validated['subj_lab_units'] * 3,
                'course_year_level' => $validated['subj_year_level'] ?? null,
                'course_semester' => $validated['subj_semester'] ?? null,
                'course_is_active' => true,
            ]);
        } catch (\Throwable $e) {
            return $this->redirectWithDbError($e, 'Unable to add the subject right now. Please try again.');
        }

        return redirect()->route('chair.subjects')
            ->with('success', 'Subject added successfully.');
    }

    public function update(Request $request, string $id, CourseDeletionService $courseDeletion)
    {
        $deptChair = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();
        $collegeId = $deptChair->dc_college_id;
        $programDeptIds = $this->programDepartmentIds($deptChair);
        abort_unless($collegeId && $programDeptIds->isNotEmpty(), 403, 'Your chair account is not assigned to a department.');

        $subject = Course::query()
            ->whereIn('course_dept_id', $programDeptIds->all())
            ->findOrFail($id);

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
                    ->ignore($subject->course_id, 'course_id'),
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

        if ((string) $subject->course_dept_id !== (string) $program->dept_id
            && $courseDeletion->hasCurrentAssignments($subject)) {
            return back()->withInput()->with(
                'error',
                'Move this course only after removing its study loads, schedules, and section assignments.'
            );
        }

        try {
            $subject->update([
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
            return $this->redirectWithDbError($e, 'Unable to update the course right now. Please try again.');
        }

        return redirect()->route('chair.subjects')
            ->with('success', 'Course updated successfully.');
    }

    public function destroy(string $id, CourseDeletionService $courseDeletion)
    {
        $deptChair = Dept_Chair::where('dc_usr_id', Auth::id())->firstOrFail();
        $collegeId = $deptChair->dc_college_id;
        $programDeptIds = $this->programDepartmentIds($deptChair);
        abort_unless($collegeId && $programDeptIds->isNotEmpty(), 403, 'Your chair account is not assigned to a department.');

        $subject = Course::query()
            ->whereIn('course_dept_id', $programDeptIds->all())
            ->findOrFail($id);

        try {
            if (!$courseDeletion->deleteIfUnused($subject)) {
                return back()->with('error', 'This course is used by schedules, study loads, or archives, so it cannot be permanently deleted.');
            }
        } catch (\Throwable $e) {
            return $this->redirectWithDbError($e, 'Unable to permanently delete the course right now. Please try again.');
        }

        return redirect()->route('chair.subjects')
            ->with('success', 'Course permanently deleted.');
    }

    private function programDepartmentIds(Dept_Chair $deptChair)
    {
        $programId = $deptChair->dc_dept_id ?? $deptChair->dc_prog_id;
        $collegeId = $deptChair->dc_college_id;
        $program = Departments::query()
            ->where('dept_id', $programId)
            ->where('dept_college_id', $collegeId)
            ->first();

        if (!$program) {
            return collect();
        }

        $programDeptIds = collect([$programId])->filter();
        $related = Departments::query()
            ->where('dept_college_id', $collegeId)
            ->where(function ($query) use ($program) {
                $query->where('dept_id', $program->dept_id);

                if (!empty($program->dept_code)) {
                    $query->orWhereRaw('upper(coalesce(dept_code, \'\')) = ?', [strtoupper($program->dept_code)]);
                }

                if (!empty($program->dept_name)) {
                    $query->orWhere('dept_name', $program->dept_name);

                    if (
                        stripos($program->dept_name, 'Information Systems') !== false
                        || stripos($program->dept_name, 'BSIS') !== false
                    ) {
                        $query->orWhere('dept_name', 'ilike', '%Information Systems%')
                            ->orWhereRaw('upper(coalesce(dept_code, \'\')) = ?', ['BSIS']);
                    }
                }
            })
            ->pluck('dept_id');

        return $programDeptIds->merge($related)->unique()->values();
    }
}
