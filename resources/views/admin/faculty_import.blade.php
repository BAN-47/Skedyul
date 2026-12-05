<!DOCTYPE html>
<html lang="en">

<head>
    @include('partials.favicon')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>SKEDYUL — Bulk Faculty Import</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="font-sans bg-slate-50 text-slate-900 overflow-hidden h-screen">
    <div class="app-shell">
        @include('partials.admin_sidebar')
        <div class="app-main">
            @include('partials.admin_header', ['title' => 'Bulk Faculty Import'])
            <main class="page-content space-y-5">
                @if (session('success'))
                    <div role="status"
                        class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">
                        {{ session('success') }}</div>
                @endif

                @if ($errors->any())
                    <div role="alert"
                        class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <div class="font-bold">The CSV needs attention</div>
                        <ul class="mt-1 list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <section
                    class="overflow-hidden rounded-2xl bg-gradient-to-r from-slate-950 via-blue-950 to-blue-800 p-6 text-white shadow-sm sm:p-8">
                    <div class="flex flex-wrap items-start justify-between gap-5">
                        <div class="max-w-3xl">
                            <div class="text-xs font-bold uppercase tracking-[0.18em] text-blue-200">Accounts &
                                onboarding</div>
                            <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Bulk faculty import</h1>
                            <p class="mt-2 text-sm leading-6 text-blue-100 sm:text-base">Create faculty accounts from an
                                HR CSV, check each row before importing, and send each new faculty member their sign-in
                                details.</p>
                        </div>
                        <div
                            class="rounded-2xl border border-white/20 bg-white/10 p-4 text-sm text-blue-50 shadow-inner">
                            <div class="font-semibold text-white">Simple, reviewed import</div>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <span class="rounded-full bg-white/10 px-3 py-1">1 · Upload</span>
                                <span class="rounded-full bg-white/10 px-3 py-1">2 · Review</span>
                                <span class="rounded-full bg-white/10 px-3 py-1">3 · Confirm</span>
                            </div>
                        </div>
                    </div>
                </section>

                @if (app()->environment('production'))
                    <div
                        class="flex gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                        <span class="font-bold">Production:</span>
                        <span>Confirming an import creates real accounts and emails the temporary passwords to the
                            addresses in the CSV.</span>
                    </div>
                @endif

                @if ($summary)
                    <section class="rounded-2xl border border-emerald-200 bg-white p-5 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div class="text-xs font-bold uppercase tracking-wider text-emerald-700">Import results
                                </div>
                                <h2 class="mt-1 text-lg font-bold text-slate-900">Import complete</h2>
                                @if ($summary['email_tracking_available'])
                                    <p class="mt-1 text-sm text-slate-600">Accounts were created. Email counts show
                                        messages submitted to the mail service, not confirmation that each message
                                        reached an inbox.</p>
                                @else
                                    <p class="mt-1 text-sm text-slate-600">This earlier import did not record email
                                        status.</p>
                                @endif
                            </div>
                            <a href="{{ route('admin.activity-logs', ['search' => 'faculty CSV']) }}"
                                class="text-sm font-semibold text-blue-700 hover:underline">View import activity</a>
                        </div>
                        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div class="rounded-xl bg-slate-50 p-4">
                                <div class="text-xs font-semibold text-slate-500">Accounts created</div>
                                <div class="mt-1 text-2xl font-bold text-slate-900">{{ $summary['imported'] }}</div>
                            </div>
                            @if ($summary['email_tracking_available'])
                                <div class="rounded-xl bg-emerald-50 p-4">
                                    <div class="text-xs font-semibold text-emerald-700">Emails submitted</div>
                                    <div class="mt-1 text-2xl font-bold text-emerald-900">{{ $summary['emails_sent'] }}
                                    </div>
                                </div>
                                <div class="rounded-xl bg-amber-50 p-4">
                                    <div class="text-xs font-semibold text-amber-700">Email submission failed</div>
                                    <div class="mt-1 text-2xl font-bold text-amber-900">{{ $summary['emails_failed'] }}
                                    </div>
                                </div>
                            @endif
                            <div class="rounded-xl bg-slate-50 p-4">
                                <div class="text-xs font-semibold text-slate-500">Rows skipped</div>
                                <div class="mt-1 text-2xl font-bold text-slate-900">{{ $summary['skipped'] }}</div>
                            </div>
                        </div>
                        @if ($summary['skipped'] > 0)
                            <a href="{{ route('admin.faculty-import.errors') }}"
                                class="mt-4 inline-flex rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-100">Download
                                skipped-row report</a>
                        @endif
                        @if ($credentialsReady)
                            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                                <div class="font-bold">Some password emails could not be submitted</div>
                                <p class="mt-1">The failed addresses and temporary passwords are available once. Store
                                    the download securely and share each password only with its account owner.</p>
                                <a href="{{ route('admin.faculty-import.credentials') }}"
                                    class="mt-3 inline-flex rounded-lg bg-amber-700 px-3 py-2 font-semibold text-white hover:bg-amber-800">Download
                                    failed-email credentials once</a>
                            </div>
                        @endif
                    </section>
                @endif

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div class="text-xs font-bold uppercase tracking-wider text-blue-700">CSV format</div>
                            <h2 class="mt-1 text-lg font-bold text-slate-900">What to include</h2>
                            <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-600">Use one row per faculty member.
                                Keep the column names shown below. Employee IDs and emails must be unique, and the
                                department code must match Skedyul.</p>
                        </div>
                    </div>
                    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                            <div class="text-xs font-bold uppercase tracking-wide text-slate-500">Required columns</div>
                            <p class="mt-2 text-sm leading-5 text-slate-700">employee_id, first_name, last_name, email,
                                phone_number, department_code, employment_type</p>
                        </div>
                        <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                            <div class="text-xs font-bold uppercase tracking-wide text-slate-500">Optional columns</div>
                            <p class="mt-2 text-sm leading-5 text-slate-700">middle_name, suffix, rank</p>
                        </div>
                        <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                            <div class="text-xs font-bold uppercase tracking-wide text-slate-500">Phone & employment
                            </div>
                            <p class="mt-2 text-sm leading-5 text-slate-700">Use a +63 number and full_time or
                                part_time.</p>
                        </div>
                        <div class="rounded-xl border border-blue-100 bg-blue-50 p-4">
                            <div class="text-xs font-bold uppercase tracking-wide text-blue-700">Temporary passwords
                            </div>
                            <p class="mt-2 text-sm leading-5 text-blue-900">Do not put passwords in the CSV. Skedyul
                                generates one after import and emails it beside the sign-in email.</p>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="flex items-start gap-3">
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-sm font-bold text-blue-800">
                            1</div>
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Upload your HR CSV</h2>
                            <p class="mt-1 text-sm text-slate-600">Check the file first. No account is created and no
                                email is sent until you confirm the reviewed rows.</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.faculty-import.preview') }}"
                        enctype="multipart/form-data"
                        class="mt-5 rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 p-4 sm:p-5">
                        @csrf
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
                            <div class="min-w-[260px] flex-1">
                                <label for="faculty-csv" class="mb-2 block text-sm font-semibold text-slate-800">Choose
                                    the HR faculty CSV</label>
                                <input id="faculty-csv" name="faculty_csv" type="file" accept=".csv,text/csv"
                                    required
                                    class="block w-full rounded-lg border border-slate-300 bg-white text-sm text-slate-700 file:mr-4 file:border-0 file:bg-blue-50 file:px-4 file:py-3 file:text-sm file:font-semibold file:text-blue-800 hover:file:bg-blue-100">
                                <p class="mt-2 text-xs text-slate-500">CSV UTF-8 · up to 2 MB · maximum 1,000 faculty
                                    rows · do not include passwords</p>
                            </div>
                            <button type="submit"
                                class="inline-flex items-center justify-center rounded-lg bg-blue-700 px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">Check
                                CSV</button>
                        </div>
                    </form>
                </section>

                @if ($preview)
                    @php
                        $readyCount = collect($preview['rows'])->where('ready', true)->count();
                        $issueCount = count($preview['rows']) - $readyCount;
                    @endphp
                    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="flex items-start gap-3">
                                <div
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-sm font-bold text-indigo-800">
                                    2</div>
                                <div>
                                    <h2 class="text-lg font-bold text-slate-900">Review and confirm</h2>
                                    <p class="mt-1 text-sm text-slate-600">{{ $readyCount }} ready ·
                                        {{ $issueCount }} with issues. Only ready rows will be imported; rows with
                                        issues will be skipped.</p>
                                    <p class="mt-1 text-sm text-blue-800">Temporary passwords are generated after
                                        confirmation and sent to each row’s email address. They are not shown in this
                                        preview.</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if ($readyCount > 0)
                                    <form method="POST" action="{{ route('admin.faculty-import.commit') }}"
                                        onsubmit="return confirm('Create {{ $readyCount }} faculty account{{ $readyCount === 1 ? '' : 's' }} and email each temporary password to the address shown in the CSV?')">
                                        @csrf
                                        <input type="hidden" name="preview_id" value="{{ $preview['id'] }}">
                                        <button type="submit"
                                            class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">Import
                                            & email {{ $readyCount }}
                                            account{{ $readyCount === 1 ? '' : 's' }}</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.faculty-import.cancel') }}">
                                    @csrf
                                    <button type="submit"
                                        class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Discard
                                        preview</button>
                                </form>
                            </div>
                        </div>

                        <div class="mt-5 max-h-[55vh] overflow-auto rounded-xl border border-slate-200">
                            <table id="faculty-preview-table" class="min-w-full text-left text-sm">
                                <thead
                                    class="sticky top-0 z-10 bg-slate-100 text-xs uppercase tracking-wide text-slate-600">
                                    <tr>
                                        <th scope="col" class="whitespace-nowrap px-3 py-3">Employee ID</th>
                                        <th scope="col" class="px-3 py-3">Faculty member</th>
                                        <th scope="col" class="px-3 py-3">Sign-in email</th>
                                        <th scope="col" class="px-3 py-3">Department</th>
                                        <th scope="col" class="min-w-[240px] px-3 py-3">Import check</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($preview['rows'] as $row)
                                        <tr class="{{ $row['ready'] ? 'hover:bg-slate-50' : 'bg-red-50/70' }}">
                                            <td class="whitespace-nowrap px-3 py-3 font-medium text-slate-800">
                                                {{ $row['data']['employee_id'] }}</td>
                                            <td class="px-3 py-3">
                                                {{ trim($row['data']['first_name'] . ' ' . $row['data']['middle_name'] . ' ' . $row['data']['last_name'] . ' ' . $row['data']['suffix']) }}
                                            </td>
                                            <td class="px-3 py-3 text-blue-800">{{ $row['data']['email'] }}</td>
                                            <td class="px-3 py-3">{{ $row['data']['department_code'] }}</td>
                                            <td class="px-3 py-3">
                                                @if ($row['ready'])
                                                    <span
                                                        class="inline-flex rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">Ready
                                                        to import</span>
                                                @else
                                                    <span
                                                        class="inline-flex rounded-full bg-red-100 px-2.5 py-1 text-xs font-semibold text-red-800">Needs
                                                        correction</span>
                                                    <ul class="mt-2 list-disc pl-4 text-xs leading-5 text-red-700">
                                                        @foreach ($row['errors'] as $error)
                                                            <li>{{ $error }}</li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if (count($preview['rows']) > 10)
                            <nav id="faculty-preview-pagination"
                                class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-slate-600"
                                aria-label="Faculty preview pages">
                                <span id="faculty-preview-page-status" aria-live="polite"></span>
                                <div class="flex items-center gap-2">
                                    <button id="faculty-preview-previous" type="button"
                                        class="rounded-lg border border-slate-300 px-3 py-2 font-medium hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">Previous</button>
                                    <span id="faculty-preview-page-number" class="min-w-20 text-center"></span>
                                    <button id="faculty-preview-next" type="button"
                                        class="rounded-lg border border-slate-300 px-3 py-2 font-medium hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">Next</button>
                                </div>
                            </nav>
                        @endif
                    </section>
                @endif
            </main>
        </div>
    </div>
    <script>
        (() => {
            const table = document.getElementById("faculty-preview-table");
            const pagination = document.getElementById("faculty-preview-pagination");
            if (!table || !pagination) return;
            const rows = Array.from(table.querySelectorAll("tbody tr"));
            const pageSize = 10;
            const pageCount = Math.ceil(rows.length / pageSize);
            let currentPage = 1;
            const status = document.getElementById("faculty-preview-page-status");
            const pageNumber = document.getElementById("faculty-preview-page-number");
            const previous = document.getElementById("faculty-preview-previous");
            const next = document.getElementById("faculty-preview-next");
            const showPage = () => {
                const firstIndex = (currentPage - 1) * pageSize;
                rows.forEach((row, index) => {
                    row.hidden = index < firstIndex || index >= firstIndex + pageSize;
                });
                const firstShown = firstIndex + 1;
                const lastShown = Math.min(firstIndex + pageSize, rows.length);
                status.textContent = "Showing " + firstShown + "–" + lastShown + " of " + rows.length +
                    " faculty rows";
                pageNumber.textContent = "Page " + currentPage + " of " + pageCount;
                previous.disabled = currentPage === 1;
                next.disabled = currentPage === pageCount;
            };
            previous.addEventListener("click", () => {
                if (currentPage > 1) {
                    currentPage--;
                    showPage();
                }
            });
            next.addEventListener("click", () => {
                if (currentPage < pageCount) {
                    currentPage++;
                    showPage();
                }
            });
            showPage();
        })();
    </script>
</body>

</html>
