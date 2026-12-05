<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Webhook;

use Payum\Core\Command\NotifyCommand;
use Payum\Core\Payum;
use Payum\Core\Result\NotifyResult;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\RemoteEvent\Attribute\AsRemoteEventConsumer;
use Symfony\Component\RemoteEvent\Consumer\ConsumerInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;

/**
 * Runs the gateway's notify for an event already verified by {@see PayumRequestParser}, so it is not verified again.
 *
 * The PSP was answered before this runs, so an event the gateway wants delivered again is retried by Messenger.
 */
#[AsRemoteEventConsumer('payum')]
final class PayumWebhookConsumer implements ConsumerInterface
{
    public function __construct(private readonly Payum $payum)
    {
    }

    public function consume(RemoteEvent $event): void
    {
        if (! $event instanceof PayumRemoteEvent) {
            throw new \InvalidArgumentException(sprintf('Expected a "%s", got "%s".', PayumRemoteEvent::class, $event::class));
        }

        $command = NotifyCommand::forGateway();
        if (null !== $event->tokenHash) {
            $token = $this->payum->getTokenStorage()->find($event->tokenHash);
            if (null === $token) {
                throw new UnrecoverableMessageHandlingException(sprintf('The token "%s" for the webhook no longer exists.', $event->tokenHash));
            }
            $command = NotifyCommand::forToken($token);
        }

        $result = $this->payum->getGateway($event->gatewayName)->execute($command->withEvent($event->webhook));

        if ($result instanceof NotifyResult && $result->isRetry()) {
            throw new RecoverableMessageHandlingException(sprintf('The "%s" webhook %s arrived before its payment could be found.', $event->gatewayName, $event->getId()));
        }
    }
}
