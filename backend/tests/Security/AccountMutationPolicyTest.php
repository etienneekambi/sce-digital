<?php
declare(strict_types=1);
namespace App\Tests\Security;

use App\Security\Permission\AccountMutationPolicy;
use App\Security\Permission\PermissionAdministrationError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccountMutationPolicyTest extends TestCase
{
    public static function cases(): iterable
    {
        $u = ['user.manage']; $p = ['permission.manage']; $both = [...$u, ...$p];
        $admin = ['ROLE_ADMIN']; $employee = ['ROLE_EMPLOYEE'];
        yield 'anonymous' => ['read', [], [], [], 403];
        yield 'permission only' => ['read', $p, [], [], 403];
        yield 'read' => ['read', $u, $admin, [], 0];
        yield 'ordinary profile' => ['edit_profile', $u, $admin, [], 0];
        yield 'employee creation' => ['create', $u, [], $employee, 0];
        yield 'admin creation denied' => ['create', $u, [], $admin, 403];
        yield 'director creation denied' => ['create', $u, [], ['ROLE_DG'], 403];
        yield 'admin creation allowed' => ['create', $both, [], $admin, 0];
        yield 'role change denied' => ['change_roles', $u, $employee, $admin, 403];
        yield 'role change allowed' => ['change_roles', $both, $employee, $admin, 0];
        foreach (['activate','deactivate','delete','reset_password'] as $op) {
            yield "$op admin denied" => [$op, $u, $admin, [], 403];
            yield "$op admin allowed" => [$op, $both, $admin, [], 0];
            yield "$op employee allowed" => [$op, $u, $employee, [], 0];
        }
        yield 'unknown operation' => ['unknown', $both, [], [], 403];
        yield 'unknown role' => ['create', $both, [], ['ROLE_UNKNOWN'], 422];
    }

    #[DataProvider('cases')]
    public function testDecision(string $operation, array $permissions, array $current, array $proposed, int $status): void
    {
        try {
            AccountMutationPolicy::authorize($operation, $permissions, $current, $proposed);
            self::assertSame(0, $status);
        } catch (PermissionAdministrationError $e) {
            self::assertSame($status, $e->status);
        }
    }
}
