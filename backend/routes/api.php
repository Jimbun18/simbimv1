<?php

use App\Http\Controllers\Api\AcademicYearController;
use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AksiAssessmentController;
use App\Http\Controllers\Api\DiniyahAssessmentController;
use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\ClassController;
use App\Http\Controllers\Api\DailyActivityController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FeeTypeController;
use App\Http\Controllers\Api\FinanceTransactionController;
use App\Http\Controllers\Api\GuardianController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\InAppNotificationController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\LearningProgressController;
use App\Http\Controllers\Api\OrganizationStructureController;
use App\Http\Controllers\Api\ParentPortalController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\ReportCardController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\SchoolCalendarController;
use App\Http\Controllers\Api\SchoolProfileController;
use App\Http\Controllers\Api\SemesterController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\StudentAttendanceController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\SubjectController;
use App\Http\Controllers\Api\TeacherAssignmentController;
use App\Http\Controllers\Api\TeacherAttendanceController;
use App\Http\Controllers\Api\TeacherController;
use App\Http\Controllers\Api\TahfidzGroupController;
use App\Http\Controllers\Api\TeacherDailyJournalController;
use App\Http\Controllers\Api\TeachingEvidenceController;
use App\Http\Controllers\Api\TimeSlotController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\CmsController;
use App\Http\Controllers\Api\PpdbController;
use App\Http\Controllers\Api\StudentObservationController;
use App\Http\Controllers\Api\BkMonitoringController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public routes
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/public/galleries', [CmsController::class, 'getPublicGalleries'])->middleware('throttle:60,1');
    Route::get('/public/achievements', [CmsController::class, 'getPublicAchievements'])->middleware('throttle:60,1');
    Route::get('/public/articles', [CmsController::class, 'getPublicArticles'])->middleware('throttle:60,1');
    Route::get('/public/articles/{id}', [CmsController::class, 'getPublicArticleDetail'])->middleware('throttle:60,1');
    Route::get('/public/teachers', [CmsController::class, 'getPublicTeachers'])->middleware('throttle:60,1');
    Route::post('/public/ppdb/register', [PpdbController::class, 'submit'])->middleware('throttle:10,1');
    Route::get('/public/ppdb/status/{nomor}', [PpdbController::class, 'checkStatus'])->middleware('throttle:30,1');

    // Protected routes (Sanctum + Read-Only guard for pengawas)
    Route::middleware(['auth:sanctum', 'readonly.pengawas'])->group(function () {
        // Auth & Profile
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::match(['put', 'post'], '/me', [AuthController::class, 'updateProfile']);
        Route::delete('/me/photo', [AuthController::class, 'deletePhoto']);
        Route::put('/me/password', [AuthController::class, 'changePassword']);

        // References (all authenticated users)
        Route::get('/references', [ReferenceController::class, 'index']);

        // School Profile (Read: all, Update: Admin)
        Route::get('/school-profile', [SchoolProfileController::class, 'show']);

        // Master Data Read Access (Guru can read classes, students, schedules)
        Route::get('/students/export', [StudentController::class, 'exportExcel']);
        Route::get('/students', [StudentController::class, 'index']);
        Route::get('/students/{student}', [StudentController::class, 'show']);
        Route::get('/teachers/export', [TeacherController::class, 'exportExcel']);
        Route::get('/teachers', [TeacherController::class, 'index']);
        Route::get('/teachers/{teacher}', [TeacherController::class, 'show']);
        Route::get('/classes/export', [ClassController::class, 'exportExcel']);
        Route::get('/classes', [ClassController::class, 'index']);
        Route::get('/classes/{class}', [ClassController::class, 'show']);
        Route::get('/schedules', [ScheduleController::class, 'index']);
        Route::get('/schedules/{schedule}', [ScheduleController::class, 'show']);
        Route::get('/academic-years', [AcademicYearController::class, 'index']);
        Route::get('/semesters', [SemesterController::class, 'index']);
        Route::get('/time-slots', [TimeSlotController::class, 'index']);
        Route::get('/subjects', [SubjectController::class, 'index']);
        Route::get('/rooms', [RoomController::class, 'index']);
        Route::get('/rooms/{room}', [RoomController::class, 'show']);
        Route::get('/teacher-assignments', [TeacherAssignmentController::class, 'index']);

        // System Settings (Read: all authenticated)
        Route::get('/settings', [SettingController::class, 'index']);

        // SIM-BIM Wrapped (Guru, Tendik, Kepsek, Admin, Pengawas)
        Route::get('/wrapped/status', [\App\Http\Controllers\Api\WrappedController::class, 'status']);
        Route::get('/wrapped', [\App\Http\Controllers\Api\WrappedController::class, 'index']);

        // Teacher & Staff Attendance (FR-ABS-01 s/d FR-ABS-03, FR-ABS-08, FR-ABS-10)
        Route::prefix('attendance/teachers')->group(function () {
            Route::get('/today', [TeacherAttendanceController::class, 'today']);
            Route::post('/check-in', [TeacherAttendanceController::class, 'checkIn']);
            Route::post('/check-out', [TeacherAttendanceController::class, 'checkOut']);
            Route::post('/leave', [TeacherAttendanceController::class, 'leave']);
            Route::post('/{id}/overtime', [TeacherAttendanceController::class, 'requestOvertime']);
            Route::get('/recap/export', [TeacherAttendanceController::class, 'exportRecap']);
            Route::get('/recap', [TeacherAttendanceController::class, 'recap']);
            Route::get('/', [TeacherAttendanceController::class, 'index']);
        });

        // Teaching Evidence (FR-ABS-05, FR-ABS-06)
        Route::prefix('attendance/evidence')->group(function () {
            Route::get('/', [TeachingEvidenceController::class, 'index']);
            Route::post('/', [TeachingEvidenceController::class, 'store']);
            Route::get('/{id}', [TeachingEvidenceController::class, 'show']);
            Route::delete('/{id}', [TeachingEvidenceController::class, 'destroy']);
        });

        // Jurnal Harian Guru (khusus Tendik / Guru / Pimpinan / Pengawas — blokir role wali)
        Route::middleware('role:kepala_sekolah,staf_admin,guru,pengawas')->prefix('daily-journals')->group(function () {
            Route::get('/today', [TeacherDailyJournalController::class, 'today']);
            Route::get('/monitoring', [TeacherDailyJournalController::class, 'monitoring']);
            Route::get('/teachers', [TeacherDailyJournalController::class, 'listTeachers']);
            Route::get('/teachers/{teacherId}', [TeacherDailyJournalController::class, 'teacherJournals']);
            Route::get('/{id}', [TeacherDailyJournalController::class, 'showJournal'])->whereNumber('id');
            Route::post('/entries', [TeacherDailyJournalController::class, 'storeEntry']);
            Route::delete('/entries/{id}', [TeacherDailyJournalController::class, 'destroyEntry']);
            Route::post('/{id}/submit', [TeacherDailyJournalController::class, 'submit']);
            Route::post('/{id}/review', [TeacherDailyJournalController::class, 'review']);
        });

        // Kelompok Iqro & Tahfidz serta Al-Qur'an & Tahfidz / Calistung
        Route::middleware('role:kepala_sekolah,staf_admin,guru,pengawas')->group(function () {
            Route::get('/tahfidz-groups/my-groups', [TahfidzGroupController::class, 'myGroups']);
            Route::get('/tahfidz-groups', [TahfidzGroupController::class, 'index']);
        });
        Route::middleware('role:kepala_sekolah,staf_admin')->group(function () {
            Route::post('/tahfidz-groups', [TahfidzGroupController::class, 'store']);
            Route::put('/tahfidz-groups/{tahfidz_group}', [TahfidzGroupController::class, 'update']);
            Route::patch('/tahfidz-groups/{tahfidz_group}', [TahfidzGroupController::class, 'update']);
            Route::delete('/tahfidz-groups/{tahfidz_group}', [TahfidzGroupController::class, 'destroy']);
        });

        // Student Attendance (FR-ABS-04, FR-ABS-07, FR-ABS-08)
        Route::prefix('attendance/students')->group(function () {
            Route::get('/homeroom-monitoring', [StudentAttendanceController::class, 'homeroomMonitoring']);
            Route::get('/session-sheet', [StudentAttendanceController::class, 'sessionSheet']);
            Route::get('/recap-class', [StudentAttendanceController::class, 'classRecap']);
            Route::get('/recap-class/export', [StudentAttendanceController::class, 'exportClassRecap']);
            Route::get('/', [StudentAttendanceController::class, 'index']);
            Route::post('/', [StudentAttendanceController::class, 'store']);
            Route::put('/{id}', [StudentAttendanceController::class, 'update']);
        });

        // Daily Activities (FR-PRG-01, FR-PRG-03, FR-PRG-04)
        Route::apiResource('activities', DailyActivityController::class);

        // Learning Progress & Tahfidz/Character (FR-PRG-02, FR-PRG-04, FR-PRG-05, FR-PRG-06)
        Route::get('/progress', [LearningProgressController::class, 'index']);
        Route::post('/progress', [LearningProgressController::class, 'store']);
        Route::post('/progress/batch', [LearningProgressController::class, 'batchStore']);
        Route::get('/progress/summary/{student}', [LearningProgressController::class, 'summary']);
        Route::get('/progress/card/{student}', [LearningProgressController::class, 'progressCard'])
            ->middleware('role:kepala_sekolah,staf_admin,guru,pengawas');
        Route::get('/progress/{id}', [LearningProgressController::class, 'show']);
        Route::put('/progress/{id}', [LearningProgressController::class, 'update']);
        Route::delete('/progress/{id}', [LearningProgressController::class, 'destroy']);

        // Announcements (Read: All matching target_role)
        Route::get('/announcements', [AnnouncementController::class, 'index']);
        Route::post('/announcements/mark-all-read', [AnnouncementController::class, 'markAllAsRead']);
        Route::get('/announcements/{id}', [AnnouncementController::class, 'show']);
        Route::post('/announcements/{id}/read', [AnnouncementController::class, 'markAsRead']);

        // Catatan Observasi Perilaku Siswa (Bisa Diakses Semua Guru)
        Route::get('/observations/students', [StudentObservationController::class, 'studentsSummary']);
        Route::get('/observations/students/{student}', [StudentObservationController::class, 'studentObservations']);
        Route::post('/observations/students/{student}/mark-seen', [StudentObservationController::class, 'markStudentObservationsSeen']);
        Route::get('/observations', [StudentObservationController::class, 'index']);
        Route::post('/observations', [StudentObservationController::class, 'store']);
        Route::get('/observations/{observation}', [StudentObservationController::class, 'show']);
        Route::put('/observations/{observation}', [StudentObservationController::class, 'update']);
        Route::delete('/observations/{observation}', [StudentObservationController::class, 'destroy']);
        Route::post('/observations/{observation}/feedback-bk', [StudentObservationController::class, 'addFeedbackBk']);
        Route::post('/observations/{observation}/escalate-to-bk', [StudentObservationController::class, 'escalateToBk']);

        // Analisis & Monitoring BK (Eksklusif Khusus Guru BK)
        Route::prefix('bk')->group(function () {
            Route::get('/dashboard', [BkMonitoringController::class, 'dashboard']);
            Route::get('/cases', [BkMonitoringController::class, 'indexCases']);
            Route::post('/cases', [BkMonitoringController::class, 'storeCase']);
            Route::get('/cases/{counselingCase}', [BkMonitoringController::class, 'showCase']);
            Route::put('/cases/{counselingCase}', [BkMonitoringController::class, 'updateCase']);
            Route::delete('/cases/{counselingCase}', [BkMonitoringController::class, 'destroyCase']);
            Route::post('/cases/{counselingCase}/logs', [BkMonitoringController::class, 'storeLog']);
            Route::put('/logs/{log}', [BkMonitoringController::class, 'updateLog']);
            Route::delete('/logs/{log}', [BkMonitoringController::class, 'destroyLog']);
            Route::post('/cases/{counselingCase}/comments', [BkMonitoringController::class, 'storeComment']);
            Route::delete('/comments/{comment}', [BkMonitoringController::class, 'destroyComment']);
            Route::get('/export', [BkMonitoringController::class, 'exportExcel']);
        });

        // In-App Notifications (FR-NTF-01)
        Route::get('/notifications', [InAppNotificationController::class, 'index']);
        Route::post('/notifications/{id}/read', [InAppNotificationController::class, 'markAsRead']);
        Route::post('/notifications/read-all', [InAppNotificationController::class, 'markAllAsRead']);

        // Web Push Subscriptions
        Route::prefix('push')->group(function () {
            Route::get('/vapid-public-key', [PushSubscriptionController::class, 'vapidPublicKey']);
            Route::post('/subscribe', [PushSubscriptionController::class, 'subscribe']);
            Route::post('/unsubscribe', [PushSubscriptionController::class, 'unsubscribe']);
            Route::post('/test', [PushSubscriptionController::class, 'test']);
        });

        // Guardian Portal (FR-PRG-04, FR-PRG-05, FR-ABS-11, FR-RAPOR)
        Route::get('/parent/children', [ParentPortalController::class, 'children']);
        Route::get('/parent/children/{id}/summary', [ParentPortalController::class, 'childSummary']);
        Route::get('/parent/children/{id}/attendance', [StudentAttendanceController::class, 'childAttendance']);
        Route::get('/parent/children/{id}/report-cards', [ParentPortalController::class, 'childReportCards']);
        Route::get('/parent/report-cards/{id}', [ParentPortalController::class, 'childReportCards']);

        // Invoices & Payments (Read: Wali for their children, Admin for all - FR-KEU-07)
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::get('/invoices/{id}', [InvoiceController::class, 'show']);
        Route::get('/finance/student-recap', [InvoiceController::class, 'studentRecap']);
        Route::get('/finance/student-recap/{studentId}', [InvoiceController::class, 'studentRecapDetail']);
        Route::get('/payments', [PaymentController::class, 'index']);
        Route::get('/payments/{id}', [PaymentController::class, 'show']);
        Route::get('/payments/{id}/receipt', [PaymentController::class, 'receipt']);

        // School Calendar & Holidays (All Authenticated Roles)
        Route::get('/calendar', [SchoolCalendarController::class, 'index']);
        Route::get('/calendar/check-date', [SchoolCalendarController::class, 'checkDate']);

        // Struktur Organisasi Sekolah (Bisa dilihat semua pengguna login)
        Route::get('/organization-structure', [OrganizationStructureController::class, 'index']);

        // Finance Management (FR-KEU-01 s/d FR-KEU-06, FR-KEU-08: Admin & Bendahara)
        Route::middleware('permission:finance')->group(function () {
            Route::apiResource('fee-types', FeeTypeController::class);
            Route::post('/invoices', [InvoiceController::class, 'store']);
            Route::post('/invoices/generate-batch', [InvoiceController::class, 'generateBatch']);
            Route::put('/invoices/{id}', [InvoiceController::class, 'update']);
            Route::delete('/invoices/{id}', [InvoiceController::class, 'destroy']);
            Route::post('/payments', [PaymentController::class, 'store']);
            Route::post('/payments/{id}/cancel', [PaymentController::class, 'cancel']);
            Route::get('/finance-transactions', [FinanceTransactionController::class, 'index']);
            Route::post('/finance-transactions', [FinanceTransactionController::class, 'store']);
            Route::get('/reports/finance', [FinanceTransactionController::class, 'report']);
        });

        // Read-Only Monitoring Routes (Admin & Pengawas)
        Route::middleware('role:kepala_sekolah,staf_admin,pengawas')->group(function () {
            Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
            Route::get('/staff', [StaffController::class, 'index']);
            Route::get('/staff/{staff}', [StaffController::class, 'show']);
            Route::get('/guardians', [GuardianController::class, 'index']);
            Route::get('/guardians/{guardian}', [GuardianController::class, 'show']);
            Route::get('/assets', [AssetController::class, 'index']);
            Route::get('/assets/{asset}', [AssetController::class, 'show']);
            Route::prefix('ppdb')->group(function () {
                Route::get('/', [PpdbController::class, 'index']);
                Route::get('/export', [PpdbController::class, 'exportExcel']);
                Route::get('/{id}', [PpdbController::class, 'show']);
            });
        });

        // Admin Only (Kepala Sekolah & Staf Administrasi)
        Route::middleware('role:kepala_sekolah,staf_admin')->group(function () {
            // Struktur Organisasi Sekolah (Penetapan Pejabat)
            Route::post('/organization-structure/assign', [OrganizationStructureController::class, 'assign']);
            Route::delete('/organization-structure/assign/{id}', [OrganizationStructureController::class, 'unassign']);
            // School Calendar Management (Admin)
            Route::post('/calendar', [SchoolCalendarController::class, 'store']);
            Route::put('/calendar/{id}', [SchoolCalendarController::class, 'update']);
            Route::delete('/calendar/{id}', [SchoolCalendarController::class, 'destroy']);
            Route::post('/calendar/seed-template', [SchoolCalendarController::class, 'seedTemplate']);
            // School Profile & Academic Year
            Route::put('/school-profile', [SchoolProfileController::class, 'update']);
            Route::post('/academic-years', [AcademicYearController::class, 'store']);
            Route::get('/academic-years/{academic_year}', [AcademicYearController::class, 'show']);
            Route::put('/academic-years/{academic_year}', [AcademicYearController::class, 'update']);
            Route::delete('/academic-years/{academic_year}', [AcademicYearController::class, 'destroy']);
            Route::post('/academic-years/{academic_year}/set-active', [AcademicYearController::class, 'setActive']);

            // Semesters Management & Period Lock
            Route::get('/semesters', [SemesterController::class, 'index']);
            Route::get('/semesters/{semester}', [SemesterController::class, 'show']);
            Route::post('/semesters', [SemesterController::class, 'store']);
            Route::put('/semesters/{semester}', [SemesterController::class, 'update']);
            Route::post('/semesters/{semester}/activate', [SemesterController::class, 'activate']);
            Route::get('/semesters/{semester}/checklist', [SemesterController::class, 'checklist']);
            Route::post('/semesters/{semester}/close', [SemesterController::class, 'close']);
            Route::post('/semesters/{semester}/reopen', [SemesterController::class, 'reopen']);

            // Rooms & Subjects
            Route::apiResource('rooms', RoomController::class);
            Route::post('/subjects', [SubjectController::class, 'store']);
            Route::get('/subjects/{subject}', [SubjectController::class, 'show']);
            Route::put('/subjects/{subject}', [SubjectController::class, 'update']);
            Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy']);

            // Teachers & Staff
            Route::post('/teachers', [TeacherController::class, 'store']);
            Route::match(['put', 'post'], '/teachers/{teacher}', [TeacherController::class, 'update']);
            Route::delete('/teachers/{teacher}', [TeacherController::class, 'destroy']);
            Route::delete('/teachers/{teacher}/photo', [TeacherController::class, 'deletePhoto']);
            Route::post('/teachers/{teacher}/documents', [TeacherController::class, 'uploadDocument']);
            Route::delete('/teachers/{teacher}/documents/{document}', [TeacherController::class, 'deleteDocument']);
            Route::apiResource('staff', StaffController::class)->except(['index', 'show']);

            // Classes (Write)
            Route::post('/classes/generate-defaults', [ClassController::class, 'generateDefaults']);
            Route::post('/classes', [ClassController::class, 'store']);
            Route::put('/classes/{class}', [ClassController::class, 'update']);
            Route::delete('/classes/{class}', [ClassController::class, 'destroy']);
            Route::post('/classes/promote-students', [ClassController::class, 'promoteStudents']);

            // Guardians & Students (Write)
            Route::apiResource('guardians', GuardianController::class)->except(['index', 'show']);
            Route::post('/guardians/{guardian}/sync-students', [GuardianController::class, 'syncStudents']);
            Route::post('/guardians/{guardian}/create-account', [GuardianController::class, 'createAccount']);
            Route::post('/students', [StudentController::class, 'store']);
            Route::match(['put', 'post'], '/students/{student}', [StudentController::class, 'update']);
            Route::delete('/students/{student}', [StudentController::class, 'destroy']);
            Route::delete('/students/{student}/photo', [StudentController::class, 'deletePhoto']);
            Route::post('/students/{student}/guardians', [StudentController::class, 'syncGuardians']);
            Route::post('/students/{student}/status', [StudentController::class, 'updateStatus']);

            // Time Slots, Teacher Assignments, Schedules (Write)
            Route::post('/time-slots', [TimeSlotController::class, 'store']);
            Route::get('/time-slots/{time_slot}', [TimeSlotController::class, 'show']);
            Route::put('/time-slots/{time_slot}', [TimeSlotController::class, 'update']);
            Route::delete('/time-slots/{time_slot}', [TimeSlotController::class, 'destroy']);
            Route::post('/teacher-assignments/sync-to-schedules', [TeacherAssignmentController::class, 'syncAllToSchedules']);
            Route::apiResource('teacher-assignments', TeacherAssignmentController::class);
            Route::post('/schedules', [ScheduleController::class, 'store']);
            Route::post('/schedules/quick-set', [ScheduleController::class, 'quickSet']);
            Route::post('/schedules/clear-class', [ScheduleController::class, 'clearClassSchedules']);
            Route::post('/schedules/apply-template', [ScheduleController::class, 'applyOfficialTemplate']);
            Route::put('/schedules/{schedule}', [ScheduleController::class, 'update']);
            Route::delete('/schedules/{schedule}', [ScheduleController::class, 'destroy']);

            // Excel Import Engine (FR-IMP-01 s/d FR-IMP-08)
            Route::prefix('imports')->group(function () {
                Route::get('/templates/{jenis}', [ImportController::class, 'downloadTemplate']);
                Route::post('/{jenis}/validate', [ImportController::class, 'validateFile']);
                Route::post('/{batch}/commit', [ImportController::class, 'commit']);
                Route::post('/{batch}/rollback', [ImportController::class, 'rollback']);
                Route::get('/{batch}/errors/export', [ImportController::class, 'exportErrors']);
                Route::get('/batches', [ImportController::class, 'batches']);
            });

            // User Management
            Route::apiResource('users', UserController::class);
            Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword']);

            // Activity Logs (Read-only, Admin only)
            Route::get('/activity-logs', [ActivityLogController::class, 'index']);

            // System Settings (Update)
            Route::put('/settings', [SettingController::class, 'update']);

            // Attendance Approvals & Correction (FR-ABS-09, FR-ABS-10)
            Route::post('/attendance/teachers/{id}/approve-leave', [TeacherAttendanceController::class, 'approveLeave']);
            Route::post('/attendance/teachers/{id}/overtime/review', [TeacherAttendanceController::class, 'reviewOvertime']);
            Route::put('/attendance/teachers/{id}/correct', [TeacherAttendanceController::class, 'correct']);
            Route::post('/attendance/teachers/admin-backup', [TeacherAttendanceController::class, 'adminBackup']);
            Route::get('/attendance/teachers/schedule-settings', [TeacherAttendanceController::class, 'getScheduleSettings']);
            Route::put('/attendance/teachers/schedule-settings', [TeacherAttendanceController::class, 'updateScheduleSettings']);
            Route::get('/attendance/teachers/audit-logs', [TeacherAttendanceController::class, 'auditLogs']);

            // Announcements Management (Admin)
            Route::post('/announcements', [AnnouncementController::class, 'store']);
            Route::put('/announcements/{id}', [AnnouncementController::class, 'update']);
            Route::delete('/announcements/{id}', [AnnouncementController::class, 'destroy']);

            // Sarpras & Assets (Write - FR-SAR-01 s/d FR-SAR-06)
            Route::apiResource('assets', AssetController::class)->except(['index', 'show']);
            Route::post('/assets/{id}/maintenance', [AssetController::class, 'storeMaintenance']);
            Route::post('/assets/{id}/borrow', [AssetController::class, 'borrow']);
            Route::post('/assets/loans/{id}/return', [AssetController::class, 'returnLoan']);

            // Executive Dashboard Summary dipindah ke grup Read-Only Monitoring (Admin & Pengawas)

            // Backup & Restore System (FR-BCK-01 s/d FR-BCK-05)
            Route::prefix('backups')->group(function () {
                Route::get('/', [BackupController::class, 'index']);
                Route::post('/', [BackupController::class, 'store']);
                Route::get('/{id}/download', [BackupController::class, 'download']);
                Route::post('/{id}/restore', [BackupController::class, 'restore']);
                Route::delete('/{id}', [BackupController::class, 'destroy']);
            });

            // CMS Web Sekolah (Fase 2: Galeri, Prestasi, Warta/Artikel)
            Route::prefix('cms')->group(function () {
                Route::get('/galleries', [CmsController::class, 'indexGalleries']);
                Route::post('/galleries', [CmsController::class, 'storeGallery']);
                Route::delete('/galleries/{id}', [CmsController::class, 'destroyGallery']);

                Route::get('/achievements', [CmsController::class, 'indexAchievements']);
                Route::post('/achievements', [CmsController::class, 'storeAchievement']);
                Route::delete('/achievements/{id}', [CmsController::class, 'destroyAchievement']);

                Route::get('/articles', [CmsController::class, 'indexArticles']);
                Route::post('/articles', [CmsController::class, 'storeArticle']);
                Route::delete('/articles/{id}', [CmsController::class, 'destroyArticle']);

                Route::get('/teachers', [CmsController::class, 'indexTeachers']);
                Route::post('/teachers/{id}', [CmsController::class, 'updateTeacher']);
                Route::delete('/teachers/{id}/photo', [CmsController::class, 'deleteTeacherPhoto']);
            });

            // PPDB Online (Write - Penerimaan Peserta Didik Baru Terpadu KB, TK, SD)
            Route::prefix('ppdb')->group(function () {
                Route::put('/{id}/status', [PpdbController::class, 'updateStatus']);
                Route::delete('/{id}', [PpdbController::class, 'destroy']);
            });
        });

        // Rapor Siswa Multi-Format & Validasi (Wali Kelas, Kepala Sekolah, Admin & Pengawas Read-Only)
        Route::middleware('role:kepala_sekolah,staf_admin,guru,pengawas')->prefix('report-cards')->group(function () {
            Route::get('/', [ReportCardController::class, 'index']);
            Route::get('/default-subjects', [ReportCardController::class, 'defaultSubjects']);
            Route::get('/default-templates', [ReportCardController::class, 'defaultTemplates']);
            Route::post('/initialize-class', [ReportCardController::class, 'initializeClass']);
            Route::post('/bulk-update-date', [ReportCardController::class, 'bulkUpdateDate']);
            Route::post('/student', [ReportCardController::class, 'getOrCreateForStudent']);
            Route::get('/class-grade-book', [ReportCardController::class, 'getClassGradeBook']);
            Route::post('/class-grade-book', [ReportCardController::class, 'saveClassGradeBook']);
            Route::get('/class-grade-book/export', [ReportCardController::class, 'exportClassGradeBook']);
            Route::post('/class-grade-book/import', [ReportCardController::class, 'importClassGradeBook']);
            Route::get('/export-excel', [ReportCardController::class, 'exportExcel']);
            Route::post('/import-excel', [ReportCardController::class, 'importExcel']);
            Route::post('/submit-class', [ReportCardController::class, 'submitClassForValidation']);
            Route::post('/validate-class', [ReportCardController::class, 'validateClass']);
            Route::post('/sync-class-attendance', [ReportCardController::class, 'syncClassAttendance']);
            Route::get('/student-identity', [ReportCardController::class, 'studentIdentities']);
            Route::get('/student-identity/export-pdf', [ReportCardController::class, 'exportStudentIdentityPdf']);
            Route::get('/{id}', [ReportCardController::class, 'show']);
            Route::put('/{id}', [ReportCardController::class, 'update']);
            Route::post('/{id}/sync-attendance', [ReportCardController::class, 'syncAttendance']);
            Route::post('/{id}/submit', [ReportCardController::class, 'submitForValidation']);
            Route::post('/{id}/validate', [ReportCardController::class, 'validateReportCard']);
            Route::post('/{id}/request-revision', [ReportCardController::class, 'requestRevision']);
            Route::get('/student/{studentId}/history', [ReportCardController::class, 'studentHistory']);
        });

        // Rapor AKSI (Assessment Kompetensi Siswa)
        Route::middleware('role:kepala_sekolah,staf_admin,guru,pengawas')->prefix('aksi-assessments')->group(function () {
            Route::get('/', [AksiAssessmentController::class, 'index']);
            Route::post('/batch', [AksiAssessmentController::class, 'saveBatch']);
            Route::get('/export', [AksiAssessmentController::class, 'exportExcel']);
            Route::post('/import', [AksiAssessmentController::class, 'importExcel']);
        });

        // Rapor Diniyah (Khusus Kelas 4 ke atas)
        Route::middleware('role:kepala_sekolah,staf_admin,guru,pengawas')->prefix('diniyah-assessments')->group(function () {
            Route::get('/', [DiniyahAssessmentController::class, 'index']);
            Route::post('/batch', [DiniyahAssessmentController::class, 'saveBatch']);
            Route::get('/export', [DiniyahAssessmentController::class, 'exportExcel']);
            Route::post('/import', [DiniyahAssessmentController::class, 'importExcel']);
        });
    });
});
