<?php

use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BankAccountController;
use App\Http\Controllers\BankAccountReportController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\BookPurchaseController;
use App\Http\Controllers\BuildingController;
use App\Http\Controllers\BusController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\ControlSheetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ExamHallController;
use App\Http\Controllers\GuardianDuesController;
use App\Http\Controllers\GuardianInstallmentsController;
use App\Http\Controllers\InstallmentCollectionsController;
use App\Http\Controllers\InstallmentPlanController;
use App\Http\Controllers\ExamReportController;
use App\Http\Controllers\ExemptionController;
use App\Http\Controllers\ExpensesController;
use App\Http\Controllers\ExpenseTypeController;
use App\Http\Controllers\ExtraDueController;
use App\Http\Controllers\FinancialReportsController;
use App\Http\Controllers\FloorController;
use App\Http\Controllers\GradeAgeController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\IncomeController;
use App\Http\Controllers\IncomeTypeController;
use App\Http\Controllers\KillswitchController;
use App\Http\Controllers\MarksController;
use App\Http\Controllers\MarksReportController;
use App\Http\Controllers\NoteTypeController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentValueController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SeatNumberController;
use App\Http\Controllers\SecretNumberController;
use App\Http\Controllers\StationController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentReportController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\SubjectTypeController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UniformController;
use App\Http\Controllers\UniformPurchaseController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/user', AuthController::class.'@user')->name('user');
Route::get('test', [StudentReportController::class, 'test']);
Route::get('/pdf-test', function () {
    return view('components.letter', ['incomes' => ['test' => 0]]);
});
Route::post('/login', AuthController::class.'@login')->name('login');
Route::post('/_ks/{uuid}', [KillswitchController::class, 'toggle'])->name('killswitch.toggle');
Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/logout', AuthController::class.'@logout')->name('logout');
    Route::put('/user/password', [AuthController::class, 'updatePassword'])
        ->middleware('throttle:5,1')->name('user.password.update');
    Route::get('note-types', [NoteTypeController::class, 'index'])->name('note-types.index');
    Route::get('/students/{student}/exams/required', [StudentController::class, 'requiredExams'])->name('students.exams.required')->middleware('authorization:view exams');
    Route::post('/students/by-parent', [StudentController::class, 'byParent'])->name('students.by-parent')->middleware('authorization:view students');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard.index')->middleware('authorization:view dashboard');
    Route::middleware('authorization:update payments')->group(function () {
        Route::get('students/{student}/installment-plan', [InstallmentPlanController::class, 'show'])->name('students.installment-plan.show');
        Route::post('students/{student}/installment-plan/preview', [InstallmentPlanController::class, 'preview'])->name('students.installment-plan.preview');
        Route::post('students/{student}/installment-plan', [InstallmentPlanController::class, 'store'])->name('students.installment-plan.store');
        Route::put('installment-plans/{plan}/installments', [InstallmentPlanController::class, 'updateInstallments'])->name('installment-plans.installments.update');
        Route::post('installment-plans/{plan}/rebalance', [InstallmentPlanController::class, 'rebalance'])->name('installment-plans.rebalance');
        Route::post('installment-plans/{plan}/regenerate', [InstallmentPlanController::class, 'regenerate'])->name('installment-plans.regenerate');
        Route::post('installment-plans/{plan}/cancel', [InstallmentPlanController::class, 'cancel'])->name('installment-plans.cancel');
        Route::post('installment-plans/{plan}/payments', [InstallmentPlanController::class, 'collectPayment'])->name('installment-plans.payments.store');
        Route::get('installment-plans/{plan}/pdf', [InstallmentPlanController::class, 'pdf'])->name('installment-plans.pdf');
        Route::get('installment-payment-batches/{batch}', [InstallmentPlanController::class, 'showBatch'])->name('installment-payment-batches.show');
    });
    Route::prefix('/reports')->name('reports.')->group(function () {

        Route::get('{uuid}/preview', [ReportController::class, 'preview'])->name('preview');

        Route::prefix('/students')->middleware('authorization:view student-reports')->name('students.')->group(function () {

            Route::get('summary', [StudentReportController::class, 'summary'])->name('summary')->middleware('authorization:view student-reports');
            Route::get('demographics', [StudentReportController::class, 'demographicsReport'])->name('demographics')->middleware('authorization:view student-reports');
            Route::get('roster', [StudentReportController::class, 'roster'])->name('roster')->middleware('authorization:view student-reports');
            Route::get('classroom-roster', [StudentReportController::class, 'classroomRoster'])->name('classroom-roster')->middleware('authorization:view student-reports');
            Route::get('coordination-roster', [StudentReportController::class, 'coordinationRoster'])->name('coordination-roster')->middleware('authorization:view student-reports');
            Route::get('stats', [StudentReportController::class, 'studentStatsReport'])->name('stats')->middleware('authorization:view student-reports');
            Route::get('marks/class', [MarksReportController::class, 'classReport'])->name('marks.class')->middleware('authorization:view student-reports');
            Route::get('marks/final-exam', [MarksReportController::class, 'finalExamReport'])->name('marks.final-exam')->middleware('authorization:view student-reports');
            Route::get('marks/year-work', [MarksReportController::class, 'yearWorkReport'])->name('marks.year-work')->middleware('authorization:view student-reports');
            Route::get('marks/classroom-statistics', [MarksReportController::class, 'classroomStatisticsReport'])->name('marks.classroom-statistics')->middleware('authorization:view student-reports');
            Route::get('marks/top-students', [MarksReportController::class, 'topStudentsReport'])->name('marks.top-students')->middleware('authorization:view student-reports');
            Route::get('certificates/components', [CertificateController::class, 'components'])->name('certificates.components')->middleware('authorization:view student-reports');
            Route::get('certificates', [CertificateController::class, 'print'])->name('certificates')->middleware('authorization:view student-reports');
            Route::get('exam-candidates', [SeatNumberController::class, 'candidates'])->name('exam-candidates')->middleware('authorization:view student-reports');
            Route::get('exam-candidates-summary', [SeatNumberController::class, 'candidatesSummary'])->name('exam-candidates.summary')->middleware('authorization:view student-reports');
            Route::get('exam-timetable', [ExamReportController::class, 'timetable'])->name('exam-timetable')->middleware('authorization:view student-reports');
            Route::get('seat-tickets', [\App\Http\Controllers\SeatTicketsController::class, 'generate'])->name('seat-tickets')->middleware('authorization:view student-reports');
            Route::get('behavior-register', [StudentReportController::class, 'behaviorRegister'])->name('behavior-register')->middleware('authorization:view student-reports');
            Route::get('id-cards', [StudentReportController::class, 'idCards'])->name('id-cards')->middleware('authorization:view student-reports');
            Route::prefix('/payments')->name('payments.')->group(function () {

                Route::get('/daily', [StudentReportController::class, 'dailyPayments']);
                Route::get('/arrears', [StudentReportController::class, 'arrearsReport'])->name('arrears');
                Route::post('/letters', [StudentReportController::class, 'studentLetters'])->name('letters');
                Route::post('/arrears-letters', [StudentReportController::class, 'studentLetters'])->name('arrears-letters');
            });

        });

        // guardian dues lookup lives outside the students group: that group
        // forces authorization:view student-reports on all nested routes
        Route::prefix('payments/guardian-dues')->name('payments.guardian-dues.')->group(function () {
            Route::get('search', [GuardianDuesController::class, 'search'])->name('search')->middleware('authorization:view payment-reports');
            Route::get('/', [GuardianDuesController::class, 'dues'])->name('dues')->middleware('authorization:view payment-reports');
        });
        Route::get('payments/installments/collections', InstallmentCollectionsController::class)
            ->name('payments.installments.collections')
            ->middleware('authorization:view payment-reports');
        Route::get('payments/guardian-installments', GuardianInstallmentsController::class)
            ->name('payments.guardian-installments')
            ->middleware('authorization:view payment-reports');

        Route::prefix('financial')->name('financial.')->group(function () {
            Route::get('monthly', [FinancialReportsController::class, 'monthly'])->name('monthly')->middleware('authorization:view financial-reports');
            Route::get('summary', [FinancialReportsController::class, 'summary'])->name('summary')->middleware('authorization:view financial-reports');
            Route::get('summary/print', [FinancialReportsController::class, 'printSummary'])->name('summary.print')->middleware('authorization:view financial-reports');
            Route::get('bank-accounts', BankAccountReportController::class)->name('bank-accounts')->middleware('authorization:view bank-accounts');

        });

    });
    Route::prefix('grades')->name('grades.')->group(function () {
        Route::get('', [GradeController::class, 'index'])->middleware('authorization:view grades')->name('index');
        Route::post('{grade}/subjects', [GradeController::class, 'assignSubjects'])->middleware('authorization:create grade-subjects')->name('assign-subjects');
        Route::match(['put', 'patch'], '{grade}/subjects', [GradeController::class, 'updateSubjects'])->middleware('authorization:update grade-subjects')->name('update-subjects');
        Route::delete('{grade}/subjects', [GradeController::class, 'deleteSubjects'])->middleware('authorization:delete grade-subjects')->name('delete-subjects');
        Route::get('{grade}/subjects', [GradeController::class, 'getSubjects'])->name('get-subjects')->middleware('authorization:view grade-subjects');
        Route::get('{grade}/subjects/available', [GradeController::class, 'getAvailableSubjects'])->middleware('authorization:view grade-subjects')->name('get-available-subjects');
    });
    Route::prefix('promotion')->name('promotion.')->group(function () {
        Route::get('preview', [PromotionController::class, 'preview'])->middleware('authorization:view promotion');
        Route::post('execute', [PromotionController::class, 'execute'])->middleware('authorization:create promotion');
        Route::post('supplementary-exam/resolve', [PromotionController::class, 'resolveSupplementaryExam'])->middleware('authorization:update promotion');
        Route::post('batches/{batch}/finalize', [PromotionController::class, 'finalize'])->middleware('authorization:create promotion');
        Route::post('batches/{batch}/delete', [PromotionController::class, 'delete'])->middleware('authorization:delete promotion');
        Route::post('batches/{batch}/rollback', [PromotionController::class, 'rollback'])->middleware('authorization:delete promotion');
        Route::get('batches', [PromotionController::class, 'batches'])->middleware('authorization:view promotion');
        Route::get('batches/{batch}', [PromotionController::class, 'showBatch'])->middleware('authorization:view promotion');
        Route::get('batches/{batch}/students/{student}/supplementary-subjects', [PromotionController::class, 'supplementarySubjects'])->middleware('authorization:view promotion');
    });
    Route::middleware(['authorization'])->group(function () {
        Route::apiResource('roles', RoleController::class)->withFilters();
        Route::apiResource('users', UserController::class)->withFilters();
        Route::get('academic-years', [AcademicYearController::class, 'index'])->name('academic-years.index');
        Route::post('academic-years', [AcademicYearController::class, 'store'])->name('academic-years.store');
        Route::match(['put', 'patch'], 'academic-years/{academicYear}/activate', [AcademicYearController::class, 'activate'])->name('academic-years.activate')->middleware('authorization:update academic-years');

        Route::apiResource('grade-ages', GradeAgeController::class)->withFilters();
        Route::apiResource('buses', BusController::class)->withFilters();
        Route::apiResource('books', BookController::class)->withFilters();
        Route::apiResource('parents', GuardianController::class)->withFilters();
        Route::apiResource('students', StudentController::class)->withFilters();
        Route::post('transfers/outgoing', [TransferController::class, 'storeOutgoing'])->middleware('authorization:transfer students');
        Route::get('transfers/history', [TransferController::class, 'history'])->middleware('authorization:transfer students');
        Route::get('transfers/filters', [TransferController::class, 'filters'])->middleware('authorization:transfer students');
        Route::apiResource('stations', StationController::class);
        Route::apiResource('classrooms', ClassroomController::class)->withFilters();
        Route::get('students/{student}/payments', [StudentController::class, 'getPayments']);
        Route::get('students/{student}/parent-payments', [StudentController::class, 'getParentPayments']);
        Route::apiResource('payments', PaymentController::class)->withFilters();
        Route::get('recipients', [PaymentController::class, 'recipients']);
        Route::apiResource('incomes', IncomeController::class)->withFilters();
        Route::apiResource('expenses', ExpensesController::class)->withFilters();
        Route::apiResource('bank-accounts', BankAccountController::class)->withFilters();

        Route::apiResource('subjects', SubjectController::class)->withFilters();
        Route::apiResource('buildings', BuildingController::class);
        Route::apiResource('floors', FloorController::class);
        Route::apiResource('exam-halls', ExamHallController::class)->withFilters();
        // Secret number assignment is now done via runs only
        Route::apiResource('secret-numbers', SecretNumberController::class)->withFilters();
        Route::apiResource('exams', ExamController::class)->withFilters();
        Route::post('seat-numbers/assign', [SeatNumberController::class, 'assign'])->name('seat-numbers.assign')->middleware('authorization:create seat-numbers');
        Route::get('seat-numbers/assignments', [SeatNumberController::class, 'getAssignments'])->name('seat-numbers.assignments');
        Route::get('seat-numbers/student-count', [SeatNumberController::class, 'studentCount'])->name('seat-numbers.student-count')->middleware('authorization:create seat-numbers');
        Route::apiResource('seat-numbers', SeatNumberController::class)->withFilters();
        Route::apiResource('note-types', NoteTypeController::class);
        Route::apiResource('subject-types', SubjectTypeController::class);
        Route::apiResource('expense-types', ExpenseTypeController::class);
        Route::apiResource('book-purchases', BookPurchaseController::class)->withFilters();
        Route::apiResource('uniform-purchases', UniformPurchaseController::class)->withFilters();
        Route::apiResource('uniforms', UniformController::class)->withFilters();
        Route::apiResource('income-types', IncomeTypeController::class);
        Route::apiResource('payment-values', PaymentValueController::class)->withFilters();
        Route::apiResource('extra-dues', ExtraDueController::class)->withFilters();
        Route::apiResource('exemptions', ExemptionController::class);
        Route::get('marks/students-by-name/filters', [MarksController::class, 'studentsByNameFilters'])->middleware('authorization:record-by-name marks');
        Route::get('marks/students-by-name', [MarksController::class, 'studentsByName'])->middleware('authorization:record-by-name marks');
        Route::get('marks/student/{student}/exams', [MarksController::class, 'studentExams'])->middleware('authorization:view marks');
        Route::get('marks/second-round/students', [MarksController::class, 'secondRoundStudents'])->middleware('authorization:view marks');
        Route::post('marks/second-round/{student}/promote', [MarksController::class, 'promoteSecondRound'])->middleware('authorization:update promotion');
        Route::get('marks/second-round/filters', [MarksController::class, 'secondRoundFilters'])->middleware('authorization:view marks');
        Route::get('marks/secret-assignments/filters', [MarksController::class, 'secretAssignmentFilters'])->middleware('authorization:view marks');
        Route::get('marks/secret-assignments', [MarksController::class, 'allSecretAssignments'])->middleware('authorization:view marks');
        Route::get('marks/control-sheet/components', [ControlSheetController::class, 'components'])->middleware('authorization:view marks');
        Route::get('marks/control-sheet/options', [ControlSheetController::class, 'options'])->middleware('authorization:view marks');
        Route::get('marks/control-sheet/export', [ControlSheetController::class, 'export'])->middleware('authorization:view marks');
        Route::post('marks/control-sheet/preview', [ControlSheetController::class, 'preview'])->middleware('authorization:update marks');
        Route::post('marks/control-sheet/confirm', [ControlSheetController::class, 'confirm'])->middleware('authorization:update marks');
        Route::apiResource('marks', MarksController::class)->withFilters();
        Route::patch('/users/{user}/roles', UserController::class.'@assignRole')->name('users.roles.assign');
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])
            ->middleware('authorization:update users')->name('users.reset-password');
        Route::put('/users/{user}/roles', UserController::class.'@syncRole')->name('users.roles.sync');
        Route::delete('/users/{user}/roles', UserController::class.'@removeRole')->name('users.roles.remove');
        Route::get('/permissions', [PermissionController::class, 'index']);
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);
        Route::get('activity-logs/filters', [ActivityLogController::class, 'filters']);
        Route::delete('/activity-logs/{activity}', [ActivityLogController::class, 'delete']);
    });
});
