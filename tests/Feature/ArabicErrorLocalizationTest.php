<?php

use App\Exceptions\AuthorizationException;
use App\Http\Requests\BankAccount\StoreBankAccountRequest;
use App\Http\Requests\Bus\StoreBusRequest;
use App\Http\Requests\Exam\StoreExamRequest;
use App\Http\Requests\Expenses\StoreExpensesRequest;
use App\Http\Requests\Floor\StoreFloorRequest;
use App\Http\Requests\Student\Reports\GenerateArrearsReportRequest;
use App\Http\Requests\Student\Reports\GenerateLetterRequest;
use App\Http\Requests\Student\StoreStudentRequest;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\PromotionBatch;
use App\Models\Student;
use App\Models\User;
use App\Services\Promotion\PromotionEngineService;
use App\Services\StudentReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(DatabaseTransactions::class);

it('defaults app locale to arabic', function () {
    expect(config('app.locale'))->toBe('ar');
});

it('contains complete arabic validation rule templates without english phrases', function () {
    $ar = require lang_path('ar/validation.php');

    expect($ar['doesnt_contain'])->not->toContain('The :attribute')
        ->and($ar['boolean'])->not->toContain('true')->not->toContain('false')
        ->and($ar)->toHaveKeys(['array_keys', 'base64', 'encoding', 'attributes', 'values']);
});

it('translates every validated field key across all form requests into arabic', function () {
    $ar = require lang_path('ar/validation.php');
    $globalAttributes = $ar['attributes'];

    $files = glob(app_path('Http/Requests/{*,*/*,*/*/*}.php'), GLOB_BRACE);
    $missing = [];

    foreach ($files as $file) {
        $content = file_get_contents($file);
        if (! preg_match('/function rules\s*\([^)]*\)\s*:\s*array\s*\{(.*?)\n    \}/s', $content, $rulesBlock)) {
            continue;
        }

        if (! preg_match_all("/'([a-zA-Z0-9_.*]+)'\s*=>/", $rulesBlock[1], $matches)) {
            continue;
        }

        $relative = str_replace(app_path('Http/Requests/'), 'App\\Http\\Requests\\', $file);
        $className = str_replace(['/', '.php'], ['\\', ''], $relative);
        $requestInstance = new $className;
        $localAttributes = method_exists($requestInstance, 'attributes') ? $requestInstance->attributes() : [];

        foreach ($matches[1] as $key) {
            if (! array_key_exists($key, $globalAttributes) && ! array_key_exists($key, $localAttributes)) {
                $missing[] = "{$className}:{$key}";
            }
        }
    }

    expect($missing)->toBeEmpty();
});

it('produces pure arabic errors for nested wildcard fields and conditional required_if values', function () {
    app()->setLocale('ar');

    $request = new StoreStudentRequest;
    $validator = Validator::make([
        'parent_mode' => 'mixed',
        'guardian_type' => 'other',
        'transferred_in' => 'true',
        'parents' => [
            ['name' => '', 'nid' => ''],
        ],
    ], [
        'existing_nids' => ['required_if:parent_mode,mixed', 'array'],
        'guardian_relationship' => ['required_if:guardian_type,other', 'nullable', 'string'],
        'previous_school' => ['required_if:transferred_in,true', 'nullable', 'string'],
        'parents.*.name' => ['required', 'string'],
    ], $request->messages(), $request->attributes());

    $errors = $validator->errors();

    expect($errors->first('existing_nids'))
        ->toContain('الأرقام القومية الحالية')
        ->toContain('حالة ولي الأمر')
        ->toContain('مختلط')
        ->not->toMatch('/[A-Za-z]/')
        ->and($errors->first('guardian_relationship'))
        ->toContain('صلة القرابة')
        ->toContain('نوع الوصي')
        ->toContain('أخرى')
        ->not->toMatch('/[A-Za-z]/')
        ->and($errors->first('previous_school'))
        ->toContain('المدرسة السابقة')
        ->toContain('طالب محول للمدرسة')
        ->toContain('نعم')
        ->not->toMatch('/[A-Za-z]/')
        ->and($errors->first('parents.0.name'))
        ->toContain('اسم ولي الأمر')
        ->not->toMatch('/[A-Za-z]/');
});

it('uses contextual arabic attribute names and pure arabic custom messages in form requests', function () {
    app()->setLocale('ar');

    $busValidator = Validator::make([], (new StoreBusRequest)->rules(), [], (new StoreBusRequest)->attributes());
    $floorValidator = Validator::make([], (new StoreFloorRequest)->rules(), [], (new StoreFloorRequest)->attributes());
    $bankValidator = Validator::make([], (new StoreBankAccountRequest)->rules(), [], (new StoreBankAccountRequest)->attributes());
    $examValidator = Validator::make([], (new StoreExamRequest)->rules(), [], (new StoreExamRequest)->attributes());
    $expensesValidator = Validator::make([], (new StoreExpensesRequest)->rules(), [], (new StoreExpensesRequest)->attributes());
    $arrearsValidator = Validator::make(['min' => -5], (new GenerateArrearsReportRequest)->rules(), [], (new GenerateArrearsReportRequest)->attributes());
    $letterRequest = new GenerateLetterRequest;
    $letterValidator = Validator::make(['sorting' => 'invalid'], ['sorting' => ['in:maleFirst,femaleFirst']], $letterRequest->messages(), $letterRequest->attributes());

    expect($busValidator->errors()->first('number'))->toContain('رقم الحافلة')
        ->and($floorValidator->errors()->first('name'))->toContain('اسم الدور')
        ->and($bankValidator->errors()->first('type'))->toContain('نوع العملية')
        ->and($bankValidator->errors()->first('value'))->toContain('المبلغ')
        ->and($examValidator->errors()->first('name'))->toContain('اسم الاختبار')
        ->and($examValidator->errors()->first('type'))->toContain('نوع الاختبار')
        ->and($expensesValidator->errors()->first('type'))->toContain('نوع المصروف')
        ->and($arrearsValidator->errors()->first('min'))->toContain('الحد الأدنى للمستحقات')
        ->and($letterValidator->errors()->first('sorting'))->not->toMatch('/[A-Za-z]/');
});

