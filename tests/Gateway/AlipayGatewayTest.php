<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\Gateway;

use PHPUnit\Framework\TestCase;
use Siganushka\ApiFactory\Alipay\NotifyHandler;
use Siganushka\ApiFactory\Alipay\ParameterUtils;
use Siganushka\ApiFactory\Alipay\Refund;
use Siganushka\PaymentBundle\Gateway\AlipayApp;
use Siganushka\PaymentBundle\Result\RefundNotifyResult;
use Siganushka\PaymentBundle\Tests\Fixtures\FooPayment;
use Siganushka\PaymentBundle\Tests\Fixtures\TestPaymentRefund;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class AlipayGatewayTest extends TestCase
{
    public function testAlipayAppPayUsesAlipayParameterUtils(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturn('Test Order');

        $parameterUtils = $this->createMock(ParameterUtils::class);
        $parameterUtils->expects(static::once())
            ->method('app')
            ->with(static::callback(static fn (array $options): bool => 'P1001' === $options['out_trade_no']
                && 1999 === $options['total_amount_as_cents']
                && 'https://example.com/notify' === $options['notify_url']))
            ->willReturn('alipay_order_string')
        ;

        $generator = $this->createMock(UrlGeneratorInterface::class);
        $generator->method('generate')->willReturn('https://example.com/notify');

        $gateway = new AlipayApp($translator, $parameterUtils);
        $gateway->generator = $generator;

        $payment = (new FooPayment('alipay_app', 1999))->setNumber('P1001');
        $result = $gateway->pay($payment);

        static::assertSame(['params' => 'alipay_order_string'], $result);
    }

    public function testRefundPassesOutRequestNo(): void
    {
        $refundApi = $this->createMock(Refund::class);
        $refundApi->expects(static::once())
            ->method('send')
            ->with([
                'out_trade_no' => 'P1001',
                'out_request_no' => 'P100101',
                'refund_amount_as_cents' => 500,
            ])
            ->willReturn(['code' => '10000'])
        ;

        $gateway = new AlipayApp(
            $this->createMock(TranslatorInterface::class),
            $this->createMock(ParameterUtils::class)
        );
        $gateway->alipayRefund = $refundApi;

        $payment = (new FooPayment('alipay_app', 1999))->setNumber('P1001');
        $refund = (new TestPaymentRefund($payment))->setNumber('P100101')->setAmount(500);

        static::assertSame(['code' => '10000'], $gateway->refund($payment, $refund));
    }

    public function testNotifyPayConvertsFloatAmountAccurately(): void
    {
        $notifyHandler = $this->createMock(NotifyHandler::class);
        $notifyHandler->method('handle')->willReturn([
            'out_trade_no' => 'P1001',
            'total_amount' => '19.99',
            'trade_status' => 'TRADE_SUCCESS',
        ]);

        $gateway = new AlipayApp(
            $this->createMock(TranslatorInterface::class),
            $this->createMock(ParameterUtils::class)
        );
        $gateway->notifyHandler = $notifyHandler;
        $gateway->debug = false;

        $result = $gateway->notify(new Request());

        static::assertTrue($result->isSuccessful());
        static::assertSame('P1001', $result->getNumber());
        static::assertSame(1999, $result->getAmount());
    }

    public function testNotifyRefundHandlesBothPartialAndFullRefundStatuses(): void
    {
        foreach (['TRADE_SUCCESS', 'TRADE_CLOSED'] as $status) {
            $notifyHandler = $this->createMock(NotifyHandler::class);
            $notifyHandler->method('handle')->willReturn([
                'out_biz_no' => 'P100101',
                'refund_fee' => '19.99',
                'trade_status' => $status,
            ]);

            $gateway = new AlipayApp(
                $this->createMock(TranslatorInterface::class),
                $this->createMock(ParameterUtils::class)
            );
            $gateway->notifyHandler = $notifyHandler;
            $gateway->debug = false;

            $result = $gateway->notify(new Request());

            static::assertInstanceOf(RefundNotifyResult::class, $result);
            static::assertTrue($result->isSuccessful());
            static::assertSame('P100101', $result->getNumber());
            static::assertSame(1999, $result->getAmount());
        }
    }
}
