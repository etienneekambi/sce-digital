<?php
declare(strict_types=1);
namespace App\Tests\Security;
use App\Security\SessionLifetime;
use PHPUnit\Framework\TestCase;
final class SessionLifetimeTest extends TestCase
{
    public function testIdleAndAbsoluteDeadlines(): void
    {
        $l=new SessionLifetime(43200);
        self::assertSame(300,$l->remaining(1000,1000,5,1000));
        self::assertSame(0,$l->remaining(1000,1000,5,1300));
        self::assertSame(1,$l->remaining(1000,44199,30,44199));
        self::assertSame(0,$l->remaining(1000,44200,30,44200));
        self::assertSame(0,$l->remaining(null,1000,30,1000));
        self::assertSame(0,$l->remaining(1000,1001,30,1000));
        self::assertSame(60,(new SessionLifetime(60))->remaining(1000,1000,30,1000));
    }
}
