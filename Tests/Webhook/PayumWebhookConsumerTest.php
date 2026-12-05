<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Tests\Webhook;

use Payum\Bundle\PayumBundle\PayumVersion;
use Payum\Bundle\PayumBundle\Webhook\PayumRemoteEvent;
use Payum\Bundle\PayumBundle\Webhook\PayumWebhookConsumer;
use Payum\Core\Command\NotifyCommand;
use Payum\Core\Gateway;
use Payum\Core\Handler\WebhookEvent;
use Payum\Core\Payum;
use Payum\Core\Result\NotifyResult;
use Payum\Core\Security\TokenInterface;
use Payum\Core\Storage\StorageInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\RemoteEvent\RemoteEvent;

class PayumWebhookConsumerTest extends TestCase
{
    protected function setUp(): void
    {
        if (! class_exists(RemoteEvent::class) || ! PayumVersion::supportsDependencyInjection()) {
            $this->markTestSkipped('Needs symfony/remote-event and payum/core 2.0 or later.');
        }
    }

    public function testShouldExecuteAGatewayNotifyCarryingTheEvent(): void
    {
        $captured = [];
        $webhook = WebhookEvent::verified(['k' => 'v'], 'id1', 'type1');

        (new PayumWebhookConsumer($this->payum('gw', $captured)))->consume(new PayumRemoteEvent('gw', $webhook));

        $this->assertCount(1, $captured);
        $this->assertNull($captured[0]->token());
        $this->assertSame($webhook, $captured[0]->event());
    }

    public function testShouldReloadTheTokenByHash(): void
    {
        $captured = [];
        $token = $this->createMock(TokenInterface::class);
        $token->method('getHash')->willReturn('hash');

        (new PayumWebhookConsumer($this->payum('gw', $captured, $token)))
            ->consume(new PayumRemoteEvent('gw', WebhookEvent::verified([]), 'hash'));

        $this->assertSame('hash', $captured[0]->token()->getHash());
    }

    public function testShouldFailLoudlyWhenTheTokenIsGone(): void
    {
        $captured = [];

        $this->expectException(UnrecoverableMessageHandlingException::class);

        (new PayumWebhookConsumer($this->payum('gw', $captured)))
            ->consume(new PayumRemoteEvent('gw', WebhookEvent::verified([]), 'gone'));
    }

    public function testShouldHandTheMessageBackWhenTheGatewayAsksForItAgain(): void
    {
        $captured = [];

        $this->expectException(RecoverableMessageHandlingException::class);

        (new PayumWebhookConsumer($this->payum('gw', $captured, result: NotifyResult::retry())))
            ->consume(new PayumRemoteEvent('gw', WebhookEvent::verified([])));
    }

    public function testShouldRefuseAForeignRemoteEvent(): void
    {
        $captured = [];

        $this->expectException(\InvalidArgumentException::class);

        (new PayumWebhookConsumer($this->payum('gw', $captured)))->consume(new RemoteEvent('x', 'id', []));
    }

    /**
     * @param list<NotifyCommand> $captured
     */
    private function payum(string $name, array &$captured, ?TokenInterface $token = null, ?NotifyResult $result = null): Payum
    {
        $gateway = $this->createMock(Gateway::class);
        $gateway->method('execute')->willReturnCallback(static function (NotifyCommand $command) use (&$captured, $result) {
            $captured[] = $command;

            return $result ?? NotifyResult::handled();
        });

        $storage = $this->createMock(StorageInterface::class);
        $storage->method('find')->willReturn($token);

        $payum = $this->createMock(Payum::class);
        $payum->method('getGateway')->with($name)->willReturn($gateway);
        $payum->method('getTokenStorage')->willReturn($storage);

        return $payum;
    }
}
