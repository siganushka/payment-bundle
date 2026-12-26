<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Siganushka\PaymentBundle\Dto\PaymentQueryDto;
use Siganushka\PaymentBundle\Repository\PaymentRepository;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;

final class PaymentRepositoryTest extends TestCase
{
    public function testCreateQueryBuilderWithQueryDto(): void
    {
        $repository = $this->createRepository();

        static::assertSame(
            'SELECT t FROM Siganushka\PaymentBundle\Tests\Fixtures\FooPayment t ORDER BY t.id DESC',
            $repository->createQueryBuilderWithQueryDto('t', new PaymentQueryDto())->getDQL()
        );

        static::assertSame(
            'SELECT t FROM Siganushka\PaymentBundle\Tests\Fixtures\FooPayment t WHERE t INSTANCE OF :dtype ORDER BY t.id DESC',
            $repository->createQueryBuilderWithQueryDto('t', new PaymentQueryDto(dtype: 'paymentorder'))->getDQL()
        );
    }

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
        $entityManager->method('createQueryBuilder')->willReturnCallback(static fn () => new QueryBuilder($entityManager));

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->with(FooPayment::class)->willReturn($entityManager);

        /** @var PaymentRepository<FooPayment> $repository */
        $repository = new PaymentRepository($registry, FooPayment::class);

        return $repository;
    }
}
