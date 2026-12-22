<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Doctrine;

use PHPUnit\Framework\TestCase;
use Siganushka\PaymentBundle\Doctrine\PaymentCancelMessageListener;
use Siganushka\PaymentBundle\Enum\PaymentState;
use Siganushka\PaymentBundle\Message\PaymentCancelMessage;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

class PaymentCancelMessageListenerTest extends TestCase
{
    public function testPostFlushDispatchesDelayedCancelMessage(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(static::once())
            ->method('dispatch')
            ->with(static::callback(static fn (Envelope $envelope): bool => $envelope->getMessage() instanceof PaymentCancelMessage
                && null !== $envelope->last(DelayStamp::class)))
            ->willReturnArgument(0)
        ;

        $listener = new PaymentCancelMessageListener($messageBus);
        $listener((new FooPayment('foo', 100))->setNumber('P1001')->setExpiredAt(new \DateTimeImmutable('+10 minutes')));
        $listener->postFlush();
    }

    public function testPostFlushSkipsNonPendingPayment(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(static::never())->method('dispatch');

        $listener = new PaymentCancelMessageListener($messageBus);
        $listener((new FooPayment('foo', 100))
            ->setNumber('P1001')
            ->setState(PaymentState::Succeed)
            ->setExpiredAt(new \DateTimeImmutable('+10 minutes')));
        $listener->postFlush();
    }

    public function testOnClearDiscardsPendingPayments(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects(static::never())->method('dispatch');

        $listener = new PaymentCancelMessageListener($messageBus);
        $listener((new FooPayment('foo', 100))->setNumber('P1001')->setExpiredAt(new \DateTimeImmutable('+10 minutes')));
        $listener->onClear();
        $listener->postFlush();
    }
}
