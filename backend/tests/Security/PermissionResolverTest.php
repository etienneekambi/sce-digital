<?php
declare(strict_types=1);
namespace App\Tests\Security;

use App\Entity\User;
use App\Security\Permission\PermissionResolver;
use App\Security\Permission\PermissionSource;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PermissionResolverTest extends TestCase
{
    public static function decisions(): iterable
    {
        yield 'role grant' => [['ROLE_EMPLOYEE'], 'request.create', 1, null, true];
        yield 'deny wins' => [['ROLE_EMPLOYEE'], 'request.create', 1, 'DENY', false];
        yield 'individual allow' => [['ROLE_EMPLOYEE'], 'archive.view', 0, 'ALLOW', true];
        yield 'default deny' => [['ROLE_EMPLOYEE'], 'archive.view', 0, null, false];
        yield 'DG cannot create' => [['ROLE_DG'], 'request.create', 1, 'ALLOW', false];
        yield 'DO cannot override' => [['ROLE_DO'], 'request.override', 1, 'ALLOW', false];
        yield 'DG override' => [['ROLE_DG'], 'request.override', 1, null, true];
        yield 'director assistant conflict' => [['ROLE_DO', 'ROLE_ASSISTANT'], 'instruction.view', 1, 'ALLOW', false];
        yield 'assistant' => [['ROLE_ASSISTANT'], 'instruction.execute', 1, null, true];
        yield 'employee cannot manage permissions' => [['ROLE_EMPLOYEE'], 'permission.manage', 0, 'ALLOW', false];
        yield 'admin can manage permissions' => [['ROLE_ADMIN'], 'permission.manage', 1, null, true];
        yield 'admin without business grant' => [['ROLE_ADMIN'], 'request.view.all', 0, null, false];
        yield 'invalid effect fails closed' => [['ROLE_EMPLOYEE'], 'archive.view', 1, 'BAD', false];
    }

    private function user(array $roles): User
    {
        $user = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, 1);
        $user->setRoles($roles)->setMustChangePassword(false);
        return $user;
    }

    #[DataProvider('decisions')]
    public function testDecision(array $roles, string $code, int $inherited, ?string $effect, bool $expected): void
    {
        $source = $this->createMock(PermissionSource::class);
        $normalizedRoles = $roles;
        sort($normalizedRoles, SORT_STRING);

        $source->expects(self::once())
            ->method('grants')
            ->with(1, $normalizedRoles)
            ->willReturn([compact('code', 'inherited', 'effect')]);
        self::assertSame($expected, (new PermissionResolver($source))->isGranted($this->user($roles), $code));
    }

    public function testBlockedAccounts(): void
    {
        $source = $this->createMock(PermissionSource::class);
        $source->expects(self::never())->method('grants');
        $resolver = new PermissionResolver($source);
        self::assertSame([], $resolver->effectivePermissions(null));
        self::assertSame([], $resolver->effectivePermissions(new User()));
        $user = $this->user(['ROLE_ADMIN']);
        $user->setActive(false);
        self::assertSame([], $resolver->effectivePermissions($user));
        $user->setActive(true)->setMustChangePassword(true);
        self::assertSame([], $resolver->effectivePermissions($user));
    }

    public function testFreshGrantsAndUnknownCode(): void
    {
        $source = $this->createMock(PermissionSource::class);
        $source->expects(self::exactly(3))->method('grants')->willReturnOnConsecutiveCalls(
            [['code' => 'archive.view', 'inherited' => 1, 'effect' => null]],
            [['code' => 'archive.view', 'inherited' => 1, 'effect' => 'DENY']],
            [['code' => 'archive.view', 'inherited' => 1, 'effect' => null]]
        );
        $resolver = new PermissionResolver($source);
        $user = $this->user(['ROLE_EMPLOYEE']);
        self::assertTrue($resolver->isGranted($user, 'archive.view'));
        self::assertFalse($resolver->isGranted($user, 'archive.view'));
        self::assertFalse($resolver->isGranted($user, 'unknown.code'));
    }
}
