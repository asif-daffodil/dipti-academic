<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceImportController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\BatchCourseController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CertificateVerificationController;
use App\Http\Controllers\ClassActivityController;
use App\Http\Controllers\ClassActivityReportController;
use App\Http\Controllers\ClassResultController;
use App\Http\Controllers\ClassWorkController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfferingController;
use App\Http\Controllers\OfferingMarksController;
use App\Http\Controllers\OfferingTabulationController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\ProgramSubjectController;
use App\Http\Controllers\PublishedResultSnapshotController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResultRunController;
use App\Http\Controllers\RosterImportController;
use App\Http\Controllers\SemesterController;
use App\Http\Controllers\SheetModuleController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\TranscriptController;
use App\Http\Controllers\TranscriptVerificationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// Public transcript verification URL (QR scan target; exposes zero student phone/email)
Route::get('verify/transcript/{token}', TranscriptVerificationController::class)
    ->name('transcripts.verify');

// Public certificate verification endpoints (no login, no enumeration, rate-limited)
Route::get('verify', [CertificateVerificationController::class, 'index'])
    ->name('certificates.verify.index');
Route::post('verify', [CertificateVerificationController::class, 'lookup'])
    ->middleware('throttle:certificate-verify')
    ->name('certificates.verify.lookup');
