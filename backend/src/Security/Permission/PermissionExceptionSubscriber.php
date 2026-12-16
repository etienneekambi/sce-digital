<?php
declare(strict_types=1);
namespace App\Security\Permission;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class PermissionExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', 20]];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/') || !$event->getThrowable() instanceof PermissionUnavailable) {
            return;
        }
        $exception = $event->getThrowable();

        $this->logger->error(
            'Permission resolution unavailable.',
            ['exception' => $exception]
        );

        error_log(
            '[SCE-DIAG-A5] ' . (string) $exception
        );
        $event->setResponse(new JsonResponse(['error' => 'Service d’autorisation temporairement indisponible.'], 503, ['Cache-Control' => 'no-store']));
    }
}
