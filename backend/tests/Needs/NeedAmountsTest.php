<?php
declare(strict_types=1);
namespace App\Tests\Needs;
use App\Needs\NeedAmounts;
use PHPUnit\Framework\TestCase;
final class NeedAmountsTest extends TestCase {
 public function testExactAmounts(): void {
  self::assertSame('17500.00',NeedAmounts::line('5','3500'));
  self::assertSame('0.00',NeedAmounts::line('0.005','1'));
  self::assertSame('0.00',NeedAmounts::line('1','0'));
  self::assertNull(NeedAmounts::line('1',null));
  self::assertSame('1.250',NeedAmounts::quantity('1.25'));
 }
 public function testCommercialRounding(): void {
  self::assertSame('8313.00',NeedAmounts::line('2.375','3500'));
  self::assertSame('4688.00',NeedAmounts::line('3.125','1500'));
  self::assertSame('100.00',NeedAmounts::line('100.49','1'));
  self::assertSame('101.00',NeedAmounts::line('100.50','1'));
  self::assertSame('101.00',NeedAmounts::line('100.51','1'));
  self::assertSame(['known_total'=>'30501.00','amount_complete'=>1],NeedAmounts::total(['8313.00','4688.00','17500.00']));
  self::assertSame(['known_total'=>'0.00','amount_complete'=>0],NeedAmounts::total(['0.00',null]));
 }
 public function testFractionalPriceRejected(): void { $this->expectException(\InvalidArgumentException::class); NeedAmounts::price('1.50'); }
 public function testTotalOverflow(): void { $this->expectException(\OverflowException::class); NeedAmounts::total(['9999999999999999.00','1.00']); }
 public function testZeroQuantityRejected(): void { $this->expectException(\InvalidArgumentException::class); NeedAmounts::quantity('0'); }
 public function testNegativePriceRejected(): void { $this->expectException(\InvalidArgumentException::class); NeedAmounts::price('-1'); }
 public function testOverflowRejected(): void { $this->expectException(\OverflowException::class); NeedAmounts::line('9999999.999','9999999999'); }
}
