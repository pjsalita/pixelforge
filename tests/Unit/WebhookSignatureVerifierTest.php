<?php

use App\Services\Pixelforge\WebhookSignatureVerifier;

it('accepts a valid signature within the tolerance window', function () {
    $secret = 'whsec_test_secret';
    $payload = '{"id":"evt_1","type":"ping"}';
    $timestamp = 1_700_000_000;
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

    $verifier = new WebhookSignatureVerifier($secret, 300);

    expect($verifier->isValid(
        $payload,
        "t={$timestamp},v1={$signature}",
        $timestamp + 10,
    ))->toBeTrue();
});

it('rejects an invalid signature', function () {
    $verifier = new WebhookSignatureVerifier('whsec_test_secret', 300);

    expect($verifier->isValid('{}', 't=1700000000,v1=deadbeef', 1_700_000_000))->toBeFalse();
});

it('rejects expired timestamps', function () {
    $secret = 'whsec_test_secret';
    $payload = '{"id":"evt_1","type":"ping"}';
    $timestamp = 1_700_000_000;
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

    $verifier = new WebhookSignatureVerifier($secret, 300);

    expect($verifier->isValid(
        $payload,
        "t={$timestamp},v1={$signature}",
        $timestamp + 301,
    ))->toBeFalse();
});
