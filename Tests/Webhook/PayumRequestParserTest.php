<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Tests\Webhook;

use Payum\Bundle\PayumBundle\PayumVersion;
use Payum\Bundle\PayumBundle\Webhook\PayumRemoteEvent;
use Payum\Bundle\PayumBundle\Webhook\PayumRequestParser;
use Payum\Core\Exception\LogicException;
use Payum\Core\Exception\WebhookNotVerifiedException;
use Payum\Core\Gateway;
use Payum\Core\GatewayInterface;
use Payum\Core\Handler\WebhookEvent;
use Payum\Core\Payum;
use Payum\Core\Security\HttpRequestVerifierInterface;
use Payum\Core\Security\TokenInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

class PayumRequestParserTest extends TestCase
{
    protected function setUp(): void
    {
        if (! class_exists(RemoteEvent::class) || ! PayumVersion::supportsDependencyInjection()) {
            $this->markTestSkipped('Needs symfony/remote-event and payum/core 2.0 or later.');
        }
    }

    public function testShouldReadTheGatewayFromTheToken(): void
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getGatewayName')->willReturn('from_token');
        $token->method('getHash')->willReturn('hash');

        $verifier = $this->createMock(HttpRequestVerifierInterface::class);
        $verifier->expects($this->once())->method('verify')->willReturn($token);

        $event = $this->parser($this->payum(['from_token' => $this->gateway(WebhookEvent::verified(['k' => 'v'], 'id1', 'type1'))], $verifier))
            ->parse($this->request(['payum_token' => $token, 'gateway' => 'other']), '');

        $this->assertInstanceOf(PayumRemoteEvent::class, $event);
        $this->assertSame('from_token', $event->gatewayName);
        $this->assertSame('hash', $event->tokenHash);
        $this->assertSame('id1', $event->getId());
    }

    public function testShouldReadTheGatewayFromTheRoute(): void
    {
        $event = $this->parser($this->payum(['gw' => $this->gateway(WebhookEvent::verified([]))]))
            ->parse($this->request(['gateway' => 'gw']), '');

        $this->assertSame('gw', $event->gatewayName);
        $this->assertNull($event->tokenHash);
    }

    public function testShouldRejectAnUnverifiedSignatureWith400(): void
    {
        $gateway = $this->createMock(Gateway::class);
        $gateway->method('verifyWebhook')->willThrowException(new WebhookNotVerifiedException('bad'));

        try {
            $this->parser($this->payum(['gw' => $gateway]))->parse($this->request(['gateway' => 'gw']), '');
            $this->fail('Expected RejectWebhookException');
        } catch (RejectWebhookException $e) {
            $this->assertSame(400, $e->getStatusCode());
        }
    }

    public function testParseVerifiedShouldLetTheCoreExceptionThrough(): void
    {
        $gateway = $this->createMock(Gateway::class);
        $gateway->method('verifyWebhook')->willThrowException(new WebhookNotVerifiedException('bad'));

        $this->expectException(WebhookNotVerifiedException::class);

        $this->parser($this->payum(['gw' => $gateway]))->parseVerified(Request::create('/'), 'gw', null);
    }

    public function testShouldThrowLogicExceptionForAGatewayWithoutWebhookSupport(): void
    {
        $this->expectException(LogicException::class);

        $this->parser($this->payum(['gw' => $this->createMock(GatewayInterface::class)]))->parseVerified(Request::create('/'), 'gw', null);
    }

    public function testShouldAnswerWith204AndWith400(): void
    {
        $parser = $this->parser($this->payum([]));

        $this->assertSame(204, $parser->createSuccessfulResponse()->getStatusCode());
        $rejected = $parser->createRejectedResponse('nope');
        $this->assertSame(400, $rejected->getStatusCode());
        $this->assertSame('', $rejected->getContent());
    }

    private function gateway(WebhookEvent $event): Gateway&MockObject
    {
        $gateway = $this->createMock(Gateway::class);
        $gateway->method('verifyWebhook')->willReturn($event);

        return $gateway;
    }

    /**
     * @param array<string, GatewayInterface> $gateways
     */
    private function payum(array $gateways, ?HttpRequestVerifierInterface $verifier = null): Payum&MockObject
    {
        $payum = $this->createMock(Payum::class);
        $payum->method('getGateway')->willReturnCallback(static fn (string $name) => $gateways[$name]);
        $payum->method('getHttpRequestVerifier')->willReturn($verifier ?? $this->createMock(HttpRequestVerifierInterface::class));

        return $payum;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function request(array $attributes): Request
    {
        return Request::create('/', 'POST', [], [], [], [], '{}')->duplicate(null, null, $attributes);
    }

    private function parser(Payum $payum): PayumRequestParser
    {
        return new PayumRequestParser($payum);
    }
}
