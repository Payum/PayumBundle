<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Tests\Functional\Fixture;

use Payum\Core\Config\GatewayConfig;

final class SignedNotifyConfig implements GatewayConfig
{
    public function getGatewayClass(): string
    {
        return SignedNotifyGateway::class;
    }
}
