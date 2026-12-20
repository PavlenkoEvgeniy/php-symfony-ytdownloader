<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\EventListener\StopWorkerOnRestartSignalListener;
use Symfony\Component\Process\Process;

/**
 * Restarts the running application without killing an in-progress download.
 * Workers stop through the Messenger restart signal after the current message,
 * PHP-FPM reloads gracefully and Supervisor restarts the Telegram poller.
 */
final readonly class ApplicationRestartService implements ApplicationRestartServiceInterface
{
    private const float SUPERVISORCTL_TIMEOUT_SECONDS = 10.0;

    public function __construct(
        #[Autowire(service: 'cache.messenger.restart_workers_signal')]
        private CacheItemPoolInterface $restartSignalCachePool,
        private LoggerInterface $logger,
        private string $supervisorctlBinary = 'supervisorctl',
        private string $supervisorConfig = '/etc/supervisord.conf',
    ) {
    }

    #[\Override]
    /**
     * @return array{success: bool, failed: list<string>}
     */
    public function restart(): array
    {
        $failed = [];

        if (!$this->signalWorkersRestart()) {
            $failed[] = 'workers';
        }

        if (!$this->runSupervisorctl(['signal', 'USR2', 'php-fpm'])) {
            $failed[] = 'web';
        }

        if (!$this->runSupervisorctl(['restart', 'telegram-poll'])) {
            $failed[] = 'telegram';
        }

        return ['success' => [] === $failed, 'failed' => $failed];
    }

    private function signalWorkersRestart(): bool
    {
        try {
            $item = $this->restartSignalCachePool->getItem(StopWorkerOnRestartSignalListener::RESTART_REQUESTED_TIMESTAMP_KEY);
            $item->set(\microtime(true));

            if (!$this->restartSignalCachePool->save($item)) {
                $this->logger->error('Failed to signal workers for restart', ['reason' => 'cache_save_failed']);

                return false;
            }

            return true;
        } catch (\Throwable $exception) {
            $this->logger->error('Failed to signal workers for restart', ['error' => $exception->getMessage()]);

            return false;
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function runSupervisorctl(array $arguments): bool
    {
        $command = [$this->supervisorctlBinary, '-c', $this->supervisorConfig, ...$arguments];

        try {
            $process = new Process($command, null, null, null, self::SUPERVISORCTL_TIMEOUT_SECONDS);
            $process->run();

            if (!$process->isSuccessful()) {
                $this->logger->error('supervisorctl command failed', [
                    'arguments' => $arguments,
                    'exit_code' => $process->getExitCode(),
                    'output'    => \trim($process->getErrorOutput() . "\n" . $process->getOutput()),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $exception) {
            $this->logger->error('supervisorctl command failed', [
                'arguments' => $arguments,
                'error'     => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
