<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;
use Siganushka\PaymentBundle\Controller\PaymentNotifyController;
use Siganushka\PaymentBundle\Enum\PaymentState;
use Siganushka\PaymentBundle\Event\PaymentSuccessEvent;
use Siganushka\PaymentBundle\Event\RefundFailureEvent;
use Siganushka\PaymentBundle\Event\RefundSuccessEvent;
use Siganushka\PaymentBundle\Gateway\PaymentGatewayInterface;
use Siganushka\PaymentBundle\Gateway\PaymentGatewayRegistry;
use Siganushka\PaymentBundle\Repository\PaymentRefundRepository;
use Siganushka\PaymentBundle\Repository\PaymentRepository;
use Siganushka\PaymentBundle\Result\NotifyResult;
use Siganushka\PaymentBundle\Result\RefundNotifyResult;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;
use Siganushka\PaymentBundle\Tests\Fixtures\TestPaymentRefund;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class PaymentNotifyControllerTest extends TestCase
{
    public function testUnsupportedGatewayReturnsNotFound(): void
    {
        $controller = new PaymentNotifyController(
            new NullLogger(),
            $this->createMock(EventDispatcherInterface::class),
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(PaymentRepository::class),
            $this->createMock(PaymentRefundRepository::class)
        );

        $registry = new PaymentGatewayRegistry(new ServiceLocator([]));
        $response = $controller->notify(new Request(), $registry, 'unknown');

        static::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testSucceedPaymentCannotBeOverwrittenByFailureNotify(): void
    {
        $payment = (new FooPayment('alipay_app', 100))
            ->setNumber('P1001')
            ->setState(PaymentState::Succeed)
        ;

        $paymentRepository = $this->createMock(PaymentRepository::class);
        $paymentRepository->method('findOneByNumberWithLock')->with('P1001')->willReturn($payment);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(static::never())->method('dispatch');

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $cb) => $cb());

        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('notify')->willReturn(new NotifyResult(false, 'P1001', 100, ['status' => 'FAILED']));
        $gateway->method('notifyResponse')->with(true)->willReturn(new Response('success'));

        $controller = new PaymentNotifyController(
            new NullLogger(),
            $dispatcher,
            $em,
            $paymentRepository,
            $this->createMock(PaymentRefundRepository::class)
        );

        $response = $controller->notify(new Request(), new PaymentGatewayRegistry(new ServiceLocator(['alipay_app' => static fn () => $gateway])), 'alipay_app');

        static::assertSame('success', $response->getContent());
        static::assertSame(PaymentState::Succeed, $payment->getState());
    }

    public function testNotifyRejectsGatewayMismatch(): void
    {
        $payment = (new FooPayment('wxpay_native', 100))->setNumber('P1001');

        $paymentRepository = $this->createMock(PaymentRepository::class);
        $paymentRepository->method('findOneByNumberWithLock')->with('P1001')->willReturn($payment);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(static::never())->method('dispatch');

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $cb) => $cb());

        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('notify')->willReturn(new NotifyResult(true, 'P1001', 100));
        $gateway->method('notifyResponse')
            ->with(false, static::stringContains('gateway invalid'))
            ->willReturn(new Response('fail', Response::HTTP_BAD_REQUEST))
        ;

        $controller = new PaymentNotifyController(
            new NullLogger(),
            $dispatcher,
            $em,
            $paymentRepository,
            $this->createMock(PaymentRefundRepository::class)
        );

        $response = $controller->notify(new Request(), new PaymentGatewayRegistry(new ServiceLocator(['alipay_app' => static fn () => $gateway])), 'alipay_app');

        static::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        static::assertSame(PaymentState::Pending, $payment->getState());
    }

    public function testPayNotifyTransitionsPendingToSucceed(): void
    {
        $payment = (new FooPayment('alipay_app', 100))->setNumber('P1001');

        $paymentRepository = $this->createMock(PaymentRepository::class);
        $paymentRepository->method('findOneByNumberWithLock')->with('P1001')->willReturn($payment);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(static::once())
            ->method('dispatch')
            ->with(static::isInstanceOf(PaymentSuccessEvent::class))
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $cb) => $cb());

        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('notify')->willReturn(new NotifyResult(true, 'P1001', 100, ['ok' => true]));
        $gateway->method('notifyResponse')->with(true)->willReturn(new Response('success'));

        $controller = new PaymentNotifyController(
            new NullLogger(),
            $dispatcher,
            $em,
            $paymentRepository,
            $this->createMock(PaymentRefundRepository::class)
        );

        $response = $controller->notify(new Request(), new PaymentGatewayRegistry(new ServiceLocator(['alipay_app' => static fn () => $gateway])), 'alipay_app');

        static::assertSame('success', $response->getContent());
        static::assertSame(PaymentState::Succeed, $payment->getState());
        static::assertSame(['ok' => true], $payment->getDetails());
    }

    public function testRefundNotifyUsesLockAndDispatchesSuccessEvent(): void
    {
        $payment = (new FooPayment('alipay_app', 100))
            ->setNumber('P1001')
            ->setState(PaymentState::Succeed)
        ;
        $refund = (new TestPaymentRefund($payment))
            ->setNumber('P100101')
            ->setAmount(50)
        ;

        $refundRepository = $this->createMock(PaymentRefundRepository::class);
        $refundRepository->expects(static::once())
            ->method('findOneByNumberWithLock')
            ->with('P100101')
            ->willReturn($refund)
        ;

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(static::once())
            ->method('dispatch')
            ->with(static::isInstanceOf(RefundSuccessEvent::class))
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $cb) => $cb());

        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('notify')->willReturn(new RefundNotifyResult(true, 'P100101', 50, ['refund' => true]));
        $gateway->method('notifyResponse')->with(true)->willReturn(new Response('success'));

        $controller = new PaymentNotifyController(
            new NullLogger(),
            $dispatcher,
            $em,
            $this->createMock(PaymentRepository::class),
            $refundRepository
        );

        $response = $controller->notify(new Request(), new PaymentGatewayRegistry(new ServiceLocator(['alipay_app' => static fn () => $gateway])), 'alipay_app');

        static::assertSame('success', $response->getContent());
        static::assertTrue($refund->isSuccessful());
        static::assertSame(['refund' => true], $refund->getDetails());
    }

    public function testRefundFailureNotifyMarksFailedReason(): void
    {
        $payment = (new FooPayment('alipay_app', 100))
            ->setNumber('P1001')
            ->setState(PaymentState::Succeed)
        ;
        $refund = (new TestPaymentRefund($payment))
            ->setNumber('P100101')
            ->setAmount(50)
        ;

        $refundRepository = $this->createMock(PaymentRefundRepository::class);
        $refundRepository->method('findOneByNumberWithLock')->with('P100101')->willReturn($refund);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(static::once())
            ->method('dispatch')
            ->with(static::isInstanceOf(RefundFailureEvent::class))
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $cb) => $cb());

        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('notify')->willReturn((new RefundNotifyResult(false, 'P100101', 50))->setFailedReason('REFUNDCLOSE'));
        $gateway->method('notifyResponse')->with(true)->willReturn(new Response('success'));

        $controller = new PaymentNotifyController(
            new NullLogger(),
            $dispatcher,
            $em,
            $this->createMock(PaymentRepository::class),
            $refundRepository
        );

        $controller->notify(new Request(), new PaymentGatewayRegistry(new ServiceLocator(['alipay_app' => static fn () => $gateway])), 'alipay_app');

        static::assertFalse($refund->isSuccessful());
        static::assertSame('REFUNDCLOSE', $refund->getFailedReason());
    }
}
