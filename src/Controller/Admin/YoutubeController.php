<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\AuditAction;
use App\Enum\AuditChannel;
use App\Service\AuditLoggerInterface;
use App\Service\YoutubeAuthServiceInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

final class YoutubeController extends AbstractController
{
    public function __construct(
        private readonly YoutubeAuthServiceInterface $youtubeAuthService,
        private readonly AuditLoggerInterface $auditLogger,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[AdminRoute(path: '/youtube', name: 'youtube')]
    public function index(): Response
    {
        return $this->render('admin/youtube.html.twig', [
            'configured'       => $this->youtubeAuthService->isConfigured(),
            'hasCookies'       => $this->youtubeAuthService->hasCookies(),
            'cookiesUpdatedAt' => $this->youtubeAuthService->getCookiesUpdatedAt(),
            'status'           => $this->youtubeAuthService->getStatus(),
        ]);
    }

    #[AdminRoute(path: '/youtube/login', name: 'youtube_login', options: ['methods' => [Request::METHOD_POST]])]
    public function login(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('youtube_login', $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('admin.flash.invalid_csrf'));

            $this->auditLogger->log(
                action: AuditAction::YOUTUBE_LOGIN,
                channel: AuditChannel::ADMIN,
                success: false,
                metadata: ['reason' => 'invalid_csrf'],
            );

            return $this->redirectToRoute('admin_youtube');
        }

        if (!$this->youtubeAuthService->isConfigured()) {
            $this->addFlash('error', $this->translator->trans('admin.youtube.flash.not_configured'));
            $this->logLogin(false, ['reason' => 'not_configured']);

            return $this->redirectToRoute('admin_youtube');
        }

        if ($this->youtubeAuthService->getStatus()['active']) {
            $this->addFlash('warning', $this->translator->trans('admin.youtube.flash.already_running'));
            $this->logLogin(false, ['reason' => 'already_running']);

            return $this->redirectToRoute('admin_youtube');
        }

        if (!$this->youtubeAuthService->startLogin()) {
            $this->addFlash('error', $this->translator->trans('admin.youtube.flash.start_failed'));
            $this->logLogin(false, ['reason' => 'start_failed']);

            return $this->redirectToRoute('admin_youtube');
        }

        $this->addFlash('success', $this->translator->trans('admin.youtube.flash.started'));
        $this->logLogin(true);

        return $this->redirectToRoute('admin_youtube');
    }

    #[AdminRoute(path: '/youtube/code', name: 'youtube_code', options: ['methods' => [Request::METHOD_POST]])]
    public function code(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('youtube_code', $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('admin.flash.invalid_csrf'));
            $this->logLogin(false, ['reason' => 'invalid_csrf']);

            return $this->redirectToRoute('admin_youtube');
        }

        if (!$this->youtubeAuthService->submitCode($request->getPayload()->getString('code'))) {
            $this->addFlash('error', $this->translator->trans('admin.youtube.flash.invalid_code'));
            $this->logLogin(false, ['reason' => 'invalid_code']);

            return $this->redirectToRoute('admin_youtube');
        }

        $this->addFlash('success', $this->translator->trans('admin.youtube.flash.code_submitted'));
        $this->logLogin(true, ['step' => 'verification_code']);

        return $this->redirectToRoute('admin_youtube');
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function logLogin(bool $success, array $metadata = []): void
    {
        $this->auditLogger->log(
            action: AuditAction::YOUTUBE_LOGIN,
            channel: AuditChannel::ADMIN,
            success: $success,
            metadata: $metadata,
        );
    }
}
