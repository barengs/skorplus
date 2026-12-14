<?php

namespace Tests\Feature;

use Tests\TestCase;

class OfflineFallbackPageTest extends TestCase
{
    public function test_offline_html_is_self_contained_and_includes_branding_and_imagery(): void
    {
        $offlinePath = public_path('offline.html');
        $this->assertFileExists($offlinePath);

        $html = file_get_contents($offlinePath);
        $this->assertIsString($html);

        // Must be completely self-contained without external font/CSS CDNs
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringNotContainsString('cdn.', $html);

        // Must explain both server outage and internet connection issue
        $this->assertStringContainsString('Kendala pada Server atau Koneksi', $html);
        $this->assertStringContainsString('Koneksi Internet Terputus', $html);
        $this->assertStringContainsString('Coba Muat Ulang', $html);

        // Must include mascot and logo assets that exist on disk plus inline SVG fallbacks
        $this->assertFileExists(public_path('assets/Maskot_SKORPLUSS.webp'));
        $this->assertFileExists(public_path('assets/skorpluss_logo.webp'));
        $this->assertStringContainsString('/assets/Maskot_SKORPLUSS.webp', $html);
        $this->assertStringContainsString('/assets/skorpluss_logo.webp', $html);
        $this->assertStringContainsString('<svg', $html);
    }

    public function test_service_worker_precaches_offline_assets_and_ignores_api_requests(): void
    {
        $swPath = public_path('sw.js');
        $this->assertFileExists($swPath);

        $sw = file_get_contents($swPath);
        $this->assertIsString($sw);

        $this->assertStringContainsString('/offline.html', $sw);
        $this->assertStringContainsString('/assets/Maskot_SKORPLUSS.webp', $sw);
        $this->assertStringContainsString('/assets/skorpluss_logo.webp', $sw);
        $this->assertStringContainsString("startsWith('/api/')", $sw);
        $this->assertStringContainsString("request.mode === 'navigate'", $sw);
        $this->assertStringContainsString('502', $sw);
        $this->assertStringContainsString('503', $sw);
        $this->assertStringContainsString('504', $sw);
    }

    public function test_nginx_config_routes_gateway_errors_to_offline_page_without_internal_lock(): void
    {
        $nginxPath = base_path('docker/nginx/app.conf');
        $this->assertFileExists($nginxPath);

        $conf = file_get_contents($nginxPath);
        $this->assertIsString($conf);

        $this->assertStringContainsString('error_page 502 503 504 /offline.html;', $conf);
        $this->assertStringContainsString('location = /offline.html', $conf);
        $this->assertStringContainsString('location = /sw.js', $conf);
        $this->assertStringNotContainsString('internal;', $conf);
    }
}
