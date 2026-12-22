<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Tests\DependencyInjection\Compiler;

use PHPUnit\Framework\TestCase;
use Siganushka\ApiFactory\Alipay\Refund as AlipayRefund;
use Siganushka\ApiFactory\Wxpay\Refund as WxpayRefund;
use Siganushka\PaymentBundle\DependencyInjection\Compiler\DependencyCheckPass;
use Siganushka\PaymentBundle\Gateway\AlipayApp;
use Siganushka\PaymentBundle\Gateway\AlipayPage;
use Siganushka\PaymentBundle\Gateway\WxpayApp;
use Siganushka\PaymentBundle\Gateway\WxpayJsapi;
use Siganushka\PaymentBundle\Gateway\WxpayNative;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class DependencyCheckPassTest extends TestCase
{
    public function testRemovesAllGatewaysWhenDependenciesMissing(): void
    {
        $container = $this->createContainerWithAllGateways();
        (new DependencyCheckPass())->process($container);

        static::assertFalse($container->hasDefinition(AlipayApp::class));
        static::assertFalse($container->hasDefinition(AlipayPage::class));
        static::assertFalse($container->hasDefinition(WxpayApp::class));
        static::assertFalse($container->hasDefinition(WxpayJsapi::class));
        static::assertFalse($container->hasDefinition(WxpayNative::class));
    }

    public function testKeepsOnlyAlipayGatewaysWhenOnlyAlipayConfigured(): void
    {
        $container = $this->createContainerWithAllGateways();
        $container->register(AlipayRefund::class);

        (new DependencyCheckPass())->process($container);

        static::assertTrue($container->hasDefinition(AlipayApp::class));
        static::assertTrue($container->hasDefinition(AlipayPage::class));
        static::assertFalse($container->hasDefinition(WxpayApp::class));
        static::assertFalse($container->hasDefinition(WxpayJsapi::class));
        static::assertFalse($container->hasDefinition(WxpayNative::class));
    }

    public function testKeepsOnlyWxpayGatewaysWhenOnlyWxpayConfigured(): void
    {
        $container = $this->createContainerWithAllGateways();
        $container->register(WxpayRefund::class);

        (new DependencyCheckPass())->process($container);

        static::assertFalse($container->hasDefinition(AlipayApp::class));
        static::assertFalse($container->hasDefinition(AlipayPage::class));
        static::assertTrue($container->hasDefinition(WxpayApp::class));
        static::assertTrue($container->hasDefinition(WxpayJsapi::class));
        static::assertTrue($container->hasDefinition(WxpayNative::class));
    }

    private function createContainerWithAllGateways(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        foreach (array_keys(DependencyCheckPass::DEPENDENCY_MAPPING) as $serviceId) {
            $container->register($serviceId);
        }

        return $container;
    }
}
