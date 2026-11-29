<?php

use App\Http\Middleware\NormalizeArabicNumbers;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

test('it converts eastern arabic numerals to western arabic in requests', function () {
    $middleware = new NormalizeArabicNumbers;

    $request = Request::create('/api/test', 'POST', [
        'nid' => '٢٩٩٠١٠١١٢٣٤٥٦٧',
        'phone' => '٠١٠١٢٣٤٥٦٧٨',
        'amount' => '٥٠٠',
        'password' => 'Secret١٢٣!',
        'password_confirmation' => 'Secret١٢٣!',
        'details' => [
            'age' => '١٢',
            'code' => 'ABC-٤٥',
        ],
    ]);

    $response = $middleware->handle($request, function ($req) {
        expect($req->input('nid'))->toBe('29901011234567')
            ->and($req->input('phone'))->toBe('01012345678')
            ->and($req->input('amount'))->toBe('500')
            ->and($req->input('password'))->toBe('Secret١٢٣!')
            ->and($req->input('password_confirmation'))->toBe('Secret١٢٣!')
            ->and($req->input('details.age'))->toBe('12')
            ->and($req->input('details.code'))->toBe('ABC-45');

        return new Response('ok', 200);
    });

    expect($response->getStatusCode())->toBe(200);
});

test('it leaves uploaded files intact on multipart requests', function () {
    $middleware = new NormalizeArabicNumbers;
    $file = UploadedFile::fake()->create('photo.jpg', 10);

    $request = Request::create('/api/test', 'POST', ['amount' => '٥٠٠'], [], ['photo' => $file]);

    $response = $middleware->handle($request, function ($req) {
        expect($req->input('amount'))->toBe('500')
            ->and($req->file('photo'))->toBeInstanceOf(UploadedFile::class);

        return new Response('ok', 200);
    });

    expect($response->getStatusCode())->toBe(200);
});

test('it skips nested password keys', function () {
    $middleware = new NormalizeArabicNumbers;

    $request = Request::create('/api/test', 'POST', ['user' => ['password' => 'Secret١٢٣', 'age' => '١٢']]);

    $middleware->handle($request, function ($req) {
        expect($req->input('user.password'))->toBe('Secret١٢٣')
            ->and($req->input('user.age'))->toBe('12');

        return new Response('ok', 200);
    });
});

test('it converts western arabic numerals to eastern arabic numerals', function () {
    expect(NormalizeArabicNumbers::toArabicNumerals('1234567890'))->toBe('١٢٣٤٥٦٧٨٩٠')
        ->and(NormalizeArabicNumbers::toArabicNumerals(2025))->toBe('٢٠٢٥')
        ->and(NormalizeArabicNumbers::toArabicNumerals('Grade 1/2'))->toBe('Grade ١/٢');
});
