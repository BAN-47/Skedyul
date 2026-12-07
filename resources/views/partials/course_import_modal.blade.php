@php
    $courseImportRouteNames = $courseImportRouteNames ?? [
        'preview' => 'dean.courses.import.preview',
        'template' => 'dean.courses.import.template',
        'cancel' => 'dean.courses.import.cancel',
        'commit' => 'dean.courses.import.commit',
    ];
@endphp

<div id="dean-course-import-modal"
    class="fixed inset-0 z-50 {{ $errors->has('course_file') || $errors->has('program_id') ? 'flex' : 'hidden' }} items-center justify-center bg-slate-950/50 p-4"
    role="dialog" aria-modal="true" aria-labelledby="dean-course-import-title"
    onclick="if(event.target===this)closeCourseImportModal()">
    <form method="POST" action="{{ route($courseImportRouteNames['preview']) }}" enctype="multipart/form-data"
        class="w-full max-w-xl rounded-2xl bg-white p-6 shadow-2xl" onclick="event.stopPropagation()">
        @csrf
        <input type="hidden" name="program_id" id="course-import-program-id" value="{{ old('program_id', $selectedProgramId) }}">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 id="dean-course-import-title" class="text-xl font-bold text-slate-900">Import courses</h2>
                <p class="mt-1 text-sm text-slate-500">Upload your completed CSV or Excel template. You can review every row before saving.</p>
            </div>
            <button type="button" onclick="closeCourseImportModal()" class="btn btn-secondary">Close</button>
        </div>

        <div class="mt-5 rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm text-blue-900">
            <strong>Selected program:</strong>
            {{ $programs->firstWhere('dept_id', $selectedProgramId)?->dept_name ?? 'Choose a program first' }}
        </div>

        <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900">
            <strong>For linking a course from another department or college:</strong>
            enter the same course code and descriptive title as the owner course. Punctuation must match too, including commas. Units, lecture, and lab values must also match. If the course details differ, it will be added as a separate course instead of linked.
        </div>

        <label class="mt-5 block text-sm font-semibold text-slate-700">
            CSV or XLSX file
            <input type="file" name="course_file" accept=".csv,.xlsx" required
                class="mt-2 block w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:font-semibold file:text-blue-700">
        </label>
        @foreach (array_merge($errors->get('course_file'), $errors->get('program_id')) as $courseImportError)
            <p class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ $courseImportError }}</p>
        @endforeach
        <p class="mt-2 text-xs text-slate-500">Maximum file size: 10 MB. Maximum rows: 1,000 courses.</p>

        <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
            <span class="text-slate-500">Need a blank template?</span>
            <a href="{{ route($courseImportRouteNames['template'], ['format' => 'xlsx']) }}" class="font-semibold text-blue-700 hover:underline">Download Excel</a>
            <a href="{{ route($courseImportRouteNames['template'], ['format' => 'csv']) }}" class="font-semibold text-blue-700 hover:underline">Download CSV</a>
        </div>

        <div class="mt-6 flex justify-end gap-2">
            <button type="button" onclick="closeCourseImportModal()" class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary">Preview import</button>
        </div>
    </form>
</div>

