<!DOCTYPE html>
<html lang="en">

<head>
    @include('partials.favicon')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SKEDYUL — Dean Courses</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-slate-50 font-sans text-slate-900 antialiased">
    <div class="flex h-screen overflow-hidden">
        @include('partials.dean_sidebar')
        <main class="flex min-w-0 flex-1 flex-col overflow-hidden">
            <header class="topbar">
                <div class="topbar-title">Course Offerings</div>
                <span class="rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700">Dean · Course management</span>
            </header>

            <div class="flex-1 overflow-y-auto p-6 lg:p-8">
                <div class="mx-auto max-w-7xl">
                    <div class="mb-5">
                        <p class="mb-1 text-sm font-semibold uppercase tracking-wide text-blue-600">Academic catalog</p>
                        <h1 class="text-2xl font-extrabold tracking-tight">Courses</h1>
                        <p class="mt-1 text-sm text-slate-500">Edit or remove course offerings for your college. Courses with active assignments cannot be moved or deleted.</p>
                    </div>

                    @if (session('success'))
                        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('success') }}</div>
                    @endif
                    @if (session('error'))
                        <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ session('error') }}</div>
                    @endif
                    @if ($errors->any())
                        <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ $errors->first() }}</div>
                    @endif

                    @if (!$collegeId)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            No college is assigned to your dean account. Ask the system administrator to review your account assignment.
                        </div>
                    @else
                        <div class="flex justify-end gap-2 mb-4">
                            <button type="button" onclick="openAddCourseModal()" class="btn btn-primary">+ Add Course</button>
                            <button type="button" onclick="openFetchCourseModal()" class="btn btn-secondary">Fetch Course</button>
                            <button type="button" onclick="openCourseImportModal()" @disabled(!$selectedProgramId)
                                title="{{ $selectedProgramId ? 'Upload a CSV or Excel course list' : 'Select a program before importing courses' }}"
                                class="btn btn-secondary disabled:cursor-not-allowed disabled:opacity-50">Import courses</button>
                        </div>
                        @unless ($selectedProgramId)
                            <p class="-mt-3 mb-4 text-right text-xs text-slate-500">Choose a program below to enable course import.</p>
                        @endunless
                        <form method="GET" action="{{ route('dean.courses') }}"
                            class="mb-5 grid grid-cols-1 gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-3">
                            <label class="block">
                                <span class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-500">Program</span>
                                <select name="program_id" onchange="this.form.submit()"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                    <option value="">Select program</option>
                                    @foreach ($programs as $program)
                                        <option value="{{ $program->dept_id }}" @selected($selectedProgramId === (string) $program->dept_id)>
                                            {{ $program->dept_name }}{{ $program->dept_code ? ' (' . $program->dept_code . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>

                            <label class="block">
                                <span class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-500">Year level</span>
                                <select name="year_level" onchange="this.form.submit()"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                    <option value="">Select year</option>
                                    @foreach ($yearLevels as $value => $label)
                                        <option value="{{ $value }}" @selected($selectedYearLevel === (string) $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>

                            <label class="block">
                                <span class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-500">Semester</span>
                                <select name="semester" onchange="this.form.submit()"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
                                    <option value="">Select semester</option>
                                    @foreach ($semesters as $value => $label)
                                        <option value="{{ $value }}" @selected($selectedSemester === (string) $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </form>

                        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                            @if (!$selectedProgramId || !$selectedYearLevel || !$selectedSemester)
                                <div class="p-10 text-center text-sm text-slate-500">Select a program, year level, and semester to view course offerings.</div>
                            @elseif ($courses->isEmpty() && $referencedCourses->isEmpty())
                                <div class="p-10 text-center text-sm text-slate-500">No active courses match the selected program and term.</div>
                            @else
                                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4">
                                    <div>
                                        <h2 class="font-semibold text-slate-900">{{ $programs->firstWhere('dept_id', $selectedProgramId)?->dept_name }}</h2>
                                        <p class="mt-0.5 text-sm text-slate-500">{{ $yearLevels[(int) $selectedYearLevel] }} · {{ $semesters[(int) $selectedSemester] }}</p>
                                    </div>
                                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ $courses->count() }} {{ \Illuminate\Support\Str::plural('course', $courses->count()) }}</span>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            <tr>
                                                <th class="px-5 py-3">Course code</th>
                                                <th class="px-5 py-3">Descriptive title</th>
                                                <th class="px-4 py-3 text-center">Units</th>
                                                <th class="px-4 py-3 text-center">Lecture units</th>
                                                <th class="px-4 py-3 text-center">Lab units</th>
                                                <th class="px-4 py-3 text-center">Total (lec + lab)</th>
                                                <th class="px-5 py-3">Program</th>
                                                <th class="px-5 py-3 text-right">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100 text-slate-700">
                                            @if ($courses->isNotEmpty())
                                                <tr><td colspan="8" class="px-5 py-3 font-bold text-slate-800 bg-slate-50">Department Courses</td></tr>
                                            @endif
                                            @foreach ($courses as $course)
                                                @php
                                                    $lectureUnits = (float) ($course->course_lecture_hours ?? 0);
                                                    $labUnits = (float) ($course->course_lab_hours ?? 0) / 3;
                                                    $totalUnits = $lectureUnits + $labUnits;
                                                @endphp
                                                <tr class="hover:bg-slate-50/70">
                                                    <td class="whitespace-nowrap px-5 py-3 font-semibold text-slate-900">{{ $course->course_code }}</td>
                                                    <td class="min-w-[16rem] px-5 py-3">{{ $course->course_name }}</td>
                                                    <td class="px-4 py-3 text-center">{{ $course->course_units ?? '—' }}</td>
                                                    <td class="px-4 py-3 text-center">{{ $lectureUnits }}</td>
                                                    <td class="px-4 py-3 text-center">{{ $labUnits }}</td>
                                                    <td class="px-4 py-3 text-center font-medium">{{ $totalUnits }}</td>
                                                    <td class="whitespace-nowrap px-5 py-3">{{ $course->program?->dept_name ?? '—' }}</td>
                                                    <td class="whitespace-nowrap px-5 py-3 text-right">
                                                        <div class="flex justify-end gap-2">
                                                            <button type="button" title="Edit course" aria-label="Edit course" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-blue-200 text-base hover:bg-blue-50" data-id="{{ $course->course_id }}" data-program="{{ $course->course_dept_id }}" data-code="{{ $course->course_code }}" data-name="{{ $course->course_name }}" data-units="{{ $course->course_units }}" data-lecture="{{ $lectureUnits }}" data-lab="{{ $labUnits }}" data-year="{{ $course->course_year_level }}" data-semester="{{ $course->course_semester }}" onclick="openDeanCourseEditor(this)">✏️</button>
                                                            <form method="POST" action="{{ route('dean.courses.destroy', $course->course_id) }}" onsubmit="return confirm('Permanently delete this course? This cannot be undone.')">
                                                                @csrf @method('DELETE')
                                                                <input type="hidden" name="filter_program_id" value="{{ $selectedProgramId }}">
                                                                <input type="hidden" name="filter_year_level" value="{{ $selectedYearLevel }}">
                                                                <input type="hidden" name="filter_semester" value="{{ $selectedSemester }}">
                                                                <button type="submit" title="Delete course" aria-label="Delete course" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-rose-200 text-base hover:bg-rose-50">🗑️</button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            @if ($referencedCourses->isNotEmpty())
                                                <tr><td colspan="8" class="px-5 py-3 font-bold text-slate-800 bg-slate-50">Referenced Courses</td></tr>
                                            @endif
                                            @foreach ($referencedCourses as $course)
                                                @php
                                                    $lectureUnits = (float) ($course->course_lecture_hours ?? 0);
                                                    $labUnits = (float) ($course->course_lab_hours ?? 0) / 3;
                                                    $totalUnits = $lectureUnits + $labUnits;
                                                @endphp
                                                <tr class="hover:bg-slate-50/70 italic text-slate-500">
                                                    <td class="whitespace-nowrap px-5 py-3 font-semibold">{{ $course->course_code }}</td>
                                                    <td class="min-w-[16rem] px-5 py-3">{{ $course->course_name }}</td>
                                                    <td class="px-4 py-3 text-center">{{ $course->course_units ?? '—' }}</td>
                                                    <td class="px-4 py-3 text-center">{{ $lectureUnits }}</td>
                                                    <td class="px-4 py-3 text-center">{{ $labUnits }}</td>
                                                    <td class="px-4 py-3 text-center font-medium">{{ $totalUnits }}</td>
                                                    <td class="whitespace-nowrap px-5 py-3">{{ $course->program?->dept_name ?? '—' }}</td>
                                                    <td class="whitespace-nowrap px-5 py-3 text-right">
                                                        @if ($course->reference_id)
                                                        <form method="POST" action="{{ route('dean.course_references.destroy', $course->reference_id) }}"
                                                            onsubmit="return confirm('Remove this referenced course from your list? The owner department keeps the course.')">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" title="Remove reference" aria-label="Remove reference"
                                                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-amber-200 text-base hover:bg-amber-50">↩️</button>
                                                        </form>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                            @php
                                                $all = $courses->merge($referencedCourses);
                                                $cUnits = $all->sum(fn ($c) => (float) ($c->course_units ?? 0));
                                                $cLec = $all->sum(fn ($c) => (float) ($c->course_lecture_hours ?? 0));
                                                $cLab = $all->sum(fn ($c) => (float) ($c->course_lab_hours ?? 0) / 3);
                                            @endphp
                                            <tr class="bg-slate-100 font-bold text-slate-900">
                                                <td colspan="2" class="px-5 py-3 text-right text-xs">GRAND TOTAL</td>
                                                <td class="px-4 py-3 text-center">{{ $cUnits }}</td>
                                                <td class="px-4 py-3 text-center">{{ $cLec }}</td>
                                                <td class="px-4 py-3 text-center">{{ $cLab }}</td>
                                                <td class="px-4 py-3 text-center">{{ $cLec + $cLab }}</td>
                                                <td colspan="2"></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </section>
                    @endif
                </div>
            </div>
        </main>
    </div>

    <div id="dean-add-course-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true" onclick="if(event.target===this)closeAddCourseModal()">
        <form method="POST" action="{{ route('dean.courses.store') }}" class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl" onclick="event.stopPropagation()">
            @csrf
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold">Add Course</h2>
                    <p class="mt-1 text-sm text-slate-500">This course will be added to the selected program.</p>
                </div>
                <button type="button" class="btn btn-secondary shrink-0" onclick="closeAddCourseModal()">Close</button>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <label class="text-sm font-medium">Program<span class="text-red-500" aria-hidden="true">*</span>
                    <select name="course_dept_id" required class="field-input mt-1">
                        <option value="">Select program</option>
                        @foreach ($programs as $program)
                            <option value="{{ $program->dept_id }}">{{ $program->dept_name }}{{ $program->dept_code ? ' (' . $program->dept_code . ')' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">Course code<span class="text-red-500" aria-hidden="true">*</span>
                    <input name="course_code" value="{{ old('course_code') }}" maxlength="50" required placeholder="e.g. CC 111" class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Course title<span class="text-red-500" aria-hidden="true">*</span>
                    <input name="course_name" value="{{ old('course_name') }}" maxlength="255" required placeholder="Course descriptive title" class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Year level
                    <select name="course_year_level" class="field-input mt-1">
                        <option value="">Select year</option>
                        @foreach ($yearLevels as $value => $label)
                            <option value="{{ $value }}" @selected(old('course_year_level') == $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">Semester
                    <select name="course_semester" class="field-input mt-1">
                        <option value="">Select semester</option>
                        <option value="1" @selected(old('course_semester') == 1)>1st Semester</option>
                        <option value="2" @selected(old('course_semester') == 2)>2nd Semester</option>
                    </select>
                </label>
                <label class="text-sm font-medium">Course units<span class="text-red-500" aria-hidden="true">*</span>
                    <input name="course_units" value="{{ old('course_units', 0) }}" type="number" min="0" step="0.5" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Lecture units<span class="text-red-500" aria-hidden="true">*</span>
                    <input id="dean-course-lec" name="lecture_units" value="{{ old('lecture_units', 0) }}" type="number" min="0" max="12" step="0.5" required oninput="updateDeanCourseTotals()" class="field-input mt-1">
                    <span class="mt-1 block text-xs text-slate-400">1 lecture unit = 1 teaching hour</span>
                </label>
                <label class="text-sm font-medium">Lab units<span class="text-red-500" aria-hidden="true">*</span>
                    <input id="dean-course-lab" name="lab_units" value="{{ old('lab_units', 0) }}" type="number" min="0" max="4" step="0.5" required oninput="updateDeanCourseTotals()" class="field-input mt-1">
                    <span class="mt-1 block text-xs text-slate-400">Workload counts 1 lab unit as 3 teaching hours</span>
                </label>
                <label class="text-sm font-medium">Total (lecture + lab units)
                    <input id="dean-course-total" type="number" value="0" readonly class="field-input mt-1 bg-slate-50">
                </label>
            </div>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" onclick="closeAddCourseModal()" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Course</button>
            </div>
        </form>
    </div>

    <div id="dean-fetch-course-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true" onclick="if(event.target===this)closeFetchCourseModal()">
        <form method="POST" action="{{ route('dean.course_references.store') }}" class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-5 shadow-xl" onclick="event.stopPropagation()">
            @csrf
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold">Fetch Course from Another Department</h2>
                    <p class="mt-1 text-sm text-slate-500">Pick any college, department and course. The course is linked, never duplicated.</p>
                </div>
                <button type="button" class="btn btn-secondary shrink-0" onclick="closeFetchCourseModal()">Close</button>
            </div>
            <div class="mt-4 grid gap-3">
                <label class="text-sm font-medium">College
                    <select id="fetch-college-select" onchange="loadDepartments()" class="field-input mt-1">
                        <option value="">Select College</option>
                    </select>
                </label>
                <label class="text-sm font-medium">Department
                    <select id="fetch-dept-select" onchange="loadDeptCourses()" class="field-input mt-1">
                        <option value="">Select Department</option>
                    </select>
                </label>
                <label class="text-sm font-medium">Course
                    <input type="text" list="dean-course-list" id="fetch-course-search" placeholder="Search or select course..." autocomplete="off" class="field-input mt-1">
                    <datalist id="dean-course-list"></datalist>
                    <input type="hidden" name="course_id" id="fetch-course-id">
                </label>
                <label class="text-sm font-medium">Add to my program
                    <select name="dept_id" required class="field-input mt-1">
                        <option value="">Select program</option>
                        @foreach ($programs as $program)
                            <option value="{{ $program->dept_id }}" @selected($selectedProgramId === (string) $program->dept_id)>
                                {{ $program->dept_name }}{{ $program->dept_code ? ' (' . $program->dept_code . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-sm font-medium">Year Level
                        <select name="year_level" required class="field-input mt-1">
                            <option value="">Select year</option>
                            @foreach ($yearLevels as $value => $label)
                                <option value="{{ $value }}" @selected($selectedYearLevel === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-medium">Semester
                        <select name="semester" required class="field-input mt-1">
                            <option value="">Select semester</option>
                            @foreach ($semesters as $value => $label)
                                <option value="{{ $value }}" @selected($selectedSemester === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" onclick="closeFetchCourseModal()" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Fetch Course</button>
            </div>
        </form>
    </div>

    <div id="dean-course-edit-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4"
        role="dialog" aria-modal="true" aria-labelledby="dean-course-edit-title"
        onclick="if(event.target===this)closeDeanCourseEditor()">
        <form id="dean-course-edit-form" method="POST" class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl"
            onsubmit="event.stopPropagation()">
            @csrf
            @method('PUT')
            <input type="hidden" name="_course_form" value="edit">
            <input type="hidden" id="dean-course-id" name="_course_id">
            <input type="hidden" name="filter_program_id" value="{{ $selectedProgramId }}">
            <input type="hidden" name="filter_year_level" value="{{ $selectedYearLevel }}">
            <input type="hidden" name="filter_semester" value="{{ $selectedSemester }}">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="dean-course-edit-title" class="text-lg font-bold">Edit course</h2>
                    <p class="mt-1 text-sm text-slate-500">Program transfers are limited to departments in your college.</p>
                </div>
                <button type="button" class="btn btn-secondary" onclick="closeDeanCourseEditor()">Close</button>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <label class="text-sm font-medium">Course code
                    <input id="dean-course-code" name="course_code" maxlength="50" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Course title
                    <input id="dean-course-name" name="course_name" maxlength="255" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Program
                    <select id="dean-course-program" name="program_id" required class="field-input mt-1">
                        @foreach ($programs as $program)
                            <option value="{{ $program->dept_id }}">{{ $program->dept_name }}{{ $program->dept_code ? ' (' . $program->dept_code . ')' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">Course units
                    <input id="dean-course-units" name="course_units" type="number" min="0" step="0.5" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Lecture units
                    <input id="dean-course-lecture" name="lecture_units" type="number" min="0" max="12" step="0.5" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Lab units
                    <input id="dean-course-lab" name="lab_units" type="number" min="0" max="4" step="0.5" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Year level
                    <select id="dean-course-year" name="year_level" class="field-input mt-1">
                        <option value="">Select year</option>
                        @foreach ($yearLevels as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">Semester
                    <select id="dean-course-semester" name="semester" class="field-input mt-1">
                        <option value="">Select semester</option>
                        @foreach ($semesters as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" onclick="closeDeanCourseEditor()" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Save changes</button>
            </div>
        </form>
    </div>

    @include('partials.course_import_modal')

    <script>
        const deanCourseUpdateUrl = @json(route('dean.courses.update', ['course' => '__COURSE__']));

        /* ---------- Add Course ---------- */
        function openAddCourseModal() {
            const modal = document.getElementById('dean-add-course-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            updateDeanCourseTotals();
        }

        function closeAddCourseModal() {
            const modal = document.getElementById('dean-add-course-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function updateDeanCourseTotals() {
            const lec = parseFloat(document.getElementById('dean-course-lec').value) || 0;
            const lab = parseFloat(document.getElementById('dean-course-lab').value) || 0;
            document.getElementById('dean-course-total').value = (lec + lab).toFixed(1);
        }

        /* ---------- Fetch Course (from other departments/colleges) ---------- */
        let DEAN_COLLEGES = [];
        let DEAN_COURSES = [];

        function openFetchCourseModal() {
            const modal = document.getElementById('dean-fetch-course-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            fetchDeanColleges();
        }

        function closeFetchCourseModal() {
            const modal = document.getElementById('dean-fetch-course-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        async function fetchDeanColleges() {
            const select = document.getElementById('fetch-college-select');
            if (!select) return;
            try {
                const res = await fetch("{{ route('dean.course_references.colleges') }}");
                DEAN_COLLEGES = await res.json();
                select.innerHTML = '<option value="">Select College</option>' + DEAN_COLLEGES.map(c =>
                    `<option value="${c.college_id}">${escapeDeanHtml(c.college_name)}</option>`
                ).join('');
            } catch (e) {
                console.error('Error fetching colleges', e);
                select.innerHTML = '<option value="">Error loading colleges</option>';
            }
        }

        function loadDepartments() {
            const collegeId = document.getElementById('fetch-college-select').value;
            const college = DEAN_COLLEGES.find(c => c.college_id === collegeId);
            const deptSelect = document.getElementById('fetch-dept-select');
            deptSelect.innerHTML = '<option value="">Select Department</option>';

            if (college && college.programs) {
                deptSelect.innerHTML += college.programs.map(d =>
                    `<option value="${d.dept_id}">${escapeDeanHtml(d.dept_name)}</option>`
                ).join('');
            }

            document.getElementById('dean-course-list').innerHTML = '';
            document.getElementById('fetch-course-search').value = '';
            document.getElementById('fetch-course-id').value = '';
        }

        async function loadDeptCourses() {
            const deptId = document.getElementById('fetch-dept-select').value;
            const search = document.getElementById('fetch-course-search');
            const list = document.getElementById('dean-course-list');
            if (!deptId) return;

            search.value = 'Loading...';
            try {
                const res = await fetch("{{ route('dean.course_references.courses', ['deptId' => 'DUMMY']) }}".replace('DUMMY', deptId));
                DEAN_COURSES = await res.json();
                search.value = '';
                search.placeholder = 'Search or select course...';
                list.innerHTML = DEAN_COURSES.map(c =>
                    `<option value="${escapeDeanHtml(c.course_code)} - ${escapeDeanHtml(c.course_name)}" data-id="${c.course_id}"></option>`
                ).join('');
            } catch (e) {
                console.error('Error fetching courses', e);
                search.value = 'Error loading courses';
            }
        }

        document.getElementById('fetch-course-search').addEventListener('input', function () {
            const options = document.getElementById('dean-course-list').options;
            const hidden = document.getElementById('fetch-course-id');
            hidden.value = '';
            for (let i = 0; i < options.length; i++) {
                if (options[i].value === this.value) {
                    hidden.value = options[i].getAttribute('data-id');
                    break;
                }
            }
        });

        function escapeDeanHtml(str) {
            if (str == null) return '';
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        // Block submit unless a real course from the datalist was selected
        document.getElementById('dean-fetch-course-modal').addEventListener('submit', function (e) {
            if (!document.getElementById('fetch-course-id').value) {
                e.preventDefault();
                alert('Please pick a course from the list.');
            }
        });

        function syncDeanProgram(input) {
            const options = document.getElementById('dean-program-list').options;
            const hidden = document.getElementById('dean-program-id');
            hidden.value = '';
            for (let i = 0; i < options.length; i++) {
                if (options[i].value === input.value) {
                    hidden.value = options[i].getAttribute('data-id');
                    break;
                }
            }
            input.form.submit();
        }

        function openDeanCourseEditor(button) {
            const form = document.getElementById('dean-course-edit-form');
            form.action = deanCourseUpdateUrl.replace('__COURSE__', encodeURIComponent(button.dataset.id));
            document.getElementById('dean-course-id').value = button.dataset.id;
            document.getElementById('dean-course-program').value = button.dataset.program;
            document.getElementById('dean-course-code').value = button.dataset.code;
            document.getElementById('dean-course-name').value = button.dataset.name;
            document.getElementById('dean-course-units').value = button.dataset.units;
            document.getElementById('dean-course-lecture').value = button.dataset.lecture;
            document.getElementById('dean-course-lab').value = button.dataset.lab;
            document.getElementById('dean-course-year').value = button.dataset.year;
            document.getElementById('dean-course-semester').value = button.dataset.semester;
            const modal = document.getElementById('dean-course-edit-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeDeanCourseEditor() {
            const modal = document.getElementById('dean-course-edit-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function openCourseImportModal() {
            if (!@json((bool) $selectedProgramId)) return;
            const program = document.getElementById('course-import-program-id');
            if (program) program.value = @json($selectedProgramId);
            const modal = document.getElementById('dean-course-import-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeCourseImportModal() {
            const modal = document.getElementById('dean-course-import-modal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        @if ($errors->has('course_file') || $errors->has('program_id'))
            openCourseImportModal();
        @endif

        @if ($errors->any() && old('_course_form') === 'edit')
            document.getElementById('dean-course-edit-form').action = deanCourseUpdateUrl.replace('__COURSE__', encodeURIComponent(@json(old('_course_id'))));
            document.getElementById('dean-course-id').value = @json(old('_course_id'));
            document.getElementById('dean-course-program').value = @json(old('program_id'));
            document.getElementById('dean-course-code').value = @json(old('course_code'));
            document.getElementById('dean-course-name').value = @json(old('course_name'));
            document.getElementById('dean-course-units').value = @json(old('course_units'));
            document.getElementById('dean-course-lecture').value = @json(old('lecture_units'));
            document.getElementById('dean-course-lab').value = @json(old('lab_units'));
            document.getElementById('dean-course-year').value = @json(old('year_level'));
            document.getElementById('dean-course-semester').value = @json(old('semester'));
            document.getElementById('dean-course-edit-modal').classList.remove('hidden');
            document.getElementById('dean-course-edit-modal').classList.add('flex');
        @endif

        // Prefill the program search input with the currently selected program
        (function () {
            const hidden = document.getElementById('dean-program-id');
            const input = document.getElementById('dean-program-search');
            if (!hidden || !input || !hidden.value) return;
            const options = document.getElementById('dean-program-list').options;
            for (let i = 0; i < options.length; i++) {
                if (options[i].getAttribute('data-id') === hidden.value) {
                    input.value = options[i].value;
                    break;
                }
            }
        })();
    </script>
</body>
</html>

