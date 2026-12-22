<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Gateway;

use PHPUnit\Framework\TestCase;
use Siganushka\ApiFactory\Exception\ParseResponseException;
use Siganushka\ApiFactory\Wxpay\NotifyHandler;
use Siganushka\ApiFactory\Wxpay\Unifiedorder;
use Siganushka\PaymentBundle\Exception\PaymentFailedException;
use Siganushka\PaymentBundle\Gateway\WxpayNative;
use Siganushka\PaymentBundle\Result\RefundNotifyResult;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class WxpayGatewayTest extends TestCase
{
    public function testDoPayWrapsParseResponseException(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $exception = new ParseResponseException($response, 'ORDERPAID', responseData: ['err_code' => 'ORDERPAID']);

        $unifiedorder = $this->createMock(Unifiedorder::class);
        $unifiedorder->method('send')->willThrowException($exception);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturn('Test Order');

        $generator = $this->createMock(UrlGeneratorInterface::class);
        $generator->method('generate')->willReturn('https://example.com/notify');

        $gateway = new WxpayNative();
        $gateway->translator = $translator;
        $gateway->cache = new ArrayAdapter();
        $gateway->unifiedorder = $unifiedorder;
        $gateway->generator = $generator;
        $gateway->paymentCancelSeconds = 3600;

        $payment = (new FooPayment('wxpay_native', 100))->setNumber('P2001');

        try {
            $gateway->pay($payment);
            static::fail('Expected PaymentFailedException was not thrown.');
        } catch (PaymentFailedException $e) {
            static::assertSame('ORDERPAID', $e->getMessage());
            static::assertSame(['err_code' => 'ORDERPAID'], $e->getDetails());
        }
    }

    public function testDoPayCachesUnifiedorderResult(): void
    {
        $unifiedorder = $this->createMock(Unifiedorder::class);
        $unifiedorder->expects(static::once())
            ->method('send')
            ->willReturnCallback(static fn (array $options): array => ['prepay_id' => 'wx123', 'code_url' => 'weixin://wxpay/123'])
        ;

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturn('Test Order');

        $generator = $this->createMock(UrlGeneratorInterface::class);
        $generator->method('generate')->willReturn('https://example.com/notify');

        $gateway = new WxpayNative();
        $gateway->translator = $translator;
        $gateway->cache = new ArrayAdapter();
        $gateway->unifiedorder = $unifiedorder;
        $gateway->generator = $generator;
        $gateway->paymentCancelSeconds = 3600;

        $payment = (new FooPayment('wxpay_native', 100))->setNumber('P2001');

        static::assertArrayHasKey('code_url', $gateway->pay($payment));
        static::assertArrayHasKey('code_url', $gateway->pay($payment));
    }

    public function testNotifyWrapsDecryptReqInfoException(): void
    {
        $notifyHandler = $this->createMock(NotifyHandler::class);
        $notifyHandler->method('handle')->willReturn(['req_info' => 'invalid_payload']);
        $notifyHandler->method('decryptReqInfo')->willThrowException(new \RuntimeException('Decrypt failed.'));

        $gateway = new WxpayNative();
        $gateway->notifyHandler = $notifyHandler;
        $gateway->debug = false;

        $this->expectException(PaymentFailedException::class);
        $this->expectExceptionMessage('Decrypt failed.');

        $gateway->notify(new Request());
    }

    public function testNotifyRefundCarriesFailedReason(): void
    {
        $notifyHandler = $this->createMock(NotifyHandler::class);
        $notifyHandler->method('handle')->willReturn(['req_info' => 'encrypted']);
        $notifyHandler->method('decryptReqInfo')->willReturn([
            'out_refund_no' => 'P200101',
            'refund_fee' => '100',
            'refund_status' => 'REFUNDCLOSE',
        ]);

        $gateway = new WxpayNative();
        $gateway->notifyHandler = $notifyHandler;
        $gateway->debug = false;

        $result = $gateway->notify(new Request());

        static::assertInstanceOf(RefundNotifyResult::class, $result);
        static::assertFalse($result->isSuccessful());
        static::assertSame('REFUNDCLOSE', $result->getFailedReason());
    }
}
