<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Payload;

use Sylius\Component\Core\Model\CustomerInterface;

/**
 * Formation M17 : construit les champs d'un Contact Salesforce à partir d'un client Sylius.
 * Minimisation : prénom, nom, e-mail, téléphone et site d'origine uniquement (ni adresse, ni mot de passe).
 */
final class ContactPayloadFactory
{
    /**
     * @return array<string, string>
     */
    public function create(CustomerInterface $customer, ?string $originSite = null): array
    {
        $fields = [];

        $this->addIfNotEmpty($fields, 'FirstName', $customer->getFirstName());
        $this->addIfNotEmpty($fields, 'LastName', $this->resolveLastName($customer));
        $this->addIfNotEmpty($fields, 'Email', $customer->getEmail());
        $this->addIfNotEmpty($fields, 'Phone', $customer->getPhoneNumber());

        // Sans site connu, le champ est omis : une mise à jour ne doit pas écraser la valeur existante.
        $this->addIfNotEmpty($fields, SalesforceFields::CONTACT_SITE, $originSite);

        return $fields;
    }

    /**
     * LastName est obligatoire côté Salesforce : repli sur la partie locale de l'e-mail, puis sur une valeur neutre.
     */
    private function resolveLastName(CustomerInterface $customer): string
    {
        $lastName = trim((string) $customer->getLastName());
        if ('' !== $lastName) {
            return $lastName;
        }

        $email = trim((string) $customer->getEmail());
        $localPart = '' === $email ? '' : trim(explode('@', $email)[0]);

        return '' !== $localPart ? $localPart : 'Inconnu';
    }

    /**
     * @param array<string, string> $fields
     */
    private function addIfNotEmpty(#[\SensitiveParameter] array &$fields, string $name, #[\SensitiveParameter] ?string $value): void
    {
        if (null === $value) {
            return;
        }

        $value = trim($value);
        if ('' !== $value) {
            $fields[$name] = $value;
        }
    }
}
