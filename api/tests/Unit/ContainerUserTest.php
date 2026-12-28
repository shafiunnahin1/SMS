<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

// D373 (QBZ.1): a file on the private disk is 0600, so what the queue worker or the scheduler writes is readable by the site only when they
// run as the php-fpm pool's user. As root the review page of a ZIP answered 500.
class ContainerUserTest extends TestCase
{
    public function test_the_worker_and_the_scheduler_run_as_the_sites_user_with_the_same_folders(): void
    {
        $file = str_replace("\r", '', file_get_contents(__DIR__ . '/../../../docker-compose.prod.yml'));
        foreach (['api', 'queue-worker', 'scheduler'] as $name) {
            $this->assertSame(1, preg_match("/^  {$name}:.*\n((?:(?:    .*)?\n)+)/m", $file, $m), $name);
            if ($name !== 'api') $this->assertStringContainsString("\n    user: www-data\n", "\n" . $m[1], $name);
            foreach (['api_storage:/var/www/api/storage/app', 'api_logs:/var/www/api/storage/logs', 'LOG_STACK=daily'] as $part) $this->assertStringContainsString($part, $m[1], "{$name}: {$part}");
        }
        // the entrypoint writes its caches as that user
        $this->assertStringContainsString('chown -R www-data:www-data storage bootstrap/cache', file_get_contents(__DIR__ . '/../../Dockerfile.prod'));
    }
}
