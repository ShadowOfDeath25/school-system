<?php

use App\Models\Grade;
use App\Models\Subject;
use App\Models\SubjectType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

beforeEach(function () {
    SubjectType::firstOrCreate(['name' => 'academic']);
    $this->grade = Grade::firstOrCreate(['grade' => 5], ['name' => 'الصف الخامس']);
    $this->subject = Subject::factory()->create(['name' => 'مادة التحقق', 'language' => 'عربي']);

    $user = User::factory()->create(['email' => 'gs_val_' . uniqid() . '@example.com']);
    foreach (['create grade-subjects', 'update grade-subjects', 'view grade-subjects'] as $perm) {
        Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
    }
    $user->givePermissionTo(['create grade-subjects', 'update grade-subjects', 'view grade-subjects']);
    Sanctum::actingAs($user);
});

it('persists and clears final_min_marks on assign and update', function () {
    $createRes = $this->postJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 50,
        'final_min_marks' => 25,
        'semester' => 'الاول',
        'language' => 'عربي',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ])->assertSuccessful();

    $created = collect($createRes->json('data'))->firstWhere('subject_id', $this->subject->id);
    expect((float) $created['final_min_marks'])->toBe(25.0);

    $updateRes = $this->putJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 50,
        'final_min_marks' => null,
        'semester' => 'الاول',
        'language' => 'عربي',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ])->assertSuccessful();

    $updated = collect($updateRes->json('data'))->firstWhere('subject_id', $this->subject->id);
    expect($updated['final_min_marks'])->toBeNull();
});

it('rejects final_min_marks greater than single-semester final exam score', function () {
    $this->postJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 50,
        'final_min_marks' => 65,
        'semester' => 'الاول',
        'language' => 'عربي',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors(['final_min_marks']);
});

it('validates final_min_marks cap against averaged year-long final exam score', function () {
    $yearLongComponents = [
        ['id' => 'cw_first_semester', 'name' => 'أعمال - الأول', 'marks' => 20, 'is_final_exam' => false],
        ['id' => 'final_first_semester', 'name' => 'نهائي - الأول', 'marks' => 40, 'is_final_exam' => true],
        ['id' => 'cw_second_semester', 'name' => 'أعمال - الثاني', 'marks' => 20, 'is_final_exam' => false],
        ['id' => 'final_second_semester', 'name' => 'نهائي - الثاني', 'marks' => 40, 'is_final_exam' => true],
    ];

    // Average final max is 40, so 45 must fail
    $this->postJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 60,
        'final_min_marks' => 45,
        'semester' => 'طوال العام',
        'language' => 'عربي',
        'components' => $yearLongComponents,
    ])->assertUnprocessable()->assertJsonValidationErrors(['final_min_marks']);

    // Exactly 40 must succeed
    $this->postJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 60,
        'final_min_marks' => 40,
        'semester' => 'طوال العام',
        'language' => 'عربي',
        'components' => $yearLongComponents,
    ])->assertSuccessful();
});

it('rejects components flagged as both monthly and final exam', function () {
    $this->postJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 10,
        'semester' => 'الاول',
        'language' => 'عربي',
        'components' => [
            ['id' => 'bad', 'name' => 'شهري ونهائي', 'marks' => 20, 'is_final_exam' => true, 'is_monthly_exam' => true],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors(['components.0.is_final_exam']);
});

it('checks existing pivot final_min_marks against updated components when final_min_marks is omitted', function () {
    $this->postJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 50,
        'final_min_marks' => 35,
        'semester' => 'الاول',
        'language' => 'عربي',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ])->assertSuccessful();

    // Now lower final component marks to 30 while omitting final_min_marks (35 remains on pivot)
    $this->putJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 40,
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 70, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 30, 'is_final_exam' => true],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors(['final_min_marks']);
});

it('returns 422 instead of 500 when components input is malformed', function () {
    $this->postJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 10,
        'semester' => 'الاول',
        'language' => 'عربي',
        'components' => 'bad',
    ])->assertUnprocessable();

    $this->putJson("/api/grades/{$this->grade->id}/subjects", [
        'subject_id' => $this->subject->id,
        'min_marks' => 10,
        'semester' => 'الاول',
        'language' => 'عربي',
        'components' => ['bad'],
    ])->assertUnprocessable();
});
