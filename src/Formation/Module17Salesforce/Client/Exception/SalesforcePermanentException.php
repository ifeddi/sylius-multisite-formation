<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Client\Exception;

/**
 * Erreur définitive (4xx hors 429, configuration incomplète, réponse inexploitable) : inutile de réessayer.
 */
final class SalesforcePermanentException extends SalesforceException
{
}
