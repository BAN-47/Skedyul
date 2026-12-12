<!DOCTYPE html>
<html lang="en">

<head>
    @include('partials.favicon')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>SKEDYUL — Admin Schedules</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="h-screen overflow-hidden bg-slate-50 font-sans text-slate-900">
    <div class="app-shell">
        @include('partials.admin_sidebar')

        <div class="app-main">
            @include('partials.admin_header', ['title' => $isPastPeriod ? 'Schedule Archives' : 'Schedules', 'academicYear' => $academicYear, 'semester' => $semester])

            <main class="page-content">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-blue-600">Program by Teacher</p>
                        <h1 class="text-2xl font-extrabold tracking-tight">Schedules</h1>
                        <p class="mt-1 text-sm text-slate-500">Select a teacher, academic year, and semester to view or manage their timetable.</p>
                    </div>
                    @if ($isPastPeriod)
                        <span class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">Past schedules · View only</span>
                    @endif
                </div>

                @if (session('success'))
                    <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ session('error') }}</div>
                @endif

                @if ($academicYears->isEmpty())
                    <section class="card px-4 py-12 text-center">
                        <h2 class="font-bold text-slate-700">No academic years are configured</h2>
                    </section>
                @else
                    <form method="GET" action="{{ route('admin.schedules') }}" class="card mb-4 grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 xl:grid-cols-5">
                        <label>
                            <span class="field-label">Academic Year</span>
                            <select class="field-input" name="year" onchange="this.form.submit()">
                                @foreach ($academicYears as $yearOption)
                                <option value="{{ $yearOption->ay_id }}" @selected($academicYear?->ay_id === $yearOption->ay_id)>{{ $yearOption->year_label }}@if ($yearOption->ay_is_active) · Current @endif</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span class="field-label">Semester</span>
                            <select class="field-input" name="semester" onchange="this.form.submit()" @disabled($semesters->isEmpty())>
                                @forelse ($semesters as $semesterOption)
                                    <option value="{{ $semesterOption->sem_id }}" @selected($semester?->sem_id === $semesterOption->sem_id)>
                                        {{ $semesterOption->sem_name }}
                                        @if ($semesterOption->sem_is_active) · Current @elseif ($semesterOption->sem_is_plotting_enabled ?? false) · Advance plotting @endif
                                    </option>
                                @empty
                                    <option value="">No semesters</option>
                                @endforelse
                            </select>
                        </label>
                        <div>
                            <span class="field-label">Teacher</span>
                            <select class="sr-only" name="faculty" id="admin-faculty-select" tabindex="-1" aria-hidden="true">
                                <option value="">Choose a faculty member</option>
                                @foreach ($faculties as $facultyOption)
                                    @php
                                        $facultyLabel = $isPastPeriod
                                            ? ($facultyOption->faculty_name ?: 'Faculty name unavailable')
                                            : ($facultyOption->fac_is_placeholder
                                                ? \App\Services\UnassignedFacultyService::LABEL
                                                : \App\Services\FacultyNameFormatter::format($facultyOption));
                                    @endphp
                                    <option value="{{ $facultyOption->fac_id }}" @selected($selectedFaculty?->fac_id === $facultyOption->fac_id)>{{ $facultyLabel }}</option>
                                @endforeach
                            </select>
                            <div class="relative" id="admin-faculty-picker">
                                <button type="button" id="admin-faculty-trigger" aria-haspopup="listbox" aria-expanded="false" aria-controls="admin-faculty-options" class="field-input flex w-full items-center justify-between gap-3 text-left">
                                    <span id="admin-faculty-label" class="truncate">
                                        @if ($selectedFaculty)
                                            {{ $isPastPeriod ? ($selectedFaculty->faculty_name ?: 'Faculty name unavailable') : ($selectedFaculty->fac_is_placeholder ? \App\Services\UnassignedFacultyService::LABEL : \App\Services\FacultyNameFormatter::format($selectedFaculty)) }}
                                        @else
                                            Choose a faculty member
                                        @endif
                                    </span>
                                    <span aria-hidden="true" class="shrink-0 text-slate-400">⌄</span>
                                </button>
                                <div id="admin-faculty-panel" class="absolute left-0 top-[calc(100%+6px)] z-50 hidden w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                                    <div class="border-b border-slate-100 bg-slate-50 p-2">
                                        <input type="search" id="admin-faculty-search" autocomplete="off" placeholder="Search teacher by name..." aria-label="Search teachers" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-100">
                                    </div>
                                    <div id="admin-faculty-options" role="listbox" aria-label="Teachers" class="max-h-56 overflow-y-auto p-1">
                                        @foreach ($faculties as $facultyOption)
                                            @php
                                                $facultyLabel = $isPastPeriod
                                                    ? ($facultyOption->faculty_name ?: 'Faculty name unavailable')
                                                    : ($facultyOption->fac_is_placeholder
                                                        ? \App\Services\UnassignedFacultyService::LABEL
                                                        : \App\Services\FacultyNameFormatter::format($facultyOption));
                                            @endphp
                                            <button type="button" role="option" data-faculty-id="{{ $facultyOption->fac_id }}" data-faculty-name="{{ $facultyLabel }}" class="admin-faculty-option w-full rounded-lg px-3 py-2 text-left text-sm text-slate-700 hover:bg-blue-50 focus:bg-blue-50 focus:outline-none">{{ $facultyLabel }}</button>
                                        @endforeach
                                        <p id="admin-faculty-empty" class="hidden px-3 py-5 text-center text-sm text-slate-500">No teacher matches that search.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <label>
                            <span class="field-label">Schedule</span>
                            <select class="field-input" name="shift">
                                <option value="day" @selected($selectedShift === 'day')>Day</option>
                                <option value="evening" @selected($selectedShift === 'evening')>Evening</option>
                            </select>
                        </label>
                        <div class="flex items-end gap-2">
                            <button type="submit" class="btn btn-primary">View Schedule</button>
                            <a href="{{ route('admin.schedules') }}" class="btn btn-secondary">Clear</a>
                        </div>
                    </form>

                    @if ($semesters->isEmpty())
                        <section class="card px-4 py-12 text-center">
                            <h2 class="font-bold text-slate-700">No semesters are configured</h2>
                            <p class="mt-1 text-sm text-slate-500">There are no semesters for this academic year.</p>
                        </section>
                    @else

                    @if ($isPastPeriod && !$archiveTableAvailable)
                        <section class="card border border-amber-200 bg-amber-50 px-4 py-8 text-center">
                            <h2 class="font-bold text-amber-800">Schedule history is unavailable</h2>
                            <p class="mt-1 text-sm text-amber-700">Apply the required schedule archive database migration to view past schedules.</p>
                        </section>
                    @elseif ($isPastPeriod && $faculties->isEmpty())
                        <section class="card px-4 py-12 text-center">
                            <h2 class="font-bold text-slate-700">No schedules for this academic year</h2>
                            <p class="mt-1 text-sm text-slate-500">There are no preserved or archived schedules to show for this semester.</p>
                        </section>
                    @elseif (!$selectedFaculty)
                        <section class="card px-4 py-12 text-center">
                            <h2 class="font-bold text-slate-700">Choose a faculty member</h2>
                            <p class="mt-1 text-sm text-slate-500">Select a teacher to view their timetable.</p>
                        </section>
                    @else
                        <section class="card !p-0 overflow-hidden">
                            <div class="flex flex-wrap items-center gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3">
                                <div class="flex min-w-[220px] items-center gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2 shadow-sm">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-sm font-bold text-indigo-700">
                                        {{ strtoupper(substr($isPastPeriod ? ($selectedFaculty->faculty_name ?: 'Faculty') : \App\Services\FacultyNameFormatter::format($selectedFaculty), 0, 2)) }}
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ $isPastPeriod ? 'Archived schedule' : 'Viewing schedule for' }}</span>
                                        <span class="block truncate text-[13px] font-semibold text-slate-800">{{ $isPastPeriod ? ($selectedFaculty->faculty_name ?: 'Faculty') : \App\Services\FacultyNameFormatter::format($selectedFaculty) }}</span>
                                    </span>
                                </div>
                                <div class="flex overflow-hidden rounded-lg border border-slate-300">
                                    @foreach (['day' => 'Day', 'evening' => 'Evening'] as $shift => $label)
                                        <a href="{{ route('admin.schedules', ['year' => $academicYear->ay_id, 'faculty' => $selectedFaculty->fac_id, 'semester' => $semester->sem_id, 'shift' => $shift]) }}"
                                            class="px-4 py-2 text-[11px] font-bold uppercase {{ $selectedShift === $shift ? 'bg-blue-600 text-white' : 'bg-white text-slate-600 hover:bg-blue-50' }}">{{ $label }}</a>
                                    @endforeach
                                </div>
                                <button type="button" id="admin-summary-toggle" aria-expanded="false"
                                    aria-controls="admin-summary-modal" onclick="openAdminSummary()"
                                    class="btn btn-secondary">Summary ▦</button>
                                @if ($canManage)
                                    <span class="ml-auto text-[11px] italic text-slate-500">Click an empty timetable slot to add a schedule</span>
                                @else
                                    <span class="ml-auto rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">{{ $isPastPeriod ? 'View only — past academic year' : 'View only — plotting is not enabled for this semester' }}</span>
                                @endif
                            </div>

                            @if ($isPastPeriod)
                                @include('admin.partials.schedule_archive_timetable')
                            @else
                            <div class="overflow-x-auto">
                                <div class="min-w-[840px]">
                                    <div class="grid border-b border-slate-200 bg-slate-100" style="grid-template-columns:90px repeat({{ count($days) }},minmax(0,1fr));">
                                        <div class="px-2 py-2 text-center text-[10px] font-bold uppercase text-slate-500">Time</div>
                                        @foreach ($days as $day)
                                            <div class="border-l border-slate-200 px-2 py-2 text-center text-[11px] font-bold text-slate-700">{{ $day }}</div>
                                        @endforeach
                                    </div>
                                    <div class="relative grid bg-white" style="grid-template-columns:90px repeat({{ count($days) }},minmax(0,1fr));grid-template-rows:repeat({{ $slotCount }},26px);">
                                        @for ($slot = 0; $slot < $slotCount; $slot += 2)
                                            @php
                                                $minutes = $gridStart + $slot * $slotMinutes;
                                                $hour = \Illuminate\Support\Carbon::createFromTime(intdiv($minutes, 60), 0);
                                                $hourEnd = (clone $hour)->addHour();
                                            @endphp
                                            <div class="flex items-center justify-end border-b border-slate-200 bg-slate-50 px-2 text-[10px] font-semibold text-slate-500" style="grid-column:1;grid-row:{{ $slot + 1 }}/span 2;">{{ $hour->format('g') }}–{{ $hourEnd->format('g A') }}</div>
                                        @endfor
                                        @for ($slot = 0; $slot < $slotCount; $slot++)
                                            @php $minutes = $gridStart + $slot * $slotMinutes; @endphp
                                            @foreach ($days as $dayIndex => $day)
                                                @if ($canManage && !isset($occupied[$dayIndex . '-' . $slot]))
                                                    <button type="button" data-admin-add-slot data-day="{{ $day }}" data-start="{{ \Illuminate\Support\Carbon::createFromTime(intdiv($minutes, 60), $minutes % 60)->format('H:i') }}" class="relative z-10 cursor-pointer border-b border-l border-slate-100 transition hover:bg-blue-50 {{ $minutes % 60 === 0 ? '!border-b-slate-200' : '' }}" style="grid-column:{{ $dayIndex + 2 }};grid-row:{{ $slot + 1 }};" aria-label="Add schedule {{ $day }} at {{ \Illuminate\Support\Carbon::createFromTime(intdiv($minutes, 60), $minutes % 60)->format('g:i A') }}" title="Add schedule — {{ $day }} {{ \Illuminate\Support\Carbon::createFromTime(intdiv($minutes, 60), $minutes % 60)->format('g:i A') }}"></button>
                                                @else
                                                    <div class="border-b border-l border-slate-100 {{ $minutes % 60 === 0 ? '!border-b-slate-200' : '' }}" style="grid-column:{{ $dayIndex + 2 }};grid-row:{{ $slot + 1 }};"></div>
                                                @endif
                                            @endforeach
                                        @endfor
                                        @if ($selectedShift === 'day')
                                            <div class="pointer-events-none z-10 flex items-center justify-center bg-slate-900 text-[11px] font-bold tracking-[3px] text-white" style="grid-column:2/span {{ count($days) }};grid-row:11/span 2;">NOON BREAK</div>
                                        @endif
                                        @foreach ($schedules as $schedule)
                                            @php
                                                $dayIndex = array_search($schedule->sch_day, $days, true);
                                                if ($dayIndex === false) continue;
                                                $start = \Illuminate\Support\Carbon::parse($schedule->sch_start_time);
                                                $end = \Illuminate\Support\Carbon::parse($schedule->sch_end_time);
                                                $scheduleCourse = $schedule->subject ?? $schedule->studyLoad?->subject;
                                                $scheduleFacultyId = $schedule->sch_fac_id ?? $schedule->studyLoad?->sl_fac_id;
                                                $scheduleCourseId = $schedule->sch_course_id ?? $schedule->studyLoad?->sl_course_id;
                                                $scheduleSectionId = $schedule->sch_sec_id ?? $schedule->studyLoad?->sl_sec_id;
                                                $scheduleSection = $schedule->section ?? $schedule->studyLoad?->section;
                                                $startMinutes = max($start->hour * 60 + $start->minute, $gridStart);
                                                $endMinutes = min($end->hour * 60 + $end->minute, $gridEnd);
                                                if ($endMinutes <= $startMinutes) continue;
                                                $row = intdiv($startMinutes - $gridStart, $slotMinutes) + 1;
                                                $span = max(1, (int) ceil(($endMinutes - $startMinutes) / $slotMinutes));
                                            @endphp
                                            <article class="group relative z-20 m-[3px] flex flex-col items-center justify-center overflow-hidden rounded-md border border-emerald-600 bg-emerald-500 px-1.5 py-1 text-center leading-tight text-white shadow-sm"
                                                style="grid-column:{{ $dayIndex + 2 }};grid-row:{{ $row }}/span {{ $span }};"
                                                data-admin-schedule
                                                data-id="{{ $schedule->sch_id }}"
                                                data-faculty="{{ $scheduleFacultyId }}"
                                                data-course="{{ $scheduleCourseId }}"
                                                data-section="{{ $scheduleSectionId }}"
                                                data-room="{{ $schedule->sch_room_id }}"
                                                data-semester="{{ $schedule->sch_sem_id }}"
                                                data-day="{{ $schedule->sch_day }}"
                                                data-start="{{ substr($schedule->sch_start_time, 0, 5) }}"
                                                data-end="{{ substr($schedule->sch_end_time, 0, 5) }}"
                                                data-shift="{{ $schedule->sch_shift ?? $selectedShift }}">
                                                @if ($canManage)
                                                    <div class="absolute inset-x-0 top-0 z-10 hidden gap-1 p-1 group-hover:flex">
                                                        <button type="button" data-admin-edit-schedule class="flex-1 rounded bg-white/90 py-1 text-[9px] font-bold text-slate-800 hover:bg-white">Edit</button>
                                                        <button type="button" onclick="event.stopPropagation();openAdminDeleteModal(this.closest('[data-admin-schedule]'))" class="flex-1 rounded bg-white/90 py-1 text-[9px] font-bold text-red-700 hover:bg-white">Delete</button>
                                                    </div>
                                                @endif
                                                <strong class="text-[12px] font-extrabold tracking-wide">{{ $scheduleCourse?->course_code ?? '—' }}</strong>
                                                <span class="mt-1 text-[10px] font-semibold">{{ $scheduleSection?->sec_name ?? 'No section' }}</span>
                                                <span class="text-[10px]">{{ $schedule->room?->room_name ?? 'Room not set' }}</span>
                                                <span class="mt-1 text-[9px] font-medium opacity-90">{{ $scheduleCourse?->course_name ?? '' }}</span>
                                            </article>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            @if ($schedules->isEmpty())
                                <div class="border-t border-slate-100 px-4 py-3 text-center text-xs text-slate-500">No active {{ $selectedShift }} schedules for this faculty member.</div>
                            @endif
                            @endif
                        </section>
                    @endif
                @endif
                @endif
            </main>
        </div>
    </div>

    @if ($canManage)
        <script>
            window.ADMIN_SCHEDULE_URLS = {
                store: @json(route('admin.schedules.store')),
                update: @json(route('admin.schedules.update', ['id' => '__ID__'])),
                destroy: @json(route('admin.schedules.destroy', ['id' => '__ID__'])),
                semester: @json($semester->sem_id),
                semesterNumber: @json($selectedSemesterNumber),
            };
        </script>
    @endif

    @if ($selectedFaculty)
        <div id="admin-summary-modal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/40 p-4 opacity-0 transition-opacity duration-200" role="dialog" aria-modal="true" aria-labelledby="admin-summary-title" onclick="if(event.target === this) closeAdminSummary()">
            <section id="admin-summary-panel" class="card !p-0 max-h-[calc(100dvh-2rem)] w-[min(1100px,calc(100vw-2rem))] scale-95 self-center overflow-y-auto shadow-2xl transition-transform duration-200">
                <header class="sticky top-0 z-10 flex items-center justify-between bg-blue-600 px-4 py-3 text-white">
                    <span id="admin-summary-title" class="text-[12px] font-extrabold tracking-wide">Summary of Courses — {{ strtoupper($selectedShift) }} {{ $isPastPeriod ? 'Archive' : 'Workload' }}</span>
                    <button type="button" onclick="closeAdminSummary()" class="rounded-lg px-2 py-1 text-lg leading-none hover:bg-white/20" aria-label="Close summary">✕</button>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[700px] border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-100 font-bold uppercase text-slate-600">
                                <th class="border-b border-slate-200 px-3 py-2 text-left">Course Code</th>
                                <th class="border-b border-l border-slate-200 px-3 py-2 text-left">Descriptive Title</th>
                                @if ($isPastPeriod)
                                    <th class="border-b border-l border-slate-200 px-3 py-2 text-center">Units</th>
                                @endif
                                <th class="border-b border-l border-slate-200 px-3 py-2 text-center">Scheduled Hours</th>
                                <th class="border-b border-l border-slate-200 px-3 py-2 text-left">{{ $isPastPeriod ? 'Section' : 'Degree Yr. & Sec.' }}</th>
                                @if ($isPastPeriod)
                                    <th class="border-b border-l border-slate-200 px-3 py-2 text-center">Students</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @if ($isPastPeriod)
                                @forelse ($courseRows as $row)
                                    <tr class="text-slate-700">
                                        <td class="border-b border-slate-100 px-3 py-2 font-bold">{{ $row->course_code ?? '—' }}</td>
                                        <td class="border-b border-l border-slate-100 px-3 py-2">{{ $row->course_name ?? 'Course unavailable' }}</td>
                                        <td class="border-b border-l border-slate-100 px-3 py-2 text-center">{{ $row->course_units }}</td>
                                        <td class="border-b border-l border-slate-100 px-3 py-2 text-center">{{ rtrim(rtrim(number_format($row->scheduled_hours, 2), '0'), '.') }}</td>
                                        <td class="border-b border-l border-slate-100 px-3 py-2">{{ $row->section_name ?? '—' }}</td>
                                        <td class="border-b border-l border-slate-100 px-3 py-2 text-center">{{ $row->student_count }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No archived courses in this shift.</td></tr>
                                @endforelse
                            @else
                                @forelse ($summary as $row)
                                    <tr class="text-slate-700">
                                        <td class="border-b border-slate-100 px-3 py-2 font-bold">{{ $row->course_code ?? '—' }}</td>
                                        <td class="border-b border-l border-slate-100 px-3 py-2">{{ $row->course_name ?? 'Course unavailable' }}</td>
                                        <td class="border-b border-l border-slate-100 px-3 py-2 text-center">{{ rtrim(rtrim(number_format($row->hours, 2), '0'), '.') }}</td>
                                        <td class="border-b border-l border-slate-100 px-3 py-2">{{ $row->section_name ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">No classes in this shift.</td></tr>
                                @endforelse
                            @endif
                        </tbody>
                    </table>
                </div>
                <footer class="space-y-1 border-t border-slate-200 px-4 py-3 text-xs text-slate-700">
                    <div class="flex justify-between gap-3"><span class="font-bold">No. of Preparations:</span><span>{{ $isPastPeriod ? $summaryPreparations : $summaryStats['preparations'] }}</span></div>
                    <div class="flex justify-between gap-3"><span class="font-bold">No. of Units:</span><span>{{ rtrim(rtrim(number_format($isPastPeriod ? $summaryUnits : $summaryStats['units'], 2), '0'), '.') }}</span></div>
                    <div class="flex justify-between gap-3"><span class="font-bold">Scheduled Hours/Week ({{ ucfirst($selectedShift) }}):</span><span>{{ rtrim(rtrim(number_format($isPastPeriod ? $summaryHours : $summaryStats['hours_week'], 2), '0'), '.') }}</span></div>
                    <div class="flex justify-between gap-3"><span class="font-bold">Teaching Load Limit:</span><span>{{ $isPastPeriod || !isset($summaryStats['load_limit']) ? '—' : rtrim(rtrim(number_format($summaryStats['load_limit'], 2), '0'), '.') . 'h' }}</span></div>
                    <div class="flex justify-between gap-3"><span class="font-bold">Administrative Designation:</span><span>{{ $isPastPeriod ? '—' : ($summaryStats['designation'] ?: '—') }}</span></div>
                    <div class="flex justify-between gap-3"><span class="font-bold">Production:</span><span>{{ $isPastPeriod ? '—' : ($summaryStats['production'] ?: '—') }}</span></div>
                    <div class="flex justify-between gap-3"><span class="font-bold">Extension:</span><span>{{ $isPastPeriod ? '—' : ($summaryStats['extension'] ?: '—') }}</span></div>
                    <div class="flex justify-between gap-3"><span class="font-bold">Research:</span><span>{{ $isPastPeriod ? '—' : ($summaryStats['research'] ?: '—') }}</span></div>
                </footer>
            </section>
        </div>
    @endif

    @if ($selectedFaculty && $canManage)
        <div id="admin-schedule-modal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true">
            <section class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl">
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h2 id="admin-schedule-modal-title" class="text-lg font-bold text-slate-900">Add Schedule</h2>
                        <p class="text-xs text-slate-500">{{ $academicYear->year_label ?? $academicYear->ay_academic_year ?? $academicYear->ay_year_label }} · {{ $semester->sem_name }}</p>
                    </div>
                    <button type="button" onclick="closeAdminScheduleModal()" class="btn btn-secondary">Close</button>
                </div>
                <div id="admin-schedule-error" class="mb-3 hidden rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700" role="alert"></div>
                <input type="hidden" id="admin-schedule-id">
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="text-sm font-semibold">Faculty
                        <select id="admin-schedule-faculty" class="field-input mt-1">
                            @foreach ($faculties as $faculty)
                                @php
                                    $facultyLabel = $faculty->fac_is_placeholder
                                        ? \App\Services\UnassignedFacultyService::LABEL
                                        : \App\Services\FacultyNameFormatter::format($faculty);
                                @endphp
                                <option value="{{ $faculty->fac_id }}" data-department-id="{{ $faculty->fac_dept_id ?? '' }}" @selected($selectedFaculty->fac_id === $faculty->fac_id)>{{ $facultyLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold">Course
                        <select id="admin-schedule-course" class="field-input mt-1" required>
                            <option value="">Choose a course</option>
                            @foreach ($coursePickerOptions as $courseOption)
                                @php($course = $courseOption->course)
                                <option value="{{ $course->course_id }}"
                                    data-code="{{ $course->course_code }}"
                                    data-name="{{ $course->course_name }}"
                                    data-department-id="{{ $courseOption->department_id }}"
                                    data-college-id="{{ $courseOption->college_id }}"
                                    data-year-level="{{ $courseOption->year_level }}"
                                    data-semester="{{ $courseOption->semester }}"
                                    data-is-ojt="{{ \App\Services\ScheduleAssignmentService::isOjt($course) ? '1' : '0' }}"
                                    data-is-rec="{{ $course->course_code === 'REC' ? '1' : '0' }}">{{ $course->course_code }} — {{ $course->course_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="relative text-sm font-semibold" id="admin-section-picker">
                        <label for="admin-schedule-section-trigger">Section</label>
                        <select id="admin-schedule-section" class="sr-only">
                            <option value="">Choose a section</option>
                            @foreach ($sections as $section)
                                <option value="{{ $section->sec_id }}"
                                    data-department-id="{{ $section->sec_dept_id }}"
                                    data-department-name="{{ $section->program?->dept_name ?? '' }}"
                                    data-college-id="{{ $section->program?->dept_college_id ?? '' }}"
                                    data-college-name="{{ $section->program?->department?->college_name ?? '' }}"
                                    data-year-level="{{ $section->sec_year_level ?? '' }}"
                                    data-is-evening="{{ $section->sec_is_evening ? '1' : '0' }}"
                                    data-student-count="{{ $section->sec_no_of_student ?? 0 }}">{{ $section->sec_name }}</option>
                            @endforeach
                        </select>
                        <button type="button" id="admin-schedule-section-trigger" aria-haspopup="listbox" aria-expanded="false" aria-controls="admin-section-options" class="field-input mt-1 flex w-full items-center justify-between gap-3 text-left">
                            <span id="admin-section-label" class="truncate">Choose a section</span>
                            <span aria-hidden="true" class="shrink-0 text-slate-400">⌄</span>
                        </button>
                        <div id="admin-section-panel" class="absolute left-0 top-[calc(100%+6px)] z-50 hidden w-[min(100%,520px)] overflow-hidden rounded-xl border border-slate-200 bg-white p-2 shadow-xl">
                            <input type="search" id="admin-section-search" autocomplete="off" placeholder="Search section name..." aria-label="Search sections" class="mb-2 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-100">
                            <div class="mb-2 flex gap-1 rounded-lg bg-slate-100 p-1" role="group" aria-label="Filter sections by shift">
                                @foreach (['all' => 'All Sections', 'day' => '☀ Day', 'evening' => '◐ Evening'] as $filter => $label)
                                    <button type="button" data-admin-section-shift="{{ $filter }}" class="flex-1 rounded-md border border-transparent px-2 py-1.5 text-[10px] font-semibold text-slate-600">{{ $label }} <span data-admin-section-shift-count="{{ $filter }}">0</span></button>
                                @endforeach
                            </div>
                            <div class="mb-2 flex flex-wrap gap-1" role="group" aria-label="Filter sections by year">
                                @foreach ([['all', 'All Years'], ['1', '1st Year'], ['2', '2nd Year'], ['3', '3rd Year'], ['4', '4th Year'], ['5', '5th Year']] as [$filter, $label])
                                    <button type="button" data-admin-section-year="{{ $filter }}" class="rounded-full border border-slate-200 px-2.5 py-1 text-[10px] font-semibold text-slate-500">{{ $label }} <span data-admin-section-year-count="{{ $filter }}">0</span></button>
                                @endforeach
                            </div>
                            <div id="admin-section-options" role="listbox" aria-label="Sections" class="max-h-64 overflow-y-auto"></div>
                            <p id="admin-section-empty" class="hidden px-3 py-5 text-center text-sm text-slate-500">No sections match this teacher and your filters.</p>
                        </div>
                    </div>
                    <label class="text-sm font-semibold">Room
                        <select id="admin-schedule-room" class="field-input mt-1">
                            <option value="">Choose a room</option>
                            @foreach ($rooms as $room)
                                <option value="{{ $room->room_id }}">{{ $room->room_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold">Shift
                        <select id="admin-schedule-shift" class="field-input mt-1">
                            <option value="day" @selected($selectedShift === 'day')>Day</option>
                            <option value="evening" @selected($selectedShift === 'evening')>Evening</option>
                        </select>
                    </label>
                    <label class="text-sm font-semibold">Day
                        <select id="admin-schedule-day" class="field-input mt-1">
                            @foreach ($days as $day)
                                <option value="{{ $day }}">{{ $day }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold">Start time
                        <input id="admin-schedule-start" class="field-input mt-1" type="time" step="1800" required>
                    </label>
                    <label class="text-sm font-semibold">End time
                        <input id="admin-schedule-end" class="field-input mt-1" type="time" step="1800" required>
                    </label>
                </div>
                <fieldset id="admin-schedule-days" class="mt-4">
                    <legend class="text-sm font-semibold">Add on additional days <span class="font-normal text-slate-500">(optional)</span></legend>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($days as $day)
                            <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs">
                                <input type="checkbox" value="{{ $day }}" class="admin-extra-day rounded border-slate-300">
                                {{ $day }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset id="admin-ojt-sections-wrap" class="mt-4 hidden">
                    <legend class="text-sm font-semibold">Year 4 sections for shared OJT</legend>
                    <div class="mt-2 grid max-h-40 grid-cols-2 gap-2 overflow-y-auto sm:grid-cols-3">
                        @foreach ($sections->filter(fn ($section) => (int) $section->sec_year_level === 4) as $section)
                            <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs">
                                <input type="checkbox" value="{{ $section->sec_id }}" data-department-id="{{ $section->sec_dept_id }}" class="admin-ojt-section rounded border-slate-300">
                                {{ $section->sec_name }}
                            </label>
                        @endforeach
                    </div>
                    @if ($sections->where('sec_year_level', 4)->isEmpty())
                        <p class="mt-2 text-xs text-amber-700">No Year 4 sections are registered for this academic year.</p>
                    @endif
                </fieldset>
                <label id="admin-ojt-shift-wrap" class="mt-3 hidden items-center gap-2 text-sm font-medium">
                    <input type="checkbox" id="admin-ojt-is-evening" class="rounded border-slate-300">
                    Count shared OJT in the Evening workload
                </label>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" onclick="closeAdminScheduleModal()" class="btn btn-secondary">Cancel</button>
                    <button type="button" id="admin-schedule-submit" onclick="submitAdminSchedule()" class="btn btn-primary">Save Schedule</button>
                </div>
            </section>
        </div>
        <div id="admin-schedule-delete-modal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true">
            <section class="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl">
                <h2 class="text-lg font-bold text-rose-700">Delete Schedule</h2>
                <p class="mt-2 text-sm text-slate-600">This removes the selected schedule using the same cleanup rules as Chair PBT.</p>
                <p class="mt-3 text-xs text-slate-600">Type <strong id="admin-delete-code" class="font-mono"></strong> to confirm.</p>
                <input id="admin-delete-confirm" class="field-input mt-2 text-center font-mono" autocomplete="off">
                <div id="admin-delete-error" class="mt-2 hidden text-sm text-rose-700" role="alert"></div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" onclick="closeAdminDeleteModal()" class="btn btn-secondary">Cancel</button>
                    <button type="button" id="admin-delete-submit" onclick="submitAdminDelete()" class="btn btn-danger" disabled>Delete Schedule</button>
                </div>
            </section>
        </div>
        <div id="admin-schedule-toast" class="fixed bottom-4 left-1/2 z-[120] hidden -translate-x-1/2 rounded-xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white shadow-xl" role="status" aria-live="polite"></div>
        <script src="{{ asset('js/workload-override.js') }}" defer></script>
    @endif
    <script>
        (() => {
            const picker = document.getElementById('admin-faculty-picker');
            const select = document.getElementById('admin-faculty-select');
            const trigger = document.getElementById('admin-faculty-trigger');
            const label = document.getElementById('admin-faculty-label');
            const panel = document.getElementById('admin-faculty-panel');
            const search = document.getElementById('admin-faculty-search');
            const options = [...document.querySelectorAll('.admin-faculty-option')];
            const empty = document.getElementById('admin-faculty-empty');
            const form = picker?.closest('form');

            if (!picker || !select || !trigger || !panel || !search || !empty || !form) return;

            const closePicker = () => {
                panel.classList.add('hidden');
                trigger.setAttribute('aria-expanded', 'false');
            };

            trigger.addEventListener('click', () => {
                const isOpen = !panel.classList.contains('hidden');
                panel.classList.toggle('hidden', isOpen);
                trigger.setAttribute('aria-expanded', String(!isOpen));
                if (!isOpen) {
                    search.value = '';
                    options.forEach(option => option.classList.remove('hidden'));
                    empty.classList.toggle('hidden', options.length > 0);
                    search.focus();
                }
            });
            search.addEventListener('input', () => {
                const query = search.value.trim().toLocaleLowerCase();
                let visibleCount = 0;
                options.forEach(option => {
                    const matches = option.dataset.facultyName.toLocaleLowerCase().includes(query);
                    option.classList.toggle('hidden', !matches);
                    if (matches) visibleCount++;
                });
                empty.classList.toggle('hidden', visibleCount > 0);
            });

            options.forEach(option => option.addEventListener('click', () => {
                select.value = option.dataset.facultyId;
                label.textContent = option.dataset.facultyName;
                closePicker();
                form.requestSubmit();
            }));

            document.addEventListener('click', event => {
                if (!picker.contains(event.target)) closePicker();
            });
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') closePicker();
            });
        })();
    </script>
    @if ($canManage)
        <script>
            (() => {
                const modal = document.getElementById('admin-schedule-modal');
                if (!modal) return;
                const field = name => document.getElementById(`admin-schedule-${name}`);
                const show = () => {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                };
                const setValue = (name, value) => {
                    const input = field(name);
                    if (input) input.value = value || '';
                };

                document.querySelectorAll('[data-admin-add-slot]').forEach(slot => {
                    slot.addEventListener('click', () => {
                        document.getElementById('admin-schedule-modal-title').textContent = 'Add Schedule';
                        setValue('id', '');
                        setValue('faculty', document.getElementById('admin-faculty-select')?.value);
                        setValue('course', '');
                        setValue('section', '');
                        setValue('room', '');
                        setValue('shift', '{{ $selectedShift }}');
                        setValue('day', slot.dataset.day);
                        setValue('start', slot.dataset.start);
                        const [hour, minute] = (slot.dataset.start || '').split(':').map(Number);
                        const end = hour * 60 + minute + 60;
                        setValue('end', end <= 22 * 60 ? `${String(Math.floor(end / 60)).padStart(2, '0')}:${String(end % 60).padStart(2, '0')}` : '');
                        document.getElementById('admin-schedule-days')?.classList.remove('hidden');
                        document.getElementById('admin-schedule-error')?.classList.add('hidden');
                        show();
                    });
                });

                document.querySelectorAll('[data-admin-edit-schedule]').forEach(button => {
                    button.addEventListener('click', event => {
                        event.stopPropagation();
                        const block = button.closest('[data-admin-schedule]');
                        if (!block) return;
                        document.getElementById('admin-schedule-modal-title').textContent = 'Edit Schedule';
                        ['id', 'faculty', 'course', 'section', 'room', 'day', 'start', 'end', 'shift'].forEach(name => {
                            setValue(name, name === 'id' ? block.dataset.id : block.dataset[name]);
                        });
                        document.getElementById('admin-schedule-days')?.classList.add('hidden');
                        document.getElementById('admin-schedule-error')?.classList.add('hidden');
                        show();
                    });
                });
            })();

            // Keep modal opening independent of the deferred schedule bundle.
            // The bundle replaces these with the full form-aware handlers once loaded.
            window.openAdminAddModal = window.openAdminAddModal || ((day = '', start = '') => {
                const modal = document.getElementById('admin-schedule-modal');
                if (!modal) return;
                document.getElementById('admin-schedule-modal-title').textContent = 'Add Schedule';
                document.getElementById('admin-schedule-id').value = '';
                document.getElementById('admin-schedule-day').value = day || 'Monday';
                document.getElementById('admin-schedule-start').value = start;
                document.getElementById('admin-schedule-end').value = '';
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            });
            window.openAdminEditModal = window.openAdminEditModal || ((block) => {
                const modal = document.getElementById('admin-schedule-modal');
                if (!modal || !block) return;
                document.getElementById('admin-schedule-modal-title').textContent = 'Edit Schedule';
                document.getElementById('admin-schedule-id').value = block.dataset.id || '';
                document.getElementById('admin-schedule-faculty').value = block.dataset.faculty || '';
                document.getElementById('admin-schedule-course').value = block.dataset.course || '';
                document.getElementById('admin-schedule-section').value = block.dataset.section || '';
                document.getElementById('admin-schedule-room').value = block.dataset.room || '';
                document.getElementById('admin-schedule-shift').value = block.dataset.shift || 'day';
                document.getElementById('admin-schedule-day').value = block.dataset.day || 'Monday';
                document.getElementById('admin-schedule-start').value = block.dataset.start || '';
                document.getElementById('admin-schedule-end').value = block.dataset.end || '';
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            });
            window.closeAdminScheduleModal = window.closeAdminScheduleModal || (() => {
                const modal = document.getElementById('admin-schedule-modal');
                if (!modal) return;
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            });
        </script>
        <script src="{{ asset('js/admin-schedules.js') }}?v={{ filemtime(public_path('js/admin-schedules.js')) }}" defer></script>
    @endif
</body>

</html>