@if (is_array($courseImportPreview))
    @php
        $courseImportReadyCount = ($courseImportPreview['counts']['new'] ?? 0) + ($courseImportPreview['counts']['linked'] ?? 0);
        $courseImportStatusClasses = [
            'ready' => 'bg-emerald-100 text-emerald-800',
            'duplicate' => 'bg-amber-100 text-amber-800',
            'invalid' => 'bg-rose-100 text-rose-800',
        ];
    @endphp
    <div id="dean-course-import-preview-modal"
        class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/60 p-3 sm:p-6"
        role="dialog" aria-modal="true" aria-labelledby="dean-course-import-preview-title">
        <section class="flex max-h-[92vh] w-full max-w-6xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <header class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <div>
                    <h2 id="dean-course-import-preview-title" class="text-xl font-bold text-slate-900">Review course import</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $courseImportPreview['file_name'] }} · {{ $courseImportPreview['program_name'] }}
                    </p>
                </div>
                <form method="POST" action="{{ route($courseImportRouteNames['cancel']) }}">
                    @csrf
                    <input type="hidden" name="preview_id" value="{{ $courseImportPreview['id'] }}">
                    <button type="submit" class="btn btn-secondary">Close preview</button>
                </form>
            </header>

            <div class="grid grid-cols-2 gap-3 border-b border-slate-200 bg-slate-50 p-4 sm:grid-cols-4">
                <div class="rounded-xl bg-white p-3"><div class="text-xs font-semibold uppercase text-slate-500">New courses</div><div class="mt-1 text-xl font-bold text-slate-900">{{ $courseImportPreview['counts']['new'] ?? 0 }}</div></div>
                <div class="rounded-xl bg-white p-3"><div class="text-xs font-semibold uppercase text-slate-500">Links to other departments</div><div class="mt-1 text-xl font-bold text-blue-700">{{ $courseImportPreview['counts']['linked'] ?? 0 }}</div></div>
                <div class="rounded-xl bg-white p-3"><div class="text-xs font-semibold uppercase text-slate-500">Already listed</div><div class="mt-1 text-xl font-bold text-amber-700">{{ $courseImportPreview['counts']['duplicates'] ?? 0 }}</div></div>
                <div class="rounded-xl bg-white p-3"><div class="text-xs font-semibold uppercase text-slate-500">Needs correction</div><div class="mt-1 text-xl font-bold text-rose-700">{{ $courseImportPreview['counts']['invalid'] ?? 0 }}</div></div>
            </div>

            <div class="border-b border-blue-100 bg-blue-50 px-5 py-3 text-sm leading-6 text-blue-900">
                To link an existing course from another department or college, its course code, descriptive title, and punctuation (including commas) must match the owner course. Units, lecture, and lab values must match as well. Different course details are imported as a separate course.
            </div>

            <div class="min-h-0 flex-1 overflow-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="sticky top-0 z-10 bg-slate-100 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="whitespace-nowrap px-4 py-3">Row</th>
                            <th class="whitespace-nowrap px-4 py-3">Course</th>
                            <th class="whitespace-nowrap px-4 py-3 text-center">Units</th>
                            <th class="whitespace-nowrap px-4 py-3 text-center">Lecture / lab / total hours</th>
                            <th class="whitespace-nowrap px-4 py-3">Year / semester</th>
                            <th class="min-w-[19rem] px-4 py-3">Preview result</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($courseImportPreview['rows'] as $row)
                            <tr class="align-top hover:bg-slate-50">
                                <td class="px-4 py-3 text-slate-500">{{ $row['line'] }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ $row['data']['course_code'] ?: 'No course code' }}</div>
                                    <div class="max-w-xs text-slate-600">{{ $row['data']['course_name'] ?: 'No course title' }}</div>
                                    @if (!empty($row['data']['owner_department_code']))
                                        <div class="mt-1 text-xs text-slate-500">Owner: {{ $row['data']['owner_college_code'] }} / {{ $row['data']['owner_department_code'] }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center">{{ $row['data']['course_units'] ?? '—' }}</td>
                                <td class="px-4 py-3 text-center">{{ $row['data']['lecture_hours'] ?? '—' }} / {{ $row['data']['lab_hours'] ?? '—' }} / {{ $row['data']['total_hours'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $row['data']['year_level'] ?? '—' }} / {{ $row['data']['semester'] ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $courseImportStatusClasses[$row['status']] ?? 'bg-slate-100 text-slate-700' }}">
                                        {{ $row['status'] === 'ready' ? ($row['operation'] === 'create_reference' ? 'Link existing course' : 'Add new course') : ($row['status'] === 'duplicate' ? 'Already listed' : 'Needs correction') }}
                                    </span>
                                    <p class="mt-1 text-xs leading-5 text-slate-600">{{ $row['message'] }}</p>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-white px-5 py-4">
                <p class="text-sm text-slate-500">Only ready rows will be saved. Existing courses from other departments are linked, not copied.</p>
                <form method="POST" action="{{ route($courseImportRouteNames['commit']) }}" class="flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="preview_id" value="{{ $courseImportPreview['id'] }}">
                    <button type="submit" class="btn btn-primary" @disabled($courseImportReadyCount === 0)>
                        Import {{ $courseImportReadyCount }} {{ \Illuminate\Support\Str::plural('row', $courseImportReadyCount) }}
                    </button>
                </form>
            </footer>
        </section>
    </div>
@endif
