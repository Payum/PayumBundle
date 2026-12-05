<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Tests\Functional;

use Payum\Bundle\PayumBundle\PayumVersion;
use Payum\Bundle\PayumBundle\Tests\Functional\Fixture\LegacyNotifyAction;
use Payum\Bundle\PayumBundle\Tests\Functional\Fixture\StatusListener;
use Payum\Core\Event\StatusChanged;
use Payum\Core\Model\Identity;
use Payum\Core\Model\Payment;
use Payum\Core\Model\ReferenceRecord;
use Payum\Core\Reference\MerchantReference;
use Payum\Core\Payum;
use Payum\Core\Result\PaymentStatus;
use Payum\Core\Security\TokenInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\RemoteEvent\Messenger\ConsumeRemoteEventMessage;
use Symfony\Component\Webhook\Client\RequestParserInterface;

/**
 * A PSP posting to the notify routes, with the webhook verified while it waits and handled either then or
 * by a Messenger worker.
 */
class WebhookTest extends WebTestCase
{
    protected function setUp(): void
    {
        if (! PayumVersion::supportsDependencyInjection()) {
            $this->markTestSkipped('Needs payum/core 2.0 or later.');
        }

        if (! interface_exists(RequestParserInterface::class) || ! class_exists(ConsumeRemoteEventMessage::class)) {
            $this->markTestSkipped('Needs symfony/webhook and symfony/remote-event.');
        }

        parent::setUp();
    }

    public function testTokenRouteShouldHandleAVerifiedWebhookInline(): void
    {
        $payment = $this->storePayment();

        $this->postWebhook($this->createNotifyToken($payment)->getTargetUrl());

        $this->assertSame(204, $this->client->getResponse()->getStatusCode());
        $this->assertSame(PaymentStatus::Captured, $this->reload($payment)->getStatus());
    }

    public function testGatewayRouteShouldHandleAVerifiedWebhookInline(): void
    {
        StatusListener::$events = [];

        $this->postWebhook('/payment/notify/unsafe/webhookGateway');

        $this->assertSame(204, $this->client->getResponse()->getStatusCode());
        $changes = array_values(array_filter(StatusListener::$events, fn (object $event): bool => $event instanceof StatusChanged));
        $this->assertCount(1, $changes);
        $this->assertSame(PaymentStatus::Captured, $changes[0]->to);
    }

    public function testShouldAnswer400WithAnEmptyBodyAndDispatchNothingForABadSignature(): void
    {
        $this->useAsyncKernel();
        $payment = $this->storePayment();

        $this->postWebhook($this->createNotifyToken($payment)->getTargetUrl(), signature: 'forged');

        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertCount(0, $this->transport()->getSent());
        $this->assertSame(PaymentStatus::New, $this->reload($payment)->getStatus());
    }

    public function testGatewayRouteShouldAnswer400ForABadSignature(): void
    {
        $this->postWebhook('/payment/notify/unsafe/webhookGateway', signature: 'forged');

        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
        $this->assertSame('', $this->client->getResponse()->getContent());
    }

    public function testShouldQueueAndNotHandleWhenRoutedAsync(): void
    {
        $this->useAsyncKernel();
        $payment = $this->storePayment();

        $this->postWebhook($this->createNotifyToken($payment)->getTargetUrl());

        $this->assertSame(204, $this->client->getResponse()->getStatusCode());
        $this->assertSame(PaymentStatus::New, $this->reload($payment)->getStatus());
        $this->assertCount(1, $this->transport()->getSent());

        // what a worker does; messenger:consume would boot the kernel again, which empties the in-memory transport
        $envelope = $this->transport()->get()[0];
        static::getContainer()->get('messenger.default_bus')->dispatch($envelope->with(new ReceivedStamp('async')));

        $this->assertSame(PaymentStatus::Captured, $this->reload($payment)->getStatus());
    }

    public function testShouldAnswerWithTheEventsAcknowledgement(): void
    {
        $this->useAsyncKernel();

        $this->postWebhook($this->createNotifyToken($this->storePayment())->getTargetUrl(), acknowledge: '[accepted]');

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertSame('[accepted]', $this->client->getResponse()->getContent());
    }

    public function testShouldAnswerInlineWithTheEventsAcknowledgement(): void
    {
        $this->postWebhook('/payment/notify/unsafe/webhookGateway', acknowledge: '[accepted]');

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertSame('[accepted]', $this->client->getResponse()->getContent());
    }

