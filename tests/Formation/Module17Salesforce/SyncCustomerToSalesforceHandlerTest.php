<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\Exception\SalesforceTemporaryException;
use App\Formation\Module17Salesforce\Exception\EntityNotFoundException;
use App\Formation\Module17Salesforce\Message\SyncCustomerToSalesforce;
use App\Formation\Module17Salesforce\MessageHandler\SyncCustomerToSalesforceHandler;
use App\Formation\Module17Salesforce\Payload\ContactPayloadFactory;
use App\Tests\Formation\Module17Salesforce\Support\RecordingLogger;
use App\Tests\Formation\Module17Salesforce\Support\RecordingSalesforceClient;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Customer;
use Sylius\Component\Core\Model\CustomerInterface;
use Sylius\Component\Core\Repository\CustomerRepositoryInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/** Formation M17 : le handler upserte un Contact par identifiant externe et classe les erreurs pour Messenger. */
final class SyncCustomerToSalesforceHandlerTest extends TestCase
{
    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    public function testItUpsertsTheContactByExternalId(): void
    {
        $client = new RecordingSalesforceClient();

        $this->handler($this->repositoryReturning($this->customer()), $client)(new SyncCustomerToSalesforce(42, 'SITE_FR'));

        self::assertSame(
            [[
                'sobject' => 'Contact',
                'externalIdField' => 'Sylius_Id__c',
                'externalId' => '42',
                'fields' => [
                    'FirstName' => 'Jeanne',
                    'LastName' => 'Martin',
                    'Email' => 'jeanne@example.com',
                    'Sylius_Origin_Site__c' => 'SITE_FR',
                ],
            ]],
            $client->calls,
        );
    }

    public function testItOmitsTheSiteWhenTheMessageHasNone(): void
    {
        $client = new RecordingSalesforceClient();

        $this->handler($this->repositoryReturning($this->customer()), $client)(new SyncCustomerToSalesforce(42));

        self::assertArrayNotHasKey('Sylius_Origin_Site__c', $client->calls[0]['fields']);
    }

    public function testItLoadsTheCustomerWithTheIdOfTheMessage(): void
    {
        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->expects(self::once())->method('find')->with(42)->willReturn($this->customer());

        $this->handler($repository, new RecordingSalesforceClient())(new SyncCustomerToSalesforce(42));
    }

    public function testReplayingTheSameMessageProducesTheSameCall(): void
    {
        $client = new RecordingSalesforceClient();
        $handler = $this->handler($this->repositoryReturning($this->customer()), $client);
        $message = new SyncCustomerToSalesforce(42, 'SITE_DE');

        $handler($message);
        $handler($message);

        self::assertCount(2, $client->calls);
        self::assertSame($client->calls[0], $client->calls[1]);
        self::assertSame('42', $client->calls[1]['externalId']);
    }

    public function testAMissingCustomerLogsThenThrowsWithoutCallingSalesforce(): void
    {
        $client = new RecordingSalesforceClient();

        try {
            $this->handler($this->repositoryReturning(null), $client)(new SyncCustomerToSalesforce(404, 'SITE_FR'));
            self::fail('Une EntityNotFoundException était attendue.');
        } catch (EntityNotFoundException $exception) {
            self::assertSame('Client 404 introuvable.', $exception->getMessage());
        }

        self::assertSame([], $client->calls);
        $infos = $this->logger->atLevel('info');
        self::assertCount(1, $infos);
        self::assertSame(['type' => 'customer', 'id' => 404], $infos[0]['context']);
    }

    public function testAPermanentSalesforceErrorBecomesAnUnrecoverableMessageError(): void
    {
        $permanent = new SalesforcePermanentException('Upsert Salesforce Contact 42 : HTTP 400.');
        $handler = $this->handler($this->repositoryReturning($this->customer()), new RecordingSalesforceClient($permanent));

        try {
            $handler(new SyncCustomerToSalesforce(42));
            self::fail('Une UnrecoverableMessageHandlingException était attendue.');
        } catch (UnrecoverableMessageHandlingException $exception) {
            self::assertSame($permanent->getMessage(), $exception->getMessage());
            self::assertSame($permanent, $exception->getPrevious());
        }
    }

    public function testATemporarySalesforceErrorIsRethrownAsIsSoThatTheRetryStrategyApplies(): void
    {
        $temporary = new SalesforceTemporaryException('Upsert Salesforce Contact 42 : HTTP 503.');
        $handler = $this->handler($this->repositoryReturning($this->customer()), new RecordingSalesforceClient($temporary));

        try {
            $handler(new SyncCustomerToSalesforce(42));
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (SalesforceTemporaryException $exception) {
            self::assertSame($temporary, $exception);
        }
    }

    private function customer(): Customer
    {
        $customer = new Customer();
        $customer->setFirstName('Jeanne');
        $customer->setLastName('Martin');
        $customer->setEmail('jeanne@example.com');

        return $customer;
    }

    /**
     * @return CustomerRepositoryInterface<CustomerInterface>
     */
    private function repositoryReturning(?CustomerInterface $customer): CustomerRepositoryInterface
    {
        /** @var CustomerRepositoryInterface<CustomerInterface>&\PHPUnit\Framework\MockObject\Stub $repository */
        $repository = $this->createStub(CustomerRepositoryInterface::class);
        $repository->method('find')->willReturn($customer);

        return $repository;
    }

    /**
     * @param CustomerRepositoryInterface<CustomerInterface> $repository
     */
    private function handler(CustomerRepositoryInterface $repository, RecordingSalesforceClient $client): SyncCustomerToSalesforceHandler
    {
        return new SyncCustomerToSalesforceHandler($repository, new ContactPayloadFactory(), $client, $this->logger);
    }
}
