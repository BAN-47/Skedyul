<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Chair\ChairController;
use App\Http\Controllers\Chair\ChairSubjectController;
use App\Http\Controllers\CourseImportController;
use App\Http\Controllers\Chair\ChairRoomController;
use App\Http\Controllers\Chair\ChairSettingsController;
use App\Http\Controllers\Chair\PbsController;
use App\Http\Controllers\Chair\PbsSubmissionController;
use App\Http\Controllers\Chair\PbtController;
use App\Http\Controllers\Chair\PbtExportController;
use App\Http\Controllers\Chair\ScheduleReuseController;
use App\Http\Controllers\Chair\MisController;
use App\Http\Controllers\Chair\ScheduleSubmissionController;
use App\Http\Controllers\Chair\PbsExportController;
use App\Http\Controllers\Chair\ExportPreviewController;
use App\Http\Controllers\Chair\UnassignedFacultyController;
use App\Http\Controllers\Chair\RoomUtilizationController;

use App\Http\Controllers\Chair\ChairFacultyController;

Route::middleware(['auth', 'role:department_chair', 'audit.activity'])->prefix('chair')->group(function () {
    // Chair dashboard
    Route::get('/dashboard', [ChairController::class, 'index'])->name('chair.dashboard');

    // Notifications
    Route::get('/notifications', [ChairSettingsController::class, 'notificationsList'])->name('chair.notifications.index');
    Route::get('/notifications/unread-count', [ChairSettingsController::class, 'unreadNotificationsCount'])->name('chair.notifications.unread-count');
    Route::post('/notifications/read-all', [ChairController::class, 'markAllNotificationsRead'])->name('chair.notifications.read-all');
    Route::post('/notifications/{notification}/read', [ChairController::class, 'markNotificationRead'])->name('chair.notifications.read');
    Route::post('/notifications/report-admin', [ChairSettingsController::class, 'reportAdminIssue'])->name('chair.notifications.report-admin');

    // Faculty management (accounts + designation + load summary)
    Route::get('/faculty', [ChairFacultyController::class, 'index'])->name('chair.faculty.index');
    Route::get('/faculty-load', fn () => redirect()->route('chair.faculty.index'));
    Route::post('/faculty', [ChairFacultyController::class, 'store'])->name('chair.faculty.store');
    Route::put('/faculty/{faculty}', [ChairFacultyController::class, 'update'])->name('chair.faculty.update');
    Route::delete('/faculty/{faculty}', [ChairFacultyController::class, 'destroy'])->name('chair.faculty.destroy');
    Route::put('/faculty/{faculty}/special-position', [ChairFacultyController::class, 'updateSpecialPosition'])->name('chair.faculty.special-position');
    Route::post('/faculty/assign', [ChairFacultyController::class, 'assign'])->name('chair.faculty.assign');
    Route::delete('/faculty/load/{id}', [ChairFacultyController::class, 'unassign'])->name('chair.faculty.unassign');

    // PBS — Program by Section
    Route::get('/pbs', [PbsController::class, 'index'])->name('chair.pbs');
    Route::post('/pbs', [PbsController::class, 'store'])->name('chair.pbs.store');
    Route::put('/pbs/{id}', [PbsController::class, 'update'])->name('chair.pbs.update');
    Route::delete('/pbs/{id}', [PbsController::class, 'destroy'])->name('chair.pbs.destroy');
    Route::post('/pbs/clear', [PbsController::class, 'clear'])->name('chair.pbs.clear');
    Route::put('/pbs/section/students', [PbsController::class, 'updateStudents'])->name('chair.pbs.section.students');
    Route::post('/pbs/fetch-schedules', [PbsController::class, 'fetchSchedules'])->name('chair.pbs.fetch-schedules');
    Route::post('/pbs/submit-dean', [PbsSubmissionController::class, 'store'])->name('chair.pbs.submit-dean');
    Route::post('/pbs/reuse/preview', [ScheduleReuseController::class, 'previewPbs'])->name('chair.pbs.reuse.preview');
    Route::post('/pbs/reuse/apply', [ScheduleReuseController::class, 'applyPbs'])->name('chair.pbs.reuse.apply');

    // Classes awaiting a real faculty member from the course's department.
    Route::get('/faculty-assignment', [UnassignedFacultyController::class, 'index'])->name('chair.unassigned_faculty.index');
    Route::put('/faculty-assignment/{id}', [UnassignedFacultyController::class, 'assign'])->name('chair.unassigned_faculty.assign');


    // PBT — Program by Teacher
    Route::get('/pbt', [PbtController::class, 'index'])->name('chair.pbt');
    Route::post('/pbt', [PbtController::class, 'store'])->name('chair.pbt.store');
    Route::put('/pbt/{id}', [PbtController::class, 'update'])->name('chair.pbt.update');
    Route::delete('/pbt/{id}', [PbtController::class, 'destroy'])->name('chair.pbt.destroy');
    Route::post('/pbt/clear', [PbtController::class, 'clear'])->name('chair.pbt.clear');
    Route::post('/pbt/reuse/preview', [ScheduleReuseController::class, 'previewPbt'])->name('chair.pbt.reuse.preview');
    Route::post('/pbt/reuse/apply', [ScheduleReuseController::class, 'applyPbt'])->name('chair.pbt.reuse.apply');

    // Weekly room timetable for the selected academic term.
    Route::get('/room-utilization', [RoomUtilizationController::class, 'index'])->name('chair.room_utilization');

    // MIS — Class Program for MIS
    Route::get('/mis', [MisController::class, 'index'])->name('chair.mis');
    Route::get('/mis/export/word', [MisController::class, 'exportWord'])->name('chair.mis.word');
    Route::get('/mis/export/preview', [ExportPreviewController::class, 'mis'])->name('chair.mis.export.preview');
    Route::put('/mis/{id}/code', [MisController::class, 'updateMisCode'])->name('chair.mis.code');

    // Subjects
    Route::get('/subjects', [ChairSubjectController::class, 'index'])->name('chair.subjects');
    Route::get('/subjects/import/template/{format}', [CourseImportController::class, 'template'])
        ->where('format', 'csv|xlsx')->name('chair.subjects.import.template');
    Route::post('/subjects/import/preview', [CourseImportController::class, 'preview'])->name('chair.subjects.import.preview');
    Route::post('/subjects/import/commit', [CourseImportController::class, 'commit'])->name('chair.subjects.import.commit');
    Route::post('/subjects/import/cancel', [CourseImportController::class, 'cancel'])->name('chair.subjects.import.cancel');
    Route::post('/subjects', [ChairSubjectController::class, 'store'])->name('chair.subject.store');
    Route::put('/subjects/{id}', [ChairSubjectController::class, 'update'])->name('chair.subject.update');
    Route::delete('/subjects/{id}', [ChairSubjectController::class, 'destroy'])->name('chair.subject.destroy');

    // Course References (Fetch from other departments)
    Route::get('/course-references/colleges', [\App\Http\Controllers\Chair\CourseReferenceController::class, 'getDepartments'])->name('chair.course_references.colleges');
    Route::get('/course-references/courses/{deptId}', [\App\Http\Controllers\Chair\CourseReferenceController::class, 'getCourses'])->name('chair.course_references.courses');
    Route::post('/course-references', [\App\Http\Controllers\Chair\CourseReferenceController::class, 'store'])->name('chair.course_references.store');
    Route::delete('/course-references/{id}', [\App\Http\Controllers\Chair\CourseReferenceController::class, 'destroy'])->name('chair.course_references.destroy');

    // Rooms and schedules
    Route::get('/rooms', [ChairRoomController::class, 'index'])->name('chair.rooms');
    Route::post('/rooms', [ChairRoomController::class, 'store'])->name('chair.rooms.store');
    Route::put('/rooms/{room}', [ChairRoomController::class, 'update'])->name('chair.rooms.update');
    Route::delete('/rooms/{room}', [ChairRoomController::class, 'destroy'])->name('chair.rooms.destroy');
    Route::post('/schedules', [ChairRoomController::class, 'assignSchedule'])->name('chair.schedules.store');
    Route::put('/schedules/{schedule}', [ChairRoomController::class, 'updateSchedule'])->name('chair.schedules.update');

    // Dean schedule submission
    Route::get('/submit-dean', [ScheduleSubmissionController::class, 'index'])->name('chair.submit_dean');
    Route::get('/submit-dean/{id}', [ScheduleSubmissionController::class, 'show'])->name('chair.submit_dean.show');
    Route::get('/submit-dean/{id}/edit', [ScheduleSubmissionController::class, 'edit'])->name('chair.submit_dean.edit');
    Route::post('/submit-dean', [ScheduleSubmissionController::class, 'store'])->name('chair.submit_dean.store');

    // Export reports and faculty PBT workbook
    Route::get('/export-reports', [PbtExportController::class, 'index'])->name('chair.export_reports');
    Route::get('/export-reports/pbt/preview', [ExportPreviewController::class, 'pbt'])->name('chair.export_reports.pbt.preview');
    Route::get('/export-reports/pbt', [PbtExportController::class, 'download'])->name('chair.export_reports.pbt');
    Route::get('/pbs/export/preview', [ExportPreviewController::class, 'pbs'])->name('chair.pbs.export.preview');
    Route::get('/pbs/export', [PbsExportController::class, 'download'])->name('chair.pbs.export');

    Route::get('/settings', function () {
        return view('chair.settings');
    })->name('chair.settings');
});

Route::prefix('chair')->middleware(['auth', 'role:department_chair', 'audit.activity'])->group(function () {
    Route::post('/profile/avatar', [ChairSettingsController::class, 'updateAvatar'])->name('chair.profile.avatar.update');
    Route::delete('/profile/avatar', [ChairSettingsController::class, 'removeAvatar'])->name('chair.profile.avatar.remove');
    Route::put('/profile/personal-info', [ChairSettingsController::class, 'updatePersonalInfo'])->name('chair.profile.personal-info.update');
    Route::put('/profile/contact', [ChairSettingsController::class, 'updateContact'])->name('chair.profile.contact.update');
    Route::put('/profile/password', [ChairSettingsController::class, 'updatePassword'])->name('chair.profile.password.update');
    Route::put('/profile/notification-preferences', [ChairSettingsController::class, 'updateNotificationPreferences'])->name('chair.profile.notification-preferences.update');
    Route::put('/security', [ChairSettingsController::class, 'updateSecuritySettings'])->name('chair.security.update');
});

Route::get('/chair/settings', [ChairSettingsController::class, 'settings'])
    ->middleware(['auth', 'role:department_chair', 'audit.activity'])
    ->name('chair.settings');
