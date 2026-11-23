<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Client\Exception;

/**
 * Formation M17 : racine des erreurs du client Salesforce.
 * Les messages d'exception ne contiennent jamais de jeton, de secret ni de donnée personnelle.
 */
abstract class SalesforceException extends \RuntimeException
{
}
