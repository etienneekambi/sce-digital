<?php
declare(strict_types=1);
namespace App\Security\Permission;

use App\Enum\UserRole;

/** Pure authorization policy. Call with fresh effective permissions inside the write transaction. */
final class AccountMutationPolicy
{
    public static function authorize(string $operation, array $effectivePermissions, array $currentRoles = [], array $proposedRoles = []): void
    {
        $normalize = static function (array $roles): array {
            foreach ($roles as $role) {
                if (!is_string($role) || ($role !== 'ROLE_USER' && UserRole::tryFrom($role) === null)) {
                    throw new PermissionAdministrationError(422, 'Rôle invalide.');
                }
            }
            return array_values(array_unique($roles));
        };
        if (!in_array('user.manage', $effectivePermissions, true)) {
            throw new PermissionAdministrationError(403, 'Permission insuffisante.');
        }
        $current = $normalize($currentRoles);
        $proposed = $normalize($proposedRoles);
        $admin = in_array(UserRole::ADMIN->value, $current, true) || in_array(UserRole::ADMIN->value, $proposed, true);
        $double = match ($operation) {
            'read', 'edit_profile' => false,
            // Only an ordinary employee may be provisioned without privilege administration.
            'create' => array_diff($proposed, ['ROLE_USER', UserRole::EMPLOYEE->value]) !== [],
            'change_roles' => true,
            'activate', 'deactivate', 'delete', 'reset_password' => $admin,
            default => throw new PermissionAdministrationError(403, 'Opération non autorisée.'),
        };
        if ($double && !in_array('permission.manage', $effectivePermissions, true)) {
            throw new PermissionAdministrationError(403, 'Permission insuffisante.');
        }
    }
}
