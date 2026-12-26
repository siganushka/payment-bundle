<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Repository;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Siganushka\GenericBundle\Repository\GenericEntityRepository;
use Siganushka\PaymentBundle\Dto\PaymentQueryDto;
use Siganushka\PaymentBundle\Model\PaymentInterface;

/**
 * @template T of PaymentInterface = PaymentInterface
 *
 * @extends GenericEntityRepository<T>
 */
class PaymentRepository extends GenericEntityRepository
{
    /**
     * @return T|null
     */
    public function findOneByNumber(string $number): ?PaymentInterface
    {
        return $this->findOneBy(compact('number'));
    }

    /**
     * @return T|null
     */
    public function findOneByNumberWithLock(string $number): ?PaymentInterface
    {
        $qb = $this->createQueryBuilder('p')
            ->where('p.number = :number')
            ->setParameter('number', $number)
            ->setMaxResults(1)
        ;

        $query = $qb->getQuery();
        $query->setLockMode(LockMode::PESSIMISTIC_WRITE);

        /** @var T|null */
        $entity = $query->getOneOrNullResult();

        return $entity;
    }

    #[\Override]
    public function createQueryBuilderWithQueryDto(string $alias, object $dto): QueryBuilder
    {
        \assert($dto instanceof PaymentQueryDto);

        $qb = parent::createQueryBuilderWithQueryDto($alias, $dto);

        if ($dto->dtype) {
            $qb->andWhere(\sprintf('%s INSTANCE OF :dtype', $alias))
                ->setParameter('dtype', $dto->dtype)
            ;
        }

        return $qb;
    }

    /**
     * @deprecated since 1.4, use createQueryBuilderWithQueryDto() instead.
     */
    public function createQueryBuilderFromDto(string $alias, PaymentQueryDto $dto): QueryBuilder
    {
        return $this->createQueryBuilderWithQueryDto($alias, $dto);
    }

    #[\Override]
    public function prepareQuery(Query $query): Query
    {
        $query->setFetchMode($this->getClassName(), 'refunds', ClassMetadata::FETCH_EAGER);

        return $query;
    }
}
