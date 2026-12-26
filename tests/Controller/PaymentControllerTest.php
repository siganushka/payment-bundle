<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Knp\Component\Pager\Pagination\PaginationInterface;
use Knp\Component\Pager\PaginatorInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Siganushka\GenericBundle\Dto\PageQueryDto;
use Siganushka\PaymentBundle\Controller\PaymentController;
use Siganushka\PaymentBundle\Dto\PaymentQueryDto;
use Siganushka\PaymentBundle\Repository\PaymentRepository;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

final class PaymentControllerTest extends TestCase
{
    public function testGetCollection(): void
    {
        $dto = new PaymentQueryDto(gateway: 'alipay');
        $page = new PageQueryDto(2, 15);
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);
        $pagination = $this->createMock(PaginationInterface::class);

        $repository = $this->createMock(PaymentRepository::class);
        $repository->expects(static::once())
            ->method('createQueryBuilderWithQueryDto')
            ->with('t', $dto)
            ->willReturn($qb)
        ;
        $repository->expects(static::once())
            ->method('prepareQuery')
            ->with($query)
            ->willReturn($query)
        ;

        $qb->expects(static::once())->method('getQuery')->willReturn($query);

        $paginator = $this->createMock(PaginatorInterface::class);
        $paginator->expects(static::once())
            ->method('paginate')
            ->with($query, 2, 15)
            ->willReturn($pagination)
        ;

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(static::once())
            ->method('serialize')
            ->with($pagination, 'json', static::callback(static fn (array $ctx): bool => ['payment.collection'] === ($ctx[AbstractNormalizer::GROUPS] ?? null)))
            ->willReturn('{"items":[]}')
        ;

        $controller = new PaymentController(
            $this->createMock(LoggerInterface::class),
            $this->createMock(EntityManagerInterface::class),
            $repository,
        );
        $controller->setContainer($this->createContainer($serializer));

        $response = $controller->getCollection($paginator, $page, $dto);

        static::assertInstanceOf(JsonResponse::class, $response);
        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
        static::assertSame('{"items":[]}', $response->getContent());
    }

    private function createContainer(SerializerInterface $serializer): Container
    {
        $container = new Container();
        $container->set('serializer', $serializer);

        return $container;
    }
}
