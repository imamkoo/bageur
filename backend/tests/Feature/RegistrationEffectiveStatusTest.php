<?php

use App\Models\Registration;

it('reports a pending registration as expired after its payment deadline', function (): void {
    $registration = new Registration(['payment_status' => 'pending']);
    $registration->created_at = now()->subMinutes(61);

    expect($registration->effectivePaymentStatus())->toBe('expired');
});

it('keeps a pending registration while its payment deadline is still open', function (): void {
    $registration = new Registration(['payment_status' => 'pending']);
    $registration->created_at = now()->subMinutes(10);

    expect($registration->effectivePaymentStatus())->toBe('pending');
});

it('prefers a stored payment expiry over the creation window', function (): void {
    $registration = new Registration([
        'payment_status' => 'pending',
        'payment_expires_at' => now()->subMinute(),
    ]);
    $registration->created_at = now()->subMinutes(10);

    expect($registration->effectivePaymentStatus())->toBe('expired');
});

it('never relabels a settled payment as expired', function (): void {
    $registration = new Registration(['payment_status' => 'success']);
    $registration->created_at = now()->subDay();

    expect($registration->effectivePaymentStatus())->toBe('success');
});

it('keeps an already canceled payment canceled', function (): void {
    $registration = new Registration(['payment_status' => 'canceled']);
    $registration->created_at = now()->subDay();

    expect($registration->effectivePaymentStatus())->toBe('canceled');
});
