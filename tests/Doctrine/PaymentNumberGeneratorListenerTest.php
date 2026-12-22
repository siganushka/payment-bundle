<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Doctrine;

use PHPUnit\Framework\TestCase;
use Siganushka\PaymentBundle\Doctrine\PaymentNumberGeneratorListener;
use Siganushka\PaymentBundle\Generator\PaymentNumberGeneratorInterface;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;

class PaymentNumberGeneratorListenerTest extends TestCase
{
    public function testPrePersistGeneratesNumberWhenEmpty(): void
    {
        $generator = $this->createMock(PaymentNumberGeneratorInterface::class);
        $generator->expects(static::once())->method('generate')->willReturn('P1001');

        $payment = new FooPayment('foo', 100);
        (new PaymentNumberGeneratorListener($generator))($payment);

        static::assertSame('P1001', $payment->getNumber());
    }

    public function testPrePersistKeepsExistingNumber(): void
    {
        $generator = $this->createMock(PaymentNumberGeneratorInterface::class);
        $generator->expects(static::never())->method('generate');

        $payment = (new FooPayment('foo', 100))->setNumber('P1001');
        (new PaymentNumberGeneratorListener($generator))($payment);

        static::assertSame('P1001', $payment->getNumber());
    }
}
