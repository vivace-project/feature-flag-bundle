<?php

declare(strict_types=1);

namespace App\Controller\Billing;

use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;
use Symfony\Component\HttpFoundation\Response;

/**
 * A controller of the module "billing", without attributes: App\Feature\ModuleRouteResolver gates its routes.
 */
final class InvoiceController
{
    public function __invoke(): Response
    {
        ExecutionLog::record('invoices');

        return new Response('Invoices');
    }
}