    public function testTokenForOneGatewayShouldNotBeHandledByAnother(): void
    {
        $this->useAsyncKernel();
        $payment = $this->storePayment();
        LegacyNotifyAction::$calls = 0;
        // a token minted for a 1.x gateway, posted with a signature the webhook gateway would accept
        $token = $this->getPayum()->getTokenFactory()->createNotifyToken('diGateway', $payment);

        $this->postWebhook($token->getTargetUrl());

        $this->assertSame(204, $this->client->getResponse()->getStatusCode());
        $this->assertSame(1, LegacyNotifyAction::$calls);
        $this->assertCount(0, $this->transport()->getSent());
        $this->assertSame(PaymentStatus::New, $this->reload($payment)->getStatus());
    }

    public function testUnknownGatewayShouldBe404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->postWebhook('/payment/notify/unsafe/noSuchGateway');
    }

    public function testV1GatewayShouldUseTheSyncPathEvenWithMessenger(): void
    {
        $this->useAsyncKernel();
        LegacyNotifyAction::$calls = 0;

        $this->postWebhook('/payment/notify/unsafe/diGateway');

        $this->assertSame(204, $this->client->getResponse()->getStatusCode());
        $this->assertSame(1, LegacyNotifyAction::$calls);
        $this->assertCount(0, $this->transport()->getSent());
    }

    public function testShouldHandleInlineWhenNothingHandlesRemoteEvents(): void
    {
        $this->useKernel('webhook_no_remote_event');
        $payment = $this->storePayment();

        $this->postWebhook($this->createNotifyToken($payment)->getTargetUrl());

        $this->assertSame(204, $this->client->getResponse()->getStatusCode());
        $this->assertSame(PaymentStatus::Captured, $this->reload($payment)->getStatus());
    }

    public function testGatewayRouteShouldAnswer503WhenTheGatewayAsksForTheMessageAgain(): void
    {
        $this->postWebhook('/payment/notify/unsafe/webhookGateway', body: '{"retry":true}');

        $this->assertSame(503, $this->client->getResponse()->getStatusCode());
    }

    public function testGatewayRouteShouldAnswer503WhenTheGatewayAsksForTheMessageAgainWithoutRemoteEvents(): void
    {
        $this->useKernel('webhook_no_remote_event');

        $this->postWebhook('/payment/notify/unsafe/webhookGateway', body: '{"retry":true}');

        $this->assertSame(503, $this->client->getResponse()->getStatusCode());
    }

    public function testGatewayRouteShouldFindThePaymentFromAReferenceRecordedInAnEarlierRequest(): void
    {
        $this->useKernel('webhook_references');
        $payment = $this->storePayment();
        $identity = new Identity($payment->getNumber(), Payment::class);
        $references = $this->getPayum()->getStorage(ReferenceRecord::class);
        $record = $references->create();
        $record->populate(MerchantReference::NAMESPACE, MerchantReference::of($identity), 'webhookGateway', $identity);
        $references->update($record);

        $this->useKernel('webhook_references');
        $this->postWebhook(
            '/payment/notify/unsafe/webhookGateway',
            body: json_encode(['merchant_reference' => MerchantReference::of($identity)]),
        );

        $this->assertSame(204, $this->client->getResponse()->getStatusCode());
        $this->assertSame(PaymentStatus::Captured, $this->reload($payment)->getStatus());
    }

    private function postWebhook(string $url, string $signature = 'good', string $acknowledge = '', string $body = '{"transaction":"txn_1"}'): void
    {
        $server = ['HTTP_X_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'];
        if ('' !== $acknowledge) {
            $server['HTTP_X_ACKNOWLEDGE'] = $acknowledge;
        }

        $this->client->request('POST', $url, [], [], $server, $body);
    }

    private function useAsyncKernel(): void
    {
        $this->useKernel('webhook_async');
    }

    private function useKernel(string $environment): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient(['environment' => $environment]);
    }

    private function transport(): InMemoryTransport
    {
        return static::getContainer()->get('messenger.transport.async');
    }

    private function storePayment(): Payment
    {
        $payment = new Payment();
        $payment->setNumber(uniqid('order-', true));
        $payment->setCurrencyCode('EUR');
        $payment->setTotalAmount(100);
        $this->getPayum()->getStorage(Payment::class)->update($payment);

        return $payment;
    }

    private function createNotifyToken(Payment $payment): TokenInterface
    {
        return $this->getPayum()->getTokenFactory()->createNotifyToken('webhookGateway', $payment);
    }

    private function reload(Payment $payment): Payment
    {
        return $this->getPayum()->getStorage(Payment::class)->find($payment->getNumber());
    }

    private function getPayum(): Payum
    {
        return static::getContainer()->get('payum');
    }
}
