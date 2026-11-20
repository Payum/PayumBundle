<?php

declare(strict_types=1);

use Payum\Bundle\PayumBundle\Webhook\PayumRequestParser;
use Payum\Bundle\PayumBundle\Webhook\PayumWebhookConsumer;
use Symfony\Bridge\PsrHttpMessage\HttpMessageFactoryInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Webhooks through symfony/webhook and Messenger, with payum/core 2.0 and later.
 */
return static function (ContainerBuilder $container): void {
    $container->register('payum.webhook.request_parser', PayumRequestParser::class)
        ->setArguments([
            new Reference('payum'),
            new Reference(HttpMessageFactoryInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ])
    ;
    $container->setAlias(PayumRequestParser::class, 'payum.webhook.request_parser');

    $container->register('payum.webhook.consumer', PayumWebhookConsumer::class)
        ->setArguments([new Reference('payum')])
        ->addTag('remote_event.consumer', ['consumer' => 'payum'])
    ;
};
