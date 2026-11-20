<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Tests\Functional\Fixture;

use Payum\Core\Action\ActionInterface;
use Payum\Core\Request\Notify;

/**
 * A 1.x notify action, which verifies a webhook while handling it.
 */
class LegacyNotifyAction implements ActionInterface
{
    public static int $calls = 0;

    public function execute($request): void
    {
        ++self::$calls;
    }

    public function supports($request): bool
    {
        return $request instanceof Notify;
    }
}
