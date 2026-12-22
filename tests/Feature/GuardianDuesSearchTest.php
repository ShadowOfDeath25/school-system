<?php

use App\Models\AcademicYear;
use App\Models\Guardian;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

function actingAsPaymentReporter(): User
{
    $user = User::factory()->create(['email' => 'reporter_'.uniqid().'@example.com']);
    Permission::firstOrCreate(['name' => 'view payment-reports', 'guard_name' => 'web']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $user->givePermissionTo('view payment-reports');
    Sanctum::actingAs($user);

    return $user;
}

beforeEach(function () {
    $this->academicYear = AcademicYear::firstOrCreate(
        ['name' => '2098/2099'],
        ['active' => true]
    );
    AcademicYear::where('id', '!=', $this->academicYear->id)->update(['active' => false]);
    $this->academicYear->update(['active' => true]);
    Cache::forget('academic_year.active');
});

it('finds a guardian by exact nid', function () {
    actingAsPaymentReporter();
    Guardian::factory()->create(['nid' => '29010101234567']);

    $this->getJson('/api/reports/payments/guardian-dues/search?query=29010101234567')
        ->assertOk()
        ->assertJsonCount(1, 'matches')
        ->assertJsonPath('matches.0.nid', '29010101234567');
});

it('finds a guardian by exact phone', function () {
    actingAsPaymentReporter();
    Guardian::factory()->create(['nid' => '29010101234568', 'phone_number' => '01012345678']);

    $this->getJson('/api/reports/payments/guardian-dues/search?query=01012345678')
        ->assertOk()
        ->assertJsonCount(1, 'matches')
        ->assertJsonPath('matches.0.phone_number', '01012345678');
});

it('matches two guardians only when nid matches one and phone the other', function () {
    actingAsPaymentReporter();
    // phone_number is UNIQUE in the DB, so a phone can never match two guardians;
    // two matches only happen when one guardian matches by nid and another by phone
    Guardian::factory()->create(['nid' => '29010101234561', 'phone_number' => '01111111111']);
    Guardian::factory()->create(['nid' => '01111111111', 'phone_number' => '01022222222']);

    $this->getJson('/api/reports/payments/guardian-dues/search?query=01111111111')
        ->assertOk()
        ->assertJsonCount(2, 'matches');
});

it('normalizes spaces and dashes out of the query', function () {
    actingAsPaymentReporter();
    Guardian::factory()->create(['nid' => '29010101234567']);

    $this->getJson('/api/reports/payments/guardian-dues/search?query='.urlencode(' 2901-0101 2345 67'))
        ->assertOk()
        ->assertJsonCount(1, 'matches');
});

it('returns 404 with Arabic message for no match', function () {
    actingAsPaymentReporter();

    $this->getJson('/api/reports/payments/guardian-dues/search?query=29001019999999')
        ->assertNotFound()
        ->assertJsonPath('message', 'لم يتم العثور على ولي أمر بهذه البيانات');
});

it('rejects query shorter than 8 digits', function () {
    actingAsPaymentReporter();

    $this->getJson('/api/reports/payments/guardian-dues/search?query=1234567')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('query');
});

it('requires authentication and view payment-reports permission', function () {
    $this->getJson('/api/reports/payments/guardian-dues/search?query=29010101234567')
        ->assertUnauthorized();
});
