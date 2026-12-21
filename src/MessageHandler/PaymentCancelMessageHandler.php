<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\MessageHandler;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Siganushka\PaymentBundle\Enum\PaymentState;
use Siganushka\PaymentBundle\Message\PaymentCancelMessage;
use Siganushka\PaymentBundle\Repository\PaymentRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
final class PaymentCancelMessageHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentRepository $paymentRepository)
    {
    }

    public function __invoke(PaymentCancelMessage $message): void
    {
        try {
            $this->entityManager->wrapInTransaction(fn () => $this->handle($message));
        } catch (\Throwable $th) {
            $this->logger->error('Payment cancel handle error.', ['msg' => $th->getMessage()]);
        }
    }

    private function handle(PaymentCancelMessage $message): void
    {
        $entity = $this->paymentRepository->findOneByNumberWithLock($message->getNumber())
            ?? throw new UnrecoverableMessageHandlingException('Payment not found.');

        if (PaymentState::Pending === $entity->getState()) {
            $entity->setState(PaymentState::Cancelled);
        }
    }
}
