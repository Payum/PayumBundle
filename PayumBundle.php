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
use Doctrine\DBAL\Types\Type;
use Payum\Core\Bridge\Doctrine\Types\DbalObjectType;
use Payum\Core\Bridge\Doctrine\Types\IdentityType;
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

    /**
     * The DBAL types Payum's mappings use, unless the application registered its own: "object" for token
     * details, which DBAL 4 removed, and payum/core 2.x's "payum_identity", for token details stored as JSON.
     */
    public function boot(): void
    {
        if (! class_exists(Type::class)) {
            return;
        }

        if (class_exists(DbalObjectType::class)) {
            DbalObjectType::register();
        }

        if (class_exists(IdentityType::class)) {
            IdentityType::register();
        }
    }
}
