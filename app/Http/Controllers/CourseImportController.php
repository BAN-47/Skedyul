<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseReference;
use App\Models\Dean;
use App\Models\Dept_Chair;
use App\Models\Departments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class CourseImportController extends Controller
{
    private const REQUIRED_HEADERS = [
        'course_code', 'course_name', 'course_units', 'lecture_hours', 'lab_hours', 'total_hours', 'year_level', 'semester',
    ];

    private const OPTIONAL_HEADERS = ['owner_college_code', 'owner_department_code'];
    private const LEGACY_HOUR_HEADERS = ['lecture_units', 'lab_units'];

    private const MAX_ROWS = 1000;

    /** Return the dean-selected program or the signed-in chair's assigned program. */
    private function authorizedTargetDepartment(?string $requestedProgramId): Departments
    {
        $role = strtolower((string) (Auth::user()?->usr_role ?? ''));
        if ($role === 'dean') {
            $dean = Dean::query()->where('dean_usr_id', Auth::id())->firstOrFail();
            abort_unless($dean->dean_college_id, 403, 'Your dean account is not assigned to a college.');
            abort_unless($requestedProgramId, 422, 'Select a program before importing courses.');

            return Departments::query()
                ->where('dept_id', $requestedProgramId)
                ->where('dept_college_id', $dean->dean_college_id)
                ->firstOrFail();
        }

        abort_unless($role === 'department_chair', 403);
        $chair = Dept_Chair::query()->where('dc_usr_id', Auth::id())->firstOrFail();
        $programId = (string) ($chair->dc_dept_id ?? $chair->dc_prog_id ?? '');
        abort_unless($chair->dc_college_id && $programId, 403, 'Your chair account is not assigned to a department.');
        abort_unless(!$requestedProgramId || (string) $requestedProgramId === $programId, 403, 'A chair can import courses only for their assigned department.');

        return Departments::query()
            ->where('dept_id', $programId)
            ->where('dept_college_id', $chair->dc_college_id)
            ->firstOrFail();
    }

    private function previewCacheKey(string $previewId): string
    {
        return 'course_import_preview:' . $previewId;
    }

    private function returnToCourses(Departments $department, ?string $previewId = null): RedirectResponse
    {
        $parameters = [];
        if (strtolower((string) (Auth::user()?->usr_role ?? '')) !== 'department_chair') {
            $parameters['program_id'] = $department->dept_id;
        }
        if ($previewId) {
            $parameters['course_import_preview'] = $previewId;
        }

        return strtolower((string) (Auth::user()?->usr_role ?? '')) === 'department_chair'
            ? redirect()->route('chair.subjects', $parameters)
            : redirect()->route('dean.courses', $parameters);
    }

    public function template(string $format)
    {
        $format = strtolower($format);
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);

        if ($format === 'csv') {
            $path = resource_path('templates/course_import/Course_Import_Template.csv');
            abort_unless(is_file($path), 404, 'The course import template is not available.');

            return response()->download($path);
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Courses');
        $headers = [
            'course_code', 'course_name', 'course_units', 'lecture_hours', 'lab_hours', 'total_hours',
            'owner_college_code', 'owner_department_code', 'year_level', 'semester',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:J1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A1:J1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1D4ED8');
        $sheet->getStyle('A1:J1')->getAlignment()->setWrapText(true);
        foreach (['A' => 20, 'B' => 48, 'C' => 14, 'D' => 16, 'E' => 16, 'F' => 16, 'G' => 22, 'H' => 24, 'I' => 14, 'J' => 14] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:J1');

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'Course_Import_Template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $diagnosticId = (string) Str::uuid();
        Log::info('Course import preview request received.', [
            'diagnostic_id' => $diagnosticId,
            'user_id' => Auth::id(),
            'role' => Auth::user()?->usr_role,
            'path' => $request->path(),
            'ip' => $request->ip(),
        ]);
        try {
            $request->validate([
                'program_id' => ['required', 'uuid', 'exists:department,dept_id'],
                'course_file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
            ]);
        } catch (ValidationException $exception) {
            Log::warning('Course import preview validation failed.', [
                'diagnostic_id' => $diagnosticId,
                'user_id' => Auth::id(),
                'errors' => $exception->errors(),
            ]);

            return back()->withErrors($exception->errors())->withInput($request->except('course_file'));
        }

        $targetDepartment = $this->authorizedTargetDepartment($request->input('program_id'));

        try {
            $inputRows = $this->readRows($request->file('course_file')->getRealPath(), $request->file('course_file')->getClientOriginalExtension());
        } catch (\InvalidArgumentException $exception) {
            Log::warning('Course import preview file was rejected.', [
                'diagnostic_id' => $diagnosticId,
                'user_id' => Auth::id(),
                'program_id' => $targetDepartment->dept_id,
                'file_name' => $request->file('course_file')->getClientOriginalName(),
                'file_size' => $request->file('course_file')->getSize(),
                'reason' => $exception->getMessage(),
            ]);

            return back()->withErrors(['course_file' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            Log::error('Course import preview file read failed.', [
                'diagnostic_id' => $diagnosticId,
                'user_id' => Auth::id(),
                'program_id' => $targetDepartment->dept_id,
                'file_name' => $request->file('course_file')->getClientOriginalName(),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return back()->withErrors(['course_file' => "The file could not be read. Reference: {$diagnosticId}. Check the Laravel Cloud application log for details."]);
        }

        if (!$inputRows) {
            Log::warning('Course import preview had no data rows.', [
                'diagnostic_id' => $diagnosticId,
                'user_id' => Auth::id(),
                'program_id' => $targetDepartment->dept_id,
            ]);

            return back()->withErrors(['course_file' => 'The file has a header row but no course records.']);
        }

        try {
            $previewRows = $this->classifyRows($inputRows, $targetDepartment);
        } catch (Throwable $exception) {
            Log::error('Course import preview classification failed.', [
                'diagnostic_id' => $diagnosticId,
                'user_id' => Auth::id(),
                'program_id' => $targetDepartment->dept_id,
                'rows' => count($inputRows),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return back()->withErrors(['course_file' => "The course rows could not be checked. Reference: {$diagnosticId}. Check the Laravel Cloud application log for details."]);
        }
        $preview = [
            'id' => (string) Str::uuid(),
            'user_id' => (string) Auth::id(),
            'college_id' => (string) $targetDepartment->dept_college_id,
            'program_id' => (string) $targetDepartment->dept_id,
            'program_name' => (string) $targetDepartment->dept_name,
            'file_name' => mb_substr($request->file('course_file')->getClientOriginalName(), 0, 120),
            'created_at' => now()->timestamp,
            'rows' => $previewRows,
            'counts' => [
                'new' => count(array_filter($previewRows, fn ($row) => $row['operation'] === 'create_course')),
                'linked' => count(array_filter($previewRows, fn ($row) => $row['operation'] === 'create_reference')),
                'duplicates' => count(array_filter($previewRows, fn ($row) => $row['status'] === 'duplicate')),
                'invalid' => count(array_filter($previewRows, fn ($row) => $row['status'] === 'invalid')),
            ],
        ];

        try {
            Cache::store('database')->put($this->previewCacheKey($preview['id']), $preview, now()->addMinutes(30));
        } catch (Throwable $exception) {
            Log::error('Course import preview could not be saved to shared cache.', [
                'diagnostic_id' => $diagnosticId,
                'user_id' => Auth::id(),
                'program_id' => $targetDepartment->dept_id,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return back()->withErrors(['course_file' => "The preview could not be saved. Reference: {$diagnosticId}. Check that the production cache table is migrated, then try again."])->withInput($request->except('course_file'));
        }
        Log::info('Course import preview generated.', [
            'diagnostic_id' => $diagnosticId,
            'user_id' => Auth::id(),
            'program_id' => $targetDepartment->dept_id,
            'row_count' => count($previewRows),
            'counts' => $preview['counts'],
        ]);

        return $this->returnToCourses($targetDepartment, $preview['id'])->with('course_import_preview_ready', true);
    }

    public function commit(Request $request): RedirectResponse
    {
        $request->validate(['preview_id' => ['required', 'uuid']]);
        $previewId = (string) $request->input('preview_id');
        $preview = Cache::store('database')->get($this->previewCacheKey($previewId));

        abort_unless(is_array($preview) && hash_equals((string) ($preview['id'] ?? ''), $previewId), 404);
        abort_unless((string) ($preview['user_id'] ?? '') === (string) Auth::id(), 403, 'This preview belongs to another account.');
        $targetDepartment = $this->authorizedTargetDepartment((string) ($preview['program_id'] ?? ''));
        abort_unless((string) ($preview['college_id'] ?? '') === (string) $targetDepartment->dept_college_id, 403, 'This preview belongs to another college.');
        abort_if(now()->timestamp - (int) ($preview['created_at'] ?? 0) > 1800, 419, 'This preview expired. Upload the file again.');

        $counts = ['added' => 0, 'linked' => 0, 'skipped' => 0];
        try {
            DB::transaction(function () use ($preview, $targetDepartment, &$counts): void {
                // Serialize imports for this target program so two previews cannot add the same course together.
                Departments::query()->where('dept_id', $targetDepartment->dept_id)->lockForUpdate()->firstOrFail();

                foreach ($preview['rows'] as $row) {
                    if (empty($row['ready'])) {
                        $counts['skipped']++;
                        continue;
                    }

                    $data = $row['data'];
                    if ($row['operation'] === 'create_course') {
                        $alreadyExists = Course::query()
                            ->where('course_dept_id', $targetDepartment->dept_id)
                            ->whereRaw('LOWER(course_code) = ?', [mb_strtolower($data['course_code'])])
                            ->exists();

                        if ($alreadyExists) {
                            $counts['skipped']++;
                            continue;
                        }

                        Course::create([
                            'course_college_id' => $targetDepartment->dept_college_id,
                            'course_dept_id' => $targetDepartment->dept_id,
                            'course_code' => $data['course_code'],
                            'course_name' => $data['course_name'],
                            'course_units' => $data['course_units'],
                            'course_lecture_hours' => $data['lecture_hours'],
                            'course_lab_hours' => $data['lab_hours'],
                            'course_year_level' => $data['year_level'],
                            'course_semester' => $data['semester'],
                            'course_is_active' => true,
                        ]);
                        $counts['added']++;
                        continue;
                    }

                    $course = Course::query()
                        ->where('course_id', $data['course_id'])
                        ->where('course_dept_id', $data['owner_department_id'])
                        ->where('course_college_id', $data['owner_college_id'])
                        ->where(fn ($query) => $query->where('course_is_active', true)->orWhereNull('course_is_active'))
                        ->lockForUpdate()
                        ->first();

                    if (
                        !$course
                        || !$this->courseDetailsMatch($course, $data)
                        || $this->referenceExists($course->course_id, $targetDepartment->dept_id, $data['year_level'], $data['semester'])
                    ) {
                        $counts['skipped']++;
                        continue;
                    }

                    CourseReference::create([
                        'id' => (string) Str::uuid(),
                        'course_id' => $course->course_id,
                        'dept_id' => $targetDepartment->dept_id,
                        'year_level' => $data['year_level'],
                        'semester' => $data['semester'],
                    ]);
                    $counts['linked']++;
                }
            });
        } catch (Throwable $exception) {
            report($exception);

            return $this->returnToCourses($targetDepartment, $previewId)
                ->with('error', 'Nothing was imported because the database could not save the whole import. Please review the file and try again.');
        }

        Cache::store('database')->forget($this->previewCacheKey($previewId));

        return $this->returnToCourses($targetDepartment)
            ->with('success', "Course import finished: {$counts['added']} added, {$counts['linked']} linked, {$counts['skipped']} skipped.");
    }

    public function cancel(Request $request): RedirectResponse
    {
        $previewId = $request->input('preview_id');
        $preview = is_string($previewId) && \Illuminate\Support\Str::isUuid($previewId)
            ? Cache::store('database')->get($this->previewCacheKey($previewId))
            : null;
        if (!is_array($preview) || empty($preview['program_id'])) {
            return strtolower((string) (Auth::user()?->usr_role ?? '')) === 'department_chair'
                ? redirect()->route('chair.subjects')
                : redirect()->route('dean.courses');
        }

        abort_unless((string) ($preview['user_id'] ?? '') === (string) Auth::id(), 403, 'This preview belongs to another account.');
        $targetDepartment = $this->authorizedTargetDepartment((string) $preview['program_id']);
        Cache::store('database')->forget($this->previewCacheKey($previewId));

        return $this->returnToCourses($targetDepartment);
    }

    /** Read the first sheet or first CSV table and turn it into keyed rows. */
    private function readRows(string $path, string $extension): array
    {
        $extension = strtolower($extension);
        $records = [];

        if ($extension === 'csv' || $extension === 'txt') {
            $handle = fopen($path, 'r');
            if ($handle === false) {
                throw new \InvalidArgumentException('The CSV file could not be opened.');
            }

            try {
                $headers = fgetcsv($handle, null, ',', '"', '\\');
                if (!is_array($headers)) {
                    throw new \InvalidArgumentException('The CSV file is empty.');
                }
                $headers = $this->normalizeHeaders($headers);
                $this->validateHeaders($headers);
                $line = 1;
                while (($values = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
                    $line++;
                    if ($this->isBlankRow($values)) {
                        continue;
                    }
                    if (count($values) > count($headers) && $this->hasValues(array_slice($values, count($headers)))) {
                        throw new \InvalidArgumentException("Row {$line} contains values beyond the template columns.");
                    }
                    if (count($records) >= self::MAX_ROWS) {
                        throw new \InvalidArgumentException('The file exceeds the 1,000-course limit. Split it into smaller files.');
                    }
                    $records[] = ['line' => $line, 'values' => $this->combineRow($headers, $values)];
                }
            } finally {
                fclose($handle);
            }

            return $records;
        }

        if ($extension !== 'xlsx') {
            throw new \InvalidArgumentException('Upload a CSV or XLSX file.');
        }

        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($path);
        try {
            $sheet = $spreadsheet->getSheet(0);
            if ($sheet->getHighestDataRow() > self::MAX_ROWS + 1) {
                throw new \InvalidArgumentException('The file exceeds the 1,000-course limit. Split it into smaller files.');
            }
            $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
            if ($highestColumnIndex > 12) {
                throw new \InvalidArgumentException('The Courses sheet has extra columns. Use the supplied template headers.');
            }

            $headers = $this->normalizeHeaders($sheet->rangeToArray('A1:' . $sheet->getHighestDataColumn() . '1', null, false, false, false)[0] ?? []);
            $this->validateHeaders($headers);
            $lastDataRow = $sheet->getHighestDataRow();
            foreach ($lastDataRow >= 2 ? $sheet->getRowIterator(2, $lastDataRow) : [] as $row) {
                $rowNumber = $row->getRowIndex();
                $values = [];
                foreach (range(1, count($headers)) as $column) {
                    $cell = $sheet->getCell([$column, $rowNumber]);
                    if ($cell->isFormula()) {
                        throw new \InvalidArgumentException("Row {$rowNumber} contains a formula. Enter plain values in the import sheet.");
                    }
                    $values[] = $cell->getValue();
                }
                for ($column = count($headers) + 1; $column <= $highestColumnIndex; $column++) {
                    if (trim((string) $sheet->getCell([$column, $rowNumber])->getValue()) !== '') {
                        throw new \InvalidArgumentException("Row {$rowNumber} contains values beyond the template columns.");
                    }
                }
                if ($this->isBlankRow($values)) {
                    continue;
                }
                $records[] = ['line' => $rowNumber, 'values' => $this->combineRow($headers, $values)];
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return $records;
    }

    private function normalizeHeaders(array $headers): array
    {
        return array_map(function ($header): string {
            $header = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header);
            return strtolower(trim($header));
        }, $headers);
    }

    private function validateHeaders(array $headers): void
    {
        if (!$headers || count($headers) !== count(array_unique($headers))) {
            throw new \InvalidArgumentException('The file is missing its headers or contains duplicate column names.');
        }
        $baseHeaders = ['course_code', 'course_name', 'course_units', 'year_level', 'semester'];
        $missing = array_diff($baseHeaders, $headers);
        $hasNewHours = count(array_intersect(['lecture_hours', 'lab_hours', 'total_hours'], $headers)) > 0;
        $hasLegacyHours = count(array_intersect(self::LEGACY_HOUR_HEADERS, $headers)) > 0;
        $hourHeadersMissing = [];
        if ($hasNewHours) {
            $hourHeadersMissing = array_diff(['lecture_hours', 'lab_hours', 'total_hours'], $headers);
            if ($hasLegacyHours) {
                $hourHeadersMissing[] = 'do not mix legacy lecture_units/lab_units with hour columns';
            }
        } elseif ($hasLegacyHours) {
            $hourHeadersMissing = array_diff(self::LEGACY_HOUR_HEADERS, $headers);
        } else {
            $hourHeadersMissing = ['lecture_hours, lab_hours, total_hours'];
        }
        $allowedHeaders = [...$baseHeaders, ...self::REQUIRED_HEADERS, ...self::LEGACY_HOUR_HEADERS, ...self::OPTIONAL_HEADERS];
        $unknown = array_diff($headers, $allowedHeaders);
        if ($missing || $hourHeadersMissing || $unknown) {
            $message = [];
            if ($missing) {
                $message[] = 'Missing columns: ' . implode(', ', $missing) . '.';
            }
            if ($hourHeadersMissing) {
                $message[] = 'Use lecture_hours, lab_hours, and total_hours, or include both legacy lecture_units and lab_units.';
            }
            if ($unknown) {
                $message[] = 'Unknown columns: ' . implode(', ', $unknown) . '. Use the supplied template headers.';
            }
            throw new \InvalidArgumentException(implode(' ', $message));
        }
        if (in_array('owner_college_code', $headers, true) !== in_array('owner_department_code', $headers, true)) {
            throw new \InvalidArgumentException('Include both owner_college_code and owner_department_code columns, or leave both out.');
        }
    }

    private function combineRow(array $headers, array $values): array
    {
        $values = array_slice(array_pad($values, count($headers), ''), 0, count($headers));
        return array_combine($headers, array_map(fn ($value) => is_scalar($value) ? trim((string) $value) : '', $values));
    }

    private function isBlankRow(array $values): bool
    {
        return count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0;
    }

    private function hasValues(array $values): bool
    {
        return count(array_filter($values, fn ($value) => trim((string) $value) !== '')) > 0;
    }

    /** Classify each spreadsheet row without writing anything to the database. */
    private function classifyRows(array $inputRows, Departments $targetDepartment): array
    {
        $normalized = [];
        foreach ($inputRows as $input) {
            $values = $input['values'];
            $normalized[] = [
                'line' => $input['line'],
                'data' => [
                    'course_code' => trim((string) ($values['course_code'] ?? '')),
                    'course_name' => trim((string) ($values['course_name'] ?? '')),
                    'course_units' => trim((string) ($values['course_units'] ?? '')),
                    'lecture_hours' => trim((string) ($values['lecture_hours'] ?? $values['lecture_units'] ?? '')),
                    'lab_hours' => trim((string) ($values['lab_hours'] ?? $values['lab_units'] ?? '')),
                    'total_hours' => trim((string) ($values['total_hours'] ?? '')),
                    'legacy_hours' => array_key_exists('lecture_units', $values),
                    'owner_college_code' => strtoupper(trim((string) ($values['owner_college_code'] ?? ''))),
                    'owner_department_code' => strtoupper(trim((string) ($values['owner_department_code'] ?? ''))),
                    'year_level' => trim((string) ($values['year_level'] ?? '')),
                    'semester' => trim((string) ($values['semester'] ?? '')),
                ],
            ];
        }

        // Course codes are entered inconsistently in legacy data (for example,
        // "PATHFit 1" versus "PATHFit1"). Ignore whitespace for matching while
        // keeping titles and unit details as additional safeguards.
        $codes = array_values(array_unique(array_filter(array_map(fn ($row) => $this->normalizeCourseCode($row['data']['course_code']), $normalized))));
        $courseMap = Course::query()
            ->whereIn(DB::raw("LOWER(REPLACE(course_code, ' ', ''))"), $codes)
            ->get(['course_id', 'course_college_id', 'course_dept_id', 'course_code', 'course_name', 'course_units', 'course_lecture_hours', 'course_lab_hours', 'course_is_active'])
            ->groupBy(fn (Course $course) => $this->normalizeCourseCode((string) $course->course_code));

        $departments = DB::table('department')
            ->join('college', 'department.dept_college_id', '=', 'college.college_id')
            ->get(['department.dept_id', 'department.dept_code', 'department.dept_college_id', 'college.college_code'])
            ->groupBy(fn ($department) => strtoupper(trim((string) $department->college_code)) . '|' . strtoupper(trim((string) $department->dept_code)));

        $referenceKeys = CourseReference::query()
            ->where('dept_id', $targetDepartment->dept_id)
            ->get(['course_id', 'year_level', 'semester'])
            ->mapWithKeys(fn (CourseReference $reference) => [$this->referenceKey($reference->course_id, $reference->year_level, $reference->semester) => true])
            ->all();

        $seen = [];
        $rows = [];
        foreach ($normalized as $row) {
            $data = $row['data'];
            if ($data['legacy_hours']) {
                $data['lab_hours'] = $data['lab_hours'] === '' ? '0' : (string) ((float) $data['lab_hours'] * 3);
            }
            $errors = $this->validateCourseRow($data);
            $codeKey = $this->normalizeCourseCode($data['course_code']);
            $candidates = $courseMap->get($codeKey, collect());
            $operation = null;

            if (!$errors) {
                $targetCourse = $candidates->first(fn (Course $course) => (string) $course->course_dept_id === (string) $targetDepartment->dept_id);
                if ($targetCourse) {
                    $status = 'duplicate';
                    $message = $this->isActiveCourse($targetCourse)
                        ? 'This course code already belongs to the selected department. No changes will be made.'
                        : 'This course code already exists as an inactive course. Reactivate or review that course before importing.';
                } elseif ($data['owner_college_code'] !== '' || $data['owner_department_code'] !== '') {
                    $ownerMatches = $departments->get($data['owner_college_code'] . '|' . $data['owner_department_code'], collect());
                    if ($data['owner_college_code'] === '' || $data['owner_department_code'] === '' || $ownerMatches->count() !== 1) {
                        $errors[] = 'The owner college and department codes must identify exactly one existing department.';
                    } else {
                        $owner = $ownerMatches->first();
                        if ((string) $owner->dept_id === (string) $targetDepartment->dept_id) {
                            $errors[] = 'Leave the owner columns blank when the selected department owns the course.';
                        } else {
                            $course = $candidates->first(fn (Course $candidate) => (string) $candidate->course_dept_id === (string) $owner->dept_id);
                            if (!$course || (string) $course->course_college_id !== (string) $owner->dept_college_id) {
                                $errors[] = 'No existing course with this code was found in the stated owner department. External courses must already exist there.';
                            } elseif (!$this->isActiveCourse($course)) {
                                $errors[] = 'The matching course is inactive in its owner department and cannot be linked.';
                            } elseif (!$this->courseDetailsMatch($course, $data)) {
                                $errors[] = 'The code exists in the owner department, but its title, units, lecture hours, or lab hours do not match. Check the spreadsheet against the owner course.';
                            } elseif (isset($referenceKeys[$this->referenceKey($course->course_id, $data['year_level'], $data['semester'])])) {
                                $status = 'duplicate';
                                $message = 'This course is already linked to the selected department for this year and semester.';
                            } else {
                                $operation = 'create_reference';
                                $data['course_id'] = (string) $course->course_id;
                                $data['owner_department_id'] = (string) $owner->dept_id;
                                $data['owner_college_id'] = (string) $owner->dept_college_id;
                                $status = 'ready';
                                $message = 'Will link the existing course. No new course record will be created.';
                                $referenceKeys[$this->referenceKey($course->course_id, $data['year_level'], $data['semester'])] = true;
                            }
                        }
                    }
                } elseif ($candidates->isNotEmpty()) {
                    $matching = $candidates->filter(fn (Course $candidate) => $this->isActiveCourse($candidate) && $this->courseDetailsMatch($candidate, $data));
                    if ($matching->count() === 1 && (string) $matching->first()->course_dept_id !== (string) $targetDepartment->dept_id) {
                        $course = $matching->first();
                        if (isset($referenceKeys[$this->referenceKey($course->course_id, $data['year_level'], $data['semester'])])) {
                            $status = 'duplicate';
                            $message = 'This course is already linked to the selected department for this year and semester.';
                        } else {
                            $operation = 'create_reference';
                            $owner = $departments->flatten()->first(fn ($department) => (string) $department->dept_id === (string) $course->course_dept_id);
                            $data['course_id'] = (string) $course->course_id;
                            $data['owner_department_id'] = (string) $course->course_dept_id;
                            if ($owner) {
                                $data['owner_college_id'] = (string) $owner->dept_college_id;
                                $data['owner_college_code'] = strtoupper(trim((string) $owner->college_code));
                                $data['owner_department_code'] = strtoupper(trim((string) $owner->dept_code));
                            }
                            $status = 'ready';
                            $message = 'One exact existing course matched. It will be linked without creating a duplicate.';
                            $referenceKeys[$this->referenceKey($course->course_id, $data['year_level'], $data['semester'])] = true;
                        }
                    } else {
                        if ($matching->isEmpty()) {
                            // A code reused for a different subject is not a shared-course
                            // match. Keep it owned by the selected department instead of
                            // forcing the user to link it to an unrelated title.
                            $operation = 'create_course';
                            $status = 'ready';
                            $message = 'The code exists elsewhere, but the course details differ. It will be added as a separate course for the selected department.';
                        } else {
                            $errors[] = 'More than one matching course exists in other departments. Add the exact owner college and department codes to choose which one to link.';
                        }
                    }
                } else {
                    $operation = 'create_course';
                    $status = 'ready';
                    $message = 'Will add a new course owned by the selected department.';
                }
            }

            if ($errors) {
                $status = 'invalid';
                $message = implode(' ', $errors);
            }

            if ($status === 'ready') {
                $duplicateKey = $operation === 'create_course'
                    ? 'course|' . $codeKey
                    : 'reference|' . $data['course_id'] . '|' . $data['year_level'] . '|' . $data['semester'];
                if (isset($seen[$duplicateKey])) {
                    $status = 'duplicate';
                    $operation = null;
                    $message = 'This course appears more than once in the import file.';
                } else {
                    $seen[$duplicateKey] = true;
                }
            }

            $rows[] = [
                'line' => $row['line'],
                'data' => $data,
                'status' => $status,
                'operation' => $operation,
                'ready' => $status === 'ready',
                'message' => $message,
            ];
        }

        return $rows;
    }

    private function validateCourseRow(array &$data): array
    {
        $errors = [];
        foreach (['course_code', 'course_name', 'course_units', 'year_level', 'semester'] as $field) {
            if ($data[$field] === '') {
                $errors[] = str_replace('_', ' ', $field) . ' is required.';
            }
        }

        // A blank lecture or lab value means the course has zero hours for that type.
        // Keep zero valid because many curriculum rows are lecture-only or lab-only.
        foreach (['lecture_hours', 'lab_hours'] as $field) {
            if ($data[$field] === '') {
                $data[$field] = '0';
            }
        }
        if (strlen($data['course_code']) > 20) $errors[] = 'course_code must be 20 characters or fewer.';
        if ($data['course_name'] !== '' && mb_strlen($data['course_name']) > 150) $errors[] = 'course_name must be 150 characters or fewer.';

        foreach (['course_units', 'lecture_hours', 'lab_hours'] as $field) {
            if ($data[$field] !== '' && !is_numeric($data[$field])) {
                $errors[] = str_replace('_', ' ', $field) . ' must be a number.';
            } elseif ($data[$field] !== '' && (float) $data[$field] < 0) {
                $errors[] = str_replace('_', ' ', $field) . ' cannot be negative.';
            }
        }
        if (is_numeric($data['course_units']) && (float) $data['course_units'] > 999.99) $errors[] = 'course_units cannot be more than 999.99.';
        if (is_numeric($data['lecture_hours']) && (float) $data['lecture_hours'] > 12) $errors[] = 'lecture_hours cannot be more than 12.';
        if (is_numeric($data['lab_hours']) && (float) $data['lab_hours'] > 12) $errors[] = 'lab_hours cannot be more than 12.';
        if ($data['year_level'] !== '' && !in_array($data['year_level'], ['1', '2', '3', '4'], true)) $errors[] = 'year_level must be 1, 2, 3, or 4.';
        if ($data['semester'] !== '' && !in_array($data['semester'], ['1', '2'], true)) $errors[] = 'semester must be 1 or 2.';
        if (($data['owner_college_code'] === '') !== ($data['owner_department_code'] === '')) $errors[] = 'Fill both owner codes or leave both blank.';

        if (!$errors) {
            $data['course_units'] = (float) $data['course_units'];
            $data['lecture_hours'] = (float) $data['lecture_hours'];
            $data['lab_hours'] = (float) $data['lab_hours'];
            $expectedTotalHours = $data['lecture_hours'] + $data['lab_hours'];
            if ($data['total_hours'] !== '' && (!is_numeric($data['total_hours']) || abs((float) $data['total_hours'] - $expectedTotalHours) >= 0.001)) {
                $errors[] = 'total_hours must equal lecture_hours plus lab_hours.';
            }
            $data['total_hours'] = $expectedTotalHours;
            $data['year_level'] = (int) $data['year_level'];
            $data['semester'] = (int) $data['semester'];
        }

        return $errors;
    }

    private function courseDetailsMatch(Course $course, array $data): bool
    {
        $sameName = preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $course->course_name)))
            === preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $data['course_name'])));

        return $sameName
            && $this->sameNumber($course->course_units, $data['course_units'])
            && $this->sameNumber($course->course_lecture_hours, $data['lecture_hours'])
            && $this->sameNumber($course->course_lab_hours, $data['lab_hours']);
    }

    private function sameNumber(mixed $left, mixed $right): bool
    {
        return abs((float) $left - (float) $right) < 0.001;
    }

    private function isActiveCourse(Course $course): bool
    {
        return $course->course_is_active === null || (bool) $course->course_is_active;
    }

    private function referenceKey(string $courseId, int|string $yearLevel, int|string $semester): string
    {
        return $courseId . '|' . $yearLevel . '|' . $semester;
    }

    private function normalizeCourseCode(string $code): string
    {
        return preg_replace('/\s+/', '', mb_strtolower(trim($code))) ?? mb_strtolower(trim($code));
    }

    private function referenceExists(string $courseId, string $departmentId, int $yearLevel, int $semester): bool
    {
        return CourseReference::query()
            ->where('course_id', $courseId)
            ->where('dept_id', $departmentId)
            ->where('year_level', $yearLevel)
            ->where('semester', $semester)
            ->exists();
    }
}
