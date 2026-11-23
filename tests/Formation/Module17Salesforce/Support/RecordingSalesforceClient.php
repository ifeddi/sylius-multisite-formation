<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce\Support;

use App\Formation\Module17Salesforce\Client\SalesforceClientInterface;

/** Client Salesforce de test : enregistre chaque upsert, ou lève l'exception fournie. */
final class RecordingSalesforceClient implements SalesforceClientInterface
{
    /** @var list<array{sobject: string, externalIdField: string, externalId: string, fields: array<string, string|float|int|bool|null>}> */
    public array $calls = [];

    public function __construct(private readonly ?\Throwable $failure = null)
    {
    }

    public function upsert(string $sobject, string $externalIdField, string $externalId, array $fields): void
    {
        $this->calls[] = [
            'sobject' => $sobject,
            'externalIdField' => $externalIdField,
            'externalId' => $externalId,
            'fields' => $fields,
        ];

        if (null !== $this->failure) {
            throw $this->failure;
        }
    }
}
