<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Client\Exception;

/**
 * Erreur transitoire (réseau, 5xx, 429) : Messenger doit réessayer le message.
 */
final class SalesforceTemporaryException extends SalesforceException
{
}
