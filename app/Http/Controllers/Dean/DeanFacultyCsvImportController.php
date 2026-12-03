<?php

namespace App\Http\Controllers\Dean;

use App\Http\Controllers\Controller;
use App\Mail\FacultyTemporaryPasswordMail;
use App\Models\Dean;
use App\Models\Departments;
use App\Models\Faculty;
use App\Models\User;
use App\Services\AuditActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

class DeanFacultyCsvImportController extends Controller
{
    private function collegeId(): string
    {
        $dean = Dean::where('dean_usr_id', Auth::id())->firstOrFail();
        abort_unless($dean->dean_college_id, 403, 'Your account is not assigned to a college.');

        return (string) $dean->dean_college_id;
    }

    private const REQUIRED_HEADERS = [
        'employee_id', 'first_name', 'last_name', 'email', 'phone_number',
        'department_code', 'employment_type',
    ];

    private const ALLOWED_HEADERS = [
        'employee_id', 'first_name', 'middle_name', 'last_name', 'suffix',
        'email', 'phone_number', 'department_code', 'employment_type', 'rank',
    ];

    public function index()
    {
        $summary = session('dean_faculty_csv_summary');
        if (is_array($summary)) {
            $emailTrackingAvailable = array_key_exists('emails_sent', $summary)
                && array_key_exists('emails_failed', $summary);
            $summary = array_merge([
                'imported' => 0,
                'skipped' => 0,
                'emails_sent' => 0,
                'emails_failed' => 0,
                'email_tracking_available' => $emailTrackingAvailable,
            ], $summary);
        }

        return view('dean.faculty_import', [
            'preview' => session('dean_faculty_csv_preview'),
            'summary' => $summary,
            'credentialsReady' => session()->has('dean_faculty_csv_credentials'),
        ]);
    }

    public function template()
    {
        return response()->download(storage_path('app/templates/faculty-hr-import-example.csv'));
    }

