<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\DependencyInjection\Compiler;

use Siganushka\ApiFactory\Alipay\Refund as AlipayRefund;
use Siganushka\ApiFactory\Wxpay\Refund as WxpayRefund;
use Siganushka\PaymentBundle\Gateway\AlipayApp;
use Siganushka\PaymentBundle\Gateway\AlipayPage;
use Siganushka\PaymentBundle\Gateway\WxpayApp;
use Siganushka\PaymentBundle\Gateway\WxpayJsapi;
use Siganushka\PaymentBundle\Gateway\WxpayNative;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class DependencyCheckPass implements CompilerPassInterface
{
    public const DEPENDENCY_MAPPING = [
        AlipayApp::class => AlipayRefund::class,
        AlipayPage::class => AlipayRefund::class,
        WxpayApp::class => WxpayRefund::class,
        WxpayJsapi::class => WxpayRefund::class,
        WxpayNative::class => WxpayRefund::class,
    ];

    public function process(ContainerBuilder $container): void
    {
        foreach (self::DEPENDENCY_MAPPING as $serviceId => $dependencyId) {
            if (!$container->has($dependencyId)) {
                $container->removeDefinition($serviceId);
            }
        }
    }
}
