<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Doctrine;

use PHPUnit\Framework\TestCase;
use Siganushka\PaymentBundle\Doctrine\PaymentSetExpiredListener;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;

class PaymentSetExpiredListenerTest extends TestCase
{
    public function testPrePersistSetsDefaultExpiredAt(): void
    {
        $listener = new PaymentSetExpiredListener(180);
        $payment = new FooPayment('foo', 100);

        $before = new \DateTimeImmutable();
        $listener($payment);

        $expiredAt = $payment->getExpiredAt();
        static::assertNotNull($expiredAt);
        static::assertGreaterThanOrEqual($before->modify('+180 seconds'), $expiredAt);
        static::assertLessThanOrEqual((new \DateTimeImmutable())->modify('+180 seconds'), $expiredAt);
    }

    public function testPrePersistKeepsEarlierExpiredAt(): void
    {
        $listener = new PaymentSetExpiredListener(180);
        $payment = (new FooPayment('foo', 100))->setExpiredAt($expiredAt = new \DateTimeImmutable('+60 seconds'));

        $listener($payment);

        static::assertSame($expiredAt, $payment->getExpiredAt());
    }
}
