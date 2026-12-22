<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Gateway;

use Siganushka\ApiFactory\Exception\ParseResponseException;
use Siganushka\ApiFactory\Wxpay\Exception\InvalidSignatureException;
use Siganushka\ApiFactory\Wxpay\NotifyHandler;
use Siganushka\ApiFactory\Wxpay\Refund;
use Siganushka\ApiFactory\Wxpay\Unifiedorder;
use Siganushka\PaymentBundle\Exception\PaymentFailedException;
use Siganushka\PaymentBundle\Model\PaymentInterface;
use Siganushka\PaymentBundle\Model\PaymentRefundInterface;
use Siganushka\PaymentBundle\Result\NotifyResult;
use Siganushka\PaymentBundle\Result\RefundNotifyResult;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractWxpay extends AbstractPaymentGateway
{
    public const PAY_OPTIONS = 'wxpay_pay_options';
    public const REFUND_OPTIONS = 'wxpay_refund_options';

    #[Required]
    public TranslatorInterface $translator;
    #[Required]
    public CacheInterface $cache;
    #[Required]
    public Unifiedorder $unifiedorder;
    #[Required]
    public Refund $wxpayRefund;
    #[Required]
    public NotifyHandler $notifyHandler;
    #[Required]
    #[Autowire(param: 'kernel.debug')]
    public bool $debug;
    #[Required]
    #[Autowire(param: 'siganushka_payment.payment_cancel_seconds')]
    public int $paymentCancelSeconds;

    public function refund(PaymentInterface $payment, PaymentRefundInterface $refund): array
    {
        $options = array_merge([
            'out_trade_no' => $payment->getNumber(),
            'total_fee' => $payment->getAmount(),
            'out_refund_no' => $refund->getNumber(),
            'refund_fee' => $refund->getAmount(),
        ], $payment->context()[self::REFUND_OPTIONS] ?? []);

        try {
            return $this->wxpayRefund->send($options);
        } catch (ParseResponseException $th) {
            throw new PaymentFailedException($th->getMessage(), $th->getResponseData());
        }
    }

    public function notify(Request $request): NotifyResult
    {
        try {
            $data = $this->notifyHandler->handle($request, verifySignature: !$this->debug);
        } catch (InvalidSignatureException $th) {
            throw new PaymentFailedException($th->getMessage(), $th->getData());
        }

        if (\array_key_exists('out_trade_no', $data)
            && \array_key_exists('total_fee', $data)
            && \array_key_exists('result_code', $data)) {
            return new NotifyResult('SUCCESS' === $data['result_code'], $data['out_trade_no'], (int) $data['total_fee'], $data);
        }

        // @see https://pay.weixin.qq.com/doc/v2/merchant/4011935223
        if (\array_key_exists('req_info', $data)) {
            try {
                $data = $this->notifyHandler->decryptReqInfo($data['req_info']);
            } catch (\Throwable $th) {
                throw new PaymentFailedException($th->getMessage(), $data);
            }
        }

        if (\array_key_exists('out_refund_no', $data)
            && \array_key_exists('refund_fee', $data)
            && \array_key_exists('refund_status', $data)) {
            $successful = 'SUCCESS' === $data['refund_status'];

            return (new RefundNotifyResult($successful, $data['out_refund_no'], (int) $data['refund_fee'], $data))
                ->setFailedReason($successful ? null : $data['refund_status']);
        }

        throw new PaymentFailedException('Invalid request.', $data);
    }

    public function notifyResponse(bool $successful, ?string $message = null): Response
    {
        return \call_user_func($successful
            ? $this->notifyHandler->success(...)
            : $this->notifyHandler->fail(...), $message);
    }

    protected function doPay(PaymentInterface $payment, array $options = []): array
    {
        $callback = function (ItemInterface $item) use ($payment, $options): array {
            $item->expiresAfter($this->paymentCancelSeconds);

            $title = $payment->getTitle();
            if ($title instanceof TranslatableInterface) {
                $title = $title->trans($this->translator);
            }

            $mergedOptions = array_merge([
                'body' => $title,
                'out_trade_no' => $payment->getNumber(),
                'total_fee' => $payment->getAmount(),
                'notify_url' => $this->generateNotifyUrl(),
            ], $payment->context()[self::PAY_OPTIONS] ?? [], $options);

            try {
                return $this->unifiedorder->send($mergedOptions);
            } catch (ParseResponseException $th) {
                throw new PaymentFailedException($th->getMessage(), $th->getResponseData());
            }
        };

        $key = \sprintf('siganushka_payment_%s', $payment->getNumber());

        return $this->cache->get($key, $callback);
    }
}
