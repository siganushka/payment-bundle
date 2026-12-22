<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Factory;

use PHPUnit\Framework\TestCase;
use Siganushka\PaymentBundle\Factory\PaymentFactory;
use Siganushka\PaymentBundle\Factory\PaymentFactoryInterface;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;

class PaymentFactoryTest extends TestCase
{
    public function testCreatePaymentDelegatesToSupportedFactory(): void
    {
        $payment = new FooPayment('alipay_app', 100);

        $factory = $this->createMock(PaymentFactoryInterface::class);
        $factory->method('supportsType')->with('foo')->willReturn(true);
        $factory->expects(static::once())
            ->method('createPayment')
            ->with('foo', '1', 'alipay_app')
            ->willReturn($payment)
        ;

        static::assertSame($payment, (new PaymentFactory([$factory]))->createPayment('foo', '1', 'alipay_app'));
    }

    public function testCreatePaymentThrowsWhenTypeUnsupported(): void
    {
        $factory = $this->createMock(PaymentFactoryInterface::class);
        $factory->method('supportsType')->willReturn(false);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('There is no factory with type "foo".');

        (new PaymentFactory([$factory]))->createPayment('foo', '1', 'alipay_app');
    }
}
