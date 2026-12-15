<?php
declare(strict_types=1);
namespace App\Tests\Needs;
use App\Needs\NeedAmounts;
use PHPUnit\Framework\TestCase;
final class NeedAmountsTest extends TestCase {
 public function testExactAmounts(): void {
  self::assertSame('17500.00',NeedAmounts::line('5','3500'));
  self::assertSame('0.01',NeedAmounts::line('0.005','1'));
  self::assertSame('0.00',NeedAmounts::line('1','0'));
  self::assertNull(NeedAmounts::line('1',null));
  self::assertSame('1.250',NeedAmounts::quantity('1.25'));
 }
 public function testZeroQuantityRejected(): void { $this->expectException(\InvalidArgumentException::class); NeedAmounts::quantity('0'); }
 public function testNegativePriceRejected(): void { $this->expectException(\InvalidArgumentException::class); NeedAmounts::price('-1'); }
 public function testOverflowRejected(): void { $this->expectException(\OverflowException::class); NeedAmounts::line('9999999.999','9999999999.99'); }
}
