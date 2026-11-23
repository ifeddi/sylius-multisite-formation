<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Exception;

/**
 * Formation M17 : commande dont l'état de paiement n'est pas « paid » au moment du traitement du message.
 *
 * Exception ordinaire, volontairement NI RecoverableExceptionInterface NI RecoverableMessageHandlingException :
 * la retry_strategy du transport borne les tentatives (voir EntityNotFoundException).
 * Le message ne contient aucune donnée personnelle.
 */
final class OrderNotPaidException extends \RuntimeException
{
}
