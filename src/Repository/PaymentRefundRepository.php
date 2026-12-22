<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Repository;

use Doctrine\DBAL\LockMode;
use Siganushka\GenericBundle\Repository\GenericEntityRepository;
use Siganushka\PaymentBundle\Model\PaymentInterface;
use Siganushka\PaymentBundle\Model\PaymentRefundInterface;

/**
 * @template T of PaymentRefundInterface = PaymentRefundInterface
 *
 * @extends GenericEntityRepository<T>
 */
class PaymentRefundRepository extends GenericEntityRepository
{
    /**
     * @return T|null
     */
    public function findOneByNumberWithLock(string $number): ?PaymentRefundInterface
    {
        $qb = $this->createQueryBuilder('r')
            ->where('r.number = :number')
            ->setParameter('number', $number)
            ->setMaxResults(1)
        ;

        $query = $qb->getQuery();
        $query->setLockMode(LockMode::PESSIMISTIC_WRITE);

        /** @var T|null */
        $entity = $query->getOneOrNullResult();

        return $entity;
    }

    public function createFromPayment(PaymentInterface $payment): PaymentRefundInterface
    {
        $refundCount = \count($payment->getRefunds());
        $refundNumber = \sprintf('%s%02d', $payment->getNumber(), ++$refundCount);

        $refund = $this->createNew($payment);
        $refund->setNumber($refundNumber);

        return $refund;
    }
}
