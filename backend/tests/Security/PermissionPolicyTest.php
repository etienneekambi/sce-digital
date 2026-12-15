<?php
declare(strict_types=1);
namespace App\Tests\Security;

use App\Security\Permission\PermissionPolicy;
use App\Security\Permission\RolePermissionAdministration;
use PHPUnit\Framework\TestCase;

final class PermissionPolicyTest extends TestCase
{
    public function testHardConstraints(): void
    {
        self::assertFalse(PermissionPolicy::eligible('request.create', ['ROLE_DG']));
        self::assertFalse(PermissionPolicy::eligible('request.create', ['ROLE_DO']));
        self::assertFalse(PermissionPolicy::eligible('request.override', ['ROLE_DO']));
        self::assertTrue(PermissionPolicy::eligible('request.override', ['ROLE_DG']));
        self::assertFalse(PermissionPolicy::eligible('instruction.view', ['ROLE_ASSISTANT', 'ROLE_DO']));
        self::assertTrue(PermissionPolicy::eligible('instruction.execute', ['ROLE_ASSISTANT']));
        self::assertFalse(PermissionPolicy::eligible('permission.manage', ['ROLE_EMPLOYEE']));
        self::assertTrue(PermissionPolicy::eligible('permission.manage', ['ROLE_ADMIN']));
    }
    public function testVersionIsOrderIndependent(): void
    {
        self::assertSame(RolePermissionAdministration::version(['a','b']), RolePermissionAdministration::version(['b','a']));
        self::assertNotSame(RolePermissionAdministration::version(['a']), RolePermissionAdministration::version(['b']));
    }
}
