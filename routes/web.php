<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;

// Controllers
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PasskeyAuthenticationController;
use App\Http\Controllers\PasskeyRegistrationController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\FacultyEducationController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\PendingFacultyAccountController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\NotifController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\ProgramController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\InstitutionController;
use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\AdminScheduleController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\FacultyCsvImportController;

// Models
use App\Models\AcademicYear;
use App\Models\Semester;
use App\Models\Section;
use App\Models\Schedule;

/*
|--------------------------------------------------------------------------
| HOME
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('index');
});


/*
|--------------------------------------------------------------------------
| DATABASE TEST
|--------------------------------------------------------------------------
*/

Route::get('/test-db', function () {
    try {
        DB::connection()->getPdo();

        return "✅ Supabase Connected Successfully";
    } catch (\Exception $e) {
        \Illuminate\Support\Facades\Log::error('Database diagnostic failed.', [
            'exception' => $e,
        ]);

        return response('Database connection failed.', 503);
    }
})->middleware(['auth', 'role:system_admin']);


/*
|--------------------------------------------------------------------------
| LOGIN / LOGOUT
|--------------------------------------------------------------------------
*/

Route::get('/login', function () {
    if (auth()->check()) {
        return match (auth()->user()->usr_role) {
            'system_admin' => redirect()->route('admin.dashboard'),
            'department_chair' => redirect()->route('chair.dashboard'),
            'dean' => redirect()->route('dean.dashboard'),
            'faculty' => redirect()->route('faculty.dashboard'),
            default => abort(403),
        };
    }

    return view('login_register_page', [
        // The login screen does not need registration lookup data. Load it only
        // if the visitor opens the registration form so login is not held up
        // by extra database reads.
        'colleges' => [],
        'departments' => [],
        'showRegister' => false,
        'recaptchaSiteKey' => \App\Services\CaptchaChallenge::siteKey(),
    ]);
})->name('login');

Route::get('/register/options', function () {
    return response()->json([
        'colleges' => \Illuminate\Support\Facades\Cache::remember(
            'colleges',
            3600,
            fn() => \App\Models\College::query()->orderBy('college_name')->get([
                'college_id',
                'college_name',
                'college_code',
            ])
        ),
        'departments' => \Illuminate\Support\Facades\Cache::remember(
            'departments',
            3600,
            fn() => \App\Models\Departments::query()->orderBy('dept_name')->get([
                'dept_id',
                'dept_name',
                'dept_code',
                'dept_college_id',
            ])
        ),
    ]);
})->name('register.options');

