<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  SecurityHeadersTest  (finding F2)
//
//  The app must tell the browser to protect the user: do not show the app
//  inside another website's frame, do not guess file types, limit what is
//  told to other sites, and (on https only) always use https.
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class SecurityHeadersTest extends ZaveroTestCase
{
    public function test_the_login_page_carries_the_protection_headers(): void
    {
        $r = $this->get('/login');

        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $r->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString('camera=()', (string) $r->headers->get('Permissions-Policy'));
    }

    public function test_a_signed_in_page_carries_the_protection_headers(): void
    {
        $this->actingAs(\App\Models\User::findOrFail($this->scn->userId));

        $r = $this->get('/dashboard');

        $this->assertContains($r->getStatusCode(), [200, 302]);
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_the_https_only_header_is_sent_on_https_and_not_on_http(): void
    {
        $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');

        $secure = $this->get('https://localhost/login');
        $this->assertStringContainsString('max-age=31536000', (string) $secure->headers->get('Strict-Transport-Security'));
    }
}
