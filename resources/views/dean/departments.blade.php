<!DOCTYPE html>
<html lang="en">

<head>
    @include('partials.favicon')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SKEDYUL — Departments &amp; Faculty Management</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>

    <div id="screen-app" class="screen active" style="flex-direction:row;">

        <!-- Main -->
        <div class="main">

            @include('partials.dean_header', ['title' => 'Departments & Faculty Management'])

            <!-- DEPARTMENTS PAGE (now: straight to Programs, no department step) -->
            <div id="page-departments" class="page active">
                @php
                    $departmentValidationMessage = $errors->first('dept_name') ?: $errors->first('dept_code');
                    $facultyValidationMessage = '';
                    foreach (
                        [
                            'usr_first_name',
                            'usr_middle_name',
                            'usr_last_name',
                            'usr_suffix',
                            'usr_email',
                            'password',
                            'usr_employee_id',
                            'usr_rank_title',
                            'role_phone_number',
                            'role_address',
                            'employment_type',
                            'special_position',
                            'usr_gender',
                            'usr_civil_status',
                            'usr_dob',
                            'usr_nationality',
                            'fac_employee_id',
                            'fac_rank',
                            'fac_employment_type',
                            'fac_special_position',
                            'fac_phone_number',
                            'fac_address',
                            'dept_id',
                            'usr_is_active',
                        ]
                        as $facultyField
                    ) {
                        if ($errors->has($facultyField)) {
                            $facultyValidationMessage = $errors->first($facultyField);
                            break;
                        }
                    }
                @endphp
                @if (session('success'))
                    <div role="status" class="mt-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">
                        {{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div role="alert" class="mt-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">
                        {{ session('error') }}</div>
                @endif
                @if ($errors->any())
                    <div role="alert" class="mt-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">
                        {{ $errors->first() }}</div>
                @endif
                <div id="selected-program-tools" class="hidden">
                    @if ($selectedDepartment)
                        <div class="mt-5">
                            <h2 class="text-2xl font-bold">{{ $selectedDepartment->dept_code }} ·
                                {{ $selectedDepartment->dept_name }}</h2>
                            <p class="mt-1 text-base text-slate-500">Faculty and Department Chairperson Roster ·
                                {{ $assignedCollege?->college_name }}</p>
                        </div>
                        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <article class="stat-card shadow-sm">
                                <div class="stat-card-bar bg-blue-600"></div>
                                <div class="stat-icon">🗂️</div>
                                <p class="stat-label">Sections</p>
                                <p class="stat-value">{{ $sectionCount }}</p>
                                <p class="stat-sub">In this department, across academic years</p>
                            </article>
                            <article class="stat-card shadow-sm">
                                <div class="stat-card-bar bg-green-600"></div>
                                <div class="stat-icon">👥</div>
                                <p class="stat-label">Assigned Faculty</p>
                                <p class="stat-value">{{ $facultyTotal }}</p>
                                <p class="stat-sub">Faculty rostered in this department</p>
                            </article>
                            <article class="stat-card shadow-sm">
                                <div class="stat-card-bar bg-amber-500"></div>
                                <div class="stat-icon">⏳</div>
                                <p class="stat-label">Pending Dean Review</p>
                                <p class="stat-value text-amber-600">{{ $pendingReviewCount }}</p>
                                <p class="stat-sub">PBS/PBT schedules awaiting your review this semester</p>
                            </article>
                            <article class="stat-card shadow-sm">
                                <div class="stat-card-bar bg-cyan-600"></div>
                                <div class="stat-icon">⚠️</div>
                                <p class="stat-label">Faculty Workload Alerts</p>
                                <p class="stat-value {{ $workloadAttentionCount ? 'text-rose-600' : 'text-emerald-700' }}">
                                    {{ $workloadAttentionCount }}</p>
                                <p class="stat-sub">Faculty near their limit or over the workload cap</p>
                            </article>
                        </div>
                        <section class="mt-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                            <div class="grid gap-5">
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <h3 class="text-xl font-bold">Current Department Chairperson</h3>
                                            <p class="mt-1 text-base text-slate-600">
                                                {{ $currentChair?->user?->usr_name ?? 'No department chairperson is assigned' }}
                                            </p>
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <button type="button" class="topbar-btn btn-primary"
                                                onclick="showUtilityModal('replace-chair-modal')">{{ $currentChair ? 'Designate' : 'Assign' }}</button>
                                            @if ($currentChair)
                                                <form method="POST"
                                                    action="{{ route('dean.departments.chair.unassign', $selectedDepartment->dept_id) }}"
                                                    onsubmit="return confirm('Unassign {{ addslashes($currentChair->user?->usr_name ?? 'this chair') }}? Their faculty account and schedules will stay.');">
                                                    @csrf @method('DELETE')
                                                    <button class="topbar-btn btn-secondary"
                                                        type="submit">Unassign</button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                    @if ($facultyMembers->isEmpty())
                                        <p class="mt-2 text-xs text-amber-700">There are no faculty members assigned to
                                            this department yet.</p>
                                    @endif
                                </div>
                            </div>

                            <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <h3 class="text-xl font-bold">Faculty Members</h3>
                                    <p class="text-base text-slate-500">{{ $facultyTotal }} faculty assigned to this
                                        department’s sections</p>
                                </div>
                                <div class="flex flex-wrap gap-2"><button type="button"
                                        class="topbar-btn btn-secondary px-5 py-2.5 text-sm"
                                        onclick="showUtilityModal('replace-faculty-modal')">Assign / Designate Faculty
                                        Member</button><button type="button"
                                        class="topbar-btn btn-primary px-5 py-2.5 text-sm"
                                        onclick="showUtilityModal('add-faculty-modal')">Add User Account</button></div>
                            </div>
                            <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-4"
                                aria-label="Filter faculty roster">
                                <input id="faculty-roster-search" type="search"
                                    class="field-input min-w-[220px] flex-1" placeholder="Search name, email, ID, rank, or department"
                                    aria-label="Search faculty">
                                <div class="flex gap-1" role="group" aria-label="Filter faculty by account status">
                                    <a href="{{ route('dean.departments', ['department_id' => $selectedDepartment->dept_id, 'employment_type' => $filters['employment_type'] ?? null]) }}"
                                        @if (($filters['account_status'] ?? '') === '') aria-current="true" @endif
                                        class="rounded-lg border px-3 py-2 text-sm font-semibold {{ ($filters['account_status'] ?? '') === '' ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200 bg-white text-slate-600' }}">All</a>
                                    <a href="{{ route('dean.departments', ['department_id' => $selectedDepartment->dept_id, 'employment_type' => $filters['employment_type'] ?? null, 'account_status' => 'active']) }}"
                                        @if (($filters['account_status'] ?? '') === 'active') aria-current="true" @endif
                                        class="rounded-lg border px-3 py-2 text-sm font-semibold {{ ($filters['account_status'] ?? '') === 'active' ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200 bg-white text-slate-600' }}">Active</a>
                                    <a href="{{ route('dean.departments', ['department_id' => $selectedDepartment->dept_id, 'employment_type' => $filters['employment_type'] ?? null, 'account_status' => 'inactive']) }}"
                                        @if (($filters['account_status'] ?? '') === 'inactive') aria-current="true" @endif
                                        class="rounded-lg border px-3 py-2 text-sm font-semibold {{ ($filters['account_status'] ?? '') === 'inactive' ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200 bg-white text-slate-600' }}">Inactive</a>
                                </div>
                                <form method="GET" action="{{ route('dean.departments') }}">
                                    <input type="hidden" name="department_id" value="{{ $selectedDepartment->dept_id }}">
                                    @if ($filters['account_status'] ?? null)
                                        <input type="hidden" name="account_status" value="{{ $filters['account_status'] }}">
                                    @endif
                                    <select name="employment_type" class="field-input w-full sm:w-auto"
                                        aria-label="Filter by employment" onchange="this.form.submit()">
                                        <option value="" @selected(($filters['employment_type'] ?? '') === '')>All employment types</option>
                                        <option value="full_time" @selected(($filters['employment_type'] ?? '') === 'full_time')>Full-time</option>
                                        <option value="part_time" @selected(($filters['employment_type'] ?? '') === 'part_time')>Part-time</option>
                                    </select>
                                </form>
                                <select id="faculty-roster-designation" class="field-input w-full sm:w-auto"
                                    aria-label="Filter by designation">
                                    <option value="all">All designations</option>
                                    <option value="designated">Has designation</option>
                                    <option value="none">No designation</option>
                                    @foreach ($facultyMembers->pluck('fac_special_position')->filter()->unique()->sort() as $designation)
                                        <option value="{{ strtolower($designation) }}">{{ $designation }}</option>
                                    @endforeach
                                </select>
                                <select id="faculty-roster-workload" class="field-input w-full sm:w-auto"
                                    aria-label="Filter by workload status">
                                    <option value="all">All workload statuses</option>
                                    <option value="attention">Near or over limit</option>
                                    <option value="available">Within limit</option>
                                    <option value="no_load">No load</option>
                                    <option value="unassigned">Unassigned faculty</option>
                                </select>
                                <div class="ml-auto flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                    <label for="faculty-roster-page-size">Rows</label>
                                    <select id="faculty-roster-page-size"
                                        class="rounded-lg border border-slate-200 bg-white px-2 py-1.5">
                                        <option value="10" selected>10</option>
                                        <option value="25">25</option>
                                        <option value="50">50</option>
                                    </select>
                                    <span id="faculty-roster-page-info" aria-live="polite"></span>
                                    <button type="button" id="faculty-roster-prev"
                                        class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Previous</button>
                                    <button type="button" id="faculty-roster-next"
                                        class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Next</button>
                                </div>
                            </div>
                            <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                                <table class="w-full min-w-[1100px] text-left text-sm">
                                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                                        <tr>
                                            <th class="p-3">Name</th>
                                            <th class="p-3">Rank / Department</th>
                                            <th class="p-3">Email</th>
                                            <th class="p-3">Employment</th>
                                            <th class="p-3">Day Load</th>
                                            <th class="p-3">Evening Load</th>
                                            <th class="p-3">Account Status</th>
                                            <th class="p-3">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @forelse($facultyMembers as $member)
                                            <tr class="faculty-roster-row"
                                                data-faculty-search="{{ strtolower($member->full_name . ' ' . $member->fac_rank . ' ' . $member->user?->usr_email . ' ' . $member->program?->dept_code . ' ' . $member->fac_employee_id . ' ' . $member->fac_special_position) }}"
                                                data-designation="{{ strtolower($member->fac_special_position ?? '') }}"
                                                data-workload="{{ $member->fac_dept_id === null ? 'unassigned' : ($member->load_status === 'Not Yet Assigned' ? 'no_load' : (in_array($member->load_status, ['Near Max', 'Overload'], true) ? 'attention' : 'available')) }}">
                                                <td class="p-3"><button type="button"
                                                        class="flex items-center gap-3 text-left"
                                                        onclick="showFacultyDetails(this)"
                                                        data-name="{{ $member->full_name }}"
                                                        data-rank="{{ $member->fac_rank ?? '—' }}"
                                                        data-employment="{{ ucfirst(str_replace('_', '-', $member->fac_employment_type ?? '—')) }}"
                                                        data-email="{{ $member->user?->usr_email ?? '—' }}"
                                                        data-employee="{{ $member->fac_employee_id ?? '—' }}"
                                                        data-phone="{{ $member->fac_phone_number ?? '—' }}"
                                                        data-position="{{ $member->fac_special_position ?? '—' }}"
                                                        data-day="{{ number_format($member->day_load_hours, 1) }}h / {{ $member->day_load_cap }}h"
                                                        data-evening="{{ number_format($member->evening_load_hours, 1) }}h / {{ $member->evening_load_cap }}h"
                                                        data-load="{{ number_format($member->current_load_hours, 1) }}h"><span
                                                            class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-blue-100 font-bold text-blue-700">
                                                            @if ($member->fac_profile_image)
                                                                <img class="h-full w-full object-cover"
                                                                    src="{{ \App\Services\ProfileImageStorage::url($member->fac_profile_image, 'faculty_profile') }}"
                                                                    alt="">@else{{ strtoupper(mb_substr($member->full_name, 0, 1)) }}
                                                            @endif
                                                        </span>
                                                        <span><span
                                                                class="block font-semibold text-slate-900">{{ $member->full_name }}</span><span
                                                                class="block text-xs text-slate-500">{{ $member->user?->usr_email ?? 'No email' }}</span></span></button>
                                                </td>
                                                <td class="p-3">
                                                    <div>{{ $member->fac_rank ?? 'Faculty' }}</div>
                                                    <div class="text-xs text-slate-400">
                                                        {{ $member->program?->dept_code ?? 'Other department' }}</div>
                                                </td>
                                                <td class="p-3 text-slate-600">{{ $member->user?->usr_email ?? '—' }}
                                                </td>
                                                <td class="p-3">
                                                    {{ ucfirst(str_replace('_', '-', $member->fac_employment_type ?? '—')) }}
                                                </td>
                                                <td class="p-3 font-semibold text-emerald-700">
                                                    {{ number_format($member->day_load_hours, 1) }}h <span
                                                        class="text-xs font-normal text-slate-400">/
                                                        {{ $member->day_load_cap }}h</span></td>
                                                <td class="p-3 font-semibold text-indigo-700">
                                                    {{ number_format($member->evening_load_hours, 1) }}h <span
                                                        class="text-xs font-normal text-slate-400">/
                                                        {{ $member->evening_load_cap }}h</span></td>
                                                <td class="p-3">
                                                    @if ($member->user)
                                                        <span
                                                        class="badge {{ $member->user->usr_is_active ? 'badge-green' : 'badge-grey' }}">{{ $member->user->usr_is_active ? 'Active' : 'Inactive' }}</span>@else<span
                                                            class="badge badge-grey">No account</span>
                                                    @endif
                                                </td>
                                                <td class="p-3">
                                                    @if (
                                                        $member->fac_college_id === $assignedCollege->college_id &&
                                                            $member->fac_dept_id === $selectedDepartment->dept_id &&
                                                            $member->user)
                                                        <div class="flex items-center gap-1">
                                                            <button type="button" class="topbar-btn btn-secondary"
                                                                onclick="showFacultyEdit(this)"
                                                                data-faculty-id="{{ $member->fac_id }}"
                                                                data-dept-id="{{ $member->fac_dept_id }}"
                                                                data-first="{{ $member->fac_first_name }}"
                                                                data-middle="{{ $member->fac_middle_name }}"
                                                                data-last="{{ $member->fac_last_name }}"
                                                                data-suffix="{{ $member->fac_suffix }}"
                                                                data-email="{{ $member->user->usr_email }}"
                                                                data-active="{{ $member->user->usr_is_active ? '1' : '0' }}"
                                                                data-employee="{{ $member->fac_employee_id }}"
                                                                data-rank="{{ $member->fac_rank }}"
                                                                data-employment="{{ $member->fac_employment_type }}"
                                                                data-position="{{ $member->fac_special_position }}"
                                                                data-phone="{{ $member->fac_phone_number }}"
                                                                data-address="{{ $member->fac_address }}">Edit</button>
                                                            <form method="POST"
                                                                action="{{ route('dean.departments.faculty.destroy', [$selectedDepartment->dept_id, $member->fac_id]) }}"
                                                                onsubmit="return confirm('Remove {{ addslashes($member->full_name) }} from {{ addslashes($selectedDepartment->dept_code) }}? Their account and schedules will stay intact, but they will have no department assignment.');"
                                                                class="inline">
                                                                @csrf @method('DELETE')
                                                                <button type="submit" class="topbar-btn btn-secondary text-rose-700" title="Remove from department">Remove</button>
                                                            </form>
                                                        </div>
                                                    @else<span class="text-xs text-slate-400">View Only</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="p-5 text-center text-slate-500">
                                                    @if (($filters['employment_type'] ?? '') !== '' || ($filters['account_status'] ?? '') !== '')
                                                        No faculty match the selected filters.
                                                    @else
                                                        No faculty assigned to this department’s sections.
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforelse
                                        @if ($facultyMembers->isNotEmpty())
                                            <tr id="faculty-roster-no-results" class="hidden">
                                                <td colspan="8" class="p-5 text-center text-slate-500">No faculty match the selected filters.</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                            <div class="mt-5 flex justify-end border-t border-slate-100 pt-4"><button type="button"
                                    class="topbar-btn btn-secondary"
                                    onclick="showUtilityModal('program-history-modal')">History from past
                                    positions</button></div>
                        </section>
                        <div id="faculty-details-modal"
                            class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4"
                            role="dialog" aria-modal="true" aria-labelledby="faculty-details-title"
                            onclick="if(event.target===this)this.classList.add('hidden')">
                            <div class="w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl">
                                <div class="flex items-center justify-between">
                                    <h2 id="faculty-details-title" class="text-lg font-bold">Faculty details</h2>
                                    <button type="button" class="topbar-btn btn-secondary"
                                        onclick="document.getElementById('faculty-details-modal').classList.add('hidden')"
                                        aria-label="Close">Close</button>
                                </div>
                                <dl id="faculty-details-list" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2"></dl>
                            </div>
                        </div>
                        <div id="edit-department-modal"
                            class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4"
                            role="dialog" aria-modal="true" aria-labelledby="edit-department-title"
                            onclick="if(event.target===this)this.classList.add('hidden')">
                            <div class="w-full max-w-xl rounded-2xl bg-white p-5 shadow-xl"
                                onclick="event.stopPropagation()">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <h2 id="edit-department-title" class="text-lg font-bold">Edit department</h2>
                                        <p class="text-sm text-slate-500">Update this program’s name or code.</p>
                                    </div><button type="button" class="topbar-btn btn-secondary"
                                        onclick="hideUtilityModal('edit-department-modal')">Close</button>
                                </div>
                                <form id="edit-department-form" data-department-form="edit" method="POST"
                                    action="{{ route('dean.departments.update', $selectedDepartment->dept_id) }}"
                                    class="mt-4 grid gap-3 sm:grid-cols-[1fr_160px]">@csrf @method('PUT')
                                    <input type="hidden" name="_department_form" value="edit">
                                    <div class="{{ old('_department_form') === 'edit' && $departmentValidationMessage ? '' : 'hidden' }} rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 sm:col-span-2"
                                        data-department-validation-alert role="alert" aria-live="assertive">
                                        {{ old('_department_form') === 'edit' ? $departmentValidationMessage : '' }}
                                    </div>
                                    <input name="dept_name" required maxlength="255"
                                        value="{{ old('_department_form') === 'edit' ? old('dept_name', $selectedDepartment->dept_name) : $selectedDepartment->dept_name }}"
                                        class="field-input" aria-label="Department name">
                                    <input name="dept_code" required maxlength="50"
                                        value="{{ old('_department_form') === 'edit' ? old('dept_code', $selectedDepartment->dept_code) : $selectedDepartment->dept_code }}"
                                        class="field-input" aria-label="Department code">
                                    <div class="flex justify-end gap-2 sm:col-span-2"><button type="button"
                                            class="topbar-btn btn-secondary"
                                            onclick="hideUtilityModal('edit-department-modal')">Cancel</button><button
                                            type="submit" class="topbar-btn btn-primary">Save changes</button></div>
                                </form>
                                <form method="POST"
                                    action="{{ route('dean.departments.destroy', $selectedDepartment->dept_id) }}"
                                    class="mt-4 border-t border-slate-100 pt-4"
                                    onsubmit="return confirm('Delete {{ addslashes($selectedDepartment->dept_code) }} permanently? Faculty in it will be released and left without a department. Courses or sections still linked will block deletion.');">
                                    @csrf
                                    <input type="hidden" name="_method" value="DELETE">
                                    <button type="submit"
                                        class="topbar-btn btn-secondary text-rose-700">Delete department</button>
                                    <p class="mt-1 text-xs text-slate-500">Faculty in this department are released to
                                        "no department". Deletion is blocked if courses or sections still depend on it.</p>
                                </form>
                            </div>
                        </div>
                        <div id="replace-chair-modal"
                            class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4"
                            role="dialog" aria-modal="true" aria-labelledby="replace-chair-title"
                            onclick="if(event.target===this)this.classList.add('hidden')">
                            <form method="POST"
                                action="{{ route('dean.departments.chair.assign', $selectedDepartment->dept_id) }}"
                                class="w-full max-w-xl rounded-2xl bg-white p-5 shadow-xl"
                                onclick="event.stopPropagation()">@csrf
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h2 id="replace-chair-title" class="text-lg font-bold">
                                            {{ $currentChair ? 'Designate Department Chairperson' : 'Assign Department Chairperson' }}
                                        </h2>
                                        <p class="text-sm text-slate-500">Choose a faculty member in
                                            {{ $selectedDepartment->dept_code }}.</p>
                                    </div><button type="button" class="topbar-btn btn-secondary"
                                        onclick="hideUtilityModal('replace-chair-modal')">Close</button>
                                </div>
                                <label class="mt-4 block text-sm font-semibold text-slate-600"
                                    for="chair-faculty-id">Faculty Member</label>
                                <select id="chair-faculty-id" name="faculty_id" required
                                    class="field-input mt-1 w-full">
                                    <option value="">Choose faculty</option>
                                    @foreach ($collegeFaculty->where('fac_dept_id', $selectedDepartment->dept_id) as $member)
                                        <option value="{{ $member->fac_id }}">
                                            {{ $member->full_name }}{{ $member->fac_rank ? ' · ' . $member->fac_rank : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                <div class="mt-5 flex justify-end gap-2"><button type="button"
                                        class="topbar-btn btn-secondary"
                                        onclick="hideUtilityModal('replace-chair-modal')">Cancel</button><button
                                        type="submit"
                                        class="topbar-btn btn-primary">{{ $currentChair ? 'Replace chair' : 'Assign chair' }}</button>
                                </div>
                            </form>
                        </div>
                        <div id="edit-faculty-modal"
                            class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4"
                            role="dialog" aria-modal="true" aria-labelledby="edit-faculty-title"
                            onclick="if(event.target===this)hideUtilityModal('edit-faculty-modal')">
                            <form id="edit-faculty-form" data-faculty-form="edit" method="POST"
                                data-update-base="{{ url('/dean/departments/' . $selectedDepartment->dept_id . '/faculty') }}"
                                class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl"
                                onclick="event.stopPropagation()">@csrf @method('PUT')
                                <input type="hidden" name="_faculty_form" value="edit">
                                <input type="hidden" name="_faculty_id"
                                    value="{{ old('_faculty_form') === 'edit' ? old('_faculty_id') : '' }}">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h2 id="edit-faculty-title" class="text-lg font-bold">Edit faculty details
                                        </h2>
                                        <p class="text-sm text-slate-500">Update profile details. Account status and
                                            access are not changed here.</p>
                                    </div><button type="button" class="topbar-btn btn-secondary"
                                        onclick="hideUtilityModal('edit-faculty-modal')">Close</button>
                                </div>
                                <div class="{{ old('_faculty_form') === 'edit' && $facultyValidationMessage ? '' : 'hidden' }} mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
                                    data-faculty-validation-alert role="alert" aria-live="assertive">
                                    {{ old('_faculty_form') === 'edit' ? $facultyValidationMessage : '' }}</div>
                                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                    <label class="text-sm font-medium">First Name<input name="usr_first_name"
                                            value="{{ old('_faculty_form') === 'edit' ? old('usr_first_name') : '' }}"
                                            required maxlength="150" class="field-input mt-1"></label>
                                    <label class="text-sm font-medium">Middle Name<input name="usr_middle_name"
                                            value="{{ old('_faculty_form') === 'edit' ? old('usr_middle_name') : '' }}"
                                            maxlength="150" class="field-input mt-1"></label>
                                    <label class="text-sm font-medium">Last Name<input name="usr_last_name"
                                            value="{{ old('_faculty_form') === 'edit' ? old('usr_last_name') : '' }}"
                                            required maxlength="150" class="field-input mt-1"></label>
                                    <label class="text-sm font-medium">Suffix<input name="usr_suffix"
                                            value="{{ old('_faculty_form') === 'edit' ? old('usr_suffix') : '' }}"
                                            maxlength="20" class="field-input mt-1"></label>
                                    <label class="text-sm font-medium sm:col-span-2">Email<input name="usr_email"
                                            value="{{ old('_faculty_form') === 'edit' ? old('usr_email') : '' }}"
                                            type="email" required maxlength="255" class="field-input mt-1"></label>
                                    <label class="text-sm font-medium">Employee ID<input name="fac_employee_id"
                                            value="{{ old('_faculty_form') === 'edit' ? old('fac_employee_id') : '' }}"
                                            maxlength="255" class="field-input mt-1"></label>
                                    <label class="text-sm font-medium">Rank / Title<select name="fac_rank"
                                            class="field-input mt-1">
                                            <option value="">Select rank</option>
                                            @foreach (['Instructor', 'Instructor I', 'Instructor II', 'Instructor III', 'Assistant Professor I', 'Assistant Professor II', 'Assistant Professor III', 'Assistant Professor IV', 'Associate Professor I', 'Associate Professor II', 'Associate Professor III', 'Associate Professor IV', 'Associate Professor V', 'Professor I', 'Professor II', 'Professor III', 'Professor IV', 'Professor V', 'Professor VI', 'University Professor'] as $rank)
                                                <option value="{{ $rank }}" @selected(old('_faculty_form') === 'edit' && old('fac_rank') === $rank)>
                                                    {{ $rank }}</option>
                                            @endforeach
                                        </select></label>
                                    <label class="text-sm font-medium">Employment<select name="fac_employment_type"
                                            required class="field-input mt-1">
                                            <option value="full_time" @selected(old('_faculty_form') === 'edit' && old('fac_employment_type') === 'full_time')>Full-time</option>
                                            <option value="part_time" @selected(old('_faculty_form') === 'edit' && old('fac_employment_type') === 'part_time')>Part-time</option>
                                        </select></label>
                                    <label class="text-sm font-medium">Account Status<select name="usr_is_active"
                                            class="field-input mt-1" required>
                                            <option value="1" @selected(old('_faculty_form') === 'edit' && old('usr_is_active') === '1')>Active</option>
                                            <option value="0" @selected(old('_faculty_form') === 'edit' && old('usr_is_active') === '0')>Deactivated</option>
                                        </select></label>
                                    <label class="text-sm font-medium">Special Position<select
                                            name="fac_special_position" class="field-input mt-1">
                                            <option value="">None</option>
                                            @foreach (\App\Models\Designation::orderBy('name')->get() as $d)
                                                <option value="{{ $d->name }}" @selected(old('_faculty_form') === 'edit' && old('fac_special_position') === $d->name)>
                                                    {{ $d->name }}</option>
                                            @endforeach
                                        </select></label>
                                    <label class="text-sm font-medium">College<input class="field-input mt-1"
                                            value="{{ $assignedCollege?->college_name }}" readonly></label>
                                    <label class="text-sm font-medium">Department<select name="dept_id"
                                            class="field-input mt-1" required>
                                            @foreach ($managedDepartments as $departmentOption)
                                                <option value="{{ $departmentOption->dept_id }}"
                                                    @selected(old('_faculty_form') === 'edit' && old('dept_id') === $departmentOption->dept_id)>{{ $departmentOption->dept_code }} ·
                                                    {{ $departmentOption->dept_name }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <div class="sm:col-span-2 lg:col-span-3"><label class="text-sm font-medium">Phone
                                            Number</label>
                                        <div class="mt-1 flex gap-2"><select id="dean-edit-phone-code"
                                                class="field-input w-32">
                                                <option value="+63">PH +63</option>
                                                <option value="+1">US +1</option>
                                                <option value="+44">UK +44</option>
                                                <option value="+81">JP +81</option>
                                                <option value="+82">KR +82</option>
                                                <option value="+65">SG +65</option>
                                                <option value="+60">MY +60</option>
                                                <option value="+62">ID +62</option>
                                            </select><input id="dean-edit-phone-local" type="tel"
                                                inputmode="numeric" maxlength="10"
                                                oninput="this.value=this.value.replace(/\D/g,'').slice(0,10)"
                                                class="field-input flex-1" placeholder="9123456789"><input
                                                id="dean-edit-phone-full" name="fac_phone_number" type="hidden"
                                                value="{{ old('_faculty_form') === 'edit' ? old('fac_phone_number') : '' }}">
                                        </div>
                                        <p class="text-xs text-slate-400">Country code replaces the leading 0. Enter
                                            digits only.</p>
                                    </div>
                                    <label class="text-sm font-medium sm:col-span-2 lg:col-span-3">Address<input
                                            name="fac_address"
                                            value="{{ old('_faculty_form') === 'edit' ? old('fac_address') : '' }}"
                                            maxlength="255" class="field-input mt-1"></label>
                                </div>
                                <div class="mt-5 flex justify-end gap-2"><button type="button"
                                        class="topbar-btn btn-secondary"
                                        onclick="hideUtilityModal('edit-faculty-modal')">Cancel</button><button
                                        type="submit" class="topbar-btn btn-primary">Save faculty details</button>
                                </div>
                            </form>
                        </div>
                        <div id="replace-faculty-modal"
                            class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4"
                            role="dialog" aria-modal="true" aria-labelledby="replace-faculty-title"
                            onclick="if(event.target===this)this.classList.add('hidden')">
                            <form method="POST"
                                action="{{ route('dean.departments.faculty.assign', $selectedDepartment->dept_id) }}"
                                class="w-full max-w-xl rounded-2xl bg-white p-5 shadow-xl"
                                onclick="event.stopPropagation()">@csrf
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h2 id="replace-faculty-title" class="text-lg font-bold">Assign / replace
                                            faculty</h2>
                                        <p class="text-sm text-slate-500">Choose a faculty member from your college to
                                            move into {{ $selectedDepartment->dept_code }}.</p>
                                    </div><button type="button" class="topbar-btn btn-secondary"
                                        onclick="hideUtilityModal('replace-faculty-modal')">Close</button>
                                </div>
                                <label class="mt-4 block text-sm font-semibold text-slate-600"
                                    for="replacement-faculty-search">Search faculty</label>
                                <input id="replacement-faculty-search" type="search" class="field-input mt-1 w-full"
                                    placeholder="Type a name or department..."
                                    oninput="filterFacultyOptions(this, 'replacement-faculty-id')">
                                <label class="mt-3 block text-sm font-semibold text-slate-600"
                                    for="replacement-faculty-id">Faculty member</label>
                                <select id="replacement-faculty-id" name="faculty_id" required
                                    class="field-input mt-1 w-full">
                                    <option value="">Select faculty</option>
                                    @foreach ($collegeFaculty->where('fac_dept_id', '!=', $selectedDepartment->dept_id) as $member)
<option value="{{ $member->fac_id }}">{{ $member->full_name }} · {{ $managedDepartments->firstWhere('dept_id', $member->fac_dept_id)?->dept_code ?? 'Unassigned' }}</option>
@endforeach
                            </select>
                            <p class="mt-2 text-xs text-slate-500">This changes their home department and keeps existing schedules intact.</p>
                            <div class="mt-5 flex justify-end gap-2"><button type="button" class="topbar-btn btn-secondary" onclick="hideUtilityModal('replace-faculty-modal')">Cancel</button><button type="submit" class="topbar-btn btn-primary">Assign to this program</button></div>
                        </form>
                    </div>
                    <div id="add-faculty-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true" aria-labelledby="add-faculty-title" onclick="if(event.target===this)hideUtilityModal('add-faculty-modal')">
                        <form data-faculty-form="add" method="POST" action="{{ route('dean.departments.faculty.store', $selectedDepartment->dept_id) }}" class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl" onclick="event.stopPropagation()">@csrf
                            <input type="hidden" name="_faculty_form" value="add">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h2 id="add-faculty-title" class="text-lg font-bold">Add User Account</h2>
                                    <p class="text-sm text-slate-500">New faculty will be assigned to {{ $selectedDepartment->dept_code }} · {{ $assignedCollege?->college_code }}.</p>
                                </div><button type="button" class="topbar-btn btn-secondary" onclick="hideUtilityModal('add-faculty-modal')">Close</button>
                            </div>
                            <div class="{{ old('_faculty_form') === 'add' && $facultyValidationMessage ? '' : 'hidden' }} mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" data-faculty-validation-alert role="alert" aria-live="assertive">{{ old('_faculty_form') === 'add' ? $facultyValidationMessage : '' }}</div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                                <label class="text-sm font-medium">First Name <span class="text-red-500">*</span><input name="usr_first_name" value="{{ old('_faculty_form') === 'add' ? old('usr_first_name') : '' }}" required maxlength="150" class="field-input mt-1"></label>
                                <label class="text-sm font-medium">Middle Name<input name="usr_middle_name" value="{{ old('_faculty_form') === 'add' ? old('usr_middle_name') : '' }}" maxlength="150" class="field-input mt-1"></label>
                                <label class="text-sm font-medium">Last Name <span class="text-red-500">*</span><input name="usr_last_name" value="{{ old('_faculty_form') === 'add' ? old('usr_last_name') : '' }}" required maxlength="150" class="field-input mt-1"></label>
                                <label class="text-sm font-medium">Suffix<input name="usr_suffix" value="{{ old('_faculty_form') === 'add' ? old('usr_suffix') : '' }}" maxlength="20" class="field-input mt-1"></label>
                                <label class="text-sm font-medium">Email <span class="text-red-500">*</span><input name="usr_email" value="{{ old('_faculty_form') === 'add' ? old('usr_email') : '' }}" type="email" required maxlength="255" class="field-input mt-1"></label>
                                <label class="text-sm font-medium">Temporary password <span class="text-red-500">*</span><div class="mt-1 flex gap-2"><input id="dean-add-password" name="password" type="password" required minlength="8" class="field-input flex-1"><button type="button" class="topbar-btn btn-secondary" onclick="toggleDeanPassword('dean-add-password', this)" id="dean-add-password-toggle">Show</button></div></label>
                                <label class="text-sm font-medium">Confirm password <span class="text-red-500">*</span><input name="password_confirmation" type="password" required minlength="8" class="field-input mt-1"></label>
                                <label class="text-sm font-medium">Employee ID <span class="text-red-500">*</span><input name="usr_employee_id" value="{{ old('_faculty_form') === 'add' ? old('usr_employee_id') : '' }}" required maxlength="255" class="field-input mt-1"></label>
                                <label class="text-sm font-medium">Rank / Title <span class="text-red-500">*</span><select name="usr_rank_title" required class="field-input mt-1">
                                        <option value="">Select rank</option>
@foreach (['Instructor', 'Instructor I', 'Instructor II', 'Instructor III', 'Assistant Professor I', 'Assistant Professor II', 'Assistant Professor III', 'Assistant Professor IV', 'Associate Professor I', 'Associate Professor II', 'Associate Professor III', 'Associate Professor IV', 'Associate Professor V', 'Professor I', 'Professor II', 'Professor III', 'Professor IV', 'Professor V', 'Professor VI', 'University Professor'] as $rank)
<option value="{{ $rank }}">{{ $rank }}</option>
 @endforeach
                                        </select></label>
                                <label class="text-sm font-medium">Employment <span class="text-red-500">*</span><select name="employment_type" required class="field-input mt-1">
                                        <option value="full_time">Full-time</option>
                                        <option value="part_time">Part-time</option>
                                        </select></label>
                                <label class="text-sm font-medium">Designation<select name="special_position" class="field-input mt-1">
                                        <option value="">None</option>
                                        @foreach (\App\Models\Designation::orderBy('name')->get() as $d)
                                        <option value="{{ $d->name }}">{{ $d->name }}</option>
                                        @endforeach
                                        </select></label>
                                <div class="sm:col-span-2">
                                    <label class="text-sm font-medium">Phone Number <span class="text-red-500">*</span></label>
                                    <div class="mt-1 flex gap-2">
                                        <select id="dean-add-phone-code" class="field-input w-32 shrink-0" aria-label="Phone country code">
                                            <option value="+63" selected>PH +63</option>
                                            <option value="+1">US +1</option>
                                            <option value="+44">UK +44</option>
                                            <option value="+81">JP +81</option>
                                            <option value="+82">KR +82</option>
                                            <option value="+65">SG +65</option>
                                            <option value="+60">MY +60</option>
                                            <option value="+62">ID +62</option>
                                        </select>
                                        <input id="dean-add-phone-local" type="tel" inputmode="numeric" maxlength="10" required placeholder="9123456789" oninput="this.value = this.value.replace(/\D/g,'')" class="field-input min-w-0 flex-1">
                                        <input id="dean-add-phone-full" name="role_phone_number" type="hidden">
                                    </div>
                                    <p class="mt-1 text-xs text-slate-400">Country code replaces the leading 0. Enter digits only.</p>
                                </div>
                                <label class="text-sm font-medium sm:col-span-2">Address
                                    <input name="role_address" value="{{ old('_faculty_form') === 'add' ? old('role_address') : '' }}" maxlength="255" class="field-input mt-1">
                                </label>
                                     </div>
                                    <div class="mt-5 flex justify-end gap-2"><button type="button"
                                    class="topbar-btn btn-secondary"
                                    onclick="hideUtilityModal('add-faculty-modal')">Cancel</button><button
                                    type="submit" class="topbar-btn btn-primary">Create faculty
                                    account</button></div>
                                    </form>
                                    </div>
                                    <div id="program-history-modal"
                                    class="fixed inset-0 z-50 {{ request()->has('chair_history_page') || request()->has('dean_history_page') || request()->has('activity_page') ? 'flex' : 'hidden' }} items-center justify-center bg-slate-950/50 p-4"
                                    role="dialog" aria-modal="true" aria-labelledby="program-history-title"
                                    onclick="if(event.target===this)this.classList.add('hidden')">
                                    <div
                                    class="max-h-[85vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl"
                                    onclick="event.stopPropagation()">
                                    <div class="flex items-center justify-between">
                                    <div>
                                    <h2 id="program-history-title" class="text-lg font-bold">History from past
                                    positions</h2>
                                    <p class="text-sm text-slate-500">{{ $selectedDepartment->dept_code }} ·
                                    {{ $assignedCollege?->college_name }}</p>
                                    </div><button type="button" class="topbar-btn btn-secondary"
                                    onclick="hideUtilityModal('program-history-modal')">Close</button>
                                    </div>
                                    <section class="mt-4 rounded-xl border border-slate-200 p-4">
                                    <h3 class="font-bold">Past Department Chairperson Positions</h3>
                                    <div class="mt-2 space-y-2">
                                    @forelse($chairHistory as $history)
                                    <div class="border-t border-slate-100 pt-2">
                                    <div
                                    class="font-semibold">{{ $chairHistoryAvailable ? $history->pph_former_name ?? ($history->pph_new_name ?? 'Department Chairperson assignment') : $history->user?->usr_name ?? 'Department Chairperson assignment' }}</div>
                                    <div
                                    class="text-sm text-slate-500">{{ $chairHistoryAvailable ? ucfirst($history->pph_action) : $history->al_action }}
                                    ·
                                    {{ \Illuminate\Support\Carbon::parse($chairHistoryAvailable ? $history->pph_created_at : $history->al_created_at)->format('M j, Y g:i A') }}
                                    ·
                                    {{ $chairHistoryAvailable ? 'changed by ' . $history->pph_changed_by : $history->user?->usr_name ?? 'System' }}</div>
                                    <div
                                    class="text-sm text-slate-500">{{ $chairHistoryAvailable ? ($history->pph_action === 'replaced' && $history->pph_new_name ? 'Replaced by ' . $history->pph_new_name : '') : $history->al_description }}</div>
                                </div>@empty<p class="py-2 text-sm text-slate-500">No past Department
                                    Chairperson positions recorded yet.</p>
                    @endforelse
                    </div>
                    @if ($chairHistory->hasPages())
                    <div class="mt-3">{{ $chairHistory->links() }}</div>
                    @endif
                    </section>
                    <section class="mt-4 rounded-xl border border-slate-200 p-4">
                    <h3 class="font-bold">Past Dean Positions</h3>
                    <p class="mt-1 text-sm text-slate-700">Current Dean:
                    {{ $currentDean?->user?->usr_name ?? 'No Dean account assigned' }}</p>
                    <p class="text-xs text-slate-500">Dean for {{ $assignedCollege?->college_code }} ·
                    {{ $assignedCollege?->college_name }}</p>
                    <div class="mt-2 space-y-2">
                    @forelse($deanHistory as $entry)
                    <div
                    class="border-t border-slate-100 pt-2 text-sm"><b>{{ $entry->user?->usr_name ?? 'Admin' }}</b>
                    · {{ $entry->al_action }}
                    <div class="text-xs text-slate-500">{{ $entry->al_description }} ·
                    {{ \Illuminate\Support\Carbon::parse($entry->al_created_at)->format('M j, Y g:i A') }}</div>
                </div>@empty<p class="py-2 text-sm text-slate-500">No Dean assignment changes have been
                    logged yet.</p>
                    @endforelse
                    </div>
                    @if ($deanHistory->hasPages())
                    <div class="mt-3">{{ $deanHistory->links() }}</div>
                    @endif
                    </section>
                    <section class="mt-4 rounded-xl border border-slate-200 p-4">
                    <h3 class="font-bold">Department Activity</h3>
                    <div class="mt-2 space-y-2">
                    @forelse($departmentActivity as $activity)
                    <div
                    class="border-t border-slate-100 pt-2 text-sm"><b>{{ $activity->user?->usr_name ?? 'System' }}</b>
                    · {{ $activity->al_action }}
                    <div class="text-xs text-slate-500">{{ $activity->al_description }} ·
                    {{ \Illuminate\Support\Carbon::parse($activity->al_created_at)->format('M j, Y g:i A') }}</div>
                </div>@empty<p class="py-2 text-sm text-slate-500">No activity recorded yet.</p>
                    @endforelse
                    </div>
                    </section>
                    @if ($departmentActivity->hasPages())
                    <div class="mt-3">{{ $departmentActivity->links() }}</div>
                    @endif
                    </div>
                    </div>
                    <script>
                        const facultyRosterRows = [...document.querySelectorAll('.faculty-roster-row')];
                        const facultyRosterSearch = document.getElementById('faculty-roster-search');
                        const facultyRosterDesignation = document.getElementById('faculty-roster-designation');
                        const facultyRosterWorkload = document.getElementById('faculty-roster-workload');
                        const facultyRosterPageSize = document.getElementById('faculty-roster-page-size');
                        let facultyRosterPage = 1;

                        function renderFacultyRoster() {
                            const term = facultyRosterSearch.value.trim().toLowerCase();
                            const designation = facultyRosterDesignation.value;
                            const workload = facultyRosterWorkload.value;
                            const matchingRows = facultyRosterRows.filter(row => {
                                const matchesSearch = row.dataset.facultySearch.includes(term);
                                const matchesDesignation = designation === 'all' ||
                                    (designation === 'designated' && row.dataset.designation !== '') ||
                                    (designation === 'none' && row.dataset.designation === '') ||
                                    row.dataset.designation === designation;
                                const matchesWorkload = workload === 'all' || row.dataset.workload === workload;
                                return matchesSearch && matchesDesignation && matchesWorkload;
                            });
                            const pageSize = Number(facultyRosterPageSize.value);
                            const pageCount = Math.max(1, Math.ceil(matchingRows.length / pageSize));
                            facultyRosterPage = Math.min(facultyRosterPage, pageCount);
                            const firstIndex = (facultyRosterPage - 1) * pageSize;
                            const visibleRows = new Set(matchingRows.slice(firstIndex, firstIndex + pageSize));

                            facultyRosterRows.forEach(row => row.classList.toggle('hidden', !visibleRows.has(row)));
                            document.getElementById('faculty-roster-no-results')?.classList.toggle('hidden', matchingRows.length > 0);
                            document.getElementById('faculty-roster-page-info').textContent = matchingRows.length ?
                                `${firstIndex + 1}-${Math.min(firstIndex + pageSize, matchingRows.length)} of ${matchingRows.length}` :
                                '0 of 0';
                            document.getElementById('faculty-roster-prev').disabled = facultyRosterPage <= 1;
                            document.getElementById('faculty-roster-next').disabled = facultyRosterPage >= pageCount;
                        }

                        facultyRosterSearch?.addEventListener('input', () => {
                            facultyRosterPage = 1;
                            renderFacultyRoster();
                        });
                        facultyRosterDesignation?.addEventListener('change', () => {
                            facultyRosterPage = 1;
                            renderFacultyRoster();
                        });
                        facultyRosterWorkload?.addEventListener('change', () => {
                            facultyRosterPage = 1;
                            renderFacultyRoster();
                        });
                        facultyRosterPageSize?.addEventListener('change', () => {
                            facultyRosterPage = 1;
                            renderFacultyRoster();
                        });
                        document.getElementById('faculty-roster-prev')?.addEventListener('click', () => {
                            facultyRosterPage--;
                            renderFacultyRoster();
                        });
                        document.getElementById('faculty-roster-next')?.addEventListener('click', () => {
                            facultyRosterPage++;
                            renderFacultyRoster();
                        });
                        renderFacultyRoster();

                        function filterFacultyOptions(input, selectId) {
                            const term = input.value.trim().toLowerCase();
                            document.querySelectorAll(`#${selectId} option`).forEach((option, index) => {
                                if (index === 0) return;
                                option.hidden = !option.textContent.toLowerCase().includes(term);
                            });
                        }

                        function showFacultyValidationAlert(form, message) {
                            const alert = form.querySelector('[data-faculty-validation-alert]');
                            alert.textContent = message;
                            alert.classList.toggle('hidden', !message);
                        }

                        document.querySelectorAll('form[data-faculty-form]').forEach(form => {
                            const fields = form.querySelectorAll('input:not([type="hidden"]), textarea, select');
                            fields.forEach(field => ['input', 'change'].forEach(eventName => field.addEventListener(eventName,
                                () => {
                                    const invalidField = [...fields].find(candidate => /[<>]/.test(candidate.value));
                                    showFacultyValidationAlert(form, invalidField ?
                                        'Angle brackets (< and >) are not allowed.' : '');
                                })));
                            form.addEventListener('submit', event => {
                                const invalidField = [...fields].find(field => /[<>]/.test(field.value));
                                if (!invalidField) return;
                                event.preventDefault();
                                showFacultyValidationAlert(form, 'Angle brackets (< and >) are not allowed.');
                                invalidField.focus();
                            });
                        });

                        function showFacultyEdit(button) {
                            const form = document.getElementById('edit-faculty-form');
                            form.action = `${form.dataset.updateBase}/${encodeURIComponent(button.dataset.facultyId)}`;
                            form.elements._faculty_id.value = button.dataset.facultyId;
                            showFacultyValidationAlert(form, '');
                            const fields = {
                                usr_first_name: 'first',
                                usr_middle_name: 'middle',
                                usr_last_name: 'last',
                                usr_suffix: 'suffix',
                                usr_email: 'email',
                                fac_employee_id: 'employee',
                                fac_rank: 'rank',
                                fac_employment_type: 'employment',
                                fac_special_position: 'position',
                                fac_phone_number: 'phone',
                                fac_address: 'address',
                                usr_is_active: 'active'
                            };
                            Object.entries(fields).forEach(([name, key]) => {
                                form.elements[name].value = button.dataset[key] || '';
                            });
                            form.elements.dept_id.value = button.dataset.deptId || '';
                            const phone = button.dataset.phone || '';
                            const code = document.getElementById('dean-edit-phone-code');
                            const matchedCode = [...code.options].map(option => option.value).sort((a, b) => b.length - a.length).find(
                                value => phone.startsWith(value));
                            code.value = matchedCode || '+63';
                            document.getElementById('dean-edit-phone-local').value = phone.startsWith(code.value) ? phone.slice(code.value
                                .length).replace(/^0/, '') : phone;
                            const modal = document.getElementById('edit-faculty-modal');
                            modal.classList.remove('hidden');
                            modal.classList.add('flex');
                        }

                        function toggleDeanPassword(id, button) {
                            const field = document.getElementById(id);
                            field.type = field.type === 'password' ? 'text' : 'password';
                            button.textContent = field.type === 'password' ? 'Show' : 'Hide';
                        }
                        document.querySelectorAll('[data-faculty-form="add"]').forEach((form) => {
                            form.addEventListener('submit', () => {
                                const code = document.getElementById('dean-add-phone-code')?.value ?? '';
                                const local = (document.getElementById('dean-add-phone-local')?.value ?? '')
                                    .replace(/\D/g, '').replace(/^0/, '');
                                const full = document.getElementById('dean-add-phone-full');
                                if (full) full.value = local ? `${code}${local}` : '';
                            });
                        });
                        document.getElementById('edit-faculty-form')?.addEventListener('submit', () => {
                            const code = document.getElementById('dean-edit-phone-code').value;
                            const local = document.getElementById('dean-edit-phone-local').value.replace(/\D/g, '').replace(/^0/,
                                '');
                            document.getElementById('dean-edit-phone-full').value = local ? `${code}${local}` : '';
                        });

                        function restorePhoneNumber(fullNumber, codeSelect, localInput) {
                            if (!fullNumber) return;
                            const matchingCode = [...codeSelect.options]
                                .map(option => option.value)
                                .sort((a, b) => b.length - a.length)
                                .find(code => fullNumber.startsWith(code));
                            if (!matchingCode) return;
                            codeSelect.value = matchingCode;
                            localInput.value = fullNumber.slice(matchingCode.length).replace(/^0/, '');
                        }

                        @if ($facultyValidationMessage && old('_faculty_form') === 'add')
                            showUtilityModal('add-faculty-modal');
                        @elseif ($facultyValidationMessage && old('_faculty_form') === 'edit' && old('_faculty_id'))
                            const failedEditFacultyId = @json(old('_faculty_id'));
                            const failedEditForm = document.getElementById('edit-faculty-form');
                            failedEditForm.action = `${failedEditForm.dataset.updateBase}/${encodeURIComponent(failedEditFacultyId)}`;
                            restorePhoneNumber(failedEditForm.elements.fac_phone_number.value, document.getElementById(
                                'dean-edit-phone-code'), document.getElementById('dean-edit-phone-local'));
                            showUtilityModal('edit-faculty-modal');
                        @endif

                        function showFacultyDetails(button) {
                            const labels = {
                                name: 'Name',
                                rank: 'Rank',
                                employment: 'Employment',
                                email: 'Email',
                                employee: 'Employee ID',
                                phone: 'Phone',
                                position: 'Special position',
                                day: 'Day load',
                                evening: 'Evening load',
                                load: 'Total semester load'
                            };
                            const list = document.getElementById('faculty-details-list');
                            list.replaceChildren();
                            Object.entries(labels).forEach(([key, label]) => {
                                const wrap = document.createElement('div');
                                const term = document.createElement('dt');
                                term.className = 'text-xs font-semibold uppercase text-slate-400';
                                term.textContent = label;
                                const value = document.createElement('dd');
                                value.className = 'mt-1 font-medium text-slate-800';
                                value.textContent = button.dataset[key] || '—';
                                wrap.append(term, value);
                                list.append(wrap);
                            });
                            const modal = document.getElementById('faculty-details-modal');
                            modal.classList.remove('hidden');
                            modal.classList.add('flex');
                        }
                    </script>
                    @endif
                    </div>
                    <div id="program-list-view" style="{{ $selectedDepartment ? 'display:none;' : '' }}">
                    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
                    <div>
                    <h1 class="text-2xl font-bold">Departments &amp; Faculty Management</h1>
                    <p class="mt-1 text-base text-slate-500">Select a department to manage its faculty and chairperson.</p>
                    </div>
                    @if ($assignedCollege)
                    <button type="button" class="topbar-btn btn-primary"
                    onclick="showUtilityModal('add-department-modal')">+ Add Department</button>
                    @endif
                    </div>
                    <div class="three-col mt-5" id="program-list-grid"></div>

                    @if (isset($unassignedFaculty) && $unassignedFaculty->isNotEmpty())
                    <section class="mt-6 rounded-2xl border border-amber-200 bg-amber-50/60 p-5 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-amber-900">Unassigned Faculty ({{ $unassignedFaculty->count() }})</h2>
                                <p class="mt-1 text-sm text-amber-800">These faculty have no department. They were released from a deleted department, or were never assigned. Move them into a department to bring them back into the rosters.</p>
                            </div>
                        </div>
                        <div class="mt-4 overflow-x-auto rounded-xl border border-amber-200 bg-white">
                            <table class="w-full min-w-[760px] text-left text-sm">
                                <thead class="bg-amber-50 text-xs uppercase text-amber-800">
                                    <tr>
                                        <th class="p-3">Name</th>
                                        <th class="p-3">Email</th>
                                        <th class="p-3">Rank</th>
                                        <th class="p-3">Employment</th>
                                        <th class="p-3">Account</th>
                                        <th class="p-3">Assign to department</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-amber-100">
                                    @foreach ($unassignedFaculty as $orphan)
                                    <tr>
                                        <td class="p-3 font-semibold text-slate-900">{{ $orphan->full_name }}</td>
                                        <td class="p-3 text-slate-600">{{ $orphan->user?->usr_email ?? '—' }}</td>
                                        <td class="p-3">{{ $orphan->fac_rank ?? '—' }}</td>
                                        <td class="p-3">{{ ucfirst(str_replace('_', '-', $orphan->fac_employment_type ?? '—')) }}</td>
                                        <td class="p-3">
                                            @if ($orphan->user)
                                                <span class="badge {{ $orphan->user->usr_is_active ? 'badge-green' : 'badge-grey' }}">{{ $orphan->user->usr_is_active ? 'Active' : 'Inactive' }}</span>
                                            @else
                                                <span class="badge badge-grey">No account</span>
                                            @endif
                                        </td>
                                        <td class="p-3">
                                            <form method="POST" action="" class="flex items-center gap-2 unassigned-assign-form">
                                                @csrf
                                                <input type="hidden" name="faculty_id" value="{{ $orphan->fac_id }}">
                                                <select class="field-input" required
                                                    onchange="const f=this.form; f.action = this.value ? '{{ url('dean/departments') }}/' + encodeURIComponent(this.value) + '/faculty' : ''; f.querySelector('button[type=submit]').disabled = !this.value;">
                                                    <option value="">Select department</option>
                                                    @foreach ($managedDepartments as $departmentOption)
                                                        <option value="{{ $departmentOption->dept_id }}">{{ $departmentOption->dept_code }} · {{ $departmentOption->dept_name }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="topbar-btn btn-primary whitespace-nowrap" disabled>Assign</button>
                                            </form>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                    @endif
                    </div>
                    <div id="program-detail-view"
                    style="{{ $selectedDepartment ? 'display:block;' : 'display:none;' }}">
                    <button class="topbar-btn btn-secondary" onclick="closeProgram()"
                    style="margin-bottom:20px;">Back
                    to Programs</button>
                    <div id="program-detail-content"></div>
                    </div>

                    </div><!-- end .main -->
                    </div><!-- end #screen-app -->

                    <div id="add-department-modal"
                    class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4" role="dialog"
                    aria-modal="true" aria-labelledby="add-department-title"
                    onclick="if(event.target===this)hideUtilityModal('add-department-modal')">
                    <form id="add-department-form" data-department-form="add" method="POST"
                    action="{{ route('dean.departments.store') }}"
                    class="w-full max-w-xl rounded-2xl bg-white p-5 shadow-xl"
                    onclick="event.stopPropagation()">@csrf
                    <input type="hidden" name="_department_form" value="add">
                    <div class="flex items-center justify-between">
                    <div>
                    <h2 id="add-department-title" class="text-lg font-bold">Add department</h2>
                    <p class="text-sm text-slate-500">This department will be added to
                    {{ $assignedCollege?->college_name ?? 'your assigned college' }}.</p>
                    </div><button type="button" class="topbar-btn btn-secondary"
                    onclick="hideUtilityModal('add-department-modal')">Close</button>
                    </div>
                    <div
                    class="{{ old('_department_form') === 'add' && $departmentValidationMessage ? '' : 'hidden' }} mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
                    data-department-validation-alert role="alert"
                    aria-live="assertive">{{ old('_department_form') === 'add' ? $departmentValidationMessage : '' }}</div>
                    <div class="mt-4 grid gap-3 sm:grid-cols-[1fr_180px]"><input name="dept_name" required
                    maxlength="255" value="{{ old('_department_form') === 'add' ? old('dept_name') : '' }}"
                    class="field-input" placeholder="Department name"><input name="dept_code" required
                    maxlength="50" value="{{ old('_department_form') === 'add' ? old('dept_code') : '' }}"
                    class="field-input" placeholder="Code (e.g. BSIS)"></div>
                    <div class="mt-5 flex justify-end gap-2"><button type="button"
                    class="topbar-btn btn-secondary"
                    onclick="hideUtilityModal('add-department-modal')">Cancel</button><button
                    type="submit" class="topbar-btn btn-primary">Add Department</button></div>
                    </form>
                    </div>

                    <!-- MODAL: EXPORT -->
                    <div class="modal-overlay" id="modal-export">
                    <div class="modal" style="width:440px;">
                    <div class="modal-header">
                    <div class="modal-title">Export Report</div><button class="modal-close"
                    onclick="closeModal('modal-export')">✕</button>
                    </div>
                    <div class="modal-body">
                    <div class="field-group" style="margin-bottom:14px;"><label
                    class="field-label">Report
                    Type</label><select class="field-select">
                    <option>Master Schedule</option>
                    <option>Faculty Workload Report</option>
                    <option>Faculty Deployment Report</option>
                    <option>Department Summary</option>
                    </select></div>
                    <div class="field-group" style="margin-bottom:14px;"><label
                    class="field-label">Department</label><select class="field-select">
                    <option>All Departments</option>
                    @foreach ($deptData as $d)
                    <option>{{ $d['code'] }}</option>
                    @endforeach
                    </select></div>
                    <div class="field-group"><label class="field-label">Format</label><select
                    class="field-select">
                    <option>PDF</option>
                    <option>Excel (.xlsx)</option>
                    <option>Word (.docx)</option>
                    </select></div>
                    </div>
                    <div class="modal-footer"><button class="topbar-btn btn-secondary"
                    onclick="closeModal('modal-export')">Cancel</button><button
                    class="topbar-btn btn-primary"
                    onclick="closeModal('modal-export');showToast('Report exported!')">Download</button></div>
                    </div>
                    </div>
                    <!-- MODAL: NOTIFY CHAIRS -->
                    <div class="modal-overlay" id="modal-notify">
                    <div class="modal" style="width:520px;">
                    <div class="modal-header">
                    <div class="modal-title">Send Notification to Chairs</div>
                    <button class="modal-close" onclick="closeModal('modal-notify')">✕</button>
                    </div>
                    <div class="modal-body">

                    <!-- Recipients -->
                    <div style="margin-bottom:16px;">
                    <div class="field-label" style="margin-bottom:8px;">Recipients</div>
                    <div style="display:flex;flex-direction:column;gap:8px;">
                    <label
                    style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:var(--grey);border-radius:8px;cursor:pointer;border:1px solid var(--border);">
                    <input type="checkbox" id="notif-all" checked onchange="toggleAllChairs(this)"
                    style="width:15px;height:15px;accent-color:var(--blue);">
                    <span style="font-size:13px;font-weight:700;color:var(--text);">All Department
                    Chairs</span>
                    </label>
                    <div style="display:flex;flex-direction:column;gap:6px;padding-left:12px;">
                    {{-- Chairs are assigned per-program now (BSIS / BSIT / BIT-CT each have their
                                     own chair), so this list loops over every program across all departments
                                     the dean oversees, rather than one row per department. --}}
                    @foreach ($deptData as $d)
                    @foreach ($d['programs'] as $p)
                    <label
                    style="display:flex;align-items:center;gap:10px;padding:8px 14px;background:var(--grey);border-radius:8px;cursor:pointer;border:1px solid var(--border);">
                    <input type="checkbox" class="chair-check" checked
                    onchange="syncAllChairs()"
                    style="width:14px;height:14px;accent-color:var(--blue);">
                    <div style="display:flex;align-items:center;gap:8px;">
                    <div
                    style="width:28px;height:28px;border-radius:50%;background:#d97706;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;flex-shrink:0;">
                    {{ strtoupper(substr($p['chair'], 0, 2)) }}
                    </div>
                    <div>
                    <div style="font-size:13px;font-weight:600;color:var(--text);">
                    {{ $p['chair'] }}
                    </div>
                    <div style="font-size:11px;color:var(--text3);">Chair ·
                    {{ $p['code'] }}
                    </div>
                    </div>
                    </div>
                    </label>
                    @endforeach
                    @endforeach
                    </div>
                    </div>
                    </div>

                    <!-- Type -->
                    <div class="field-group" style="margin-bottom:14px;">
                    <label class="field-label">Notification Type</label>
                    <select class="field-select" id="notif-type">
                    <option value="info">General Info</option>
                    <option value="reminder">Reminder</option>
                    <option value="urgent">Urgent</option>
                    <option value="deadline">Deadline Notice</option>
                    </select>
                    </div>

                    <!-- Title -->
                    <div class="field-group" style="margin-bottom:14px;">
                    <label class="field-label">Title</label>
                    <input class="field-input" id="notif-title"
                    placeholder="e.g. Schedule Submission Reminder">
                    </div>

                    <!-- Message -->
                    <div class="field-group" style="margin-bottom:14px;">
                    <label class="field-label">Message</label>
                    <textarea class="field-input" id="notif-message" rows="4" style="resize:vertical;"
                        placeholder="Write your message to the chairs..."></textarea>
                    </div>

                    <!-- Sent History -->
                    <div>
                    <div
                    style="font-size:12px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.6px;margin-bottom:8px;">
                    Recently Sent</div>
                    <div id="notif-history" style="display:flex;flex-direction:column;gap:6px;">
                    <div style="font-size:12px;color:var(--text3);padding:8px;text-align:center;">No
                    notifications sent yet this session.</div>
                    </div>
                    </div>

                    </div>
                    <div class="modal-footer">
                    <button class="topbar-btn btn-secondary"
                    onclick="closeModal('modal-notify')">Cancel</button>
                    <button class="topbar-btn btn-primary" onclick="sendNotifToChairs()">Send
                    Notification</button>
                    </div>
                    </div>
                    </div>
                    <div class="modal-overlay" id="modal-review">
                    <div class="modal" style="width:560px;">
                    <div class="modal-header">
                    <div class="modal-title">Schedule Review — BSIT</div><button class="modal-close"
                    onclick="closeModal('modal-review')">✕</button>
                    </div>
                    <div class="modal-body">
                    <div
                    style="background:var(--red-light);border:1px solid #fecaca;border-left:4px solid var(--red);border-radius:8px;padding:12px 14px;margin-bottom:16px;font-size:13px;color:#991b1b;">
                    <strong>1 Conflict Detected:</strong> Carlo Mendoza is scheduled for CC 311 and IT 201
                    at the
                    same time on Monday 8:30–10:00 AM.
                    </div>
                    <table class="data-table">
                    <thead>
                    <tr>
                    <th>Faculty</th>
                    <th>Subject</th>
                    <th>Day & Time</th>
                    <th>Room</th>
                    <th>Issue</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr>
                    <td><b>Carlo Mendoza</b></td>
                    <td>IT 201</td>
                    <td>Mon 8:30–10:00</td>
                    <td>Lab 1</td>
                    <td><span class="badge badge-red">Conflict</span></td>
                    </tr>
                    <tr>
                    <td><b>Carlo Mendoza</b></td>
                    <td>CC 311</td>
                    <td>Mon 8:30–10:00</td>
                    <td>Room 205</td>
                    <td><span class="badge badge-red">Conflict</span></td>
                    </tr>
                    <tr>
                    <td><b>Ana Reyes</b></td>
                    <td>IT 401</td>
                    <td>Tue 7:00–8:30</td>
                    <td>Room 206</td>
                    <td><span class="badge badge-green">OK</span></td>
                    </tr>
                    </tbody>
                    </table>
                    <div class="field-group" style="margin-top:16px;"><label class="field-label">Return
                    Note</label>
                    <textarea class="field-input" rows="3">Please resolve the scheduling conflict for Carlo Mendoza before resubmitting.</textarea>
                    </div>
                    </div>
                    <div class="modal-footer"><button class="topbar-btn btn-secondary"
                    onclick="closeModal('modal-review')">Close</button><button class="topbar-btn"
                    style="background:var(--red-light);color:var(--red);"
                    onclick="closeModal('modal-review');showToast('Schedule returned to Chair Cruz.')">Return to
                    Chair</button></div>
                    </div>
                    </div>

                    <div class="toast" id="toast"><span id="toast-msg"></span></div>

                    <form id="delete-department-form" method="POST" style="display:none;">@csrf @method('DELETE')</form>

                    <script>
                        function doLogin() {
                            document.getElementById('screen-login').classList.remove('active');
                            const app = document.getElementById('screen-app');
                            app.classList.add('active');
                            app.style.display = 'flex';
                        }

                        function logout() {
                            document.getElementById('screen-app').classList.remove('active');
                            document.getElementById('screen-app').style.display = 'none';
                            document.getElementById('screen-login').classList.add('active');
                        }

                        function goToPage(id) {
                            document.querySelectorAll('.page').forEach(p => {
                                p.classList.remove('active');
                                p.style.display = 'none';
                            });
                            const page = document.getElementById(id);
                            if (!page) return;
                            page.style.display = 'block';
                            page.classList.add('active');
                            const titles = {
                                'page-dashboard': 'Dean Dashboard',
                                'page-faculty': 'Faculty Workload Overview',
                                'page-departments': 'Departments & Faculty Management',
                                'page-approvals': 'Schedule Approvals',
                                'page-overload': 'Overload Alerts',
                                'page-reports': 'Schedule Reports',
                                'page-deployment': 'Faculty Deployment Report',
                                'page-settings': 'Settings'
                            };
                            document.getElementById('topbar-title').textContent = titles[id] || 'SKEDYUL';
                        }

                        function setActiveNav(el) {
                            document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
                            el.classList.add('active');
                        }

                        function openModal(id) {
                            document.getElementById(id).classList.add('open');
                        }

                        function closeModal(id) {
                            document.getElementById(id).classList.remove('open');
                        }

                        function showUtilityModal(id) {
                            const modal = document.getElementById(id);
                            if (modal) {
                                modal.classList.remove('hidden');
                                modal.classList.add('flex');
                            }
                        }

                        function hideUtilityModal(id) {
                            const modal = document.getElementById(id);
                            if (modal) modal.classList.add('hidden');
                        }
                        document.querySelectorAll('form[data-department-form]').forEach(form => {
                            const alert = form.querySelector('[data-department-validation-alert]');
                            const fields = form.querySelectorAll('[name="dept_name"], [name="dept_code"]');
                            const updateAlert = () => {
                                const hasAngleBracket = Array.from(fields).some(field => /[<>]/.test(field.value));
                                alert.textContent = hasAngleBracket ? 'Angle brackets (< and >) are not allowed.' : '';
                                alert.classList.toggle('hidden', !hasAngleBracket);
                            };

                            fields.forEach(field => field.addEventListener('input', updateAlert));
                            form.addEventListener('submit', event => {
                                const invalidField = Array.from(fields).find(field => /[<>]/.test(field.value));
                                if (!invalidField) return;
                                event.preventDefault();
                                updateAlert();
                                invalidField.focus();
                            });
                        });
                        @if ($departmentValidationMessage)
                            showUtilityModal(
                                '{{ old('
                                                                                                                _department_form ') ===
                                '
                                                                                                                edit '
                                    ? '
                                                                                                                edit - department - modal '
                                    : '
                                                                                                                add - department - modal ' }}'
                            );
                        @endif
                        document.addEventListener('DOMContentLoaded', function() {
                            document.querySelectorAll('.modal-overlay').forEach(m => {
                                m.addEventListener('click', e => {
                                    if (e.target === m) m.classList.remove('open');
                                });
                            });
                        });

                        function showSettingsTab(tab, el) {
                            ['general', 'academic', 'notifications', 'security', 'system'].forEach(s => {
                                const p = document.getElementById('stab-' + s);
                                if (p) p.style.display = 'none';
                            });
                            const t = document.getElementById('stab-' + tab);
                            if (t) t.style.display = 'block';
                            document.querySelectorAll('.settings-tab').forEach(b => b.classList.remove('active'));
                            el.classList.add('active');
                        }

                        function showDeanSettingsSection(section, el) {
                            ['profile', 'general', 'academic', 'notifications', 'security', 'system'].forEach(s => {
                                const p = document.getElementById('dsec-' + s);
                                if (p) p.style.display = 'none';
                            });
                            const t = document.getElementById('dsec-' + section);
                            if (t) t.style.display = 'block';
                            document.querySelectorAll('#page-settings .settings-nav-item').forEach(i => i.classList.remove('active'));
                            el.classList.add('active');
                        }

                        function toggleAllChairs(master) {
                            document.querySelectorAll('.chair-check').forEach(c => c.checked = master.checked);
                        }

                        function syncAllChairs() {
                            const checks = document.querySelectorAll('.chair-check');
                            const allChecked = Array.from(checks).every(c => c.checked);
                            document.getElementById('notif-all').checked = allChecked;
                        }

                        function sendNotifToChairs() {
                            const title = document.getElementById('notif-title').value.trim();
                            const message = document.getElementById('notif-message').value.trim();
                            const type = document.getElementById('notif-type').value;
                            const checks = document.querySelectorAll('.chair-check');
                            const selected = [];
                            // Chairs are per-program now, so flatten every department's
                            // programs into one list of "Chair Name (PROG_CODE)" strings —
                            // this must line up 1:1 with the recipient rows rendered above.
                            const names = @json(collect($deptData)->flatMap(fn($d) => collect($d['programs'])->map(fn($p) => $p['chair'] . ' (' . $p['code'] . ')'))->values());
                            checks.forEach((c, i) => {
                                if (c.checked) selected.push(names[i]);
                            });

                            if (!title) {
                                showToast('Please enter a notification title.');
                                return;
                            }
                            if (!message) {
                                showToast('Please enter a message.');
                                return;
                            }
                            if (selected.length === 0) {
                                showToast('Please select at least one recipient.');
                                return;
                            }

                            const typeColors = {
                                info: 'badge-blue',
                                reminder: 'badge-amber',
                                urgent: 'badge-red',
                                deadline: 'badge-purple'
                            };
                            const typeLabels = {
                                info: 'Info',
                                reminder: 'Reminder',
                                urgent: 'Urgent',
                                deadline: 'Deadline'
                            };
                            const now = new Date();
                            const timeStr = now.toLocaleTimeString('en-US', {
                                hour: 'numeric',
                                minute: '2-digit',
                                hour12: true
                            });

                            const historyEl = document.getElementById('notif-history');
                            // Remove empty state message
                            const empty = historyEl.querySelector('div[style*="text-align:center"]');
                            if (empty) empty.remove();

                            const item = document.createElement('div');
                            item.style.cssText =
                                'background:var(--grey);border-radius:8px;padding:10px 12px;border:1px solid var(--border);';
                            item.innerHTML = `
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px;">
      <div style="display:flex;align-items:center;gap:7px;">
        <span class="badge ${typeColors[type]}">${typeLabels[type]}</span>
        <span style="font-size:13px;font-weight:700;color:var(--text);">${title}</span>
      </div>
      <span style="font-size:11px;color:var(--text3);">Sent ${timeStr}</span>
    </div>
    <div style="font-size:12px;color:var(--text2);margin-bottom:4px;">${message}</div>
    <div style="font-size:11px;color:var(--text3);">To: ${selected.join(', ')}</div>`;

                            historyEl.prepend(item);

                            // Clear fields
                            document.getElementById('notif-title').value = '';
                            document.getElementById('notif-message').value = '';
                            document.getElementById('notif-type').value = 'info';

                            showToast('Notification sent to ' + selected.length + ' chair' + (selected.length > 1 ? 's' : '') + '!');
                        }

                        function toggleSwitch(input) {
                            const track = input.nextElementSibling;
                            input.checked ? track.classList.add('on') : track.classList.remove('on');
                            showToast('Preference updated!');
                        }

                        function applyTheme(theme) {
                            theme === 'dark' ? document.body.classList.add('dark') : document.body.classList.remove('dark');
                            showToast('Theme switched to ' + (theme === 'dark' ? 'Dark' : 'Light') + ' mode!');
                        }

                        function checkPwStrength(val) {
                            const bar = document.getElementById('pw-bar');
                            if (!bar) return;
                            let score = 0;
                            if (val.length >= 8) score++;
                            if (/[A-Z]/.test(val)) score++;
                            if (/[0-9]/.test(val)) score++;
                            if (/[^A-Za-z0-9]/.test(val)) score++;
                            const colors = ['#dc2626', '#d97706', '#16a34a', '#0891b2'];
                            const widths = ['25%', '50%', '75%', '100%'];
                            bar.style.width = val.length ? (widths[score - 1] || '10%') : '0';
                            bar.style.background = val.length ? (colors[score - 1] || '#dc2626') : 'transparent';
                        }

                        function showToast(msg) {
                            const t = document.getElementById('toast');
                            document.getElementById('toast-msg').textContent = msg;
                            t.classList.add('show');
                            setTimeout(() => t.classList.remove('show'), 3000);
                        }

                        function switchTab(barId, panelId, btn) {
                            const bar = document.getElementById(barId);
                            if (!bar) return;
                            bar.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
                            btn.classList.add('active');
                            ['tab-by-dept', 'tab-by-faculty', 'tab-by-section'].forEach(p => {
                                const el = document.getElementById(p);
                                if (el) {
                                    el.classList.remove('active');
                                    el.style.display = 'none';
                                }
                            });
                            const target = document.getElementById(panelId);
                            if (target) {
                                target.style.display = 'block';
                                target.classList.add('active');
                            }
                        }

                        // Real department + faculty data from the database (built in DeanDepartmentController)
                        const deptData = @json($deptData);

                        // Flatten every department's programs into one list, keeping the
                        // originating deptKey on each program so openProgram() still works.
                        function flattenPrograms() {
                            const list = [];
                            Object.keys(deptData).forEach(deptKey => {
                                const d = deptData[deptKey];
                                Object.keys(d.programs).forEach(progKey => {
                                    list.push({
                                        deptKey,
                                        progKey,
                                        ...d.programs[progKey]
                                    });
                                });
                            });
                            return list;
                        }

                        function renderProgramList() {
                            const programs = flattenPrograms();
                            const grid = document.getElementById('program-list-grid');

                            if (!programs.length) {
                                grid.innerHTML = `<div style="color:var(--text3);font-size:13px;">No programs found.</div>`;
                                return;
                            }

                            grid.innerHTML = programs.map(p => `
    <div class="dept-card" onclick="openProgram('${p.deptKey}','${p.progKey}')">
      <div class="dept-card-header"><div><div class="dept-card-code" style="color:${p.color}">${p.code}</div><div class="dept-card-name">${p.name}</div></div><div style="display:flex;align-items:center;gap:8px;"><button type="button" class="topbar-btn btn-secondary text-rose-700" style="padding:4px 8px;font-size:12px;" onclick="event.stopPropagation();deleteDepartmentCard('${p.deptKey}','${p.progKey}','${p.code}')" title="Delete department">🗑️</button><span class="dept-card-arrow">›</span></div></div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px;">
        <div style="background:var(--grey);border-radius:8px;padding:10px;text-align:center;"><div style="font-size:20px;font-weight:800;">${p.facultyCount}</div><div style="font-size:11px;color:var(--text3)">Faculty</div></div>
        <div style="background:var(--grey);border-radius:8px;padding:10px;text-align:center;"><div style="font-size:20px;font-weight:800;">${p.sections}</div><div style="font-size:11px;color:var(--text3)">Sections</div></div>
      </div>
      <div style="margin-bottom:8px;font-size:12px;font-weight:600;color:var(--text2)">${p.activeFaculty} active accounts · ${p.plottedCourses} courses plotted</div>
      <div style="margin-top:12px;"><span class="badge badge-grey">Chair: ${p.chair}</span></div>
    </div>`).join('');
                        }

                        // Put the selected program's management tools inside its detail view.
                        const selectedProgramId = @json($selectedDepartment?->dept_id);
                        const departmentDestroyBase = @json(url('dean/departments'));

                        function deleteDepartmentCard(deptKey, progKey, code) {
                            if (!confirm(`Delete ${code} permanently? Any faculty assigned to it will be released (no department assigned). Courses or sections still linked to it will block deletion.`)) {
                                return;
                            }
                            const form = document.getElementById('delete-department-form');
                            form.action = `${departmentDestroyBase}/${encodeURIComponent(progKey)}`;
                            form.submit();
                        }

                        document.addEventListener('DOMContentLoaded', () => {
                            renderProgramList();
                            const tools = document.getElementById('selected-program-tools');
                            document.getElementById('program-detail-view').appendChild(tools);
                            if (selectedProgramId) {
                                tools.classList.remove('hidden');
                                for (const [deptKey, dept] of Object.entries(deptData)) {
                                    const selectedProgram = Object.keys(dept.programs).find(id => String(id) === String(
                                        selectedProgramId));
                                    if (selectedProgram) {
                                        openProgram(deptKey, selectedProgram);
                                        break;
                                    }
                                }
                            }
                        });

                        function openProgram(deptKey, progKey) {
                            const d = deptData[deptKey];
                            if (!d) return;
                            const p = d.programs[progKey];
                            if (!p) return;

                            // Load this program from the server so its forms and history are scoped to the selected department.
                            if (String(progKey) !== String(selectedProgramId)) {
                                window.location.href =
                                    `${@json(route('dean.departments'))}?department_id=${encodeURIComponent(progKey)}#program-detail-view`;
                                return;
                            }

                            document.getElementById('program-detail-content').replaceChildren();

                            document.getElementById('program-list-view').style.display = 'none';
                            document.getElementById('program-detail-view').style.display = 'block';
                            document.getElementById('topbar-title').textContent = p.code + ' — Faculty Management';
                        }

                        function closeProgram() {
                            document.getElementById('program-detail-view').style.display = 'none';
                            document.getElementById('program-list-view').style.display = 'block';
                            document.getElementById('topbar-title').textContent = 'Departments & Faculty Management';
                            history.replaceState(null, '', @json(route('dean.departments')));
                        }
                    </script>
                    </body>

                    </html>)
