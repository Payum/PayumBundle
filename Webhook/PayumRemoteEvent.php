<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Webhook;

use Payum\Core\Handler\WebhookEvent;
use Symfony\Component\RemoteEvent\RemoteEvent;

/**
 * A webhook whose authenticity the gateway has already checked, ready to be handled later (on a queue).
 */
final class PayumRemoteEvent extends RemoteEvent
{
    public function __construct(
        public readonly string $gatewayName,
        public readonly WebhookEvent $webhook,
        public readonly ?string $tokenHash = null,
    ) {
        parent::__construct(
            $webhook->type ?? 'payum.notify',
            $webhook->id ?? bin2hex(random_bytes(16)),
            $webhook->payload,
        );
    }
}
