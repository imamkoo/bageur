<?php

use App\Support\EducationLevel;

it('labels each jenjang with its school equivalent', function () {
    expect(EducationLevel::label('SD'))->toBe('SD-MI')
        ->and(EducationLevel::label('SMP'))->toBe('SMP-MTs')
        ->and(EducationLevel::label('SMA'))->toBe('SMA-MA')
        ->and(EducationLevel::label('UMUM'))->toBe('UMUM');
});

it('keeps unknown or empty levels readable', function () {
    expect(EducationLevel::label(null))->toBe('-')
        ->and(EducationLevel::label('Lain'))->toBe('Lain');
});

it('builds select options with and without umum', function () {
    expect(EducationLevel::options())->toBe([
        'SD' => 'SD-MI',
        'SMP' => 'SMP-MTs',
        'SMA' => 'SMA-MA',
        'UMUM' => 'UMUM',
    ])->and(EducationLevel::options(includeUmum: false))->toBe([
        'SD' => 'SD-MI',
        'SMP' => 'SMP-MTs',
        'SMA' => 'SMA-MA',
    ]);
});
