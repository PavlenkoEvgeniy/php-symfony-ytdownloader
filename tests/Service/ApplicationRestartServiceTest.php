<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ApplicationRestartService;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Messenger\EventListener\StopWorkerOnRestartSignalListener;

final class ApplicationRestartServiceTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryPaths as $path) {
            @\unlink($path);
        }

        $this->temporaryPaths = [];

        parent::tearDown();
    }

    /**
     * Verifies a successful restart signals the Workers and runs both
     * supervisorctl commands with the configured Supervisor configuration.
     */
    public function testRestartSignalsWorkersAndRunsSupervisorctlCommands(): void
    {
        $logPath    = $this->createTemporaryFile();
        $binary     = $this->createSupervisorctl($logPath, 'exit 0');
        $cachePool  = new ArrayAdapter();
        $service    = new ApplicationRestartService($cachePool, new NullLogger(), $binary, '/tmp/supervisord.conf');

        $result = $service->restart();

        $this->assertSame(['success' => true, 'failed' => []], $result);

        $item = $cachePool->getItem(StopWorkerOnRestartSignalListener::RESTART_REQUESTED_TIMESTAMP_KEY);
        $this->assertTrue($item->isHit());
        $this->assertIsFloat($item->get());
        $this->assertGreaterThan(0.0, $item->get());

        $this->assertSame([
            '-c /tmp/supervisord.conf signal USR2 php-fpm',
            '-c /tmp/supervisord.conf restart telegram-poll',
        ], \file($logPath, \FILE_IGNORE_NEW_LINES));
    }

    /**
     * Verifies a failing supervisorctl command is reported by step name while
     * the other steps still run.
     */
    public function testRestartReportsFailedSupervisorStep(): void
    {
        $logPath   = $this->createTemporaryFile();
        $binary    = $this->createSupervisorctl(
            $logPath,
            'case "$*" in *"signal USR2 php-fpm"*) exit 1 ;; *) exit 0 ;; esac',
        );
        $cachePool = new ArrayAdapter();
        $service   = new ApplicationRestartService($cachePool, new NullLogger(), $binary, '/tmp/supervisord.conf');

        $result = $service->restart();

        $this->assertSame(['success' => false, 'failed' => ['web']], $result);
        $this->assertSame([
            '-c /tmp/supervisord.conf signal USR2 php-fpm',
            '-c /tmp/supervisord.conf restart telegram-poll',
        ], \file($logPath, \FILE_IGNORE_NEW_LINES));
    }

    /**
     * Verifies a cache failure is reported for the Workers step.
     */
    public function testRestartReportsFailedWorkersSignal(): void
    {
        $logPath     = $this->createTemporaryFile();
        $binary      = $this->createSupervisorctl($logPath, 'exit 0');
        $item        = $this->createStub(CacheItemInterface::class);
        $item->method('set')->willReturnSelf();
        $cachePool   = $this->createStub(CacheItemPoolInterface::class);
        $cachePool->method('getItem')->willReturn($item);
        $cachePool->method('save')->willThrowException(new \RuntimeException('cache is down'));
        $service     = new ApplicationRestartService($cachePool, new NullLogger(), $binary, '/tmp/supervisord.conf');

        $result = $service->restart();

        $this->assertSame(['success' => false, 'failed' => ['workers']], $result);
    }

    private function createSupervisorctl(string $logPath, string $body): string
    {
        $path = $this->createTemporaryFile();
        \file_put_contents(
            $path,
            \sprintf("#!/bin/sh\nprintf '%%s\\n' \"\$*\" >> %s\n%s\n", \escapeshellarg($logPath), $body),
        );
        \chmod($path, 0755);

        return $path;
    }

    private function createTemporaryFile(): string
    {
        $path = \tempnam(\sys_get_temp_dir(), 'app_restart_test_');

        if (false === $path) {
            $this->fail('Cannot create a temporary file.');
        }

        $this->temporaryPaths[] = $path;

        return $path;
    }
}
