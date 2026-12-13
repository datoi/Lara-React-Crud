<?php

/**
 * Browser security headers (security check, 2026-12-13): on the app shell and
 * on the API, with HSTS only over HTTPS.
 */
it('sends the security headers on the app shell and the API', function (string $path) {
    $response = $this->get('https://localhost'.$path, ['Accept' => 'application/json']);

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
        ->assertHeaderMissing('X-Powered-By');
})->with(['/', '/api/platform/stats', '/api/products/999999']);

it('sends no HSTS over plain HTTP', function () {
    $this->get('http://localhost/')->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('sends HSTS when Cloudflare and Railway forward an HTTPS visit', function () {
    // Production: the app is reached over HTTP from Railway's edge, which
    // forwards the visitor's scheme.
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->get('http://localhost/', ['X-Forwarded-Proto' => 'https'])
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});
