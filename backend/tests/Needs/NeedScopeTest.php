<?php
declare(strict_types=1);
namespace App\Tests\Needs;
use App\Needs\NeedScope;
use PHPUnit\Framework\TestCase;
final class NeedScopeTest extends TestCase
{
    public function testOwn(): void { $r=['requester_id'=>1,'department_id'=>2,'status'=>'draft']; self::assertTrue(NeedScope::canRead($r,1,2,['request.view.own'])); self::assertFalse(NeedScope::canRead($r,3,2,['request.view.own'])); }
    public function testDepartment(): void { $r=['requester_id'=>1,'department_id'=>2,'status'=>'submitted']; self::assertTrue(NeedScope::canRead($r,3,2,['request.view.department'])); self::assertFalse(NeedScope::canRead($r,3,4,['request.view.department'])); self::assertFalse(NeedScope::canRead($r,3,null,['request.view.department'])); }
    public function testDraftPrivacy(): void { $r=['requester_id'=>1,'department_id'=>2,'status'=>'draft']; self::assertFalse(NeedScope::canRead($r,3,2,['request.view.all','request.view.department'])); self::assertFalse(NeedScope::canRead($r,1,2,[])); }
    public function testPredicate(): void { self::assertSame(['1=0',[]],NeedScope::predicate(1,null,[])); self::assertSame(["(n.requester_id = ? OR (n.status <> 'draft' AND n.department_id = ?))",[1,2]],NeedScope::predicate(1,2,['request.view.own','request.view.department'])); self::assertSame(["(n.status <> 'draft')",[]],NeedScope::predicate(1,2,['request.view.all'])); }
}
