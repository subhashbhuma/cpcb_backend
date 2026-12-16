<?php

namespace Tests\Unit;

use Tests\TestCase;

class PublicFileStreamingSecurityTest extends TestCase
{
    private string $tempFileRel;
    private string $tempFileAbs;

    protected function setUp(): void
    {
        parent::setUp();

        $storageDir = public_path('storage/medias');
        if (!is_dir($storageDir)) {
            mkdir($storageDir, 0777, true);
        }

        $fileName = '__streaming_security_test_' . uniqid('', true) . '.pdf';
        $this->tempFileRel = 'storage/medias/' . $fileName;
        $this->tempFileAbs = $storageDir . DIRECTORY_SEPARATOR . $fileName;

        // Minimal valid PDF bytes for MIME & Range testing
        file_put_contents($this->tempFileAbs, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n" . str_repeat('0', 2048));
    }

    protected function tearDown(): void
    {
        if (isset($this->tempFileAbs) && is_file($this->tempFileAbs)) {
            @unlink($this->tempFileAbs);
        }
        putenv('NGINX_ACCEL_REDIRECT_PREFIX');
        parent::tearDown();
    }

    public function test_public_files_sets_security_and_streaming_headers_via_accel_redirect(): void
    {
        putenv('NGINX_ACCEL_REDIRECT_PREFIX=/protected-storage');
        $code = base64_encode($this->tempFileRel);

        $headResponse = $this->head('/api/public-files?code=' . urlencode($code));
        $headResponse->assertStatus(200);
        $headResponse->assertHeader('Accept-Ranges', 'bytes');
        $headResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $headResponse->assertHeader('Cross-Origin-Resource-Policy', 'cross-origin');
        $this->assertStringStartsWith('/protected-storage/medias/', (string) $headResponse->headers->get('X-Accel-Redirect'));
        $this->assertFalse($headResponse->headers->has('X-Frame-Options'));

        $csp = (string) $headResponse->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringNotContainsString('frame-ancestors *', $csp);
        $this->assertStringContainsString('max-age=300', (string) $headResponse->headers->get('Cache-Control'));
        $headResponse->assertHeader('X-File-Extension', 'PDF');
        $headResponse->assertHeader('X-File-Formatted-Size', getFileMeta($this->tempFileAbs)['formatted_size']);
        $this->assertSame((string) filesize($this->tempFileAbs), (string) $headResponse->headers->get('X-File-Size'));
    }

    public function test_public_files_binary_response_supports_range_when_filesystem_readable(): void
    {
        if (!is_readable($this->tempFileAbs)) {
            $this->markTestSkipped('PHP is_readable() returns false in this sandbox environment.');
        }

        putenv('NGINX_ACCEL_REDIRECT_PREFIX=');
        $code = base64_encode($this->tempFileRel);

        $rangeResponse = $this->withHeaders(['Range' => 'bytes=0-15'])
            ->get('/api/public-files?code=' . urlencode($code));
        $rangeResponse->assertStatus(206);
        $rangeResponse->assertHeader('Accept-Ranges', 'bytes');
        $this->assertStringStartsWith('bytes 0-15/', (string) $rangeResponse->headers->get('Content-Range'));
    }

    public function test_public_files_blocks_path_traversal_and_keeps_sameorigin_on_other_routes(): void
    {
        $traversalCode = base64_encode('storage/../../.env');
        $traversalResponse = $this->get('/api/public-files?code=' . urlencode($traversalCode));
        $traversalResponse->assertStatus(403);

        $otherRoute = $this->get('/api/visitor/stats');
        $otherRoute->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }
}
