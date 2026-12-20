<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Signs in to the YouTube account through the detached Chromium helper and
 * keeps its status and cookies in the project var directory.
 */
final readonly class YoutubeAuthService implements YoutubeAuthServiceInterface
{
    /** @var list<string> */
    private const array ACTIVE_STATES = ['starting', 'password', 'challenge'];

    private const int LOGIN_STALE_SECONDS = 360;

    public function __construct(
        #[Autowire(env: 'string:YTDLP_USERNAME')]
        private string $username,
        #[Autowire(env: 'string:YTDLP_PASSWORD')]
        private string $password,
        private string $loginScript,
        private string $stateDir,
        private string $cookiesFile,
        private LoggerInterface $logger,
    ) {
    }

    #[\Override]
    public function isConfigured(): bool
    {
        return '' !== \trim($this->username) && '' !== \trim($this->password);
    }

    #[\Override]
    public function hasCookies(): bool
    {
        if (!\is_readable($this->cookiesFile)) {
            return false;
        }

        $lines = \file($this->cookiesFile, \FILE_IGNORE_NEW_LINES);

        if (false === $lines) {
            return false;
        }

        $names = [];

        foreach ($lines as $line) {
            if ('' === $line || (\str_starts_with($line, '#') && !\str_starts_with($line, '#HttpOnly_'))) {
                continue;
            }

            $parts = \explode("\t", $line);

            if (\count($parts) >= 7) {
                $names[$parts[5]] = true;
            }
        }

        return isset($names['LOGIN_INFO'])
            && (isset($names['SAPISID']) || isset($names['__Secure-1PAPISID']) || isset($names['__Secure-3PAPISID']));
    }

    #[\Override]
    public function getCookiesUpdatedAt(): ?\DateTimeImmutable
    {
        if (!\is_file($this->cookiesFile)) {
            return null;
        }

        $mtime = \filemtime($this->cookiesFile);

        return false === $mtime ? null : new \DateTimeImmutable('@' . $mtime);
    }

    #[\Override]
    /**
     * @return array{state: string, message: string, challengeNumber: int|null, updatedAt: string|null, active: bool}
     */
    public function getStatus(): array
    {
        $statusPath = $this->statusPath();
        $raw        = \is_file($statusPath) ? \file_get_contents($statusPath) : false;
        $data       = false === $raw ? null : \json_decode($raw, true);

        if (!\is_array($data)) {
            return [
                'state'           => 'idle',
                'message'         => '',
                'challengeNumber' => null,
                'updatedAt'       => null,
                'active'          => false,
            ];
        }

        $state      = \is_string($data['state'] ?? null) ? $data['state'] : 'idle';
        $message    = \is_string($data['message'] ?? null) ? $data['message'] : '';
        $updatedAt  = \is_string($data['updated_at'] ?? null) ? $data['updated_at'] : null;
        $challenge  = isset($data['challenge_number']) && \is_numeric($data['challenge_number'])
            ? (int) $data['challenge_number']
            : null;
        $pid        = isset($data['pid']) && \is_numeric($data['pid']) ? (int) $data['pid'] : null;
        $active     = \in_array($state, self::ACTIVE_STATES, true);

        if ($active && $this->isStale($pid, $updatedAt)) {
            return [
                'state'           => 'error',
                'message'         => 'The YouTube sign-in process stopped or timed out. Try again.',
                'challengeNumber' => null,
                'updatedAt'       => $updatedAt,
                'active'          => false,
            ];
        }

        return [
            'state'           => $state,
            'message'         => $message,
            'challengeNumber' => $challenge,
            'updatedAt'       => $updatedAt,
            'active'          => $active,
        ];
    }

    #[\Override]
    public function startLogin(): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        $status = $this->getStatus();

        if ($status['active']) {
            return false;
        }

        if (!\is_dir($this->stateDir) && !@\mkdir($this->stateDir, 0770, true) && !\is_dir($this->stateDir)) {
            $this->logger->error('Cannot create YouTube sign-in state directory', ['path' => $this->stateDir]);

            return false;
        }

        $codePath = $this->codePath();

        if (\is_file($codePath)) {
            @\unlink($codePath);
        }

        $logPath = $this->stateDir . '/login.log';
        $command = \sprintf(
            'exec python3 %s >> %s 2>&1',
            \escapeshellarg($this->loginScript),
            \escapeshellarg($logPath),
        );

        try {
            $process = Process::fromShellCommandline($command, null, [
                'HOME'            => '/tmp',
                'YTDLP_USERNAME'  => $this->username,
                'YTDLP_PASSWORD'  => $this->password,
                'YT_COOKIES_FILE' => $this->cookiesFile,
                'YT_STATUS_FILE'  => $this->statusPath(),
            ]);
            $process->setOptions(['create_new_console' => true]);
            $process->start();
            $this->writeStatus('starting', 'Starting YouTube sign-in...', $process->getPid());
        } catch (\Throwable $exception) {
            $this->logger->error('Failed to start YouTube sign-in helper', ['error' => $exception->getMessage()]);

            return false;
        }

        return true;
    }

    #[\Override]
    public function submitCode(string $code): bool
    {
        $code = \trim($code);

        if (1 !== \preg_match('/^[0-9A-Za-z-]{1,32}$/', $code)) {
            return false;
        }

        if (!\is_dir($this->stateDir)) {
            return false;
        }

        return false !== \file_put_contents($this->codePath(), $code, \LOCK_EX);
    }

    private function isStale(?int $pid, ?string $updatedAt): bool
    {
        if (null !== $pid && $pid > 0 && !\file_exists('/proc/' . $pid)) {
            return true;
        }

        if (null === $updatedAt) {
            return false;
        }

        $timestamp = \strtotime($updatedAt);

        return false !== $timestamp && (\time() - $timestamp) > self::LOGIN_STALE_SECONDS;
    }

    private function writeStatus(string $state, string $message, ?int $pid): void
    {
        $temporary = $this->statusPath() . '.tmp';

        if (false === @\file_put_contents($temporary, \json_encode([
            'state'            => $state,
            'message'          => $message,
            'challenge_number' => null,
            'pid'              => $pid ?? 0,
            'updated_at'       => \gmdate('Y-m-d\TH:i:s\Z'),
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE))) {
            return;
        }

        @\chmod($temporary, 0600);
        @\rename($temporary, $this->statusPath());
    }

    private function statusPath(): string
    {
        return $this->stateDir . '/status.json';
    }

    private function codePath(): string
    {
        return $this->stateDir . '/code.txt';
    }
}
