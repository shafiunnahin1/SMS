<?php

namespace Tests\Unit\Pdf;

use App\Services\PdfService;
use PHPUnit\Framework\TestCase;

// D352 RCP.1 (3), live 2026-12-19: php-fpm's www-data has an unwritable HOME, Chromium 156 stopped at start ("chrome_crashpad_handler:
// --database is required") and every PDF failed. Chrome then gets a private writable HOME under the temp dir.
class ChromeHomeTest extends TestCase
{
    public function test_an_unwritable_or_missing_home_gets_a_writable_one_under_tmp(): void
    {
        $tmp = sys_get_temp_dir() . '/chrome-home-test-' . getmypid();
        foreach (['/nonexistent-home-dir', null] as $home) {
            $env = PdfService::chromeHome($home, 'Linux', $tmp);
            $this->assertSame(['HOME'], array_keys($env));
            $this->assertSame($tmp . '/sms-chrome-home', $env['HOME']);
            $this->assertDirectoryExists($env['HOME']);
            $this->assertTrue(is_writable($env['HOME']));
        }
        @rmdir($tmp . '/sms-chrome-home'); @rmdir($tmp);
    }

    public function test_a_writable_home_and_windows_keep_the_library_default(): void
    {
        $this->assertNull(PdfService::chromeHome(sys_get_temp_dir(), 'Linux'));
        $this->assertNull(PdfService::chromeHome('/nonexistent-home-dir', 'Windows'));
    }
}
