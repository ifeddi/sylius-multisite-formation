<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Message;

/**
 * Formation M17 : demande de synchronisation d'une commande payée vers une Opportunity Salesforce.
 *
 * Message volontairement mince : seul l'identifiant circule dans le courtier.
 */
final readonly class SyncOrderToSalesforce
{
    public function __construct(public int $orderId)
    {
    }
}
