<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\Exception\SalesforceTemporaryException;
use App\Formation\Module17Salesforce\Exception\EntityNotFoundException;
use App\Formation\Module17Salesforce\Exception\OrderNotPaidException;
use App\Formation\Module17Salesforce\Message\SyncCustomerToSalesforce;
use App\Formation\Module17Salesforce\Message\SyncOrderToSalesforce;
use App\Formation\Module17Salesforce\MessageHandler\SyncCustomerToSalesforceHandler;
use App\Formation\Module17Salesforce\MessageHandler\SyncOrderToSalesforceHandler;
use App\Formation\Module17Salesforce\Payload\ContactPayloadFactory;
use App\Formation\Module17Salesforce\Payload\OpportunityPayloadFactory;
use App\Tests\Formation\Module17Salesforce\Support\RecordingLogger;
use App\Tests\Formation\Module17Salesforce\Support\RecordingSalesforceClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Customer;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\OrderPaymentStates;
use Sylius\Component\Core\Repository\CustomerRepositoryInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Exception\RecoverableExceptionInterface;

/**
 * Formation M17 : garde de non-régression. Messenger réessaie sans limite une exception « recoverable »
 * (il ignore max_retries) : aucune erreur du module ne doit en être une, sinon les tentatives ne sont plus bornées.
 */
final class ExceptionPolicyTest extends TestCase
{
    /**
     * @param class-string<\Throwable> $class
     */
    #[DataProvider('moduleExceptions')]
    public function testNoModuleExceptionIsRecoverableForMessenger(string $class): void
    {
        $exception = new $class('message');

        self::assertFalse(self::isRecoverable($exception));
        self::assertFalse(is_a($class, RecoverableExceptionInterface::class, true));
    }

    private static function isRecoverable(\Throwable $exception): bool
    {
        // RecoverableMessageHandlingException implémente RecoverableExceptionInterface : un seul test suffit ici.
        return $exception instanceof RecoverableExceptionInterface;
    }

    /** @return iterable<string, array{class-string<\Throwable>}> */
    public static function moduleExceptions(): iterable
    {
        yield 'entité introuvable' => [EntityNotFoundException::class];
        yield 'commande non payée' => [OrderNotPaidException::class];
        yield 'erreur temporaire' => [SalesforceTemporaryException::class];
        yield 'erreur permanente' => [SalesforcePermanentException::class];
    }

    public function testTheCustomerHandlerRethrowsATemporaryErrorUnchangedAndStillNotRecoverable(): void
    {
        $temporary = new SalesforceTemporaryException('HTTP 503');
        $customer = new Customer();
        $customer->setEmail('jeanne@example.com');
        $repository = $this->createStub(CustomerRepositoryInterface::class);
        $repository->method('find')->willReturn($customer);
        $handler = new SyncCustomerToSalesforceHandler($repository, new ContactPayloadFactory(), new RecordingSalesforceClient($temporary), new RecordingLogger());

        try {
            $handler(new SyncCustomerToSalesforce(42));
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (\Throwable $exception) {
            self::assertSame($temporary, $exception);
            self::assertFalse(self::isRecoverable($exception));
        }
    }

    public function testTheOrderHandlerRethrowsATemporaryErrorUnchangedAndStillNotRecoverable(): void
    {
        $temporary = new SalesforceTemporaryException('HTTP 429');
        $repository = $this->createStub(OrderRepositoryInterface::class);
        $order = $this->createStub(OrderInterface::class);
        $order->method('getPaymentState')->willReturn(OrderPaymentStates::STATE_PAID);
        $repository->method('find')->willReturn($order);
        $handler = new SyncOrderToSalesforceHandler($repository, new OpportunityPayloadFactory(new MockClock('2026-01-01')), new RecordingSalesforceClient($temporary), new RecordingLogger());

        try {
            $handler(new SyncOrderToSalesforce(42));
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (\Throwable $exception) {
            self::assertSame($temporary, $exception);
            self::assertFalse(self::isRecoverable($exception));
        }
    }

    public function testMissingEntitiesRaiseAnOrdinaryExceptionInBothHandlers(): void
    {
        $customers = $this->createStub(CustomerRepositoryInterface::class);
        $customers->method('find')->willReturn(null);
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('find')->willReturn(null);
        $client = new RecordingSalesforceClient();

        $handlers = [
            static fn () => (new SyncCustomerToSalesforceHandler($customers, new ContactPayloadFactory(), $client, new RecordingLogger()))(new SyncCustomerToSalesforce(1)),
            static fn () => (new SyncOrderToSalesforceHandler($orders, new OpportunityPayloadFactory(new MockClock('2026-01-01')), $client, new RecordingLogger()))(new SyncOrderToSalesforce(1)),
        ];

        foreach ($handlers as $invoke) {
            try {
                $invoke();
                self::fail('Une EntityNotFoundException était attendue.');
            } catch (EntityNotFoundException $exception) {
                self::assertFalse(self::isRecoverable($exception));
            }
        }
    }
}
