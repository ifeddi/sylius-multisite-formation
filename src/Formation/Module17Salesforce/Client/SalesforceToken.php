<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Client;

/**
 * Jeton d'accès OAuth2 Salesforce et URL de l'instance qui l'a émis.
 * Valeur sensible : ne jamais la journaliser (l'argument du constructeur est masqué dans les traces d'exception, pas dans un dump de l'objet).
 */
final readonly class SalesforceToken
{
    public function __construct(
        #[\SensitiveParameter]
        public string $accessToken,
        public string $instanceUrl,
    ) {
    }
}
