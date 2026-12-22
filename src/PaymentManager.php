<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle;

use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Siganushka\PaymentBundle\Enum\PaymentState;
use Siganushka\PaymentBundle\Event\PaymentFailureEvent;
use Siganushka\PaymentBundle\Event\PaymentSuccessEvent;
use Siganushka\PaymentBundle\Event\RefundFailureEvent;
use Siganushka\PaymentBundle\Event\RefundSuccessEvent;
use Siganushka\PaymentBundle\Exception\PaymentFailedException;
use Siganushka\PaymentBundle\Gateway\PaymentGatewayRegistry;
use Siganushka\PaymentBundle\Model\PaymentInterface;
use Siganushka\PaymentBundle\Model\PaymentRefundInterface;

class PaymentManager implements PaymentManagerInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly PaymentGatewayRegistry $paymentRegistry)
    {
    }

    public function pay(PaymentInterface $payment): array
    {
        if (PaymentState::Pending !== $state = $payment->getState()) {
            throw new \LogicException(\sprintf('The payment cannot be paid in "%s" state.', $state->value));
        }

        $gateway = $this->paymentRegistry->get($payment->getGateway());

        try {
            $result = $gateway->pay($payment);

            // @phpstan-ignore identical.alwaysFalse (the gateway may change the payment state)
            if (PaymentState::Succeed === $payment->getState()) {
                $payment->setFailedReason(null);

                $this->eventDispatcher->dispatch(new PaymentSuccessEvent($payment));
            }

            $this->entityManager->flush();

            return $result;
        } catch (PaymentFailedException $th) {
            $payment->setState(PaymentState::Failed);
            $payment->setDetails($th->getDetails());
            $payment->setFailedReason($th->getMessage());

            $this->eventDispatcher->dispatch(new PaymentFailureEvent($payment));
            $this->entityManager->flush();

            throw $th;
        }
    }

    public function refund(PaymentInterface $payment, PaymentRefundInterface $refund): array
    {
        if (!$payment->isRefundSupported()) {
            throw new \LogicException('The payment does not support refund.');
        }

        $amount = $refund->getAmount();
        if (null === $amount || $amount <= 0 || $amount > $payment->getRefundableAmount()) {
            throw new \LogicException(\sprintf('The refund amount "%s" is invalid.', $amount));
        }

        $gateway = $this->paymentRegistry->get($payment->getGateway());

        // 退款结果以渠道异步通知为准，先落库处理中的退款单，避免重复提交造成超额退款。
        $payment->addRefund($refund);
        $this->entityManager->flush();

        try {
            $result = $gateway->refund($payment, $refund);

            if ($refund->isSuccessful()) {
                $this->eventDispatcher->dispatch(new RefundSuccessEvent($payment, $refund));
            }

            $this->entityManager->flush();

            return $result;
        } catch (PaymentFailedException $th) {
            $refund->setDetails($th->getDetails());
            $refund->setSuccessful(false);
            $refund->setFailedReason($th->getMessage());

            $this->eventDispatcher->dispatch(new RefundFailureEvent($payment, $refund));
            $this->entityManager->flush();

            throw $th;
        }
    }
}
