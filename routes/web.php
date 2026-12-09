<?php

use App\Http\Controllers\Attendance\AdminAttendanceController as AdminAttendance;
use App\Http\Controllers\Attendance\AdminPayrollController;
use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Attendance\DeploymentMonitorController;
use App\Http\Controllers\Attendance\StaffPayrollController;
use App\Http\Controllers\Attendance\UserManagementController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\StaffPasskeyController;
use App\Http\Controllers\Hr\DashboardController;
use App\Http\Controllers\Hr\AnalyticsController;
use App\Http\Controllers\Hr\DocumentController;
use App\Http\Controllers\Hr\EmployeeController;
use App\Http\Controllers\Hr\EmploymentController;
use App\Http\Controllers\Hr\IdCardController;
use App\Http\Controllers\Hr\OrganizationController;
use App\Http\Controllers\Hr\ReportController;
use App\Http\Controllers\Hr\SettingController;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\EmployeeTaskManagementController;
use App\Http\Controllers\EmployeeTaskManagementPageController;
use App\Http\Controllers\EmployeeTaskStaffController;
use App\Http\Controllers\EmployeeTaskStaffPageController;
use App\Http\Controllers\Hr\DailyReportingController;
use Illuminate\Support\Facades\Route;

// Authentication & Self-Registration Routes
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
Route::post('/register', [AuthController::class, 'register']);
Route::prefix('staff/passkeys')->name('staff.passkeys.')->middleware('throttle:6,1')->group(function () {
    Route::post('/register/options', [StaffPasskeyController::class, 'registrationOptions'])->name('register.options');
    Route::post('/register', [StaffPasskeyController::class, 'register'])->name('register');
    Route::post('/login/options', [StaffPasskeyController::class, 'loginOptions'])->name('login.options');
    Route::post('/login', [StaffPasskeyController::class, 'login'])->name('login');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Authenticated Staff Routes
Route::middleware(['auth'])->group(function () {
    Route::get('/', [AttendanceController::class, 'dashboard'])->middleware('staff.passkey')->name('attendance.dashboard');
    Route::get('/attendance', [AttendanceController::class, 'dashboard'])->middleware('staff.passkey');
    Route::get('/attendance/history', [AttendanceController::class, 'history'])->middleware('staff.passkey')->name('attendance.history');
    Route::get('/staff/daily-reports', [DailyReportController::class, 'index'])->middleware('staff.passkey')->name('staff.daily-reports.index');
    Route::post('/staff/daily-reports', [DailyReportController::class, 'store'])->middleware('staff.passkey')->name('staff.daily-reports.store');

    Route::prefix('staff/tasks')->name('staff.tasks.')->middleware('staff.passkey')->group(function () {
        Route::get('/', [EmployeeTaskStaffController::class, 'index'])->name('index');
        Route::get('/assignments/{assignment}', [EmployeeTaskStaffController::class, 'show'])->name('show');
        Route::post('/assignments/{assignment}/acknowledge', [EmployeeTaskStaffController::class, 'acknowledge'])->name('acknowledge');
        Route::post('/assignments/{assignment}/start', [EmployeeTaskStaffController::class, 'start'])->name('start');
        Route::post('/assignments/{assignment}/updates', [EmployeeTaskStaffController::class, 'update'])->name('updates.store');
        Route::post('/assignments/{assignment}/complete', [EmployeeTaskStaffController::class, 'complete'])->name('complete');
    });

    Route::prefix('staff/my-tasks')->name('staff.my-tasks.')->middleware('staff.passkey')->group(function () {
        Route::get('/', [EmployeeTaskStaffPageController::class, 'index'])->name('index');
        Route::get('/assignments/{assignment}', [EmployeeTaskStaffPageController::class, 'show'])->name('show');
        Route::post('/assignments/{assignment}/acknowledge', [EmployeeTaskStaffPageController::class, 'acknowledge'])->name('acknowledge');
        Route::post('/assignments/{assignment}/start', [EmployeeTaskStaffPageController::class, 'start'])->name('start');
        Route::post('/assignments/{assignment}/updates', [EmployeeTaskStaffPageController::class, 'update'])->name('updates.store');
        Route::post('/assignments/{assignment}/complete', [EmployeeTaskStaffPageController::class, 'complete'])->name('complete');
    });

    Route::prefix('admin/tasks')->name('admin.tasks.')->middleware('admin.console')->group(function () {
        Route::get('/', [EmployeeTaskManagementController::class, 'index'])->name('index');
        Route::post('/', [EmployeeTaskManagementController::class, 'store'])->name('store');
        Route::get('/{task}', [EmployeeTaskManagementController::class, 'show'])->name('show');
        Route::put('/{task}', [EmployeeTaskManagementController::class, 'update'])->name('update');
        Route::put('/{task}/assignments', [EmployeeTaskManagementController::class, 'assignments'])->name('assignments.update');
        Route::post('/{task}/cancel', [EmployeeTaskManagementController::class, 'cancel'])->name('cancel');
    });

    Route::prefix('admin/task-management')->name('admin.task-management.')->middleware('admin.console')->group(function () {
        Route::get('/', [EmployeeTaskManagementPageController::class, 'index'])->name('index');
        Route::get('/create', [EmployeeTaskManagementPageController::class, 'create'])->name('create');
        Route::post('/', [EmployeeTaskManagementPageController::class, 'store'])->name('store');
        Route::get('/{task}/edit', [EmployeeTaskManagementPageController::class, 'edit'])->name('edit');
        Route::get('/{task}', [EmployeeTaskManagementPageController::class, 'show'])->name('show');
        Route::put('/{task}', [EmployeeTaskManagementPageController::class, 'update'])->name('update');
        Route::put('/{task}/assignments', [EmployeeTaskManagementPageController::class, 'assignments'])->name('assignments.update');
        Route::post('/{task}/cancel', [EmployeeTaskManagementPageController::class, 'cancel'])->name('cancel');
    });

    Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn'])->middleware('staff.passkey')->name('attendance.check-in');
    Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut'])->middleware('staff.passkey')->name('attendance.check-out');

    // Staff Payroll Statement
    Route::get('/staff/payroll', [StaffPayrollController::class, 'index'])->middleware('staff.passkey')->name('staff.payroll.index');

    // Administrator-only Deployment Monitor (authorization is enforced in the controller).
    Route::get('/admin/deployments', [DeploymentMonitorController::class, 'index'])->name('admin.deployments.index');
    Route::get('/admin/deployments/data', [DeploymentMonitorController::class, 'data'])->name('admin.deployments.data');

    // Admin Payroll Management Routes
    Route::prefix('admin/payroll')->name('admin.payroll.')->middleware('admin.console')->group(function () {
        Route::get('/', [AdminPayrollController::class, 'index'])->name('index');
        Route::post('/staff/{user}', [AdminPayrollController::class, 'updateStaffProfile'])->name('staff.update');
        Route::post('/deductions/manual', [AdminPayrollController::class, 'storeManualDeduction'])->name('deductions.manual');
        Route::post('/deductions/{deduction}/waive', [AdminPayrollController::class, 'waiveDeduction'])->name('deductions.waive');
        Route::post('/reset', [AdminPayrollController::class, 'executeReset'])->name('reset');
    });

    // Admin Shift Template Routes
    Route::prefix('admin/shifts')->name('admin.shifts.')->middleware('admin.console')->group(function () {
        Route::get('/', [AdminPayrollController::class, 'shiftsIndex'])->name('index');
        Route::post('/', [AdminPayrollController::class, 'storeShift'])->name('store');
        Route::put('/{shift}', [AdminPayrollController::class, 'updateShift'])->name('update');
    });

    // Admin & Management Routes
    Route::prefix('admin/attendance')->name('admin.attendance.')->group(function () {
        Route::get('/', [AdminAttendance::class, 'index'])->name('index');
        Route::get('/analytics', [AdminAttendance::class, 'analytics'])->name('analytics');
        Route::get('/user/{user}', [AdminAttendance::class, 'showUserHistory'])->name('user-history');

        // Account & Device Approvals
        Route::post('/users/{user}/approve', [AdminAttendance::class, 'approveUser'])->name('users.approve');
        Route::post('/users/{user}/reject', [AdminAttendance::class, 'rejectUser'])->name('users.reject');
        Route::post('/credentials/{credential}/approve', [AdminAttendance::class, 'approveCredential'])->name('credentials.approve');
        Route::post('/credentials/{credential}/reject', [AdminAttendance::class, 'rejectCredential'])->name('credentials.reject');

        // Record Corrections
        Route::post('/correct/{record}', [AdminAttendance::class, 'correctRecord'])->name('correct');
        Route::delete('/records/{record}', [AdminAttendance::class, 'destroyRecord'])->name('records.destroy');
        Route::post('/fix-today-timestamps', [AdminAttendance::class, 'fixTodayWatTimestamps'])->name('fix-today-timestamps');
        Route::post('/manual-record', [AdminAttendance::class, 'storeManualRecord'])->name('manual-record');
        Route::post('/deactivate-credential/{credential}', [AdminAttendance::class, 'deactivateCredential'])->name('deactivate-credential');
        Route::post('/allow-replacement/{user}', [AdminAttendance::class, 'allowDeviceReplacement'])->name('allow-replacement');

        // Networks
        Route::get('/networks', [AdminAttendance::class, 'networks'])->name('networks');
        Route::post('/networks', [AdminAttendance::class, 'storeNetwork'])->name('networks.store');
        Route::post('/networks/sync-ip', [AdminAttendance::class, 'syncCurrentIp'])->name('networks.sync-ip');
        Route::post('/networks/auto-update-ip', [AdminAttendance::class, 'autoUpdateOfficeIp'])->name('networks.auto-update-ip');
        Route::put('/networks/{network}', [AdminAttendance::class, 'updateNetwork'])->name('networks.update');
        Route::post('/networks/{network}/toggle', [AdminAttendance::class, 'toggleNetwork'])->name('networks.toggle');
        Route::post('/networks/{network}/refresh-ddns', [AdminAttendance::class, 'refreshDdns'])->name('networks.refresh-ddns');
        Route::delete('/networks/{network}', [AdminAttendance::class, 'destroyNetwork'])->name('networks.destroy');

        // Settings
        Route::get('/settings', [AdminAttendance::class, 'settings'])->name('settings');
        Route::post('/settings', [AdminAttendance::class, 'updateSettings'])->name('settings.update');
    });

    // User Management Routes
    Route::prefix('admin/users')->name('admin.users.')->group(function () {
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::get('/create', [UserManagementController::class, 'create'])->name('create');
        Route::post('/', [UserManagementController::class, 'store'])->name('store');
        Route::get('/{user}', [UserManagementController::class, 'show'])->name('show');
        Route::get('/{user}/edit', [UserManagementController::class, 'edit'])->name('edit');
        Route::put('/{user}', [UserManagementController::class, 'update'])->name('update');
        Route::patch('/{user}/status', [UserManagementController::class, 'updateStatus'])->name('status');
        Route::delete('/{user}', [UserManagementController::class, 'destroy'])->name('destroy');
    });

    // HR Management - server-side restricted to HR and Super Admin.
    Route::middleware('hr_access')->prefix('admin/hr')->name('admin.hr.')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');
        Route::get('/analytics/employees/{employee}', [AnalyticsController::class, 'employee'])->name('analytics.employee');
        Route::get('/analytics/employees/{employee}/export', [AnalyticsController::class, 'exportEmployee'])->name('analytics.employee.export');
        Route::get('/daily-reports', [DailyReportingController::class, 'index'])->name('daily-reports.index');
        Route::get('/daily-reports/history/{employee}', [DailyReportingController::class, 'history'])->name('daily-reports.history');
        Route::get('/daily-reports/employees/{employee}/evaluations/{evaluation}/correct', [DailyReportingController::class, 'correctEvaluationForm'])->name('daily-reports.evaluations.correct');
        Route::post('/daily-reports/employees/{employee}/evaluations/{evaluation}/correct', [DailyReportingController::class, 'correctEvaluation'])->name('daily-reports.evaluations.correct.update');
        Route::get('/daily-reports/report/{report}', [DailyReportingController::class, 'show'])->name('daily-reports.show');
        Route::post('/daily-reports/report/{report}/review', [DailyReportingController::class, 'review'])->name('daily-reports.review');
        Route::post('/daily-reports/excuse', [DailyReportingController::class, 'excuse'])->name('daily-reports.excuse');
        Route::get('/daily-reports/evaluate/{employee}', [DailyReportingController::class, 'evaluationForm'])->name('daily-reports.evaluate.form');
        Route::post('/daily-reports/evaluate/{employee}', [DailyReportingController::class, 'evaluate'])->name('daily-reports.evaluate');

        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
        Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
        Route::post('/employees/{employee}/passport-photo', [EmployeeController::class, 'uploadPassportPhoto'])->name('employees.passport.upload');
        Route::delete('/employees/{employee}/passport-photo', [EmployeeController::class, 'deletePassportPhoto'])->name('employees.passport.destroy');
        Route::get('/employees/{employee}/passport-photo', [EmployeeController::class, 'passportPhoto'])->name('employees.passport.show');
        Route::post('/employees/{employee}/id-card-signature', [EmployeeController::class, 'uploadIdCardSignature'])->name('employees.signature.upload');
        Route::delete('/employees/{employee}/id-card-signature', [EmployeeController::class, 'deleteIdCardSignature'])->name('employees.signature.destroy');

        Route::post('/employees/{employee}/id-card/generate', [IdCardController::class, 'generate'])->name('employees.id-card.generate');
        Route::get('/employees/{employee}/id-card', [IdCardController::class, 'preview'])->name('employees.id-card.preview');
        Route::get('/employees/{employee}/id-card/pdf', [IdCardController::class, 'downloadPdf'])->name('employees.id-card.download');

        Route::get('/organization', [OrganizationController::class, 'index'])->name('organization.index');
        Route::post('/departments', [OrganizationController::class, 'storeDepartment'])->name('departments.store');
        Route::put('/departments/{department}', [OrganizationController::class, 'updateDepartment'])->name('departments.update');
        Route::patch('/departments/{department}/toggle', [OrganizationController::class, 'toggleDepartment'])->name('departments.toggle');
        Route::delete('/departments/{department}', [OrganizationController::class, 'destroyDepartment'])->name('departments.destroy');
        Route::post('/positions', [OrganizationController::class, 'storePosition'])->name('positions.store');
        Route::put('/positions/{position}', [OrganizationController::class, 'updatePosition'])->name('positions.update');
        Route::patch('/positions/{position}/toggle', [OrganizationController::class, 'togglePosition'])->name('positions.toggle');
        Route::delete('/positions/{position}', [OrganizationController::class, 'destroyPosition'])->name('positions.destroy');

        Route::get('/employment', [EmploymentController::class, 'index'])->name('employment.index');

        Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('/employees/{employee}/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/settings/id-card-signature/{company}', [SettingController::class, 'uploadIdCardHrSignature'])
            ->where('company', 'ARTSCI|AFC')
            ->name('settings.id-card-signature.upload');
        Route::delete('/settings/id-card-signature/{company}', [SettingController::class, 'deleteIdCardHrSignature'])
            ->where('company', 'ARTSCI|AFC')
            ->name('settings.id-card-signature.destroy');
    });
});
