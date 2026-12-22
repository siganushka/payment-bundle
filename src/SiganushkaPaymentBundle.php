<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle;

use Siganushka\PaymentBundle\DependencyInjection\Compiler\DependencyCheckPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class SiganushkaPaymentBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new DependencyCheckPass());
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
