<?php

declare(strict_types=1);

namespace App\Service;

interface YoutubeAuthServiceInterface
{
    public function isConfigured(): bool;

    public function hasCookies(): bool;

    public function getCookiesUpdatedAt(): ?\DateTimeImmutable;

    /**
     * @return array{state: string, message: string, challengeNumber: int|null, updatedAt: string|null, active: bool}
     */
    public function getStatus(): array;

    public function startLogin(): bool;

    public function submitCode(string $code): bool;
}
