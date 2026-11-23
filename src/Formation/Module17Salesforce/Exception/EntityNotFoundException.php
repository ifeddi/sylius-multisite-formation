<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Exception;

/**
 * Formation M17 : client ou commande introuvable au moment du traitement du message.
 *
 * Exception ordinaire, volontairement NI RecoverableExceptionInterface NI RecoverableMessageHandlingException :
 * Messenger réessaie sans limite une exception « recoverable » (il ignore max_retries). Ici la retry_strategy
 * du transport s'applique (nombre d'essais borné, puis transport d'échec).
 * Le message ne contient aucune donnée personnelle.
 */
final class EntityNotFoundException extends \RuntimeException
{
}
