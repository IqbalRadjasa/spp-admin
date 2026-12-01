<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\BillController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\MajorController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OccupationController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\SchoolProfileController;
use App\Http\Controllers\studentPromotionController;
use App\Http\Controllers\FirstPasswordChangeController;


Route::redirect('/', '/login');

Route::middleware(['auth'])->prefix('onboarding/school')->name('onboarding.school.')->group(function () {
    Route::get('/setup', [SchoolProfileController::class, 'create'])->name('create');
    Route::post('/setup', [SchoolProfileController::class, 'store'])->name('store');
});


// Admin's Routes
Route::middleware([
    'auth',
    'role:admin', 
    'school.profile.completed'
])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('settings')
        ->name('settings.')
        ->group(function () {

            // School Setting Routes
            Route::get('/school', [SchoolProfileController::class, 'edit'])
                ->name('school.edit');

            Route::put('/school/update', [SchoolProfileController::class, 'update'])
                ->name('school.update');

            Route::resource('majors', MajorController::class);

            Route::resource('classrooms', ClassroomController::class);

            Route::resource('academic-years', AcademicYearController::class);

            Route::resource('occupations', OccupationController::class);
        });

    Route::get('/activity-logs', [ActivityLogController::class, 'index'])
        ->name('activity-logs.index');

    // Get Academic Year
    Route::get('/academic-years/getAcademicYear/{academicYear}', [AcademicYearController::class, 'getAcademicYear']);

    // Activate Academic Year
    Route::put('/academic-years/activateAcademicYear/{academicYear}', [AcademicYearController::class, 'activateAcademicYear'])->name('settings.academic-years.activateAcademicYear');

    // Student Promotion's Routes
    Route::resource('students-promotion', StudentPromotionController::class);
    Route::post('/student-promotion/promote', [StudentPromotionController::class, 'promote'])
    ->name('student-promotion.promote');

    // User Management's Routes
    Route::post('users/{user}/status', [UserController::class, 'toggleStatus'])->name('users.status');
    Route::resource('users', UserController::class);
});

// Admin & Staff Routes
Route::middleware([
    'auth',
    'role:admin,tu_staff', 
    'school.profile.completed'
])->group(function () {

    // Student's Routes
    Route::get('/students/searchParent', [StudentController::class, 'searchParent'])->name('students.searchParent');
    Route::resource('students', StudentController::class);

    // Biil's Routes
    Route::get('/bills', [BillController::class, 'index'])
        ->name('bills.index');

    Route::get('/bills/generate', [BillController::class, 'generateForm'])
        ->name('bills.generate.form');

    Route::get('/bills/{bill}/show', [BillController::class, 'show'])
        ->name('bills.show');

    Route::post('/bills/{bill}/escalation-notes', [BillController::class, 'storeEscalationNote'])
        ->name('bills.escalation-notes.store');

    Route::post('/bills/generate', [BillController::class, 'generateBills'])
        ->name('bills.generate');

    Route::get('/bills/list', [BillController::class, 'listBill'])
        ->name('bills.list');

    Route::put('/bills/update-batch', [BillController::class, 'updateBatch'])
        ->name('bills.update-batch');


    // Payment's Routes
    Route::get('/bills/payments/{bill}/create', [PaymentController::class, 'create'])
        ->name('payments.create');

    Route::post('/bill/{bill}/payments', [PaymentController::class, 'store'])
        ->name('payments.store');

    Route::patch('/payments/{payment}/refund', [BillController::class, 'processRefund'])->name('payments.process-refund');

    // Report's Routes
    Route::get('/reports/overdue-report', [ReportController::class, 'overdueReport'])
        ->name('reports.overdue-report');

    Route::get('/reports/payment-report', [ReportController::class, 'paymentReport'])
        ->name('reports.payment-report');

    Route::get('/reports/payment-report/{payment}/show', [ReportController::class, 'show'])
        ->name('reports.payment-report.show');


    // Export's Routes
    Route::get('/reports/overdue/export', [ReportController::class, 'exportOverdue'])
        ->name('reports.overdue.export');

    Route::get('/reports/payments/export', [ReportController::class, 'exportPayments'])
        ->name('reports.payments.export');

    //Receipt's Routes
    Route::get('/payments/{payment}/download-receipt/staff', [PaymentController::class, 'downloadReceipt'])
        ->name('payments.download-receipt.staff');

    // Filter Routes
    Route::get('/classrooms/getAll', [ClassroomController::class, 'getAllClassrooms']);
    Route::get('/classrooms/by-major/{major}', [ClassroomController::class, 'byMajor']);
});

// Parent's Routes
Route::middleware(['auth', 'role:parent'])->prefix('parent')->name('parent.')->group(function () {
    Route::post('/switch-child', [App\Http\Controllers\Parent\DashboardController::class, 'switchChild'])->name('switch-child');

    // Dashboard
    Route::get('/dashboard', [App\Http\Controllers\Parent\DashboardController::class, 'index'])->name('dashboard');

    // Bills
    Route::get('/bills', [App\Http\Controllers\Parent\BillController::class, 'index'])->name('bills.index');
    Route::get('/bills/{bill}/show', [App\Http\Controllers\Parent\BillController::class, 'show'])
        ->name('bills.show');
    Route::post('/bills/{bill}/pay', [App\Http\Controllers\Parent\PaymentController::class, 'generateSnapToken'])->name('bills.pay');

    // Payment History
    Route::get('/payment-history', [App\Http\Controllers\Parent\PaymentHistoryController::class, 'index'])->name('payment-history.index');
});

// Public Routes
Route::middleware([
    'auth',
])->group(
    function () {
        Route::get('/change-first-password', [FirstPasswordChangeController::class, 'edit'])
            ->name('password.first_change');
        Route::post('/change-first-password', [FirstPasswordChangeController::class, 'update'])
            ->name('password.first_change.update');

        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    }
);

Route::get('/payments/{payment}/download-receipt', [PaymentController::class, 'downloadReceipt'])
    ->name('payments.download-receipt')
    ->middleware('signed');

require __DIR__ . '/auth.php';
