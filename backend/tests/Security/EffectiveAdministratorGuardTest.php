<?php
declare(strict_types=1);
namespace App\Tests\Security;
use App\Security\Permission\EffectiveAdministratorGuard as Guard;
use App\Security\Permission\PermissionAdministrationError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class EffectiveAdministratorGuardTest extends TestCase
{
    private const CATALOG = ['permission.manage'=>1,'user.manage'=>2];
    private const GRANTS = ['ROLE_ADMIN'=>['permission.manage'=>true,'user.manage'=>true]];
    private static function user(int $id=1, string $role='ROLE_ADMIN', int $active=1, int $mandatory=0): array
    { return ['id'=>$id,'roles'=>json_encode([$role]),'is_active'=>$active,'must_change_password'=>$mandatory]; }
    public static function decisions(): iterable
    {
        yield 'both inherited' => [self::user(),self::GRANTS,[],true];
        yield 'both individual' => [self::user(),[],['permission.manage'=>'ALLOW','user.manage'=>'ALLOW'],true];
        yield 'deny permission' => [self::user(),self::GRANTS,['permission.manage'=>'DENY'],false];
        yield 'deny user' => [self::user(),self::GRANTS,['user.manage'=>'DENY'],false];
        yield 'disabled' => [self::user(active:0),self::GRANTS,[],false];
        yield 'mandatory' => [self::user(mandatory:1),self::GRANTS,[],false];
        yield 'employee' => [self::user(role:'ROLE_EMPLOYEE'),[],['permission.manage'=>'ALLOW','user.manage'=>'ALLOW'],false];
        yield 'default deny' => [self::user(),[],[],false];
        yield 'invalid effect' => [self::user(),self::GRANTS,['user.manage'=>'INVALID'],false];
        yield 'deleted' => [self::user()+['deleted_at'=>'2026-12-15'],self::GRANTS,[],false];
        yield 'only permission' => [self::user(),[],['permission.manage'=>'ALLOW'],false];
    }
    #[DataProvider('decisions')]
    public function testDecision(array $user,array $grants,array $effects,bool $expected): void
    { self::assertSame($expected,Guard::isEffective(1,self::CATALOG,[1=>$user],$grants,[1=>$effects])); }
    public function testActorLostRights(): void
    {
        try { Guard::authorize(1,self::CATALOG,[1=>self::user(),2=>self::user(2)],self::GRANTS,[1=>['user.manage'=>'DENY']]); }
        catch (PermissionAdministrationError $e) { self::assertSame(403,$e->status); return; }
        self::fail('Revoked actor authorized');
    }
    public function testLastAdministratorProtected(): void
    {
        try { Guard::preserve(self::CATALOG,[1=>self::user(),2=>self::user(2,active:0)],self::GRANTS,[1=>['user.manage'=>'DENY']]); }
        catch (PermissionAdministrationError $e) { self::assertSame(409,$e->status); return; }
        self::fail('No effective administrator remained');
    }
    public function testOtherAdministratorPreserved(): void
    {
        $users=[1=>self::user(),2=>self::user(2)];
        $effects=[1=>['user.manage'=>'DENY']];
        Guard::preserve(self::CATALOG,$users,self::GRANTS,$effects);
        self::assertTrue(Guard::isEffective(2,self::CATALOG,$users,self::GRANTS,$effects));
    }
}