    public function preview(Request $request)
    {
        $collegeId = $this->collegeId();
        session()->forget('dean_faculty_csv_preview');
        $request->validate([
            'faculty_csv' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $handle = fopen($request->file('faculty_csv')->getRealPath(), 'r');
        if ($handle === false) {
            return back()->withErrors(['faculty_csv' => 'The CSV file could not be read.']);
        }

        try {
            $header = fgetcsv($handle, null, ',', '"', '\\');
            if (! is_array($header)) {
                return back()->withErrors(['faculty_csv' => 'The CSV file is empty.']);
            }

            $header = array_map(function ($value): string {
                $value = preg_replace('/^\xEF\xBB\xBF/', '', (string) $value);
                return strtolower(trim($value));
            }, $header);

            if (count($header) !== count(array_unique($header))) {
                return back()->withErrors(['faculty_csv' => 'The CSV contains duplicate column headings.']);
            }

            $missingHeaders = array_diff(self::REQUIRED_HEADERS, $header);
            $unknownHeaders = array_diff($header, self::ALLOWED_HEADERS);
            if ($missingHeaders || $unknownHeaders) {
                $messages = [];
                if ($missingHeaders) {
                    $messages[] = 'Missing required columns: ' . implode(', ', $missingHeaders) . '.';
                }
                if ($unknownHeaders) {
                    $messages[] = 'Unknown columns: ' . implode(', ', $unknownHeaders) . '. Remove or rename them to match the template.';
                }
                return back()->withErrors(['faculty_csv' => implode(' ', $messages)]);
            }

            $rawRows = [];
            $line = 1;
            while (($values = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
                $line++;
                if ($values === [null] || count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                    continue;
                }
                if (count($rawRows) >= 1000) {
                    return back()->withErrors(['faculty_csv' => 'The file exceeds the 1,000-row import limit. Split it into smaller files.']);
                }

                $rawRows[] = [
                    'line' => $line,
                    'values' => array_combine(
                        $header,
                        array_slice(array_pad($values, count($header), ''), 0, count($header))
                    ),
                ];
            }
        } finally {
            fclose($handle);
        }

        if (! $rawRows) {
            return back()->withErrors(['faculty_csv' => 'The CSV has a header row but no faculty records.']);
        }

        $departments = Departments::query()->where('dept_college_id', $collegeId)->get(['dept_id', 'dept_code', 'dept_college_id'])
            ->groupBy(fn ($department) => strtolower(trim((string) $department->dept_code)));
        $employeeIds = Faculty::query()->whereNotNull('fac_employee_id')->pluck('fac_employee_id')
            ->map(fn ($id) => strtolower(trim((string) $id)))->all();
        $emails = User::query()->pluck('usr_email')
            ->map(fn ($email) => strtolower(trim((string) $email)))->all();

        $knownEmployeeIds = array_fill_keys($employeeIds, true);
        $knownEmails = array_fill_keys($emails, true);
        $seenEmployeeIds = [];
        $seenEmails = [];
        $rows = [];

        foreach ($rawRows as $rawRow) {
            $input = $rawRow['values'];
            $data = [];
            foreach (self::ALLOWED_HEADERS as $field) {
                $data[$field] = trim((string) ($input[$field] ?? ''));
            }
            $data['employee_id'] = preg_replace('/\s+/', '', $data['employee_id']);
            $data['email'] = strtolower($data['email']);
            $data['employment_type'] = strtolower(str_replace([' ', '-'], '_', $data['employment_type']));
            $departmentMatches = $departments->get(strtolower($data['department_code']), collect());
            $department = $departmentMatches->count() === 1 ? $departmentMatches->first() : null;
            $errors = [];

            foreach (['employee_id', 'first_name', 'last_name', 'email', 'phone_number', 'department_code', 'employment_type'] as $required) {
                if ($data[$required] === '') {
                    $errors[] = "{$required} is required.";
                }
            }
            foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $nameField) {
                if ($data[$nameField] !== '' && ! preg_match("/^[\\p{L}\\s\\-'\\.]+$/u", $data[$nameField])) {
                    $errors[] = "{$nameField} contains unsupported characters.";
                }
                if (in_array($nameField, ['first_name', 'middle_name', 'last_name'], true) && strlen($data[$nameField]) > 100) {
                    $errors[] = "{$nameField} must be 100 characters or fewer.";
                }
            }
            $fullName = trim(implode(' ', array_filter([
                $data['first_name'], $data['middle_name'], $data['last_name'], $data['suffix'],
            ])));
            if (strlen($fullName) > 150) {
                $errors[] = 'The combined name must be 150 characters or fewer.';
            }
            if (strlen($data['employee_id']) > 50) {
                $errors[] = 'employee_id must be 50 characters or fewer.';
            }
            if ($data['employee_id'] !== '' && ! preg_match('/^[\p{L}\p{N}-]+$/u', $data['employee_id'])) {
                $errors[] = 'employee_id may contain only letters, numbers, and hyphens.';
            }
            if ($data['suffix'] !== '' && strlen($data['suffix']) > 10) {
                $errors[] = 'suffix must be 10 characters or fewer.';
            }
            if ($data['rank'] !== '' && strlen($data['rank']) > 100) {
                $errors[] = 'rank must be 100 characters or fewer.';
            }
            if ($data['email'] !== '' && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'email is not a valid email address.';
            }
            if (strlen($data['email']) > 255) {
                $errors[] = 'email must be 255 characters or fewer.';
            }
            if ($data['phone_number'] !== '' && ! preg_match('/^\+63\d{9,10}$/', $data['phone_number'])) {
                $errors[] = 'phone_number must be a Philippine number starting with +63, for example +639171234567.';
            }
            if (strlen($data['phone_number']) > 20) {
                $errors[] = 'phone_number must be 20 characters or fewer.';
            }
            if ($data['employment_type'] !== '' && ! in_array($data['employment_type'], ['full_time', 'part_time'], true)) {
                $errors[] = 'employment_type must be full_time or part_time.';
            }
            if ($data['department_code'] !== '' && ! $department) {
                $errors[] = $departmentMatches->count() > 1
                    ? 'department_code matches multiple departments; use a unique department code.'
                    : 'department_code does not match a department in Skedyul.';
            }

            $employeeKey = strtolower($data['employee_id']);
            $emailKey = strtolower($data['email']);
            if ($employeeKey !== '' && isset($knownEmployeeIds[$employeeKey])) {
                $errors[] = 'employee_id already exists in Skedyul.';
            }
            if ($employeeKey !== '' && isset($seenEmployeeIds[$employeeKey])) {
                $errors[] = 'employee_id is duplicated in this CSV.';
            }
            if ($emailKey !== '' && isset($knownEmails[$emailKey])) {
                $errors[] = 'email already belongs to a Skedyul account.';
            }
            if ($emailKey !== '' && isset($seenEmails[$emailKey])) {
                $errors[] = 'email is duplicated in this CSV.';
            }
            if ($employeeKey !== '') {
                $seenEmployeeIds[$employeeKey] = true;
            }
            if ($emailKey !== '') {
                $seenEmails[$emailKey] = true;
            }

            $rows[] = [
                'line' => $rawRow['line'],
                'data' => $data,
                'department_id' => $department?->dept_id,
                'college_id' => $department?->dept_college_id,
                'errors' => $errors,
                'ready' => $errors === [],
            ];
        }

        $preview = [
            'id' => (string) Str::uuid(),
            'college_id' => $collegeId,
            'file_name' => $this->safeOriginalFileName($request->file('faculty_csv')->getClientOriginalName()),
            'rows' => $rows,
            'created_at' => now()->timestamp,
        ];
        session()->put('dean_faculty_csv_preview', $preview);
        session()->forget(['dean_faculty_csv_summary', 'dean_faculty_csv_credentials', 'dean_faculty_csv_errors']);

        $readyCount = count(array_filter($rows, fn ($row) => $row['ready']));
        AuditActivityLogger::record(
            $request->user(),
            'Previewed faculty CSV',
            'faculty',
            'File: ' . $preview['file_name'] . '; rows: ' . count($rows) . '; ready: ' . $readyCount . '; with issues: ' . (count($rows) - $readyCount) . '.',
            $request->ip(),
            $preview['id']
        );

        return redirect()->route('dean.faculty-import');
    }

    public function commit(Request $request)
    {
        $collegeId = $this->collegeId();
        $request->validate(['preview_id' => ['required', 'uuid']]);
        $preview = session('dean_faculty_csv_preview');
        abort_unless(is_array($preview) && hash_equals((string) ($preview['id'] ?? ''), (string) $request->input('preview_id')), 404);
        abort_unless((string) ($preview['college_id'] ?? '') === $collegeId, 403, 'This import preview belongs to another college.');
        abort_if(now()->timestamp - (int) ($preview['created_at'] ?? 0) > 1800, 419, 'The import preview expired. Upload the CSV again.');

        $readyRows = array_values(array_filter($preview['rows'] ?? [], fn ($row) => ! empty($row['ready'])));
        if (! $readyRows) {
            return back()->withErrors(['faculty_csv' => 'There are no valid rows to import. Correct the CSV and upload it again.']);
        }

        $credentials = [];
        try {
            DB::transaction(function () use ($readyRows, &$credentials): void {
                foreach ($readyRows as $row) {
                    $data = $row['data'];
                    // Start with a letter so the one-time CSV credential value is spreadsheet-safe.
                    $temporaryPassword = 'F' . Str::random(23);
                    $user = User::create([
                        'usr_id' => (string) Str::uuid(),
                        'usr_name' => trim(implode(' ', array_filter([
                            $data['first_name'], $data['middle_name'], $data['last_name'], $data['suffix'],
                        ]))),
                        'usr_first_name' => $data['first_name'],
                        'usr_middle_name' => $data['middle_name'] ?: null,
                        'usr_last_name' => $data['last_name'],
                        'usr_suffix' => $data['suffix'] ?: null,
                        'usr_email' => $data['email'],
                        'usr_password_hash' => Hash::make($temporaryPassword),
                        'usr_role' => 'faculty',
                        'usr_is_active' => true,
                    ]);

                    Faculty::create([
                        'fac_usr_id' => $user->usr_id,
                        'fac_college_id' => $row['college_id'],
                        'fac_dept_id' => $row['department_id'],
                        'fac_first_name' => $data['first_name'],
                        'fac_middle_name' => $data['middle_name'] ?: null,
                        'fac_last_name' => $data['last_name'],
                        'fac_suffix' => $data['suffix'] ?: null,
                        'fac_employee_id' => $data['employee_id'],
                        'fac_phone_number' => $data['phone_number'],
                        'fac_employment_type' => $data['employment_type'],
                        'fac_rank' => $data['rank'] ?: null,
                    ]);

                    $credentials[] = [
                        'employee_id' => $data['employee_id'],
                        'name' => trim(implode(' ', array_filter([
                            $data['first_name'], $data['middle_name'], $data['last_name'], $data['suffix'],
                        ]))),
                        'email' => $data['email'],
                        'temporary_password' => $temporaryPassword,
                    ];
                }
            });
        } catch (Throwable $exception) {
            report($exception);
            AuditActivityLogger::record(
                $request->user(),
                'Faculty CSV import failed',
                'faculty',
                'File: ' . ($preview['file_name'] ?? 'faculty CSV') . '; valid rows: ' . count($readyRows) . '; no accounts were created because the database transaction failed.',
                $request->ip(),
                $preview['id']
            );
            return back()->withErrors(['faculty_csv' => 'Import was not completed. No faculty accounts were saved. Check for duplicate email or employee IDs, then try again.']);
        }

        $emailSentCount = 0;
        $emailFailures = [];
        foreach ($credentials as $credential) {
            try {
                Mail::to($credential['email'])->send(new FacultyTemporaryPasswordMail(
                    name: $credential['name'],
                    email: $credential['email'],
                    temporaryPassword: $credential['temporary_password'],
                    loginUrl: route('login'),
                ));
                $emailSentCount++;
            } catch (Throwable $exception) {
                report($exception);
                $emailFailures[] = $credential;
            }
        }

        $skippedCount = count($preview['rows'] ?? []) - count($credentials);
        AuditActivityLogger::record(
            $request->user(),
            'Imported faculty CSV',
            'faculty',
            'File: ' . ($preview['file_name'] ?? 'faculty CSV') . '; rows: ' . count($preview['rows'] ?? []) . '; imported: ' . count($credentials) . '; skipped: ' . $skippedCount . '; emails sent: ' . $emailSentCount . '; emails failed: ' . count($emailFailures) . '.',
            $request->ip(),
            $preview['id']
        );

        session()->put('dean_faculty_csv_summary', [
            'imported' => count($credentials),
            'skipped' => $skippedCount,
            'emails_sent' => $emailSentCount,
            'emails_failed' => count($emailFailures),
        ]);
        if ($emailFailures) {
            session()->put('dean_faculty_csv_credentials', $emailFailures);
        } else {
            session()->forget('dean_faculty_csv_credentials');
        }
        session()->put('dean_faculty_csv_errors', array_values(array_filter(
            $preview['rows'] ?? [],
            fn ($row) => empty($row['ready'])
        )));
        session()->forget('dean_faculty_csv_preview');

        return redirect()->route('dean.faculty-import');
    }

    public function credentials()
    {
        $credentials = session('dean_faculty_csv_credentials');
        abort_unless(is_array($credentials) && $credentials !== [], 404);
        session()->forget('dean_faculty_csv_credentials');

        return response()->streamDownload(function () use ($credentials): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['employee_id', 'name', 'email', 'temporary_password']);
            foreach ($credentials as $credential) {
                fputcsv($output, [
                    $this->safeSpreadsheetValue($credential['employee_id']),
                    $this->safeSpreadsheetValue($credential['name']),
                    $this->safeSpreadsheetValue($credential['email']),
                    $credential['temporary_password'],
                ]);
            }
            fclose($output);
        }, 'faculty-email-failures.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function errors()
    {
        $rows = session('dean_faculty_csv_errors');
        abort_unless(is_array($rows) && $rows !== [], 404);
        session()->forget('dean_faculty_csv_errors');

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['csv_row', 'employee_id', 'email', 'issues']);
            foreach ($rows as $row) {
                fputcsv($output, [
                    $row['line'],
                    $this->safeSpreadsheetValue($row['data']['employee_id'] ?? ''),
                    $this->safeSpreadsheetValue($row['data']['email'] ?? ''),
                    implode(' ', $row['errors'] ?? []),
                ]);
            }
            fclose($output);
        }, 'faculty-import-row-errors.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeSpreadsheetValue(string $value): string
    {
        return preg_match('/^[=+@\\-\\t\\r]/', $value) ? "'" . $value : $value;
    }

    private function safeOriginalFileName(string $fileName): string
    {
        $fileName = basename(str_replace('\\', '/', $fileName));
        $fileName = preg_replace('/[\\x00-\\x1F\\x7F]/u', '', $fileName) ?? '';
        return mb_substr($fileName !== '' ? $fileName : 'faculty.csv', 0, 120);
    }

    public function cancel()
    {
        session()->forget(['dean_faculty_csv_preview', 'dean_faculty_csv_credentials', 'dean_faculty_csv_summary', 'dean_faculty_csv_errors']);
        return redirect()->route('dean.faculty-import');
    }
}

