<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Doctrine;

use Siganushka\PaymentBundle\Enum\PaymentState;
use Siganushka\PaymentBundle\Message\PaymentCancelMessage;
use Siganushka\PaymentBundle\Model\PaymentInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

class PaymentCancelMessageListener
{
    /**
     * @var array<int, PaymentInterface>
     */
    private array $pendingPayments = [];

    public function __construct(private readonly MessageBusInterface $messageBus)
    {
    }

    public function __invoke(PaymentInterface $entity): void
    {
        $this->pendingPayments[] = $entity;
    }

    public function postFlush(): void
    {
        $payments = $this->pendingPayments;
        $this->pendingPayments = [];

        foreach ($payments as $entity) {
            $number = $entity->getNumber();
            $expiredAt = $entity->getExpiredAt();
            if (null === $number || null === $expiredAt || PaymentState::Pending !== $entity->getState()) {
                continue;
            }

            $message = new PaymentCancelMessage($number);
            $envelope = (new Envelope($message))
                ->with(DelayStamp::delayUntil($expiredAt))
            ;

            $this->messageBus->dispatch($envelope);
        }
    }

    public function onClear(): void
    {
        $this->pendingPayments = [];
    }
}
