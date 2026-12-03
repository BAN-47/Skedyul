<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Dean;
use App\Models\Departments;
use App\Models\Section;
use App\Models\Section_Subject;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SectionController extends Controller
{
    public function adminIndex()
    {
        $this->requireRole('system_admin');

        return $this->renderIndex(request(), null, 'admin.sections');
    }

    public function deanIndex()
    {
        $collegeId = $this->deanCollegeId();

        return $this->renderIndex(request(), $collegeId, 'dean.sections');
    }

    public function adminStore(Request $request)
    {
        return $this->storeForRole($request, 'system_admin');
    }

    public function deanStore(Request $request)
    {
        return $this->storeForRole($request, 'dean');
    }

    public function adminUpdate(Request $request, string $section)
    {
        return $this->updateForRole($request, $section, 'system_admin');
    }

    public function deanUpdate(Request $request, string $section)
    {
        return $this->updateForRole($request, $section, 'dean');
    }

    public function adminDestroy(string $section)
    {
        return $this->destroyForRole($section, 'system_admin');
    }

    public function deanDestroy(string $section)
    {
        return $this->destroyForRole($section, 'dean');
    }

    private function renderIndex(Request $request, ?string $collegeId, string $routePrefix)
    {
        $filterValue = fn (string $key): string => is_string($request->query($key))
            ? trim($request->query($key))
            : '';
        $yearLevel = $filterValue('year_level');
        $shift = $filterValue('shift');

        $filters = [
            'department' => $filterValue('department'),
            'year_level' => in_array($yearLevel, ['1', '2', '3', '4', '5'], true) ? $yearLevel : '',
            'shift' => in_array($shift, ['day', 'evening'], true) ? $shift : '',
        ];

        $activeAcademicYear = AcademicYear::query()->where('ay_is_active', true)->first();
        $activeSemester = Semester::query()->where('sem_is_active', true)->first();

        // Section identity is stable. Keep the single registry row visible for
        // the active year, and let the semester choose only which timetable is shown.
        $sectionsQuery = Section::query()
            ->with(['program.department', 'academicYear', 'semester'])
            ->when($collegeId, fn ($query) => $query->whereHas(
                'program',
                fn ($programQuery) => $programQuery->where('dept_college_id', $collegeId)
            ))
            ->when($activeAcademicYear, fn ($query) => $query->where('sec_ay_id', $activeAcademicYear->ay_id))
            ->when($filters['department'], fn ($query, $departmentId) => $query->where('sec_dept_id', $departmentId))
            ->when($filters['year_level'], fn ($query, $yearLevel) => $query->where('sec_year_level', $yearLevel))
            ->when($filters['shift'] !== '', fn ($query) => $query->where(
                'sec_is_evening',
                $filters['shift'] === 'evening'
            ))
            ->orderBy('sec_year_level')
            ->orderBy('sec_name');

        $sections = $sectionsQuery->get();

        $programs = Departments::query()
            ->with('department')
            ->when($collegeId, fn ($query) => $query->where('dept_college_id', $collegeId))
            ->orderBy('dept_name')
            ->get();
        return view('admin.sections', [
            'sections' => $sections,
            'programs' => $programs,
            'activeAcademicYear' => $activeAcademicYear,
            'activeSemester' => $activeSemester,
            'routePrefix' => $routePrefix,
            'isDean' => $routePrefix === 'dean.sections',
            'filters' => $filters,
        ]);
    }

    private function storeForRole(Request $request, string $role)
    {
        $collegeId = $this->collegeForRole($role);
        $section = Section::query()
            ->where('sec_dept_id', $request->input('sec_dept_id'))
            ->whereRaw('trim(sec_name) = ?', [trim((string) $request->input('sec_name'))])
            ->first();
        $validated = $this->validateSection($request, $collegeId, $section);
        if (! Schema::hasTable('section_academic_year')) {
            return back()->with('error', 'Section academic-year storage is unavailable. Run database migrations before saving sections.');
        }

        $message = DB::transaction(function () use ($section, $validated, $request): string {
            if ($section) {
                $section->update([
                    'sec_dept_id' => $validated['sec_dept_id'],
                    'sec_ay_id' => $validated['sec_ay_id'],
                    'sec_sem_id' => $validated['sec_sem_id'],
                    'sec_name' => $validated['sec_name'],
                    'sec_year_level' => $validated['sec_year_level'],
                    'sec_max_capacity' => $validated['sec_max_capacity'],
                    'sec_status' => $validated['sec_status'] ?? 'active',
                    'sec_is_evening' => $request->boolean('sec_is_evening'),
                ]);
                $message = 'Existing section found. Its academic-year details were updated without creating a duplicate section.';
            } else {
                $section = Section::create([
                    ...$validated,
                    'sec_no_of_student' => 0,
                    'sec_is_evening' => $request->boolean('sec_is_evening'),
                    'sec_status' => $validated['sec_status'] ?? 'active',
                ]);
                $message = 'Section created successfully.';
            }

            $this->saveAcademicYearDetails($section, $validated, $request->boolean('sec_is_evening'));

            return $message;
        });

        return redirect()->route($role === 'dean' ? 'dean.sections' : 'admin.sections')
            ->with('success', $message);
    }

    private function updateForRole(Request $request, string $id, string $role)
    {
        $collegeId = $this->collegeForRole($role);
        $section = $this->sectionQuery($collegeId)->findOrFail($id);
        $validated = $this->validateSection($request, $collegeId, $section);
        if (! Schema::hasTable('section_academic_year')) {
            return back()->with('error', 'Section academic-year storage is unavailable. Run database migrations before saving sections.');
        }

        DB::transaction(function () use ($section, $validated, $request): void {
            $section->update([
                ...$validated,
                'sec_is_evening' => $request->boolean('sec_is_evening'),
            ]);
            $this->saveAcademicYearDetails($section, $validated, $request->boolean('sec_is_evening'));
        });

        return redirect()->route($role === 'dean' ? 'dean.sections' : 'admin.sections')
            ->with('success', 'Section updated successfully.');
    }

    private function destroyForRole(string $id, string $role)
    {
        $collegeId = $this->collegeForRole($role);
        $section = $this->sectionQuery($collegeId)->findOrFail($id);

        if (
            $section->studyLoads()->exists()
            || $section->schedules()->exists()
            || Section_Subject::query()->where('ssub_sec_id', $section->sec_id)->exists()
            || (Schema::hasTable('schedule_archives')
                && DB::table('schedule_archives')->where('sar_sec_id', $section->sec_id)->exists())
        ) {
            return back()->with('error', 'This section is already used by scheduling records and cannot be deleted.');
        }

        if (Schema::hasTable('section_academic_year')) {
            DB::table('section_academic_year')->where('say_sec_id', $section->sec_id)->delete();
        }
        $section->delete();

        return redirect()->route($role === 'dean' ? 'dean.sections' : 'admin.sections')
            ->with('success', 'Section deleted successfully.');
    }

    private function validateSection(Request $request, ?string $collegeId, ?Section $section = null): array
    {
        $programRule = Rule::exists('department', 'dept_id');
        $uniqueNameRule = Rule::unique('section', 'sec_name')
            ->where(fn ($query) => $query->where('sec_dept_id', $request->input('sec_dept_id')));

        if ($collegeId) {
            $programRule->where('dept_college_id', $collegeId);
        }

        if ($section) {
            $uniqueNameRule->ignore($section->sec_id, 'sec_id');
        }

        $studentCount = (int) ($section?->sec_no_of_student ?? 0);

        return $request->validate([
            'sec_dept_id' => ['required', 'not_regex:/[<>]/', 'uuid', $programRule, 'regex:/^[\p{L}\p{N}-]+$/u'],
            'sec_ay_id' => ['required', 'not_regex:/[<>]/', 'uuid', 'exists:academic_year,ay_id', 'regex:/^[\p{L}\p{N}-]+$/u'],
            'sec_sem_id' => [
                'required',
                'not_regex:/[<>]/',
                'uuid',
                Rule::exists('semester', 'sem_id')->where('sem_ay_id', $request->input('sec_ay_id')),
            ],
            'sec_name' => ['required', 'string', 'not_regex:/[<>]/', 'max:50', $uniqueNameRule, 'regex:/^[\p{L}\p{N}](?:[\p{L}\p{N} -]*[\p{L}\p{N}])?$/u'],
            'sec_year_level' => ['required', 'not_regex:/[<>]/', 'integer', 'min:1', 'max:5', 'regex:/^[\p{L}\p{N}-]+$/u'],
            'sec_max_capacity' => ['required', 'not_regex:/[<>]/', 'integer', 'min:'.max(1, $studentCount), 'regex:/^[\p{L}\p{N}-]+$/u'],
            'sec_status' => ['required', 'not_regex:/[<>]/', Rule::in(['active', 'inactive']), 'regex:/^[\p{L}\p{N}-]+$/u'],
            'sec_is_evening' => ['nullable', 'boolean'],
        ], [
            'not_regex' => 'Angle brackets (< and >) are not allowed. Only use valid alphabetical (A-Z) letters.',
        ]);
    }

    private function saveAcademicYearDetails(Section $section, array $validated, bool $isEvening): void
    {
        $query = DB::table('section_academic_year')
            ->where('say_sec_id', $section->sec_id)
            ->where('say_ay_id', $validated['sec_ay_id']);
        $values = [
            'say_dept_id' => $section->sec_dept_id,
            'say_sec_name' => $section->sec_name,
            'say_year_level' => $validated['sec_year_level'],
            'say_no_of_student' => $section->sec_no_of_student,
            'say_max_capacity' => $validated['sec_max_capacity'],
            'say_status' => $validated['sec_status'] ?? 'active',
            'say_is_evening' => $isEvening,
            'updated_at' => now(),
        ];
        if ($query->exists()) {
            $query->update($values);
        } else {
            DB::table('section_academic_year')->insert([
                ...$values,
                'say_id' => (string) Str::uuid(),
                'say_sec_id' => $section->sec_id,
                'say_ay_id' => $validated['sec_ay_id'],
                'created_at' => now(),
            ]);
        }
    }

    private function sectionQuery(?string $collegeId)
    {
        return Section::query()->when($collegeId, fn ($query) => $query->whereHas(
            'program',
            fn ($programQuery) => $programQuery->where('dept_college_id', $collegeId)
        ));
    }

    private function collegeForRole(string $role): ?string
    {
        $this->requireRole($role);

        return $role === 'dean' ? $this->deanCollegeId() : null;
    }

    private function deanCollegeId(): string
    {
        $this->requireRole('dean');
        $dean = Dean::query()->where('dean_usr_id', Auth::id())->first();

        abort_unless($dean?->dean_college_id, 403, 'Your account is not assigned to a college.');

        return $dean->dean_college_id;
    }

    private function requireRole(string $role): void
    {
        abort_unless(Auth::user()?->usr_role === $role, 403, 'Unauthorized action.');
    }
}
