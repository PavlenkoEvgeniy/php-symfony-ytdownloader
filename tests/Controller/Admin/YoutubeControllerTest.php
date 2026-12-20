<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\AuditEvent;
use App\Enum\AuditAction;
use App\Repository\UserRepository;
use App\Service\YoutubeAuthServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class YoutubeControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private UserRepository $userRepository;
    private EntityManagerInterface $entityManager;

    public function setUp(): void
    {
        $this->client         = static::createClient();
        $this->userRepository = $this->getContainer()->get(UserRepository::class);
        $this->entityManager  = $this->getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Verifies anonymous visitors are redirected to login.
     */
    public function testYoutubePageRedirectsAnonymousUser(): void
    {
        $this->client->request(Request::METHOD_GET, '/admin/youtube');

        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND);
        $this->assertResponseRedirects('/login');
    }

    /**
     * Verifies the page renders the sign-in action for a configured account.
     */
    public function testYoutubePageRendersSignInAction(): void
    {
        $this->overrideService($this->stubService());

        $this->loginAdmin();
        $this->client->request(Request::METHOD_GET, '/admin/youtube');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'YouTube account');
        $this->assertSelectorTextContains('form[action*="/admin/youtube/login"] button', 'Sign in to YouTube');
        $this->assertSelectorTextContains('body', 'No YouTube account cookies are saved yet.');
    }

    /**
     * Verifies an account without credentials is reported without a sign-in form.
     */
    public function testYoutubePageReportsMissingConfiguration(): void
    {
        $this->overrideService($this->stubService(configured: false));

        $this->loginAdmin();
        $this->client->request(Request::METHOD_GET, '/admin/youtube');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('div.alert-warning', 'credentials are not configured');
        $this->assertSelectorNotExists('form[action*="/admin/youtube/login"]');
    }

    /**
     * Verifies a running challenge shows the number to match and the code form.
     */
    public function testYoutubePageShowsChallengeNumber(): void
    {
        $service = $this->stubService(status: [
            'state'           => 'challenge',
            'message'         => 'Tap 90 on your phone',
            'challengeNumber' => 90,
            'updatedAt'       => '2026-01-01T00:00:00Z',
            'active'          => true,
        ]);
        $this->overrideService($service);

        $this->loginAdmin();
        $this->client->request(Request::METHOD_GET, '/admin/youtube');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Confirm the sign-in on your phone');
        $this->assertSelectorTextContains('body', '90');
        $this->assertSelectorExists('form[action*="/admin/youtube/code"]');
        $this->assertSelectorNotExists('form[action*="/admin/youtube/login"]');
    }

    /**
     * Verifies starting the sign-in flashes success and is audited.
     */
    public function testStartLoginReportsSuccessAndAudits(): void
    {
        $service = $this->stubService();
        $this->overrideService($service);
        $this->loginAdmin();

        try {
            $token = $this->pageToken('youtube/login');

            $this->client->request(Request::METHOD_POST, '/admin/youtube/login', ['_token' => $token]);

            $this->assertResponseRedirects('/admin/youtube');
            $this->client->followRedirect();
            $this->assertSelectorTextContains('div.alert-success', 'YouTube sign-in started.');

            $event = $this->latestAuditEvent();
            $this->assertTrue($event->isSuccess());
        } finally {
            $this->enableReboot();
            $this->deleteAuditEvents();
        }
    }

    /**
     * Verifies a request without a valid CSRF token starts nothing and is audited.
     */
    public function testStartLoginRejectsInvalidCsrfToken(): void
    {
        $service = $this->stubService();
        $this->overrideService($service);
        $this->loginAdmin();

        try {
            $this->client->request(Request::METHOD_POST, '/admin/youtube/login');

            $this->assertResponseRedirects('/admin/youtube');
            $this->client->followRedirect();
            $this->assertSelectorTextContains('div.alert-danger', 'Invalid CSRF token.');

            $event = $this->latestAuditEvent();
            $this->assertFalse($event->isSuccess());
            $this->assertSame(['reason' => 'invalid_csrf'], $event->getMetadata());
        } finally {
            $this->enableReboot();
            $this->deleteAuditEvents();
        }
    }

    /**
     * Verifies an account without credentials rejects starting a sign-in.
     */
    public function testStartLoginRejectsMissingConfiguration(): void
    {
        $calls   = 0;
        $service = $this->createStub(YoutubeAuthServiceInterface::class);
        $service->method('isConfigured')->willReturnCallback(static function () use (&$calls): bool {
            return 0 === $calls++;
        });
        $service->method('hasCookies')->willReturn(false);
        $service->method('getCookiesUpdatedAt')->willReturn(null);
        $service->method('getStatus')->willReturn([
            'state'           => 'idle',
            'message'         => '',
            'challengeNumber' => null,
            'updatedAt'       => null,
            'active'          => false,
        ]);
        $service->method('startLogin')->willReturn(true);
        $this->overrideService($service);
        $this->loginAdmin();

        try {
            $token = $this->pageToken('youtube/login');

            $this->client->request(Request::METHOD_POST, '/admin/youtube/login', ['_token' => $token]);

            $this->assertResponseRedirects('/admin/youtube');
            $this->client->followRedirect();
            $this->assertSelectorTextContains('div.alert-danger', 'credentials are not configured');

            $event = $this->latestAuditEvent();
            $this->assertFalse($event->isSuccess());
            $this->assertSame(['reason' => 'not_configured'], $event->getMetadata());
        } finally {
            $this->enableReboot();
            $this->deleteAuditEvents();
        }
    }

    /**
     * Verifies a verification code is submitted and flashed.
     */
    public function testSubmitVerificationCode(): void
    {
        $service = $this->stubService(status: [
            'state'           => 'challenge',
            'message'         => 'Enter code',
            'challengeNumber' => null,
            'updatedAt'       => '2026-01-01T00:00:00Z',
            'active'          => true,
        ]);
        $service->method('submitCode')->willReturn(true);
        $this->overrideService($service);
        $this->loginAdmin();

        try {
            $token = $this->pageToken('youtube/code');

            $this->client->request(Request::METHOD_POST, '/admin/youtube/code', [
                '_token' => $token,
                'code'   => '123456',
            ]);

            $this->assertResponseRedirects('/admin/youtube');
            $this->client->followRedirect();
            $this->assertSelectorTextContains('div.alert-success', 'Verification code submitted.');
        } finally {
            $this->enableReboot();
            $this->deleteAuditEvents();
        }
    }

    /**
     * @param array{state: string, message: string, challengeNumber: int|null, updatedAt: string|null, active: bool} $status
     */
    private function stubService(
        bool $configured = true,
        array $status = [
            'state'           => 'idle',
            'message'         => '',
            'challengeNumber' => null,
            'updatedAt'       => null,
            'active'          => false,
        ],
        bool $hasCookies = false,
    ): YoutubeAuthServiceInterface&Stub {
        $service = $this->createStub(YoutubeAuthServiceInterface::class);
        $service->method('isConfigured')->willReturn($configured);
        $service->method('hasCookies')->willReturn($hasCookies);
        $service->method('getCookiesUpdatedAt')->willReturn(null);
        $service->method('getStatus')->willReturn($status);
        $service->method('startLogin')->willReturn(true);

        return $service;
    }

    private function overrideService(YoutubeAuthServiceInterface $service): void
    {
        $this->client->disableReboot();
        $this->getContainer()->set(YoutubeAuthServiceInterface::class, $service);
    }

    private function enableReboot(): void
    {
        $this->client->enableReboot();
    }

    private function loginAdmin(): void
    {
        $user = $this->userRepository->findOneByEmail('admin@admin.local');
        $this->client->loginUser($user);
    }

    private function pageToken(string $formPath): string
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/admin/youtube');
        $this->assertResponseIsSuccessful();

        $input = $crawler->filter(\sprintf('form[action*="/admin/%s"] input[name="_token"]', $formPath));
        $this->assertCount(1, $input, \sprintf('CSRF token input for "%s" was not found.', $formPath));

        return (string) $input->attr('value');
    }

    private function latestAuditEvent(): AuditEvent
    {
        $this->entityManager->clear();
        $events = $this->entityManager->getRepository(AuditEvent::class)->findBy([], ['id' => 'DESC'], 10);

        foreach ($events as $event) {
            if ($event->getAction() === AuditAction::YOUTUBE_LOGIN->value) {
                return $event;
            }
        }

        $this->fail('The YouTube sign-in audit event was not recorded.');
    }

    private function deleteAuditEvents(): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM audit_event WHERE action = :action',
            ['action' => AuditAction::YOUTUBE_LOGIN->value],
        );
    }
}