Route::get('verify/{code}', [CertificateVerificationController::class, 'show'])
    ->where('code', '[A-Za-z0-9\-_]+')
    ->middleware('throttle:certificate-verify')
    ->name('certificates.verify.code');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::inertia('more', 'more')->name('more');

    // Demo sheet, import, Excel export and print for every list
    Route::get('sheets/{module}/demo', [SheetModuleController::class, 'demo'])->name('sheets.demo');
    Route::get('sheets/{module}/export', [SheetModuleController::class, 'export'])->name('sheets.export');
    Route::get('sheets/{module}/print', [SheetModuleController::class, 'print'])->name('sheets.print');
    Route::post('sheets/{module}/import', [SheetModuleController::class, 'import'])->name('sheets.import');

    Route::get('teachers', [TeacherController::class, 'index'])->name('teachers.index');
    Route::post('teachers', [TeacherController::class, 'store'])->name('teachers.store');
    Route::patch('teachers/{teacher}', [TeacherController::class, 'update'])->name('teachers.update');

    // M1 Catalog & Roster
    Route::resource('programs', ProgramController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
    Route::post('programs/{program}/subjects', [ProgramSubjectController::class, 'store'])->name('programs.subjects.store');
    Route::delete('programs/{program}/subjects/{programSubject}', [ProgramSubjectController::class, 'destroy'])
        ->name('programs.subjects.destroy');
    Route::resource('tracks', TrackController::class)->only(['store', 'update', 'destroy']);
    Route::resource('subjects', SubjectController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('batches', BatchController::class)->only(['index', 'store', 'update', 'destroy']);
    // Batch, then its courses, then the subjects of a course with their teachers
    Route::get('batches/{batch}', [BatchCourseController::class, 'index'])->name('batches.show');
    Route::post('batches/{batch}/courses', [BatchCourseController::class, 'store'])->name('batches.courses.store');
    Route::get('batches/{batch}/courses/{program}', [BatchCourseController::class, 'show'])->name('batches.courses.show');
    Route::post('batches/{batch}/courses/{program}', [BatchCourseController::class, 'savePlan'])->name('batches.courses.plan');
    Route::delete('batches/{batch}/courses/{program}', [BatchCourseController::class, 'destroy'])->name('batches.courses.destroy');
    Route::resource('semesters', SemesterController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::resource('students', StudentController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
    Route::resource('enrollments', EnrollmentController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('enrollments/{enrollment}/transfer', [EnrollmentController::class, 'transfer'])
        ->name('enrollments.transfer');

    // A class is stored as an "offering"; people only ever see "class"
    Route::resource('classes', OfferingController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy'])
        ->names('offerings')
        ->parameters(['classes' => 'offering']);
    Route::get('classes/{offering}/mid', [OfferingController::class, 'mid'])->name('offerings.mid');

    // Class tests and assignments of a class, one mark sheet each
    Route::controller(ClassWorkController::class)->prefix('classes/{offering}/{kind}')->name('class-work.')->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::get('demo', 'demo')->name('demo');
        Route::get('export', 'export')->name('export');
        Route::get('print', 'print')->name('print');
        Route::post('import', 'import')->name('import');
        Route::post('marks', 'save')->name('save');
        Route::post('items', 'storeItem')->name('items.store');
        Route::patch('items/{item}', 'updateItem')->name('items.update');
        Route::delete('items/{item}', 'destroyItem')->name('items.destroy');
    });

    // Addresses used before the menu was simplified
    Route::redirect('offerings', '/classes');
    Route::redirect('offerings/{offering}', '/classes/{offering}');
    Route::redirect('marks', '/classes');
    Route::redirect('class-plan', '/batches');
    Route::redirect('attendance', '/classes');
    Route::redirect('roster-imports', '/students');

    Route::post('roster-imports/preview', [RosterImportController::class, 'preview'])->name('roster-imports.preview');
    Route::post('roster-imports/commit', [RosterImportController::class, 'store'])->name('roster-imports.commit');
    Route::post('roster-imports/errors', [RosterImportController::class, 'downloadErrors'])->name('roster-imports.errors');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

    // M3 Teacher Marks Entry, Workflow & Tabulation
    Route::get('marks/{offering}', [OfferingMarksController::class, 'edit'])->name('marks.edit');
    Route::get('marks/{offering}/demo', [OfferingMarksController::class, 'demo'])->name('marks.demo');
    Route::post('marks/{offering}/import', [OfferingMarksController::class, 'import'])->name('marks.import');
    Route::post('marks/{offering}/save', [OfferingMarksController::class, 'save'])->name('marks.save');
    Route::post('marks/{offering}/sync-attendance', [OfferingMarksController::class, 'syncAttendance'])
        ->name('marks.sync-attendance');
    Route::post('marks/{offering}/transition', [OfferingMarksController::class, 'transition'])
        ->name('marks.transition');

    Route::get('tabulations/{offering}', [OfferingTabulationController::class, 'show'])->name('tabulations.show');
    Route::get('tabulations/{offering}/docx', [OfferingTabulationController::class, 'exportDocx'])->name('tabulations.docx');
    Route::get('tabulations/{offering}/xlsx', [OfferingTabulationController::class, 'exportXlsx'])->name('tabulations.xlsx');
    Route::get('tabulations/{offering}/pdf', [OfferingTabulationController::class, 'exportPdf'])->name('tabulations.pdf');

    // M4 Semester Result Generation & Published Snapshots
    Route::get('results', [ClassResultController::class, 'index'])->name('results.index');
    Route::get('results/sheet/demo', [ClassResultController::class, 'demo'])->name('results.sheet.demo');
    Route::get('results/sheet/export', [ClassResultController::class, 'export'])->name('results.sheet.export');
    Route::get('results/sheet/print', [ClassResultController::class, 'print'])->name('results.sheet.print');
    Route::post('results/sheet/import', [ClassResultController::class, 'import'])->name('results.sheet.import');
    Route::post('results/sheet/publish', [ClassResultController::class, 'publish'])->name('results.sheet.publish');
    Route::post('results/generate', [ResultRunController::class, 'generate'])->name('results.generate');
    Route::get('results/runs/{resultRun}/students/{student}', [ResultRunController::class, 'showStudentResult'])
        ->name('results.student');
    Route::get('results/runs/{resultRun}/xlsx', [ResultRunController::class, 'exportXlsx'])->name('results.run.xlsx');
    Route::get('results/runs/{resultRun}/pdf', [ResultRunController::class, 'exportPdf'])->name('results.run.pdf');

    Route::post('results/runs/{resultRun}/publish', [PublishedResultSnapshotController::class, 'publish'])
        ->name('results.publish');
    Route::get('results/snapshots/{snapshot}/xlsx', [PublishedResultSnapshotController::class, 'exportXlsx'])
        ->name('results.snapshot.xlsx');
    Route::get('results/snapshots/{snapshot}/pdf', [PublishedResultSnapshotController::class, 'exportPdf'])
        ->name('results.snapshot.pdf');

    // M5 Official Transcripts & Bulk ZIP
    Route::get('transcripts', [TranscriptController::class, 'index'])->name('transcripts.index');
    Route::post('transcripts/issue', [TranscriptController::class, 'issue'])->name('transcripts.issue');
    Route::get('transcripts/{transcript}/pdf', [TranscriptController::class, 'downloadPdf'])->name('transcripts.pdf');
    Route::post('transcripts/bulk-export', [TranscriptController::class, 'bulkExport'])->name('transcripts.bulk-export');
    Route::get('transcripts/bulk-export/{bulkExport}/download', [TranscriptController::class, 'downloadBulkZip'])
        ->name('transcripts.bulk-download');

    // M6 Certificates & Verification Audit
    Route::get('certificates', [CertificateController::class, 'index'])->name('certificates.index');
    Route::post('certificates/issue', [CertificateController::class, 'issue'])->name('certificates.issue');
    Route::post('certificates/{certificate}/reissue', [CertificateController::class, 'reissue'])
        ->name('certificates.reissue');
    Route::post('certificates/{certificate}/revoke', [CertificateController::class, 'revoke'])
        ->name('certificates.revoke');
    Route::get('certificates/{certificate}/reprint', [CertificateController::class, 'reprint'])
        ->name('certificates.reprint');
    Route::post('certificates/bulk-export', [CertificateController::class, 'bulkExport'])
        ->name('certificates.bulk-export');
    Route::get('certificates/bulk-export/{bulkExport}/download', [CertificateController::class, 'downloadBulkZip'])
        ->name('certificates.bulk-download');

    // M7 Attendance Capture & Importer
    Route::get('attendance/{offering}', [AttendanceController::class, 'show'])->name('attendance.show');
    Route::get('attendance/{offering}/export', [AttendanceController::class, 'export'])->name('attendance.export');
    Route::get('attendance/{offering}/print', [AttendanceController::class, 'print'])->name('attendance.print');
    Route::post('attendance/{offering}/sessions', [AttendanceController::class, 'storeSession'])
        ->name('attendance.sessions.store');
    Route::post('attendance/sessions/{session}/save', [AttendanceController::class, 'saveAttendance'])
        ->name('attendance.sessions.save');
    Route::post('attendance/{offering}/config', [AttendanceController::class, 'updateConfig'])
        ->name('attendance.config.update');

    Route::get('attendance-imports/demo', [AttendanceImportController::class, 'downloadDemo'])
        ->name('attendance-imports.demo');
    Route::post('attendance-imports/preview', [AttendanceImportController::class, 'preview'])
        ->name('attendance-imports.preview');
    Route::post('attendance-imports/commit', [AttendanceImportController::class, 'commit'])
        ->name('attendance-imports.commit');

    // M8 Reports, Absentee Threshold Detection & Follow-Up Module
    Route::get('reports/performance', PerformanceController::class)->name('reports.performance');
    Route::get('reports/attendance', [ReportController::class, 'index'])->name('reports.attendance.index');
    Route::get('reports/attendance/xlsx', [ReportController::class, 'exportXlsx'])->name('reports.attendance.xlsx');
    Route::get('reports/attendance/pdf', [ReportController::class, 'exportPdf'])->name('reports.attendance.pdf');
    Route::post('reports/attendance/{offering}/sync-follow-ups', [ReportController::class, 'syncFollowUps'])
        ->name('reports.attendance.sync-follow-ups');

    Route::get('follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index');
    Route::post('follow-ups', [FollowUpController::class, 'store'])->name('follow-ups.store');
    Route::post('follow-ups/import/preview', [FollowUpController::class, 'previewImport'])
        ->name('follow-ups.import.preview');
    Route::post('follow-ups/import/commit', [FollowUpController::class, 'commitImport'])
        ->name('follow-ups.import.commit');
    Route::get('follow-ups/{followUpCase}', [FollowUpController::class, 'show'])->name('follow-ups.show');
    Route::patch('follow-ups/{followUpCase}', [FollowUpController::class, 'update'])->name('follow-ups.update');
    Route::post('follow-ups/{followUpCase}/logs', [FollowUpController::class, 'storeLog'])
        ->name('follow-ups.logs.store');

    Route::post('notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    // M9 Class Activities, Grading Grid, Component Mapping & Activity Reports
    Route::get('activities', [ClassActivityController::class, 'index'])->name('activities.index');
    Route::get('activities/{offering}', [ClassActivityController::class, 'show'])->name('activities.show');
    Route::post('activities/{offering}/items', [ClassActivityController::class, 'store'])->name('activities.store');
    Route::patch('activities/items/{activity}', [ClassActivityController::class, 'update'])->name('activities.update');
    Route::delete('activities/items/{activity}', [ClassActivityController::class, 'destroy'])->name('activities.destroy');
    Route::post('activities/items/{activity}/submissions', [ClassActivityController::class, 'saveSubmissions'])
        ->name('activities.submissions.save');
    Route::post('activities/items/{activity}/bulk-not-submitted', [ClassActivityController::class, 'bulkNotSubmitted'])
        ->name('activities.submissions.bulk-not-submitted');
    Route::post('activities/{offering}/mappings/preview', [ClassActivityController::class, 'previewMapping'])
        ->name('activities.mappings.preview');
    Route::post('activities/{offering}/mappings/apply', [ClassActivityController::class, 'applyMapping'])
        ->name('activities.mappings.apply');

    Route::get('reports/activities', [ClassActivityReportController::class, 'index'])->name('reports.activities.index');
    Route::get('reports/activities/xlsx', [ClassActivityReportController::class, 'exportXlsx'])->name('reports.activities.xlsx');
    Route::get('reports/activities/pdf', [ClassActivityReportController::class, 'exportPdf'])->name('reports.activities.pdf');
});

require __DIR__.'/settings.php';
