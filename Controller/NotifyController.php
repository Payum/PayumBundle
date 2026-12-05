<?php
namespace Payum\Bundle\PayumBundle\Controller;

use Payum\Bundle\PayumBundle\PayumVersion;
use Payum\Bundle\PayumBundle\Webhook\PayumRequestParser;
use Payum\Core\Command\NotifyCommand;
use Payum\Core\Exception\InvalidArgumentException;
use Payum\Core\Exception\LogicException;
use Payum\Core\Exception\WebhookNotVerifiedException;
use Payum\Core\Gateway;
use Payum\Core\GatewayInterface;
use Payum\Core\Payum;
use Payum\Core\Request\Notify;
use Payum\Core\Result\Acknowledgement;
use Payum\Core\Security\TokenInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RemoteEvent\Messenger\ConsumeRemoteEventMessage;

/**
 * Verifies a webhook while the PSP waits and hands it to Messenger, which handles it now or on a queue.
 * Without the parser or a bus, and for a gateway that verifies while handling, it is handled here.
 */
class NotifyController extends PayumController
{
    public function __construct(
        ?Payum $payum = null,
        private readonly ?PayumRequestParser $parser = null,
        private readonly ?MessageBusInterface $bus = null,
    ) {
        parent::__construct($payum);
    }

    public function doUnsafeAction(Request $request): Response
    {
        $gatewayName = (string) $request->attributes->get('gateway');

        try {
            $gateway = $this->getPayum()->getGateway($gatewayName);
        } catch (InvalidArgumentException $e) {
            throw new NotFoundHttpException(sprintf('Gateway "%s" does not exist.', $gatewayName), $e);
        }

        if ($response = $this->dispatchToBus($request, $gateway, $gatewayName, null)) {
            return $response;
        }

        if (PayumVersion::supportsDependencyInjection() && $gateway instanceof Gateway && $gateway->supportsCommand(NotifyCommand::class)) {
            try {
                $acknowledgement = $gateway->execute(NotifyCommand::forGateway())->acknowledgement;
            } catch (WebhookNotVerifiedException) {
                return new Response('', Response::HTTP_BAD_REQUEST);
            }

            return $this->acknowledge($acknowledgement);
        }

        $gateway->execute(new Notify(null));

        return new Response('', 204);
    }

    public function doAction(Request $request): Response
    {
        $token = $this->getPayum()->getHttpRequestVerifier()->verify($request);

        $gateway = $this->getPayum()->getGateway($token->getGatewayName());

        if ($response = $this->dispatchToBus($request, $gateway, $token->getGatewayName(), $token)) {
            return $response;
        }

        if (PayumVersion::supportsDependencyInjection()) {
            return $this->getPayum()->notify($request);
        }

        $gateway->execute(new Notify($token));

        return new Response('', 204);
    }

    /**
     * The response to a webhook verified here and dispatched on the bus, or null when it has to be handled here.
     */
    private function dispatchToBus(Request $request, GatewayInterface $gateway, string $gatewayName, ?TokenInterface $token): ?Response
    {
        if (null === $this->parser || null === $this->bus || ! $gateway instanceof Gateway || ! $gateway->supportsCommand(NotifyCommand::class)) {
            return null;
        }

        try {
            $event = $this->parser->parseVerified($request, $gatewayName, $token);
        } catch (WebhookNotVerifiedException) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        } catch (LogicException) {
            // a 1.x notify action, which verifies the message while handling it
            return null;
        }

        try {
            $this->bus->dispatch(new ConsumeRemoteEventMessage('payum', $event));
        } catch (HandlerFailedException $e) {
            // handled in the request, and the gateway wants the message again: tell the PSP to redeliver
            if ([] !== $e->getWrappedExceptions(RecoverableMessageHandlingException::class, true)) {
                return new Response('', Response::HTTP_SERVICE_UNAVAILABLE);
            }

            throw $e;
        }

        return $this->acknowledge($event->webhook->acknowledgement);
    }

    private function acknowledge(?Acknowledgement $acknowledgement): Response
    {
        $acknowledgement ??= Acknowledgement::noContent();

        return new Response($acknowledgement->body, $acknowledgement->status, $acknowledgement->headers);
    }
}
