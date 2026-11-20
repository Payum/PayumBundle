<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\DependencyInjection\Compiler;

use Payum\Bundle\PayumBundle\Controller\NotifyController;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Keeps the bus from NotifyController when nothing handles a remote event (framework.remote_event off),
 * so a webhook is handled in the request instead of failing on the bus.
 */
final class WebhookBusPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if ($container->has('remote_event.messenger.handler') || ! $container->hasDefinition(NotifyController::class)) {
            return;
        }

        $container->getDefinition(NotifyController::class)->setArgument('$bus', null);
    }
}
