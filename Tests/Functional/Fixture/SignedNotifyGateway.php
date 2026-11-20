<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Tests\Functional\Fixture;

use League\Uri\Uri;
use Payum\Core\Gateway\GatewayInterface;
use Payum\Core\Metadata\Logo;
use Payum\Core\Metadata\Logo\Url;

final class SignedNotifyGateway implements GatewayInterface
{
    public function configClass(): string
    {
        return SignedNotifyConfig::class;
    }

    public function handlers(): array
    {
        return [SignedNotifyHandler::class];
    }

    public function logo(): Logo
    {
        return Url::create('https://signed.test/logo.svg');
    }

    public function name(): string
    {
        return 'Signed';
    }

    public function websiteUrl(): Uri
    {
        return Uri::new('https://signed.test');
    }
}
