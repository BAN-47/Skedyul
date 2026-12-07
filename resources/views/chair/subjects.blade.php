<!DOCTYPE html>
<html lang="en">

<head>
  @include('partials.favicon')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>SKEDYUL — Courses Department</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        #page-subjects {
            padding-bottom: 32px;
            scrollbar-gutter: stable;
        }
    </style>
</head>

<body class="overflow-hidden bg-slate-50 font-sans text-slate-900 antialiased">

    <div class="flex h-screen overflow-hidden">
        @include('partials.chair_sidebar')

        <main class="flex min-w-0 flex-1 flex-col overflow-hidden">
            @include('partials.chair_header', [
                'title' => 'Courses',
                'badgeText' => ($programName ?? 'BSIS') . ' Department',
            ])

            <div id="page-subjects" class="page-content min-h-0 flex-1 overflow-y-auto">
                @if(session('success'))<div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('success') }}</div>@endif
                @if(session('error'))<div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ session('error') }}</div>@endif
                @if($errors->any())<div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ $errors->first() }}</div>@endif
                <div class="mb-5 font-bold">
                    <div class="mt-1 text-[13px] text-slate-500">
                        {{ $programName ?? 'BSIS' }} Department — filter by year &amp; semester
                    </div>
                </div>

                <div class="mb-4 flex gap-2 justify-end">
                    <button type="button" onclick="openFetchCourseModal()" class="btn btn-secondary">Get Course</button>
                    <button type="button" onclick="openCourseImportModal()" class="btn btn-secondary">Import courses</button>
                    <button type="button" onclick="openChairCourseModal()" class="btn btn-primary">+ Add Course</button>
                </div>

                {{-- Year + Semester filters --}}
                <div
                    class="mb-4 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="min-w-[160px]">
                        <label class="mb-1.5 block text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Year
                            Level</label>
                        <select id="filter-year" onchange="applySubjectFilters()"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none focus:border-blue-500">
                            <option value="">— Select year —</option>
                            @foreach ($yearLevels ?? [1 => '1st Year', 2 => '2nd Year', 3 => '3rd Year', 4 => '4th Year'] as $val => $label)
                                <option value="{{ $val }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="min-w-[160px]">
                        <label
                            class="mb-1.5 block text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Semester</label>
                        <select id="filter-semester" onchange="applySubjectFilters()"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none focus:border-blue-500">
                            <option value="">— Select semester —</option>
                            <option value="1">1st Semester</option>
                            <option value="2">2nd Semester</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2 pb-0.5">
                        <span id="filter-hint" class="text-[12px] text-slate-400">Select year and semester to view
                            subjects</span>
                        <span id="filter-count"
                            class="hidden rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600"></span>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 class="mb-3 text-sm font-bold text-slate-700">
                        My Department Courses
                        <span id="own-count" class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600"></span>
                    </h3>
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-left">
                            <thead>
                                <tr>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Course Code</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Descriptive Title</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Units</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Lec Units</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Lab Units</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Total (Lec + Lab)</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-right text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="own-subjects-table">
                                <tr>
                                    <td colspan="7" class="px-3 py-10 text-center text-sm text-slate-400">
                                        Select a year level and semester above to load subjects.
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot id="own-subjects-total"></tfoot>
                        </table>
                    </div>
                </div>

                <div class="mt-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 class="mb-3 text-sm font-bold text-slate-700">
                        Referenced Courses (Shared from other departments)
                        <span id="ref-count" class="ml-2 rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-bold text-indigo-600"></span>
                    </h3>
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-left">
                            <thead>
                                <tr>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Course Code</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Descriptive Title</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Owner Dept</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Units</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Lec Units</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Lab Units</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Total (Lec + Lab)</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-right text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="ref-subjects-table">
                                <tr>
                                    <td colspan="8" class="px-3 py-10 text-center text-sm text-slate-400">
                                        Select a year level and semester above to load referenced subjects.
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot id="ref-subjects-total"></tfoot>
                        </table>
                    </div>
                </div>

                <div class="mt-4 rounded-2xl border border-slate-200 bg-slate-50 p-5 shadow-sm">
                    <h3 class="mb-3 text-sm font-bold text-slate-700">Combined Total</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-left">
                            <thead>
                                <tr>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Scope</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Units</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Lec Units</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Lab Units</th>
                                    <th class="border-b-2 border-slate-200 px-3 py-2 text-[11px] font-bold uppercase tracking-[0.6px] text-slate-400">Total (Lec + Lab)</th>
                                </tr>
                            </thead>
                            <tbody id="combined-total-table">
                                <tr>
                                    <td colspan="5" class="px-3 py-6 text-center text-sm text-slate-400">
                                        No data yet.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div id="chair-course-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true" aria-labelledby="chair-course-modal-title" onclick="if(event.target===this)closeChairCourseModal()">
        <form method="POST" action="{{ route('chair.subject.store') }}" class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl" onclick="event.stopPropagation()">
            @csrf
            <input type="hidden" name="_course_form" value="add">
            <div class="flex items-start justify-between gap-3">
                <div><h2 id="chair-course-modal-title" class="text-lg font-bold">Add Course</h2><p class="mt-1 text-sm text-slate-500">This course will be added to {{ $programName ?? 'your department' }}.</p></div>
                <button type="button" class="btn btn-secondary" onclick="closeChairCourseModal()">Close</button>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <label class="text-sm font-medium">Course code<input name="subj_code" value="{{ old('subj_code') }}" maxlength="50" required class="field-input mt-1" placeholder="e.g. CC 111"></label>
                <label class="text-sm font-medium">Course title<input name="subj_name" value="{{ old('subj_name') }}" maxlength="255" required class="field-input mt-1" placeholder="Course descriptive title"></label>
                <label class="text-sm font-medium">Year level<select name="subj_year_level" class="field-input mt-1"><option value="">Select year</option>@foreach($yearLevels as $value => $label)<option value="{{ $value }}" @selected(old('subj_year_level') == $value)>{{ $label }}</option>@endforeach</select></label>
                <label class="text-sm font-medium">Semester<select name="subj_semester" class="field-input mt-1"><option value="">Select semester</option><option value="1" @selected(old('subj_semester') == 1)>1st Semester</option><option value="2" @selected(old('subj_semester') == 2)>2nd Semester</option></select></label>
                <label class="text-sm font-medium">Course units<input name="subj_units" value="{{ old('subj_units', 0) }}" type="number" min="0" step="0.5" required class="field-input mt-1"></label>
                <label class="text-sm font-medium">Lecture units<input id="chair-course-lec" name="subj_lecture_units" value="{{ old('subj_lecture_units', 0) }}" type="number" min="0" max="12" step="0.5" required oninput="updateChairCourseTotals()" class="field-input mt-1"><span class="mt-1 block text-xs text-slate-400">1 lecture unit = 1 teaching hour</span></label>
                <label class="text-sm font-medium">Lab units<input id="chair-course-lab" name="subj_lab_units" value="{{ old('subj_lab_units', 0) }}" type="number" min="0" max="4" step="0.5" required oninput="updateChairCourseTotals()" class="field-input mt-1"><span class="mt-1 block text-xs text-slate-400">Workload counts 1 lab unit as 3 teaching hours</span></label>
                <label class="text-sm font-medium">Total (lecture + lab units)<input id="chair-course-total" type="number" value="0" readonly class="field-input mt-1 bg-slate-50"></label>
            </div>
            <div class="mt-5 flex justify-end gap-2"><button type="button" onclick="closeChairCourseModal()" class="btn btn-secondary">Cancel</button><button type="submit" class="btn btn-primary">Save Course</button></div>
        </form>
    </div>

    <div id="chair-course-edit-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4"
        role="dialog" aria-modal="true" aria-labelledby="chair-course-edit-title"
        onclick="if(event.target===this)closeChairCourseEdit()">
        <form id="chair-course-edit-form" method="POST" class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl"
            onclick="event.stopPropagation()">
            @csrf
            @method('PUT')
            <input type="hidden" name="_course_form" value="edit">
            <input type="hidden" id="chair-course-edit-id" name="_course_id">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="chair-course-edit-title" class="text-lg font-bold">Edit course</h2>
                    <p class="mt-1 text-sm text-slate-500">A course can only be moved to another program in your college. Remove its current study loads, schedules, and section assignments first.</p>
                </div>
                <button type="button" class="btn btn-secondary" onclick="closeChairCourseEdit()">Close</button>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <label class="text-sm font-medium">Course code
                    <input id="chair-course-edit-code" name="course_code" maxlength="50" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Course title
                    <input id="chair-course-edit-name" name="course_name" maxlength="255" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Program
                    <select id="chair-course-edit-program" name="program_id" required class="field-input mt-1">
                        @foreach ($programs as $program)
                            <option value="{{ $program->dept_id }}">{{ $program->dept_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">Course units
                    <input id="chair-course-edit-units" name="course_units" type="number" min="0" step="0.5" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Lecture units
                    <input id="chair-course-edit-lecture" name="lecture_units" type="number" min="0" max="12" step="0.5" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Lab units
                    <input id="chair-course-edit-lab" name="lab_units" type="number" min="0" max="4" step="0.5" required class="field-input mt-1">
                </label>
                <label class="text-sm font-medium">Year level
                    <select id="chair-course-edit-year" name="year_level" class="field-input mt-1">
                        <option value="">Select year</option>
                        @foreach ($yearLevels as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">Semester
                    <select id="chair-course-edit-semester" name="semester" class="field-input mt-1">
                        <option value="">Select semester</option>
                        <option value="1">1st Semester</option>
                        <option value="2">2nd Semester</option>
                    </select>
                </label>
            </div>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" onclick="closeChairCourseEdit()" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Save changes</button>
            </div>
        </form>
    </div>

    <div id="fetch-course-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true" onclick="if(event.target===this)closeFetchCourseModal()">
        <form method="POST" action="{{ route('chair.course_references.store') }}" class="w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl">
            @csrf
            <h2 class="text-lg font-bold">Fetch Course from Department</h2>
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
                    <input type="text" list="course-list" id="fetch-course-search" placeholder="Search or select course..." class="field-input mt-1">
                    <datalist id="course-list">
                    </datalist>
                    <input type="hidden" name="course_id" id="fetch-course-id">
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-sm font-medium">Semester
                        <select name="semester" required class="field-input mt-1">
                            <option value="1">1st Semester</option>
                            <option value="2">2nd Semester</option>
                        </select>
                    </label>
                    <label class="text-sm font-medium">Year Level
                        <select name="year_level" required class="field-input mt-1">
                            <option value="1">1st Year</option>
                            <option value="2">2nd Year</option>
                            <option value="3">3rd Year</option>
                            <option value="4">4th Year</option>
                        </select>
                    </label>
                </div>
            </div>
            <div class="mt-5 flex justify-end gap-2"><button type="button" onclick="closeFetchCourseModal()" class="btn btn-secondary">Cancel</button><button type="submit" class="btn btn-primary">Fetch Course</button></div>
        </form>
    </div>

    @include('partials.course_import_modal', [
        'selectedProgramId' => $programId,
        'courseImportRouteNames' => [
            'preview' => 'chair.subjects.import.preview',
            'template' => 'chair.subjects.import.template',
            'cancel' => 'chair.subjects.import.cancel',
            'commit' => 'chair.subjects.import.commit',
        ],
    ])

    <script>
        function openCourseImportModal() {
            document.getElementById('course-import-program-id').value = @json($programId);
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

        function openFetchCourseModal() {
            document.getElementById('fetch-course-modal').classList.remove('hidden');
            document.getElementById('fetch-course-modal').classList.add('flex');
            fetchColleges();
        }

        function closeFetchCourseModal() {
            document.getElementById('fetch-course-modal').classList.add('hidden');
            document.getElementById('fetch-course-modal').classList.remove('flex');
        }

        let ALL_COLLEGES = [];

        async function fetchColleges() {
            try {
                const res = await fetch("{{ route('chair.course_references.colleges') }}");
                if (!res.ok) throw new Error('Fetch failed');
                ALL_COLLEGES = await res.json();
                const select = document.getElementById('fetch-college-select');
                if (select) {
                    select.innerHTML = '<option value="">Select College</option>' + ALL_COLLEGES.map(c => `
                        <option value="${c.college_id}">${escapeHtml(c.college_name)}</option>
                    `).join('');
                }
            } catch (e) {
                console.error("Error fetching colleges:", e);
            }
        }

        // Fetch colleges immediately when script loads
        fetchColleges();

        function loadDepartments() {
            const collegeId = document.getElementById('fetch-college-select').value;
            const college = ALL_COLLEGES.find(c => c.college_id === collegeId);
            const select = document.getElementById('fetch-dept-select');
            if(!select) return;
            
            if(!college || !college.programs || college.programs.length === 0) {
                select.innerHTML = '<option value="">Select Department</option>';
                return;
            }
            select.innerHTML = '<option value="">Select Department</option>' + college.programs.map(d => `
                <option value="${d.dept_id}">${escapeHtml(d.dept_name)}</option>
            `).join('');
            
            const courseSelect = document.getElementById('fetch-course-select');
            if (courseSelect) courseSelect.innerHTML = '<option value="">Select Course</option>';
        }

        let ALL_COURSES = [];

        async function loadDeptCourses() {
            const deptId = document.getElementById('fetch-dept-select').value;
            const searchInput = document.getElementById('fetch-course-search');
            const dataList = document.getElementById('course-list');
            if(!deptId) return;
            
            searchInput.value = 'Loading...';
            try {
                const res = await fetch("{{ route('chair.course_references.courses', ['deptId' => 'DUMMY']) }}".replace('DUMMY', deptId));
                if (!res.ok) throw new Error('Fetch failed');
                ALL_COURSES = await res.json();
                searchInput.value = '';
                searchInput.placeholder = 'Search or select course...';
                dataList.innerHTML = ALL_COURSES.map(c => 
                    `<option value="${escapeHtml(c.course_code)} - ${escapeHtml(c.course_name)}" data-id="${c.course_id}"></option>`
                ).join('');
            } catch (e) {
                console.error("Error fetching courses:", e);
                searchInput.value = 'Error loading courses';
            }
        }

        document.getElementById('fetch-course-search').addEventListener('input', function(e) {
            const val = this.value;
            const options = document.getElementById('course-list').options;
            document.getElementById('fetch-course-id').value = '';
            for(let i=0; i<options.length; i++) {
                if(options[i].value === val) {
                    document.getElementById('fetch-course-id').value = options[i].getAttribute('data-id');
                    break;
                }
            }
        });

        const ALL_SUBJECTS = @json($subjectsForJs ?? []);
        const chairCourseUpdateUrl = @json(route('chair.subject.update', ['id' => '__COURSE__']));
        const chairSubjectsUrl = @json(route('chair.subjects'));
        const chairCourseReferencesUrl = @json(route('chair.course_references.store'));

        function updateChairCourseTotals() {
            const lecture = Number(document.getElementById('chair-course-lec')?.value) || 0;
            const lab = Number(document.getElementById('chair-course-lab')?.value) || 0;
            document.getElementById('chair-course-total').value = lecture + lab;
        }

        function openChairCourseModal() {
            const modal = document.getElementById('chair-course-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            updateChairCourseTotals();
        }

        function closeChairCourseModal() {
            const modal = document.getElementById('chair-course-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function openChairCourseEdit(button) {
            const form = document.getElementById('chair-course-edit-form');
            form.action = chairCourseUpdateUrl.replace('__COURSE__', encodeURIComponent(button.dataset.id));
            document.getElementById('chair-course-edit-id').value = button.dataset.id;
            document.getElementById('chair-course-edit-program').value = button.dataset.program;
            document.getElementById('chair-course-edit-code').value = button.dataset.code;
            document.getElementById('chair-course-edit-name').value = button.dataset.name;
            document.getElementById('chair-course-edit-units').value = button.dataset.units;
            document.getElementById('chair-course-edit-lecture').value = button.dataset.lecture;
            document.getElementById('chair-course-edit-lab').value = button.dataset.lab;
            document.getElementById('chair-course-edit-year').value = button.dataset.year;
            document.getElementById('chair-course-edit-semester').value = button.dataset.semester;
            const modal = document.getElementById('chair-course-edit-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeChairCourseEdit() {
            const modal = document.getElementById('chair-course-edit-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        updateChairCourseTotals();
        @if($errors->any() && old('_course_form') === 'add') openChairCourseModal(); @endif

        @if($errors->any() && old('_course_form') === 'edit')
            document.getElementById('chair-course-edit-form').action = chairCourseUpdateUrl.replace('__COURSE__', encodeURIComponent(@json(old('_course_id'))));
            document.getElementById('chair-course-edit-id').value = @json(old('_course_id'));
            document.getElementById('chair-course-edit-program').value = @json(old('program_id'));
            document.getElementById('chair-course-edit-code').value = @json(old('course_code'));
            document.getElementById('chair-course-edit-name').value = @json(old('course_name'));
            document.getElementById('chair-course-edit-units').value = @json(old('course_units'));
            document.getElementById('chair-course-edit-lecture').value = @json(old('lecture_units'));
            document.getElementById('chair-course-edit-lab').value = @json(old('lab_units'));
            document.getElementById('chair-course-edit-year').value = @json(old('year_level'));
            document.getElementById('chair-course-edit-semester').value = @json(old('semester'));
            document.getElementById('chair-course-edit-modal').classList.remove('hidden');
            document.getElementById('chair-course-edit-modal').classList.add('flex');
        @endif

        function escapeHtml(str) {
            if (str == null) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function applySubjectFilters() {
            const year = document.getElementById('filter-year').value;
            const sem = document.getElementById('filter-semester').value;
            const ownTbody = document.getElementById('own-subjects-table');
            const refTbody = document.getElementById('ref-subjects-table');
            const combinedTbody = document.getElementById('combined-total-table');
            const hint = document.getElementById('filter-hint');
            const count = document.getElementById('filter-count');

            if (!year || !sem) {
                const emptyMsg = `<tr><td colspan="8" class="px-3 py-10 text-center text-sm text-slate-400">Select a year level and semester above.</td></tr>`;
                ownTbody.innerHTML = emptyMsg;
                refTbody.innerHTML = emptyMsg;
                combinedTbody.innerHTML = `<tr><td colspan="5" class="px-3 py-6 text-center text-sm text-slate-400">No data yet.</td></tr>`;
                hint.classList.remove('hidden');
                hint.textContent = 'Select year and semester to view subjects';
                count.classList.add('hidden');
                return;
            }

            const list = ALL_SUBJECTS.filter(s =>
                String(s.year_level) === String(year) && String(s.semester) === String(sem)
            );

            const ownList = list.filter(s => !s.is_referenced);
            const refList = list.filter(s => s.is_referenced);

            const yearLabel = document.getElementById('filter-year').selectedOptions[0]?.text || year;
            const semLabel = document.getElementById('filter-semester').selectedOptions[0]?.text || sem;

            hint.classList.remove('hidden');
            hint.textContent = `${yearLabel} · ${semLabel}`;
            count.classList.remove('hidden');
            count.textContent = `${list.length} total subjects`;

            document.getElementById('own-count').textContent = `${ownList.length}`;
            document.getElementById('ref-count').textContent = `${refList.length}`;

            const renderRows = (items, isRef) => {
                if (items.length === 0) return `<tr><td colspan="${isRef ? 8 : 7}" class="px-3 py-10 text-center text-sm text-slate-400">No subjects found.</td></tr>`;
                return items.map(s => `
                    <tr class="hover:bg-slate-50">
                        <td class="border-b border-slate-100 px-3 py-3 text-sm font-mono font-bold text-slate-900">${escapeHtml(s.code)}</td>
                        <td class="border-b border-slate-100 px-3 py-3 text-sm font-bold text-slate-900">${escapeHtml(s.name)}</td>
                        ${isRef ? `<td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${escapeHtml(s.owner_dept)}</td>` : ''}
                        <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${s.units}</td>
                        <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${s.lec}</td>
                        <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${s.lab}</td>
                        <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${s.total}</td>
                        <td class="border-b border-slate-100 px-3 py-3 text-right">
                            <div class="flex justify-end gap-2">
                                ${s.is_referenced ? `
                                    <form method="POST" action="${chairCourseReferencesUrl}/${encodeURIComponent(s.reference_id)}" onsubmit="return confirm('Remove reference?')">
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-amber-200 text-base hover:bg-amber-50">↩️</button>
                                    </form>
                                ` : `
                                    <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-blue-200 text-base hover:bg-blue-50"
                                        data-id="${escapeHtml(s.id)}" data-program="${escapeHtml(s.program_id)}"
                                        data-code="${escapeHtml(s.code)}" data-name="${escapeHtml(s.name)}"
                                        data-units="${escapeHtml(s.units)}" data-lecture="${escapeHtml(s.lec)}"
                                        data-lab="${escapeHtml(s.lab)}" data-year="${escapeHtml(s.year_level)}"
                                        data-semester="${escapeHtml(s.semester)}" onclick="openChairCourseEdit(this)">✏️</button>
                                    <form method="POST" action="${chairSubjectsUrl}/${encodeURIComponent(s.id)}" onsubmit="return confirm('Delete course?')">
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-rose-200 text-base hover:bg-rose-50">🗑️</button>
                                    </form>
                                `}
                            </div>
                        </td>
                    </tr>
                `).join('');
            };

            const calcTotals = (items) => ({
                units: items.reduce((a, s) => a + Number(s.units || 0), 0),
                lec: items.reduce((a, s) => a + Number(s.lec || 0), 0),
                lab: items.reduce((a, s) => a + Number(s.lab || 0), 0),
                total: items.reduce((a, s) => a + Number(s.total || 0), 0)
            });

            const ownTotals = calcTotals(ownList);
            const refTotals = calcTotals(refList);
            const combinedTotals = calcTotals(list);

            ownTbody.innerHTML = renderRows(ownList, false);
            refTbody.innerHTML = renderRows(refList, true);

            combinedTbody.innerHTML = `
                <tr class="bg-white">
                    <td class="border-b border-slate-100 px-3 py-3 text-sm font-bold text-slate-600">My Department</td>
                    <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${ownTotals.units}</td>
                    <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${ownTotals.lec}</td>
                    <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${ownTotals.lab}</td>
                    <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${ownTotals.total}</td>
                </tr>
                <tr class="bg-white">
                    <td class="border-b border-slate-100 px-3 py-3 text-sm font-bold text-slate-600">Referenced</td>
                    <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${refTotals.units}</td>
                    <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${refTotals.lec}</td>
                    <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${refTotals.lab}</td>
                    <td class="border-b border-slate-100 px-3 py-3 text-sm text-slate-600">${refTotals.total}</td>
                </tr>
                <tr class="bg-slate-100 font-bold">
                    <td class="px-3 py-3 text-sm text-slate-900">GRAND TOTAL</td>
                    <td class="px-3 py-3 text-sm text-slate-900">${combinedTotals.units}</td>
                    <td class="px-3 py-3 text-sm text-slate-900">${combinedTotals.lec}</td>
                    <td class="px-3 py-3 text-sm text-slate-900">${combinedTotals.lab}</td>
                    <td class="px-3 py-3 text-sm text-slate-900">${combinedTotals.total}</td>
                </tr>
            `;
        }
    </script>
</body>

</html>
