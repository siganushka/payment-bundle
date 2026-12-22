<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Siganushka\PaymentBundle\Enum\PaymentState;
use Siganushka\PaymentBundle\Event\PaymentFailureEvent;
use Siganushka\PaymentBundle\Event\PaymentSuccessEvent;
use Siganushka\PaymentBundle\Event\RefundFailureEvent;
use Siganushka\PaymentBundle\Event\RefundSuccessEvent;
use Siganushka\PaymentBundle\Exception\PaymentFailedException;
use Siganushka\PaymentBundle\Exception\UnsupportedGatewayException;
use Siganushka\PaymentBundle\Gateway\PaymentGatewayRegistry;
use Siganushka\PaymentBundle\Repository\PaymentRefundRepository;
use Siganushka\PaymentBundle\Repository\PaymentRepository;
use Siganushka\PaymentBundle\Result\NotifyResult;
use Siganushka\PaymentBundle\Result\RefundNotifyResult;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class PaymentNotifyController extends AbstractController
{
    public function __construct(
        protected readonly LoggerInterface $logger,
        protected readonly EventDispatcherInterface $eventDispatcher,
        protected readonly EntityManagerInterface $entityManager,
        protected readonly PaymentRepository $paymentRepository,
        protected readonly PaymentRefundRepository $refundRepository)
    {
    }

    public function notify(Request $request, PaymentGatewayRegistry $registry, string $gateway): Response
    {
        $this->logger->info('Payment notify has been triggered.', compact('gateway'));

        try {
            $instance = $registry->get($gateway);
        } catch (UnsupportedGatewayException $th) {
            return new Response($th->getMessage(), Response::HTTP_NOT_FOUND);
        }

        try {
            $result = $instance->notify($request);

            $this->entityManager->wrapInTransaction($result instanceof RefundNotifyResult
                ? fn () => $this->handleRefund($result, $gateway)
                : fn () => $this->handlePay($result, $gateway));

            return $instance->notifyResponse(true);
        } catch (\Throwable $th) {
            $context = ['error' => $th->getMessage()];
            if ($th instanceof PaymentFailedException) {
                $context['details'] = $th->getDetails();
            }

            $this->logger->error('Payment notify error.', $context);

            return $instance->notifyResponse(false, $context['error']);
        }
    }

    private function handlePay(NotifyResult $result, string $gateway): void
    {
        $payment = $this->paymentRepository->findOneByNumberWithLock($result->getNumber())
            ?? throw new \RuntimeException(\sprintf('Payment #%s not found.', $result->getNumber()));

        if ($payment->getGateway() !== $gateway) {
            throw new \RuntimeException(\sprintf('Payment #%s notify gateway invalid.', $result->getNumber()));
        }

        if ($payment->getAmount() !== $result->getAmount()) {
            throw new \RuntimeException(\sprintf('Payment #%s notify amount invalid.', $result->getNumber()));
        }

        $currentState = $payment->getState();
        if (PaymentState::Succeed === $currentState) {
            return;
        }

        [$state, $event] = $result->isSuccessful()
            ? [PaymentState::Succeed, new PaymentSuccessEvent($payment)]
            : [PaymentState::Failed, new PaymentFailureEvent($payment)];

        if ($state === $currentState || (PaymentState::Cancelled === $currentState && !$result->isSuccessful())) {
            return;
        }

        if (PaymentState::Cancelled === $currentState) {
            $this->logger->warning('Payment notify succeeded after cancellation.', ['number' => $result->getNumber(), 'gateway' => $gateway]);
        }

        $payment->setDetails($result->getDetails());
        $payment->setState($state);

        if (PaymentState::Succeed === $state) {
            $payment->setFailedReason(null);
        }

        $this->eventDispatcher->dispatch($event);
    }

    private function handleRefund(RefundNotifyResult $result, string $gateway): void
    {
        $number = $result->getNumber();
        $refund = $this->refundRepository->findOneByNumberWithLock($number)
            ?? throw new \RuntimeException(\sprintf('Payment refund #%s not found.', $number));

        if ($refund->getAmount() !== $result->getAmount()) {
            throw new \RuntimeException(\sprintf('Payment refund #%s notify amount invalid.', $number));
        }

        $payment = $refund->getPayment();
        if (!$payment || $refund->isSuccessful()) {
            return;
        }

        if ($payment->getGateway() !== $gateway) {
            throw new \RuntimeException(\sprintf('Payment refund #%s notify gateway invalid.', $number));
        }

        $refund->setDetails($result->getDetails());
        $refund->setSuccessful($result->isSuccessful());

        if ($result->isSuccessful()) {
            $refund->setFailedReason(null);
        } else {
            $refund->setFailedReason($result->getFailedReason() ?? 'Refund failed.');
        }

        $event = $result->isSuccessful()
            ? new RefundSuccessEvent($payment, $refund)
            : new RefundFailureEvent($payment, $refund);

        $this->eventDispatcher->dispatch($event);
    }
}
