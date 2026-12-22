<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Siganushka\PaymentBundle\Enum\PaymentState;
use Siganushka\PaymentBundle\Event\PaymentSuccessEvent;
use Siganushka\PaymentBundle\Event\RefundFailureEvent;
use Siganushka\PaymentBundle\Event\RefundSuccessEvent;
use Siganushka\PaymentBundle\Exception\PaymentFailedException;
use Siganushka\PaymentBundle\Gateway\PaymentGatewayInterface;
use Siganushka\PaymentBundle\Gateway\PaymentGatewayRegistry;
use Siganushka\PaymentBundle\Model\PaymentInterface;
use Siganushka\PaymentBundle\Model\PaymentRefundInterface;
use Siganushka\PaymentBundle\PaymentManager;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;
use Siganushka\PaymentBundle\Tests\Fixtures\TestPaymentRefund;
use Symfony\Component\DependencyInjection\ServiceLocator;

class PaymentManagerTest extends TestCase
{
    public function testPayRejectsNonPendingPayment(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The payment cannot be paid in "succeed" state.');

        $this->createManager()
            ->pay((new FooPayment('foo', 100))->setState(PaymentState::Succeed))
        ;
    }

    public function testPayClearsFailedReasonWhenPaymentSucceed(): void
    {
        $payment = (new FooPayment('foo', 100))
            ->setNumber('P1001')
            ->setFailedReason('Previous failure.')
        ;

        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('pay')->willReturnCallback(static function (PaymentInterface $payment): array {
            $payment->setState(PaymentState::Succeed);

            return ['ok' => true];
        });

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects(static::once())
            ->method('dispatch')
            ->with(static::isInstanceOf(PaymentSuccessEvent::class))
        ;

        $this->createManager($gateway, $eventDispatcher)->pay($payment);

        static::assertNull($payment->getFailedReason());
    }

    public function testRefundRejectsUnsupportedPayment(): void
    {
        $payment = (new FooPayment('foo', 100))->setNumber('P1001');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The payment does not support refund.');

        $this->createManager()->refund($payment, new TestPaymentRefund($payment));
    }

    public function testRefundRejectsAmountExceedingRefundableAmount(): void
    {
        $payment = (new FooPayment('foo', 100))
            ->setNumber('P1001')
            ->setState(PaymentState::Succeed)
        ;

        $refund = (new TestPaymentRefund($payment))->setAmount(101);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The refund amount "101" is invalid.');

        $this->createManager()->refund($payment, $refund);
    }

    public function testRefundPersistsPendingRefundBeforeGatewayCall(): void
    {
        $payment = (new FooPayment('foo', 100))
            ->setNumber('P1001')
            ->setState(PaymentState::Succeed)
        ;

        $refund = (new TestPaymentRefund($payment))
            ->setNumber('P100101')
            ->setAmount(50)
        ;

        $attached = false;
        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('refund')->willReturnCallback(static function (PaymentInterface $payment, PaymentRefundInterface $refund) use (&$attached): array {
            $attached = $payment->getRefunds()->contains($refund);

            return ['ok' => true];
        });

        $this->createManager($gateway)->refund($payment, $refund);

        static::assertTrue($attached);
    }

    public function testRefundDispatchesSuccessEvent(): void
    {
        $payment = (new FooPayment('foo', 100))
            ->setNumber('P1001')
            ->setState(PaymentState::Succeed)
        ;

        $refund = (new TestPaymentRefund($payment))
            ->setNumber('P100101')
            ->setAmount(50)
        ;

        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('refund')->willReturnCallback(static function (PaymentInterface $payment, PaymentRefundInterface $refund): array {
            $refund->setSuccessful(true);

            return ['ok' => true];
        });

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects(static::once())
            ->method('dispatch')
            ->with(static::isInstanceOf(RefundSuccessEvent::class))
        ;

        $this->createManager($gateway, $eventDispatcher)->refund($payment, $refund);

        static::assertSame(50, $payment->getRefundedAmount());
    }

    public function testRefundFailureMarksRefundFailed(): void
    {
        $payment = (new FooPayment('foo', 100))
            ->setNumber('P1001')
            ->setState(PaymentState::Succeed)
        ;

        $refund = (new TestPaymentRefund($payment))
            ->setNumber('P100101')
            ->setAmount(50)
        ;

        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('refund')->willThrowException(new PaymentFailedException('Refund rejected.', ['err_code' => 'INVALID_REQUEST']));

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects(static::once())
            ->method('dispatch')
            ->with(static::isInstanceOf(RefundFailureEvent::class))
        ;

        try {
            $this->createManager($gateway, $eventDispatcher)->refund($payment, $refund);
            static::fail('Expected PaymentFailedException was not thrown.');
        } catch (PaymentFailedException) {
            static::assertFalse($refund->isSuccessful());
            static::assertSame('Refund rejected.', $refund->getFailedReason());
            static::assertSame(100, $payment->getRefundableAmount());
        }
    }

    private function createManager(
        ?PaymentGatewayInterface $gateway = null,
        ?EventDispatcherInterface $eventDispatcher = null): PaymentManager
    {
        $gateway ??= $this->createMock(PaymentGatewayInterface::class);
        $eventDispatcher ??= $this->createMock(EventDispatcherInterface::class);

        return new PaymentManager(
            $this->createMock(EntityManagerInterface::class),
            $eventDispatcher,
            new PaymentGatewayRegistry(new ServiceLocator(['foo' => static fn () => $gateway]))
        );
    }
}
