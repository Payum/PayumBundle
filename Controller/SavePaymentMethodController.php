<?php

declare(strict_types=1);

namespace Payum\Bundle\PayumBundle\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs the save flow a TokenPurpose::SavePaymentMethod token starts. Needs payum/core 2.0 or later.
 */
class SavePaymentMethodController extends PayumController
{
    public function doAction(Request $request): Response
    {
        return $this->payum->savePaymentMethod($request);
    }
}
