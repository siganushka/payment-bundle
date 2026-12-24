<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Siganushka\PaymentBundle\Repository\PaymentRepository;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;

final class PaymentRepositoryTest extends TestCase
{
    public function testPrepareQueryAppliesDefaultFetchModes(): void
    {
        $query = $this->createMock(Query::class);
        $fetchModes = [];
        $query->expects(static::once())
            ->method('setFetchMode')
            ->willReturnCallback(static function (string $class, string $field, int $fetchMode) use (&$fetchModes, $query): Query {
                $fetchModes[] = [$class, $field, $fetchMode];

                return $query;
            })
        ;

        $repository = $this->createRepository();

        static::assertSame($query, $repository->prepareQuery($query));
        static::assertSame([
            [FooPayment::class, 'refunds', ClassMetadata::FETCH_EAGER],
        ], $fetchModes);
    }

    /**
     * @return PaymentRepository<FooPayment>
     */
    private function createRepository(): PaymentRepository
    {
        $metadata = new ClassMetadata(FooPayment::class);
        $metadata->setIdentifier(['id']);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getClassMetadata')->with(FooPayment::class)->willReturn($metadata);

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->with(FooPayment::class)->willReturn($entityManager);

        /** @var PaymentRepository<FooPayment> $repository */
        $repository = new PaymentRepository($registry, FooPayment::class);

        return $repository;
    }
}
