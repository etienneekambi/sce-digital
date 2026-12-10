<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    public function __invoke(
        Connection $connection,
        LoggerInterface $logger
    ): JsonResponse {
        $databaseAvailable = false;

        try {
            $databaseAvailable =
                (int) $connection->fetchOne('SELECT 1') === 1;
        } catch (\Exception $exception) {
            $logger->error(
                'Database health check failed.',
                ['exception' => $exception]
            );
        }

        return new JsonResponse(
            [
                'application' => 'SCE DIGITAL',
                'status' => $databaseAvailable
                    ? 'operational'
                    : 'degraded',
                'services' => [
                    'api' => true,
                    'database' => $databaseAvailable,
                ],
                'timestamp' => gmdate(DATE_ATOM),
            ],
            $databaseAvailable
                ? Response::HTTP_OK
                : Response::HTTP_SERVICE_UNAVAILABLE,
            ['Cache-Control' => 'no-store']
        );
    }
}
