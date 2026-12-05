<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Tests\Functional\Fixture;

use Payum\Core\Command\NotifyCommand;
use Payum\Core\Exception\WebhookNotVerifiedException;
use Payum\Core\Handler\Context;
use Payum\Core\Handler\NotifyHandlerInterface;
use Payum\Core\Handler\WebhookEvent;
use Payum\Core\Model\Payment;
use Payum\Core\Result\Acknowledgement;
use Payum\Core\Result\NotifyResult;
use Payum\Core\Result\PaymentStatus;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Accepts a message signed "good". An X-Acknowledge header names what to answer the PSP with, and a
 * payload with "retry" asks for the message again. A "merchant_reference" in the payload names the payment.
 */
final class SignedNotifyHandler implements NotifyHandlerInterface
{
    public function verify(ServerRequestInterface $request): WebhookEvent
    {
        if ('good' !== $request->getHeaderLine('X-Signature')) {
            throw new WebhookNotVerifiedException('The signature does not match.');
        }

        $acknowledge = $request->getHeaderLine('X-Acknowledge');

        $payload = json_decode((string) $request->getBody(), true) ?: [];

        return WebhookEvent::verified(
            $payload,
            'evt_1',
            'payment.captured',
            '' === $acknowledge ? null : Acknowledgement::ok($acknowledge),
            merchantReference: $payload['merchant_reference'] ?? null,
        );
    }

    public function handle(NotifyCommand $command, WebhookEvent $event, Context $context): NotifyResult
    {
        if ($event->payload['retry'] ?? false) {
            return NotifyResult::retry();
        }

        // An endpoint routed by gateway names no payment; a real handler would find it from the payload.
        if (null === $command->subject() && null === $command->token() && null === $context->subject()) {
            return $context->execute(NotifyCommand::forPayment(new Payment())->withEvent($event));
        }

        return NotifyResult::handled(PaymentStatus::Captured);
    }
}
