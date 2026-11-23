<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Message;

/**
 * Formation M17 : demande de synchronisation d'un client vers un Contact Salesforce.
 *
 * Message volontairement mince : seul l'identifiant circule dans le courtier (aucune donnée personnelle).
 * Le handler recharge le client au moment du traitement.
 */
final readonly class SyncCustomerToSalesforce
{
    /**
     * @param string|null $originSite code du channel d'où vient la création ou la modification ;
     *                                null si inconnu (le champ de site Salesforce n'est alors pas écrasé)
     */
    public function __construct(
        public int $customerId,
        public ?string $originSite = null,
    ) {
    }
}
