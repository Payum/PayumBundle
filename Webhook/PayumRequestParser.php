<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Webhook;

use Payum\Core\Exception\LogicException;
use Payum\Core\Exception\WebhookNotVerifiedException;
use Payum\Core\Gateway;
use Payum\Core\Payum;
use Payum\Core\Security\TokenInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Bridge\PsrHttpMessage\HttpMessageFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Webhook\Client\RequestParserInterface;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

/**
 * Has the gateway verify a webhook, synchronously, and turns it into a {@see PayumRemoteEvent}.
 *
 * The gateway is named by the payum_token request attribute (checked with the HTTP request verifier)
 * or else by the gateway attribute.
 */
final class PayumRequestParser implements RequestParserInterface
{
    private readonly HttpMessageFactoryInterface $httpMessageFactory;

    public function __construct(
        private readonly Payum $payum,
        ?HttpMessageFactoryInterface $httpMessageFactory = null,
    ) {
        $this->httpMessageFactory = $httpMessageFactory ?? new PsrHttpFactory();
    }

    public function parse(Request $request, #[\SensitiveParameter] string $secret): PayumRemoteEvent
    {
        $token = null;
        if ($request->attributes->has('payum_token')) {
            $token = $this->payum->getHttpRequestVerifier()->verify($request);
            $gatewayName = $token->getGatewayName();
        } else {
            $gatewayName = (string) $request->attributes->get('gateway');
        }

        try {
            return $this->parseVerified($request, $gatewayName, $token);
        } catch (WebhookNotVerifiedException $e) {
            throw new RejectWebhookException(400, '', $e);
        }
    }

    /**
     * @throws WebhookNotVerifiedException when the message is not genuine
     * @throws LogicException when the gateway cannot verify a webhook on its own
     */
    public function parseVerified(Request $request, string $gatewayName, ?TokenInterface $token): PayumRemoteEvent
    {
        $gateway = $this->payum->getGateway($gatewayName);
        if (! $gateway instanceof Gateway) {
            throw new LogicException(sprintf('Gateway "%s" cannot verify a webhook on its own.', $gatewayName));
        }

        $webhook = $gateway->verifyWebhook($this->httpMessageFactory->createRequest($request));

        return new PayumRemoteEvent($gatewayName, $webhook, $token?->getHash());
    }

    public function createSuccessfulResponse(?Request $request = null): Response
    {
        return new Response('', Response::HTTP_NO_CONTENT);
    }

    public function createRejectedResponse(string $reason, ?Request $request = null): Response
    {
        return new Response('', Response::HTTP_BAD_REQUEST);
    }
}
