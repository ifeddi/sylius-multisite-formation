<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Client;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\Exception\SalesforceTemporaryException;

/**
 * Formation M17 : client minimal de l'API REST Salesforce (sens unique, Sylius vers Salesforce).
 */
interface SalesforceClientInterface
{
    /**
     * Crée ou met à jour un enregistrement par identifiant externe : rejouer l'appel ne crée pas de doublon.
     *
     * @param string $sobject type d'objet (ex. « Contact »)
     * @param string $externalIdField nom API du champ d'identifiant externe
     * @param string $externalId valeur de l'identifiant externe (id Sylius)
     * @param array<string, string|float|int|bool|null> $fields champs à écrire
     *
     * @throws SalesforceTemporaryException erreur à réessayer (réseau, 5xx, 429)
     * @throws SalesforcePermanentException erreur à ne pas réessayer (autres 4xx, configuration)
     */
    public function upsert(string $sobject, string $externalIdField, string $externalId, #[\SensitiveParameter] array $fields): void;
}
