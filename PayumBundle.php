<?php
namespace Payum\Bundle\PayumBundle;

use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\BuildConfigsPass;
use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\BuildGatewayFactoriesBuilderPass;
use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\BuildGlobalContainerPass;
use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\BuildGatewayFactoriesPass;
use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\BuildGatewayConfigsPass;
use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\BuildGatewaysPass;
use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\BuildMiddlewaresPass;
use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\BuildProfilerPass;
use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\BuildStoragesPass;
use Payum\Bundle\PayumBundle\DependencyInjection\Compiler\WebhookBusPass;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class PayumBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new BuildConfigsPass());
        $container->addCompilerPass(new BuildGatewaysPass);
        $container->addCompilerPass(new BuildGatewayConfigsPass());
        $container->addCompilerPass(new BuildStoragesPass);
        $container->addCompilerPass(new BuildGatewayFactoriesPass);
        $container->addCompilerPass(new BuildGatewayFactoriesBuilderPass());
        $container->addCompilerPass(new BuildGlobalContainerPass());
        $container->addCompilerPass(new BuildMiddlewaresPass());
        $container->addCompilerPass(new BuildProfilerPass());
        $container->addCompilerPass(new WebhookBusPass());
    }
}
