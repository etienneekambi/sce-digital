<?php
declare(strict_types=1);
namespace App\Security\Permission;

use App\Entity\User;
use App\Enum\UserRole;

final class PermissionResolver
{
    public function __construct(private readonly PermissionSource $source) {}

    public function isGranted(?User $user, string $code): bool
    {
        return in_array($code, $this->effectivePermissions($user), true);
    }

    /** @return list<string> */
    public function effectivePermissions(?User $user): array
    {
        if ($user === null || $user->getId() === null || !$user->isActive() || $user->getMustChangePassword()) {
            return [];
        }
        $roles = array_values(array_filter($user->getRoles(), static fn(string $role): bool => UserRole::tryFrom($role) !== null));
        $result = [];
        foreach ($this->source->grants($user->getId(), $roles) as $row) {
            $code = $row['code'];
            if (!$this->eligible($code, $roles)) continue;
            $effect = $row['effect'];
            if ($effect === 'ALLOW' || ($effect === null && (int) $row['inherited'] === 1)) {
                $result[] = $code;
            }
        }
        sort($result, SORT_STRING);
        return array_values(array_unique($result));
    }

    private function eligible(string $code, array $roles): bool
    {
        $has = static fn(UserRole $role): bool => in_array($role->value, $roles, true);
        $director = $has(UserRole::DG) || $has(UserRole::DO);
        return match ($code) {
            'request.create' => !$director,
            'request.override' => $has(UserRole::DG),
            'instruction.view', 'instruction.execute' => $has(UserRole::ASSISTANT) && !$director,
            'permission.manage' => $has(UserRole::ADMIN),
            default => true,
        };
    }
}