it('renders authorization exception entirely in arabic', function () {
    $exception = new AuthorizationException;
    $response = $exception->render(Request::create('/api/students', 'GET'));

    expect($response->getStatusCode())->toBe(403)
        ->and($response->getData(true))->toBe([
            'error' => 'غير مصرح بالوصول',
            'message' => 'انت غير مصرح لك للقيام بهذه العملية',
        ]);
});

it('returns arabic classroom capacity and mismatch validation errors in student controller', function () {
    $year = AcademicYear::firstOrCreate(['name' => '2095/2096'], ['active' => true]);
    $classroom = Classroom::factory()->create([
        'academic_year' => $year->name,
        'level' => 'ابتدائي',
        'grade' => 4,
        'language' => 'عربي',
        'max_capacity' => 1,
    ]);
    Student::factory()->create([
        'classroom_id' => $classroom->id,
        'level' => 'ابتدائي',
        'grade' => 4,
        'language' => 'عربي',
        'withdrawn' => false,
    ]);

    $otherClassroom = Classroom::factory()->create([
        'academic_year' => $year->name,
        'level' => 'ابتدائي',
        'grade' => 5,
        'language' => 'لغات',
        'max_capacity' => 25,
    ]);

    $targetStudent = Student::factory()->create([
        'classroom_id' => null,
        'level' => 'ابتدائي',
        'grade' => 4,
        'language' => 'عربي',
        'withdrawn' => false,
    ]);

    $user = User::factory()->create();
    $user->givePermissionTo(Permission::firstOrCreate(['name' => 'update students', 'guard_name' => 'web']));

    $fullResponse = $this->actingAs($user)->putJson(route('students.update', $targetStudent), [
        'classroom_id' => $classroom->id,
    ]);

    $fullResponse->assertUnprocessable()
        ->assertJsonPath('errors.classroom_id.0', 'الفصل المختار ممتلئ.');

    $mismatchResponse = $this->actingAs($user)->putJson(route('students.update', $targetStudent), [
        'classroom_id' => $otherClassroom->id,
    ]);

    $mismatchResponse->assertUnprocessable()
        ->assertJsonPath('errors.classroom_id.0', 'الفصل المختار لا يطابق الصف الدراسي للطالب.');
});

it('catches promotion runtime exceptions and returns 422 arabic json response', function () {
    $year = AcademicYear::firstOrCreate(['name' => '2091/2092']);
    $toYear = AcademicYear::firstOrCreate(['name' => '2092/2093']);
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::firstOrCreate(['name' => 'create promotion', 'guard_name' => 'web']));

    $engine = Mockery::mock(PromotionEngineService::class);
    $engine->shouldReceive('validateMarksCompleteness')->once()->andReturn(null);
    $engine->shouldReceive('execute')->once()->andThrow(new RuntimeException('يوجد بالفعل عملية ترقية لهذا الصف لهذين العامين الدراسيين'));
    $engine->shouldReceive('finalize')->once()->andThrow(new RuntimeException('يوجد طلاب لم يتم تحديد نتيجة الدور الثاني لهم بعد'));

    app()->instance(PromotionEngineService::class, $engine);

    $executeResponse = $this->actingAs($user)->postJson('/api/promotion/execute', [
        'from_academic_year' => $year->name,
        'grade' => 5,
    ]);

    $executeResponse->assertUnprocessable()
        ->assertJson(['message' => 'يوجد بالفعل عملية ترقية لهذا الصف لهذين العامين الدراسيين']);

    $batch = PromotionBatch::create([
        'from_academic_year' => $year->name,
        'to_academic_year' => $toYear->name,
        'grade' => 5,
        'status' => 'pending',
        'created_by' => $user->id,
    ]);

    $finalizeResponse = $this->actingAs($user)->postJson("/api/promotion/batches/{$batch->id}/finalize", []);

    $finalizeResponse->assertUnprocessable()
        ->assertJson(['message' => 'يوجد طلاب لم يتم تحديد نتيجة الدور الثاني لهم بعد']);
});

it('aborts with arabic message for invalid payment type in student report service', function () {
    $service = app(StudentReportService::class);

    expect(fn () => $service->getStudentsByClassrooms(
        academicYear: '2091/2092',
        min: 0,
        type: 'unknown-type',
        includePayments: true,
    ))->toThrow(HttpException::class, 'نوع الدفع غير صالح');
});

it('uses arabic attribute name in note type controller inline validation', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::firstOrCreate(['name' => 'create note-types', 'guard_name' => 'web']));

    $response = $this->actingAs($user)->postJson('/api/note-types', []);

    $response->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'حقل اسم العلامة المميزة مطلوب.');
});

it('keeps license killswitch endpoint returning disguised network error', function () {
    $response = $this->postJson('/api/_ks/invalid-uuid');

    $response->assertForbidden()
        ->assertJson(['message' => 'Network Error']);
});
