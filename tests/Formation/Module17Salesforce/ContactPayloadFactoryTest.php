<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\Payload\ContactPayloadFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Customer;

/** Formation M17 : champs du Contact Salesforce (minimisation, repli de LastName, site d'origine). */
final class ContactPayloadFactoryTest extends TestCase
{
    public function testItBuildsAllFieldsWithTheOriginSite(): void
    {
        $customer = $this->customer('Jeanne', 'Martin', 'jeanne@example.com', '+33 6 12 34 56 78');

        self::assertSame(
            [
                'FirstName' => 'Jeanne',
                'LastName' => 'Martin',
                'Email' => 'jeanne@example.com',
                'Phone' => '+33 6 12 34 56 78',
                'Sylius_Origin_Site__c' => 'SITE_FR',
            ],
            (new ContactPayloadFactory())->create($customer, 'SITE_FR'),
        );
    }

    #[DataProvider('absentSites')]
    public function testItOmitsTheSiteFieldWhenTheOriginSiteIsUnknown(?string $site): void
    {
        $fields = (new ContactPayloadFactory())->create($this->customer('Jeanne', 'Martin', 'jeanne@example.com', null), $site);

        self::assertArrayNotHasKey('Sylius_Origin_Site__c', $fields);
    }

    /** @return iterable<string, array{string|null}> */
    public static function absentSites(): iterable
    {
        yield 'null' => [null];
        yield 'chaîne vide' => [''];
        yield 'espaces' => ['   '];
    }

    public function testTheSiteArgumentIsOptional(): void
    {
        $fields = (new ContactPayloadFactory())->create($this->customer('Jeanne', 'Martin', 'jeanne@example.com', null));

        self::assertArrayNotHasKey('Sylius_Origin_Site__c', $fields);
    }

    #[DataProvider('lastNameFallbacks')]
    public function testItFallsBackForTheMandatoryLastName(?string $lastName, ?string $email, string $expected): void
    {
        $fields = (new ContactPayloadFactory())->create($this->customer(null, $lastName, $email, null));

        self::assertSame($expected, $fields['LastName']);
    }

    /** @return iterable<string, array{string|null, string|null, string}> */
    public static function lastNameFallbacks(): iterable
    {
        yield 'nom renseigné' => ['Martin', 'jeanne@example.com', 'Martin'];
        yield 'nom entouré d\'espaces' => ['  Martin  ', 'jeanne@example.com', 'Martin'];
        yield 'nom vide, repli sur l\'e-mail' => ['', 'jeanne.martin@example.com', 'jeanne.martin'];
        yield 'nom null, repli sur l\'e-mail' => [null, 'jeanne@example.com', 'jeanne'];
        yield 'nom d\'espaces, repli sur l\'e-mail' => ['   ', 'jeanne@example.com', 'jeanne'];
        yield 'e-mail sans arobase' => [null, 'jeanne', 'jeanne'];
        yield 'partie locale vide' => [null, '@example.com', 'Inconnu'];
        yield 'ni nom ni e-mail' => [null, null, 'Inconnu'];
        yield 'nom et e-mail vides' => ['', '', 'Inconnu'];
    }

    public function testItOmitsEmptyOptionalFieldsAndTrimsValues(): void
    {
        $fields = (new ContactPayloadFactory())->create($this->customer('  ', 'Martin', ' jeanne@example.com ', ''));

        self::assertSame(['LastName' => 'Martin', 'Email' => 'jeanne@example.com'], $fields);
    }

    public function testItNeverExposesAnythingBeyondTheMinimalFields(): void
    {
        $customer = $this->customer('Jeanne', 'Martin', 'jeanne@example.com', '0102030405');
        $customer->setBirthday(new \DateTime('1990-01-01'));

        $fields = (new ContactPayloadFactory())->create($customer, 'SITE_FR');

        self::assertSame(['FirstName', 'LastName', 'Email', 'Phone', 'Sylius_Origin_Site__c'], array_keys($fields));
    }

    private function customer(?string $firstName, ?string $lastName, ?string $email, ?string $phone): Customer
    {
        $customer = new Customer();
        $customer->setFirstName($firstName);
        $customer->setLastName($lastName);
        $customer->setEmail($email);
        $customer->setPhoneNumber($phone);

        return $customer;
    }
}
