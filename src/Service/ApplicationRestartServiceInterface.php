<?php

declare(strict_types=1);

namespace App\Service;

interface ApplicationRestartServiceInterface
{
    /**
     * Reloads the web application and restarts the background processes.
     *
     * @return array{success: bool, failed: list<string>}
     */
    public function restart(): array;
}
