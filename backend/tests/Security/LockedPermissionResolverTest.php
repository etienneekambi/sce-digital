<?php
declare(strict_types=1);
namespace App\Tests\Security;

use App\Entity\User;
use App\Security\Permission\LockedPermissionResolver;
use App\Security\Permission\PermissionResolver;
use App\Security\Permission\PermissionSource;
use App\Security\Permission\PermissionUnavailable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LockedPermissionResolverTest extends TestCase
{
    private static function row(array $roles, int $active = 1, int $mandatory = 0): array
    {
        return ['id'=>1, 'roles'=>json_encode($roles, JSON_THROW_ON_ERROR), 'is_active'=>$active, 'must_change_password'=>$mandatory];
    }

    public static function decisions(): iterable
    {
        yield 'missing user' => [[], ['dashboard.view'=>1], [], [], []];
        yield 'disabled' => [[1=>self::row(['ROLE_ADMIN'],0)], ['user.manage'=>1], ['ROLE_ADMIN'=>['user.manage'=>true]], [], []];
        yield 'mandatory password' => [[1=>self::row(['ROLE_ADMIN'],1,1)], ['user.manage'=>1], ['ROLE_ADMIN'=>['user.manage'=>true]], [], []];
        yield 'inherited' => [[1=>self::row(['ROLE_EMPLOYEE'])], ['dashboard.view'=>1], ['ROLE_EMPLOYEE'=>['dashboard.view'=>true]], [], ['dashboard.view']];
        yield 'cumulative roles' => [[1=>self::row(['ROLE_EMPLOYEE','ROLE_ACCOUNTANT'])], ['dashboard.view'=>1,'accounting.assign'=>2], ['ROLE_EMPLOYEE'=>['dashboard.view'=>true],'ROLE_ACCOUNTANT'=>['accounting.assign'=>true]], [], ['accounting.assign','dashboard.view']];
        yield 'allow' => [[1=>self::row(['ROLE_EMPLOYEE'])], ['archive.view'=>1], [], [1=>['archive.view'=>'ALLOW']], ['archive.view']];
        yield 'deny wins' => [[1=>self::row(['ROLE_EMPLOYEE'])], ['archive.view'=>1], ['ROLE_EMPLOYEE'=>['archive.view'=>true]], [1=>['archive.view'=>'DENY']], []];
        yield 'invalid effect' => [[1=>self::row(['ROLE_EMPLOYEE'])], ['archive.view'=>1], ['ROLE_EMPLOYEE'=>['archive.view'=>true]], [1=>['archive.view'=>'BAD']], []];
        yield 'absent catalog' => [[1=>self::row(['ROLE_EMPLOYEE'])], [], ['ROLE_EMPLOYEE'=>['archive.view'=>true]], [1=>['archive.view'=>'ALLOW']], []];
        yield 'DG cannot create' => [[1=>self::row(['ROLE_DG'])], ['request.create'=>1], ['ROLE_DG'=>['request.create'=>true]], [1=>['request.create'=>'ALLOW']], []];
        yield 'DO cannot override' => [[1=>self::row(['ROLE_DO'])], ['request.override'=>1], ['ROLE_DO'=>['request.override'=>true]], [1=>['request.override'=>'ALLOW']], []];
        yield 'director assistant conflict' => [[1=>self::row(['ROLE_DO','ROLE_ASSISTANT'])], ['instruction.view'=>1,'instruction.execute'=>2], ['ROLE_ASSISTANT'=>['instruction.view'=>true,'instruction.execute'=>true]], [1=>['instruction.view'=>'ALLOW']], []];
        yield 'employee cannot manage permissions' => [[1=>self::row(['ROLE_EMPLOYEE'])], ['permission.manage'=>1], [], [1=>['permission.manage'=>'ALLOW']], []];
        yield 'double authorization' => [[1=>self::row(['ROLE_ADMIN'])], ['user.manage'=>1,'permission.manage'=>2], ['ROLE_ADMIN'=>['user.manage'=>true,'permission.manage'=>true]], [], ['permission.manage','user.manage']];
        yield 'partial authorization' => [[1=>self::row(['ROLE_ADMIN'])], ['user.manage'=>1,'permission.manage'=>2], ['ROLE_ADMIN'=>['user.manage'=>true,'permission.manage'=>true]], [1=>['user.manage'=>'DENY']], ['permission.manage']];
    }

    #[DataProvider('decisions')]
    public function testDecision(array $users,array $catalog,array $grants,array $effects,array $expected): void
    {
        self::assertSame($expected, LockedPermissionResolver::effective(1,$catalog,$users,$grants,$effects));
    }

    public static function invalidRoles(): iterable
    {
        yield 'unknown role' => ['["ROLE_ADMIN","UNKNOWN"]'];
        yield 'non-string role' => ['["ROLE_ADMIN",42]'];
        yield 'malformed JSON' => ['['];
        yield 'object instead of list' => ['{"role":"ROLE_ADMIN"}'];
    }

    #[DataProvider('invalidRoles')]
    public function testInvalidRoles(string $json): void
    {
        $row=self::row(['ROLE_ADMIN']);
        $row['roles']=$json;
        $this->expectException(PermissionUnavailable::class);
        LockedPermissionResolver::effective(1,['permission.manage'=>1],[1=>$row],['ROLE_ADMIN'=>['permission.manage'=>true]],[]);
    }

    public function testFreshSnapshot(): void
    {
        $users=[1=>self::row(['ROLE_ADMIN'])];
        $catalog=['permission.manage'=>1,'user.manage'=>2];
        $grants=['ROLE_ADMIN'=>['permission.manage'=>true,'user.manage'=>true]];
        self::assertSame(['permission.manage','user.manage'],LockedPermissionResolver::effective(1,$catalog,$users,$grants,[]));
        self::assertSame(['user.manage'],LockedPermissionResolver::effective(1,$catalog,$users,$grants,[1=>['permission.manage'=>'DENY']]));
        $users[1]=self::row(['ROLE_EMPLOYEE']);
        self::assertSame([],LockedPermissionResolver::effective(1,$catalog,$users,$grants,[]));
    }

    public function testParityWithHistoricalResolver(): void
    {
        foreach (self::decisions() as [$users,$catalog,$grants,$effects,$expected]) {
            $row=$users[1]??null;
            $user=null;
            $source=$this->createStub(PermissionSource::class);
            if ($row!==null) {
                $roles=json_decode($row['roles'],true,32,JSON_THROW_ON_ERROR);
                $user=new User();
                (new \ReflectionProperty(User::class,'id'))->setValue($user,1);
                $user->setRoles($roles)->setActive((bool)$row['is_active'])->setMustChangePassword((bool)$row['must_change_password']);
                $rows=[];
                foreach ($catalog as $code=>$id) {
                    $inherited=0;
                    foreach ($roles as $role) if (isset($grants[$role][$code])) $inherited=1;
                    $rows[]=['code'=>$code,'inherited'=>$inherited,'effect'=>$effects[1][$code]??null];
                }
                $source->method('grants')->willReturn($rows);
            }
            self::assertSame((new PermissionResolver($source))->effectivePermissions($user),LockedPermissionResolver::effective(1,$catalog,$users,$grants,$effects));
        }
    }
}
