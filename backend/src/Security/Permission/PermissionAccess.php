<?php
declare(strict_types=1);
namespace App\Security\Permission;

use App\Entity\User;
use Doctrine\DBAL\Exception;

final class PermissionAccess
{
    public function __construct(private readonly PermissionResolver $resolver) {}

    public function effectivePermissions(?User $user): array
    {
        try {
            return $this->resolver->effectivePermissions($user);
        } catch (Exception $e) {
            throw new PermissionUnavailable('Permission service unavailable.', 0, $e);
        }
    }

    public function isGranted(?User $user, string $code): bool
    {
        return in_array($code, $this->effectivePermissions($user), true);
    }
}
