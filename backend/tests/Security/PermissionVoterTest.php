<?php
declare(strict_types=1);
namespace App\Tests\Security;

use App\Entity\User;
use App\Security\Permission\{PermissionAccess, PermissionResolver, PermissionSource, PermissionVoter};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class PermissionVoterTest extends TestCase
{
    public static function cases(): iterable
    {
        yield 'unrelated role' => ['ROLE_ADMIN', null, true, true, null, VoterInterface::ACCESS_ABSTAIN, 0];
        yield 'anonymous' => ['PERMISSION_profile.manage', null, false, true, null, VoterInterface::ACCESS_DENIED, 0];
        yield 'grant' => ['PERMISSION_profile.manage', null, true, true, null, VoterInterface::ACCESS_GRANTED, 1];
        yield 'deny' => ['PERMISSION_profile.manage', null, true, true, 'DENY', VoterInterface::ACCESS_DENIED, 1];
        yield 'unknown' => ['PERMISSION_unknown', null, true, true, null, VoterInterface::ACCESS_DENIED, 1];
        yield 'empty' => ['PERMISSION_', null, true, true, null, VoterInterface::ACCESS_DENIED, 1];
        yield 'resource' => ['PERMISSION_profile.manage', new \stdClass(), true, true, null, VoterInterface::ACCESS_DENIED, 0];
        yield 'disabled' => ['PERMISSION_profile.manage', null, true, false, null, VoterInterface::ACCESS_DENIED, 0];
    }

    #[DataProvider('cases')]
    public function testVote(string $attribute, mixed $subject, bool $authenticated, bool $active, ?string $effect, int $expected, int $calls): void
    {
        $user = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, 1);
        $user->setRoles(['ROLE_EMPLOYEE'])->setActive($active)->setMustChangePassword(false);
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($authenticated ? $user : null);
        $source = $this->createMock(PermissionSource::class);
        $source->expects(self::exactly($calls))->method('grants')->willReturn([['code'=>'profile.manage','inherited'=>1,'effect'=>$effect]]);
        $voter = new PermissionVoter(new PermissionAccess(new PermissionResolver($source)));
        self::assertSame($expected, $voter->vote($token, $subject, [$attribute]));
    }
}
