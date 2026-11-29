<?php

test('fileDataUri encodes files inside public directory as base64 data URIs', function () {
    $fontPath = public_path('fonts/Readex_Pro/ReadexPro-VariableFont_HEXP,wght.ttf');

    $uri = fileDataUri($fontPath);

    expect($uri)->toStartWith('data:font/ttf;base64,');
});

test('fileDataUri rejects paths outside allowed directories', function () {
    expect(fileDataUri(base_path('.env.example')))->toBeNull()
        ->and(fileDataUri(public_path('../.env.example')))->toBeNull()
        ->and(fileDataUri('/etc/passwd'))->toBeNull()
        ->and(fileDataUri(null))->toBeNull();
});

test('pdfInlineCss replaces local font URLs with data URIs', function () {
    $css = pdfInlineCss();

    expect($css)->toContain('data:font/ttf;base64,')
        ->and($css)->not->toContain('../fonts/');
});
