<?php

declare(strict_types=1);

use Payum\Bundle\PayumBundle\Controller\AuthorizeController;
use Payum\Bundle\PayumBundle\Controller\CancelController;
use Payum\Bundle\PayumBundle\Controller\CaptureController;
use Payum\Bundle\PayumBundle\Controller\NotifyController;
use Payum\Bundle\PayumBundle\Controller\PayoutController;
use Payum\Bundle\PayumBundle\Controller\PayumController;
use Payum\Bundle\PayumBundle\Controller\RefundController;
use Payum\Bundle\PayumBundle\Controller\SavePaymentMethodController;
use Payum\Bundle\PayumBundle\Controller\SubscribeController;
use Payum\Bundle\PayumBundle\Controller\SyncController;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

return static function (ContainerBuilder $container): void {
    $container->register(PayumController::class)
        ->setAbstract(true)
        ->setArguments([new Reference('payum')])
    ;

    $container->setDefinition(AuthorizeController::class, new ChildDefinition(PayumController::class))
        ->setPublic(true)
        ->setAutowired(true)
        ->addTag('container.service_subscriber')
    ;

    $container->setDefinition(CancelController::class, new ChildDefinition(PayumController::class))
        ->setPublic(true)
        ->setAutowired(true)
        ->addTag('container.service_subscriber')
    ;

    $container->setDefinition(CaptureController::class, new ChildDefinition(PayumController::class))
        ->setPublic(true)
        ->setAutowired(true)
        ->addTag('container.service_subscriber')
    ;

    $container->setDefinition(NotifyController::class, new ChildDefinition(PayumController::class))
        ->setPublic(true)
        ->setAutowired(true)
        // both missing without symfony/webhook or an enabled Messenger, and the webhook is handled in the request
        ->setArgument('$parser', new Reference('payum.webhook.request_parser', ContainerInterface::NULL_ON_INVALID_REFERENCE))
        ->setArgument('$bus', new Reference('messenger.default_bus', ContainerInterface::NULL_ON_INVALID_REFERENCE))
        ->addTag('container.service_subscriber')
    ;

    $container->setDefinition(PayoutController::class, new ChildDefinition(PayumController::class))
        ->setPublic(true)
        ->setAutowired(true)
        ->addTag('container.service_subscriber')
    ;

    $container->setDefinition(RefundController::class, new ChildDefinition(PayumController::class))
        ->setPublic(true)
        ->setAutowired(true)
        ->addTag('container.service_subscriber')
    ;

    $container->setDefinition(SyncController::class, new ChildDefinition(PayumController::class))
        ->setPublic(true)
        ->setAutowired(true)
        ->addTag('container.service_subscriber')
    ;

    // payum/core 2.0 and later: the flows of save-payment-method and create-subscription tokens
    $container->setDefinition(SavePaymentMethodController::class, new ChildDefinition(PayumController::class))
        ->setPublic(true)
        ->setAutowired(true)
        ->addTag('container.service_subscriber')
    ;

    $container->setDefinition(SubscribeController::class, new ChildDefinition(PayumController::class))
        ->setPublic(true)
        ->setAutowired(true)
        ->addTag('container.service_subscriber')
    ;
};
