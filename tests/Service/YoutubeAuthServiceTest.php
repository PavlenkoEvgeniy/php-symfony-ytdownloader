<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\YoutubeAuthService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class YoutubeAuthServiceTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = \sprintf('%s/youtube_auth_%s', \sys_get_temp_dir(), \bin2hex(\random_bytes(6)));
        \mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);
        parent::tearDown();
    }

    /**
     * Verifies both account credentials must be present.
     */
    public function testIsConfiguredRequiresBothCredentials(): void
    {
        $this->assertTrue($this->service('user', 'pass')->isConfigured());
        $this->assertFalse($this->service('', 'pass')->isConfigured());
        $this->assertFalse($this->service('user', ' ')->isConfigured());
    }

    /**
     * Verifies an absent status file is reported as idle.
     */
    public function testStatusDefaultsToIdle(): void
    {
        $status = $this->service()->getStatus();

        $this->assertSame('idle', $status['state']);
        $this->assertFalse($status['active']);
        $this->assertNull($status['challengeNumber']);
    }

    /**
     * Verifies a live challenge status exposes the number to match.
     */
    public function testStatusReadsChallengeNumber(): void
    {
        $this->writeStatus([
            'state'            => 'challenge',
            'message'          => 'Tap 42 on your phone',
            'challenge_number' => 42,
            'pid'              => \getmypid(),
            'updated_at'       => \gmdate('Y-m-d\TH:i:s\Z'),
        ]);

        $status = $this->service()->getStatus();

        $this->assertSame('challenge', $status['state']);
        $this->assertTrue($status['active']);
        $this->assertSame(42, $status['challengeNumber']);
    }

    /**
     * Verifies a status whose helper process is gone is reported as an error.
     */
    public function testStatusReportsStaleProcessAsError(): void
    {
        $this->writeStatus([
            'state'            => 'challenge',
            'message'          => 'Tap 42 on your phone',
            'challenge_number' => 42,
            'pid'              => 999999,
            'updated_at'       => \gmdate('Y-m-d\TH:i:s\Z'),
        ]);

        $status = $this->service()->getStatus();

        $this->assertSame('error', $status['state']);
        $this->assertFalse($status['active']);
        $this->assertNull($status['challengeNumber']);
    }

    /**
     * Verifies cookies are considered saved only with YouTube auth cookies.
     */
    public function testHasCookiesChecksAuthCookiePair(): void
    {
        $service = $this->service();

        $this->assertFalse($service->hasCookies());

        $cookies = \sprintf('%s/cookies.txt', $this->directory);
        \file_put_contents($cookies, "# Netscape HTTP Cookie File\n.youtube.com\tTRUE\t/\tTRUE\t0\tLOGIN_INFO\tabc\n");
        $this->assertFalse($service->hasCookies());

        \file_put_contents(
            $cookies,
            "# Netscape HTTP Cookie File\n"
            . ".youtube.com\tTRUE\t/\tTRUE\t0\tLOGIN_INFO\tabc\n"
            . ".youtube.com\tTRUE\t/\tTRUE\t0\tSAPISID\tdef\n",
        );
        $this->assertTrue($service->hasCookies());
        $this->assertInstanceOf(\DateTimeImmutable::class, $service->getCookiesUpdatedAt());
    }

    /**
     * Verifies a verification code is handed to the helper and invalid input is rejected.
     */
    public function testSubmitCodeWritesControlFile(): void
    {
        \mkdir(\sprintf('%s/state', $this->directory));
        $service = $this->service();

        $this->assertTrue($service->submitCode('123456'));
        $this->assertSame('123456', \file_get_contents(\sprintf('%s/state/code.txt', $this->directory)));
        $this->assertFalse($service->submitCode('bad code'));
    }

    /**
     * Verifies starting needs credentials and does not start over a running login.
     */
    public function testStartLoginRequiresConfigurationAndIdleState(): void
    {
        $this->assertFalse($this->service('', '')->startLogin());

        \mkdir(\sprintf('%s/state', $this->directory));
        $this->writeStatus([
            'state'            => 'challenge',
            'message'          => 'Waiting',
            'challenge_number' => 42,
            'pid'              => \getmypid(),
            'updated_at'       => \gmdate('Y-m-d\TH:i:s\Z'),
        ]);

        $this->assertFalse($this->service()->startLogin());
    }

    /**
     * Verifies the helper process is started detached with credentials and proxy environment.
     */
    public function testStartLoginRunsHelperScript(): void
    {
        \mkdir(\sprintf('%s/state', $this->directory));
        $script = \sprintf('%s/helper.py', $this->directory);
        \file_put_contents($script, <<<'PY'
import json
import os
import time

assert os.environ['YTDLP_USERNAME'] == 'user@example.test'
assert os.environ['YTDLP_PASSWORD'] == 'secret'
time.sleep(0.2)
with open(os.environ['YT_STATUS_FILE'], 'w', encoding='utf-8') as handle:
    json.dump({
        'state': 'success',
        'message': 'done',
        'challenge_number': None,
        'pid': os.getpid(),
        'updated_at': '2026-01-01T00:00:00Z',
    }, handle)
PY);
        $service = $this->service('user@example.test', 'secret', $script);

        $this->assertTrue($service->startLogin());

        $deadline = \microtime(true) + 5.0;

        while (\microtime(true) < $deadline) {
            if ('success' === $service->getStatus()['state']) {
                break;
            }

            \usleep(100_000);
        }

        $this->assertSame('success', $service->getStatus()['state']);
    }

    private function service(
        string $username = 'user@example.test',
        string $password = 'secret',
        ?string $script = null,
    ): YoutubeAuthService {
        return new YoutubeAuthService(
            $username,
            $password,
            $script ?? \sprintf('%s/helper.py', $this->directory),
            \sprintf('%s/state', $this->directory),
            \sprintf('%s/cookies.txt', $this->directory),
            new NullLogger(),
        );
    }

    /**
     * @param array<string, mixed> $status
     */
    private function writeStatus(array $status): void
    {
        $stateDir = \sprintf('%s/state', $this->directory);
        if (!\is_dir($stateDir)) {
            \mkdir($stateDir);
        }

        \file_put_contents($stateDir . '/status.json', \json_encode($status, \JSON_THROW_ON_ERROR));
    }

    private function removeDirectory(string $directory): void
    {
        if (!\is_dir($directory)) {
            return;
        }

        $entries = \scandir($directory);

        if (false === $entries) {
            return;
        }

        foreach ($entries as $entry) {
            if ('.' === $entry || '..' === $entry) {
                continue;
            }

            $path = $directory . \DIRECTORY_SEPARATOR . $entry;
            \is_dir($path) ? $this->removeDirectory($path) : @\unlink($path);
        }

        @\rmdir($directory);
    }
}