Route::get('/register', [RegistrationController::class, 'create'])->name('register');
Route::post('/register', [RegistrationController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('register.store');

Route::get('/faculty/education/{facultyId}', [FacultyEducationController::class, 'edit'])
    ->name('faculty.education.edit');
Route::post('/faculty/education/{facultyId}', [FacultyEducationController::class, 'update'])
    ->name('faculty.education.update');

Route::post('/login', [LoginController::class, 'login'])
    ->name('login.authenticate');

Route::post('/passkeys/authentication/options', [PasskeyAuthenticationController::class, 'options'])
    ->middleware('throttle:10,1')
    ->name('passkeys.authentication.options');

Route::post('/passkeys/authentication/verify', [PasskeyAuthenticationController::class, 'verify'])
    ->middleware('throttle:10,1')
    ->name('passkeys.authentication.verify');

Route::post('/logout', [LoginController::class, 'logout'])
    ->name('logout');

Route::post('/passkeys/registration/options', [PasskeyRegistrationController::class, 'options'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('passkeys.registration.options');

Route::post('/passkeys/registration/verify', [PasskeyRegistrationController::class, 'verify'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('passkeys.registration.verify');

Route::get('/passkeys/credentials', [PasskeyRegistrationController::class, 'credentials'])
    ->middleware(['auth', 'throttle:30,1'])
    ->name('passkeys.credentials.index');

Route::delete('/passkeys/credentials/{id}', [PasskeyRegistrationController::class, 'destroyCredential'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('passkeys.credentials.destroy');


/*
|--------------------------------------------------------------------------
| ADMIN DASHBOARD
|--------------------------------------------------------------------------
*/

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.dashboard');


/*
|--------------------------------------------------------------------------
| NOTIFICATIONS
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'audit.activity'])->group(function () {

    Route::get('/notifications', [NotifController::class, 'index'])
        ->name('notifications.index');

    Route::get('/notifications/unread-count', [NotifController::class, 'unreadCount'])
        ->name('notifications.unread-count');

    Route::put('/notifications/{id}/read', [NotifController::class, 'markAsRead'])
        ->name('notifications.read');

    Route::delete('/notifications/{id}', [NotifController::class, 'destroy'])
        ->name('notifications.destroy');

    Route::put('/notifications/read-all', [NotifController::class, 'markAllRead'])
        ->name('notifications.read-all');
});


/*
|--------------------------------------------------------------------------
| ADMIN ROUTES
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->middleware(['auth', 'role:system_admin', 'audit.activity'])->group(function () {

    Route::get('/faculty-import', [FacultyCsvImportController::class, 'index'])
        ->name('admin.faculty-import');
    Route::post('/faculty-import/preview', [FacultyCsvImportController::class, 'preview'])
        ->name('admin.faculty-import.preview');
    Route::post('/faculty-import/commit', [FacultyCsvImportController::class, 'commit'])
        ->name('admin.faculty-import.commit');
    Route::get('/faculty-import/credentials', [FacultyCsvImportController::class, 'credentials'])
        ->name('admin.faculty-import.credentials');
    Route::get('/faculty-import/errors', [FacultyCsvImportController::class, 'errors'])
        ->name('admin.faculty-import.errors');
    Route::post('/faculty-import/cancel', [FacultyCsvImportController::class, 'cancel'])
        ->name('admin.faculty-import.cancel');

    Route::post('/notifications/announcement', [NotifController::class, 'sendAnnouncement'])
        ->name('admin.notifications.announcement');
    Route::get('/notifications/attachments/{filename}', [NotifController::class, 'viewIssueAttachment'])
        ->name('admin.notifications.attachment');

    Route::get('/schedules', [AdminScheduleController::class, 'index'])
        ->name('admin.schedules');
    Route::post('/schedules', [AdminScheduleController::class, 'store'])
        ->name('admin.schedules.store');
    Route::put('/schedules/{id}', [AdminScheduleController::class, 'update'])
        ->name('admin.schedules.update');
    Route::delete('/schedules/{id}', [AdminScheduleController::class, 'destroy'])
        ->name('admin.schedules.destroy');

    Route::get('/sections', [SectionController::class, 'adminIndex'])
        ->name('admin.sections');
    Route::post('/sections', [SectionController::class, 'adminStore'])
        ->name('admin.sections.store');
    Route::put('/sections/{section}', [SectionController::class, 'adminUpdate'])
        ->name('admin.sections.update');
    Route::delete('/sections/{section}', [SectionController::class, 'adminDestroy'])
        ->name('admin.sections.destroy');

    Route::get('/activity-logs', [ActivityLogController::class, 'index'])
        ->name('admin.activity-logs');

    /*
    |--------------------------------------------------------------------------
    | USER ACCOUNTS
    |--------------------------------------------------------------------------
    */

    Route::get('/users', [UserController::class, 'index'])
        ->name('admin.users');

    Route::get('/pending-accounts', [PendingFacultyAccountController::class, 'index'])
        ->name('admin.pending-accounts');

    Route::get('/pending-accounts/{id}/photo', [PendingFacultyAccountController::class, 'photo'])
        ->name('admin.pending-accounts.photo');

    Route::post('/pending-accounts/{id}/approve', [PendingFacultyAccountController::class, 'approve'])
        ->name('admin.pending-accounts.approve');

    Route::post('/pending-accounts/{id}/reject', [PendingFacultyAccountController::class, 'reject'])
        ->name('admin.pending-accounts.reject');

    Route::get('/users/{id}/edit', [UserController::class, 'edit'])
        ->name('admin.users.edit');

    Route::post('/users', [UserController::class, 'store'])
        ->name('admin.users.store');

    Route::put('/users/{id}', [UserController::class, 'update'])
        ->name('admin.users.update');

    Route::delete('/users/{id}', [UserController::class, 'destroy'])
        ->name('admin.users.destroy');


    /*
    |--------------------------------------------------------------------------
    | REPORTS
    |--------------------------------------------------------------------------
    */

    Route::get('/reports', [ReportsController::class, 'index'])
        ->name('admin.reports');
    Route::get('/reports/faculty/{facultyId}/schedule', [ReportsController::class, 'facultySchedule'])
        ->name('admin.reports.faculty-schedule');
    Route::get('/reports/sections/{sectionId}/schedule', [ReportsController::class, 'sectionSchedule'])
        ->name('admin.reports.section-schedule');
    Route::get('/reports/rooms/{roomId}/schedule', [ReportsController::class, 'roomSchedule'])
        ->name('admin.reports.room-schedule');


    /*
    |--------------------------------------------------------------------------
    | SETTINGS
    |--------------------------------------------------------------------------
    */

    Route::get('/settings', function () {
        $periodNotice = \App\Http\Controllers\Admin\AcademicYearController::autoAdvanceIfNeeded();

        $activeSemester = \App\Models\Semester::query()->where('sem_is_active', true)->first();
        $activeYear = \App\Models\AcademicYear::query()->where('ay_is_active', true)->first();
        // Fallback: latest year if none active
        if (!$activeYear) {
            $activeYear = \App\Models\AcademicYear::query()->orderByDesc('ay_academic_year')->first();
        }

        $academicYears = \App\Models\AcademicYear::query()->orderByDesc('ay_academic_year')->get();
        $requestedReviewYear = request()->query('review_year');
        $reviewYear = $academicYears->firstWhere('ay_id', $requestedReviewYear) ?? $activeYear;
        $reviewSemesters = $reviewYear
            ? \App\Models\Semester::query()->where('sem_ay_id', $reviewYear->ay_id)
            ->orderBy('sem_start_date')->get()
            : collect();
        $semesters = \App\Models\Semester::query()
            ->when($activeYear, fn($q) => $q->where('sem_ay_id', $activeYear->ay_id))
            ->orderBy('sem_name')
            ->get();

        $activeSemester = \App\Models\Semester::query()->where('sem_is_active', true)->first();

        $ayStart = $activeSemester && $activeSemester->sem_start_date
            ? \Illuminate\Support\Carbon::parse($activeSemester->sem_start_date)->format('Y-m-d')
            : '2026-08-01';
        $ayEnd = $activeSemester && $activeSemester->sem_end_date
            ? \Illuminate\Support\Carbon::parse($activeSemester->sem_end_date)->format('Y-m-d')
            : '2026-12-20';

        $periodLabel = null;
        if ($activeYear && $activeSemester) {
            $periodLabel = trim(($activeYear->ay_academic_year ?? '') . ' · ' . ($activeSemester->sem_name ?? ''));
        }

        return view('admin.admin_settings', [
            'activeSemester' => $activeSemester,
            'activeYear'     => $activeYear,
            'academicYears'  => $academicYears,
            'reviewYear'     => $reviewYear,
            'reviewSemesters' => $reviewSemesters,
            'semesters'      => $semesters,
            'ayStart'        => $ayStart,
            'ayEnd'          => $ayEnd,
            'periodLabel'    => $periodLabel,
            'periodNotice'   => $periodNotice,
        ]);
    })->name('admin.settings');

    Route::put('/academic-year', [AcademicYearController::class, 'update'])
        ->name('admin.academic-year.update');

    Route::post('/academic-year/semester/{id}/activate', [AcademicYearController::class, 'activateArchivedSemester'])
        ->name('admin.academic-year.semester.activate');

    Route::post('/semester/{id}/toggle-plotting', [AcademicYearController::class, 'togglePlotting'])
        ->name('admin.semester.toggle-plotting');

    Route::put('/profile/personal-info', [AdminProfileController::class, 'updatePersonalInfo'])
        ->name('admin.profile.personal-info.update');

    Route::put('/profile/notification-preferences', [AdminProfileController::class, 'updateNotificationPreferences'])
        ->name('admin.profile.notification-preferences.update');

    Route::put('/profile/password', [AdminProfileController::class, 'updatePassword'])
        ->name('admin.profile.password.update');

    Route::put('/profile/security-settings', [AdminProfileController::class, 'updateSecuritySettings'])
        ->name('admin.profile.security-settings.update');

    Route::put('/institution', [InstitutionController::class, 'update'])
        ->name('admin.institution.update');

    Route::get('/designations', [\App\Http\Controllers\Admin\DesignationController::class, 'index'])
        ->name('admin.designations.index');
    Route::post('/designations', [\App\Http\Controllers\Admin\DesignationController::class, 'store'])
        ->name('admin.designations.store');
    Route::put('/designations/{designation}', [\App\Http\Controllers\Admin\DesignationController::class, 'update'])
        ->name('admin.designations.update');
    Route::delete('/designations/{designation}', [\App\Http\Controllers\Admin\DesignationController::class, 'destroy'])
        ->name('admin.designations.destroy');
});

/*
|--------------------------------------------------------------------------
| SUBJECTS
|--------------------------------------------------------------------------
*/

Route::get('/subject', [SubjectController::class, 'index'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('subject.index');

Route::post('/subject', [SubjectController::class, 'store'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('subject.store');

Route::put('/subject/{id}', [SubjectController::class, 'update'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('subject.update');

Route::delete('/subject/{id}', [SubjectController::class, 'destroy'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('subject.destroy');


/*
|--------------------------------------------------------------------------
| ROOMS
|--------------------------------------------------------------------------
*/

Route::get('/rooms', [RoomController::class, 'index'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.rooms');

Route::post('/rooms', [RoomController::class, 'store'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.rooms.store');

Route::get('/rooms/{room}', [RoomController::class, 'show'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.rooms.show');

Route::put('/rooms/{room}', [RoomController::class, 'update'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.rooms.update');

Route::delete('/rooms/{room}', [RoomController::class, 'destroy'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.rooms.destroy');


/*
|--------------------------------------------------------------------------
| PROGRAMS
|--------------------------------------------------------------------------
*/

Route::get('/programs', [ProgramController::class, 'index'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.programs');


/*
|--------------------------------------------------------------------------
| DEPARTMENTS
|--------------------------------------------------------------------------
*/

Route::get('/departments', [DepartmentController::class, 'index'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.departments');

Route::post('/colleges', [DepartmentController::class, 'store'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.colleges.store');
Route::put('/colleges/{id}', [DepartmentController::class, 'update'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.colleges.update');
Route::delete('/colleges/{id}', [DepartmentController::class, 'destroy'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.colleges.destroy');

Route::post('/departments', [DepartmentController::class, 'storeDepartment'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.departments.store');
Route::put('/departments/{id}', [DepartmentController::class, 'updateDepartment'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.departments.update');
Route::delete('/departments/{id}', [DepartmentController::class, 'destroyDepartment'])
    ->middleware(['auth', 'role:system_admin', 'audit.activity'])
    ->name('admin.departments.destroy');

/* Settings routes are inside admin+auth group above. */
