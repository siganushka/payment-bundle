<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Siganushka\GenericBundle\Dto\PageQueryDto;
use Siganushka\PaymentBundle\Dto\PaymentCreateDto;
use Siganushka\PaymentBundle\Dto\PaymentQueryDto;
use Siganushka\PaymentBundle\Exception\PaymentFailedException;
use Siganushka\PaymentBundle\Exception\UnsupportedGatewayException;
use Siganushka\PaymentBundle\Factory\PaymentFactoryInterface;
use Siganushka\PaymentBundle\Form\PaymentRefundType;
use Siganushka\PaymentBundle\Gateway\PaymentGatewayRegistry;
use Siganushka\PaymentBundle\PaymentManagerInterface;
use Siganushka\PaymentBundle\Repository\PaymentRefundRepository;
use Siganushka\PaymentBundle\Repository\PaymentRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class PaymentController extends AbstractController
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentRepository $paymentRepository)
    {
    }

    public function getCollection(PaginatorInterface $paginator, PageQueryDto $page, #[MapQueryString] PaymentQueryDto $dto): Response
    {
        if ($dto->dtype && !is_a($dto->dtype, $this->paymentRepository->getClassName(), true)) {
            throw new BadRequestHttpException(\sprintf('The dtype "%s" is invalid.', $dto->dtype));
        }

        $qb = $this->paymentRepository->createQueryBuilderFromDto('t', $dto);
        $query = $this->paymentRepository->prepareQuery($qb->getQuery());

        $pagination = $paginator->paginate($query, $page->page, $page->size);

        return $this->json($pagination, context: [
            AbstractNormalizer::GROUPS => ['payment.collection'],
        ]);
    }

    public function postCollection(
        NormalizerInterface $normalizer,
        PaymentGatewayRegistry $registry,
        PaymentFactoryInterface $factory,
        PaymentManagerInterface $paymentManager,
        #[MapRequestPayload] PaymentCreateDto $dto): Response
    {
        try {
            $entity = $factory->createPayment($dto->type, $dto->identifier, $dto->gateway);
        } catch (\Throwable $th) {
            throw new BadRequestHttpException($th->getMessage(), $th);
        }

        try {
            $gateway = $registry->get($entity->getGateway());
        } catch (UnsupportedGatewayException $th) {
            throw new BadRequestHttpException($th->getMessage(), $th);
        }

        if (!$gateway->supports($entity)) {
            throw new BadRequestHttpException(\sprintf('The payment unsupported gateway "%s".', $entity->getGateway()));
        }

        $this->entityManager->persist($entity);
        $this->entityManager->flush();

        try {
            $result = $paymentManager->pay($entity);
        } catch (\Throwable $th) {
            $error = $th->getMessage();
            $this->logger->error(__METHOD__, compact('error'));

            throw new BadRequestHttpException($th instanceof PaymentFailedException ? $error : 'Payment failed, please try again.', $th);
        }

        $data = $normalizer->normalize($entity, context: [
            AbstractNormalizer::GROUPS => ['payment.item'],
        ]) + compact('result');

        return $this->json($data);
    }

    public function getItem(string $number): Response
    {
        $entity = $this->paymentRepository->findOneByNumber($number)
            ?? throw $this->createNotFoundException();

        return $this->json($entity, context: [
            AbstractNormalizer::GROUPS => ['payment.item'],
        ]);
    }

    public function postRefunds(Request $request, PaymentManagerInterface $paymentManager, PaymentRefundRepository $refundRepository, string $number): Response
    {
        $entity = $this->paymentRepository->findOneByNumber($number)
            ?? throw $this->createNotFoundException();

        if (!$entity->isRefundSupported()) {
            throw new BadRequestHttpException('The payment does not support refund.');
        }

        $refundableAmount = $entity->getRefundableAmount();
        if ($refundableAmount <= 0) {
            throw new BadRequestHttpException('The payment has been fully refunded.');
        }

        $refund = $refundRepository->createFromPayment($entity);
        $refund->setAmount($refundableAmount);

        $form = $this->createForm(PaymentRefundType::class, $refund);
        $form->submit($request->getPayload()->all());

        if (!$form->isValid()) {
            return $this->json($form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $paymentManager->refund($entity, $refund);
        } catch (\Throwable $th) {
            $error = $th->getMessage();
            $this->logger->error(__METHOD__, compact('error'));

            throw new BadRequestHttpException($th instanceof PaymentFailedException ? $error : 'Refund failed, please try again.', $th);
        }

        return $this->json($refund, context: [
            AbstractNormalizer::GROUPS => ['payment_refund.item'],
        ]);
    }
}
