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
 * Accepts a message signed "good". An X-Acknowledge header names what to answer the PSP with.
 */
final class SignedNotifyHandler implements NotifyHandlerInterface
{
    public function verify(ServerRequestInterface $request): WebhookEvent
    {
        if ('good' !== $request->getHeaderLine('X-Signature')) {
            throw new WebhookNotVerifiedException('The signature does not match.');
        }

        $acknowledge = $request->getHeaderLine('X-Acknowledge');

        return WebhookEvent::verified(
            json_decode((string) $request->getBody(), true) ?: [],
            'evt_1',
            'payment.captured',
            '' === $acknowledge ? null : Acknowledgement::ok($acknowledge),
        );
    }

    public function handle(NotifyCommand $command, WebhookEvent $event, Context $context): NotifyResult
    {
        // An endpoint routed by gateway names no payment; a real handler would find it from the payload.
        if (null === $command->subject() && null === $command->token()) {
            return $context->execute(NotifyCommand::forPayment(new Payment())->withEvent($event));
        }

        return NotifyResult::handled(PaymentStatus::Captured);
    }
}
