<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Tests\Webhook;

use Payum\Bundle\PayumBundle\PayumVersion;
use Payum\Bundle\PayumBundle\Webhook\PayumRemoteEvent;
use Payum\Core\Handler\WebhookEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RemoteEvent\RemoteEvent;

class PayumRemoteEventTest extends TestCase
{
    protected function setUp(): void
    {
        if (! class_exists(RemoteEvent::class) || ! PayumVersion::supportsDependencyInjection()) {
            $this->markTestSkipped('Needs symfony/remote-event and payum/core 2.0 or later.');
        }
    }

    public function testShouldFallBackWhenThePspGaveNoIdOrType(): void
    {
        $event = new PayumRemoteEvent('gw', WebhookEvent::verified(['a' => 1]));

        $this->assertSame('payum.notify', $event->getName());
        $this->assertNotSame('', $event->getId());
        $this->assertSame(['a' => 1], $event->getPayload());
    }

    public function testShouldUseThePspIdAndType(): void
    {
        $event = new PayumRemoteEvent('gw', WebhookEvent::verified([], 'evt_1', 'paid'), 'hash');

        $this->assertSame('paid', $event->getName());
        $this->assertSame('evt_1', $event->getId());
        $this->assertSame('hash', $event->tokenHash);
    }

    public function testShouldSurviveSerialization(): void
    {
        $event = new PayumRemoteEvent('gw', WebhookEvent::verified(['a' => ['b' => 2]], 'e', 't'), 'h');

        $copy = unserialize(serialize($event));

        $this->assertSame(['a' => ['b' => 2]], $copy->webhook->payload);
        $this->assertSame('gw', $copy->gatewayName);
    }
}
