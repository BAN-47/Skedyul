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
            <main class="page-content space-y-4">
                @if (session('success'))
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>
                @endif
                @if ($errors->any())
                    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <div class="font-bold">Please review the import:</div>
                        <ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                @if ($summary)
                    <section class="rounded-2xl border border-emerald-200 bg-white p-5 shadow-sm">
                        <h2 class="text-base font-bold text-slate-900">Import complete</h2>
                        @if ($summary['email_tracking_available'])
                            <p class="mt-2 text-sm text-slate-600">Created {{ $summary['imported'] }} active faculty account{{ $summary['imported'] === 1 ? '' : 's' }}. Password emails submitted: {{ $summary['emails_sent'] }}; failed: {{ $summary['emails_failed'] }}. Skipped {{ $summary['skipped'] }} row{{ $summary['skipped'] === 1 ? '' : 's' }} with validation issues. The file name, row totals, and email results were recorded in Activity Logs.</p>
                        @else
                            <p class="mt-2 text-sm text-slate-600">Created {{ $summary['imported'] }} active faculty account{{ $summary['imported'] === 1 ? '' : 's' }}. Skipped {{ $summary['skipped'] }} row{{ $summary['skipped'] === 1 ? '' : 's' }}. Email status is unavailable for this earlier import.</p>
                        @endif
                        <a href="{{ route('admin.activity-logs', ['search' => 'faculty CSV']) }}" class="mt-2 inline-flex text-sm font-semibold text-blue-700 hover:underline">View faculty CSV import logs</a>
                        @if ($summary['skipped'] > 0)
                            <a href="{{ route('admin.faculty-import.errors') }}" class="mt-3 inline-flex rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-100">Download skipped-row report</a>
                        @endif
                        @if ($credentialsReady)
                            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                                @if ($summary['email_tracking_available'])
                                    <div class="font-bold">Some password emails could not be submitted</div>
                                    <p class="mt-1">Download the one-time fallback for those accounts and share it securely. The emails that succeeded do not appear in this file.</p>
                                    <a href="{{ route('admin.faculty-import.credentials') }}" class="mt-3 inline-flex rounded-lg bg-amber-700 px-3 py-2 font-semibold text-white hover:bg-amber-800">Download failed-delivery passwords</a>
                                @else
                                    <div class="font-bold">One-time credentials from this earlier import</div>
                                    <p class="mt-1">This older import predates automatic email delivery. Download the credentials once and share them securely.</p>
                                    <a href="{{ route('admin.faculty-import.credentials') }}" class="mt-3 inline-flex rounded-lg bg-amber-700 px-3 py-2 font-semibold text-white hover:bg-amber-800">Download credential file</a>
                                @endif
                            </div>
                        @endif
                    </section>
                @endif

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">1. Prepare the HR file</h2>
                            <p class="mt-1 max-w-3xl text-sm text-slate-600">Use one row per faculty member. Employee ID and email are checked against existing records to prevent duplicate accounts. Department codes must match Skedyul. After import, temporary passwords are emailed to each supplied address; Gmail, Outlook, and school email domains are accepted.</p>
                        </div>
                        <a href="{{ route('admin.faculty-import.template') }}" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100">Download CSV template</a>
                    </div>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-xl bg-slate-50 p-3"><div class="text-xs font-bold text-slate-700">Required columns</div><p class="mt-1 text-xs text-slate-600">employee_id, first_name, last_name, email, phone_number, department_code, employment_type</p></div>
                        <div class="rounded-xl bg-slate-50 p-3"><div class="text-xs font-bold text-slate-700">Philippine phone</div><p class="mt-1 text-xs text-slate-600">Must start with +63, e.g. +639171234567</p></div>
                        <div class="rounded-xl bg-slate-50 p-3"><div class="text-xs font-bold text-slate-700">Employment type</div><p class="mt-1 text-xs text-slate-600">Use full_time or part_time</p></div>
                        <div class="rounded-xl bg-slate-50 p-3"><div class="text-xs font-bold text-slate-700">File rules</div><p class="mt-1 text-xs text-slate-600">CSV UTF-8, maximum 2 MB and 1,000 rows. Do not include passwords.</p></div>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-base font-bold text-slate-900">2. Upload and preview</h2>
                    <p class="mt-1 text-sm text-slate-600">The preview checks every row first. No account is created until you confirm the import.</p>
                    <form method="POST" action="{{ route('admin.faculty-import.preview') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
                        @csrf
                        <div class="min-w-[260px] flex-1">
                            <label for="faculty-csv" class="mb-1 block text-xs font-semibold text-slate-700">HR faculty CSV</label>
                            <input id="faculty-csv" name="faculty_csv" type="file" accept=".csv,text/csv" required class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold">
                        </div>
                        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Check CSV</button>
                    </form>
                </section>

                @if ($preview)
                    @php
                        $readyCount = collect($preview['rows'])->where('ready', true)->count();
                        $issueCount = count($preview['rows']) - $readyCount;
                    @endphp
                    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-bold text-slate-900">3. Review rows</h2>
                                <p class="mt-1 text-sm text-slate-600">{{ $readyCount }} ready · {{ $issueCount }} with issues. Only ready rows will be imported; rows with issues will be skipped.</p>
                            </div>
                            <div class="flex gap-2">
                                @if ($readyCount > 0)
                                    <form method="POST" action="{{ route('admin.faculty-import.commit') }}" onsubmit="return confirm('Create {{ $readyCount }} active faculty account{{ $readyCount === 1 ? '' : 's' }}? Initial passwords will be available for one-time download after import.')">
                                        @csrf
                                        <input type="hidden" name="preview_id" value="{{ $preview['id'] }}">
                                        <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Import {{ $readyCount }} ready row{{ $readyCount === 1 ? '' : 's' }}</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.faculty-import.cancel') }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Discard preview</button>
                                </form>
                            </div>
                        </div>

                        <div class="mt-4 max-h-[55vh] overflow-auto rounded-xl border border-slate-200">
                            <table class="min-w-full text-left text-xs">
                                <thead class="sticky top-0 bg-slate-100 text-slate-600">
                                    <tr><th class="px-3 py-2">CSV row</th><th class="px-3 py-2">Employee ID</th><th class="px-3 py-2">Name</th><th class="px-3 py-2">Email</th><th class="px-3 py-2">Department</th><th class="px-3 py-2">Status / details</th></tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($preview['rows'] as $row)
                                        <tr class="{{ $row['ready'] ? '' : 'bg-red-50/70' }}">
                                            <td class="whitespace-nowrap px-3 py-2">{{ $row['line'] }}</td>
                                            <td class="whitespace-nowrap px-3 py-2 font-medium">{{ $row['data']['employee_id'] }}</td>
                                            <td class="whitespace-nowrap px-3 py-2">{{ trim($row['data']['first_name'].' '.$row['data']['middle_name'].' '.$row['data']['last_name'].' '.$row['data']['suffix']) }}</td>
                                            <td class="whitespace-nowrap px-3 py-2">{{ $row['data']['email'] }}</td>
                                            <td class="whitespace-nowrap px-3 py-2">{{ $row['data']['department_code'] }}</td>
                                            <td class="min-w-[260px] px-3 py-2">
                                                @if ($row['ready'])
                                                    <span class="font-semibold text-emerald-700">Ready to import</span>
                                                @else
                                                    <span class="font-semibold text-red-700">Skipped</span>
                                                    <ul class="mt-1 list-disc pl-4 text-red-700">@foreach ($row['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif
            </main>
        </div>
    </div>
</body>

</html>
