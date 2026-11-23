<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\Exception\SalesforceTemporaryException;
use App\Formation\Module17Salesforce\Exception\EntityNotFoundException;
use App\Formation\Module17Salesforce\Exception\OrderNotPaidException;
use App\Formation\Module17Salesforce\Message\SyncOrderToSalesforce;
use App\Formation\Module17Salesforce\MessageHandler\SyncOrderToSalesforceHandler;
use App\Formation\Module17Salesforce\Payload\OpportunityPayloadFactory;
use App\Tests\Formation\Module17Salesforce\Support\RecordingLogger;
use App\Tests\Formation\Module17Salesforce\Support\RecordingSalesforceClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/** Formation M17 : le handler upserte une Opportunity par identifiant externe et classe les erreurs pour Messenger. */
final class SyncOrderToSalesforceHandlerTest extends TestCase
{
    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    public function testItUpsertsTheOpportunityByExternalId(): void
    {
        $client = new RecordingSalesforceClient();

        $this->handler($this->repositoryReturning($this->order()), $client)(new SyncOrderToSalesforce(42));

        self::assertSame(
            [[
                'sobject' => 'Opportunity',
                'externalIdField' => 'Sylius_Id__c',
                'externalId' => '42',
                'fields' => [
                    'Name' => 'Commande 000000042',
                    'Amount' => 123.45,
                    'CloseDate' => '2026-03-15',
                    'StageName' => 'Closed Won',
                    'Sylius_Site__c' => 'SITE_DE',
                    'Sylius_Currency__c' => 'EUR',
                ],
            ]],
            $client->calls,
        );
    }

    public function testItLoadsTheOrderWithTheIdOfTheMessage(): void
    {
        $repository = $this->createMock(OrderRepositoryInterface::class);
        $repository->expects(self::once())->method('find')->with(42)->willReturn($this->order());

        $this->handler($repository, new RecordingSalesforceClient())(new SyncOrderToSalesforce(42));
    }

    public function testReplayingTheSameMessageProducesTheSameCall(): void
    {
        $client = new RecordingSalesforceClient();
        $handler = $this->handler($this->repositoryReturning($this->order()), $client);
        $message = new SyncOrderToSalesforce(42);

        $handler($message);
        $handler($message);

        self::assertCount(2, $client->calls);
        self::assertSame($client->calls[0], $client->calls[1]);
        self::assertSame('42', $client->calls[1]['externalId']);
    }

    public function testAMissingOrderLogsThenThrowsWithoutCallingSalesforce(): void
    {
        $client = new RecordingSalesforceClient();

        try {
            $this->handler($this->repositoryReturning(null), $client)(new SyncOrderToSalesforce(404));
            self::fail('Une EntityNotFoundException était attendue.');
        } catch (EntityNotFoundException $exception) {
            self::assertSame('Commande 404 introuvable.', $exception->getMessage());
        }

        self::assertSame([], $client->calls);
        $infos = $this->logger->atLevel('info');
        self::assertCount(1, $infos);
        self::assertSame(['type' => 'order', 'id' => 404], $infos[0]['context']);
    }

    public function testAPermanentSalesforceErrorBecomesAnUnrecoverableMessageError(): void
    {
        $permanent = new SalesforcePermanentException('Upsert Salesforce Opportunity 42 : HTTP 400.');
        $handler = $this->handler($this->repositoryReturning($this->order()), new RecordingSalesforceClient($permanent));

        try {
            $handler(new SyncOrderToSalesforce(42));
            self::fail('Une UnrecoverableMessageHandlingException était attendue.');
        } catch (UnrecoverableMessageHandlingException $exception) {
            self::assertSame($permanent->getMessage(), $exception->getMessage());
            self::assertSame($permanent, $exception->getPrevious());
        }
    }

    public function testATemporarySalesforceErrorIsRethrownAsIsSoThatTheRetryStrategyApplies(): void
    {
        $temporary = new SalesforceTemporaryException('Upsert Salesforce Opportunity 42 : HTTP 429.');
        $handler = $this->handler($this->repositoryReturning($this->order()), new RecordingSalesforceClient($temporary));

        try {
            $handler(new SyncOrderToSalesforce(42));
            self::fail('Une SalesforceTemporaryException était attendue.');
        } catch (SalesforceTemporaryException $exception) {
            self::assertSame($temporary, $exception);
        }
    }

    #[DataProvider('unpaidStates')]
    public function testAnOrderThatIsNotPaidLogsThenThrowsWithoutCallingSalesforce(?string $paymentState): void
    {
        $client = new RecordingSalesforceClient();

        try {
            $this->handler($this->repositoryReturning($this->order($paymentState)), $client)(new SyncOrderToSalesforce(42));
            self::fail('Une OrderNotPaidException était attendue.');
        } catch (OrderNotPaidException $exception) {
            self::assertSame('Commande 42 non payée.', $exception->getMessage());
        }

        self::assertSame([], $client->calls);
        $infos = $this->logger->atLevel('info');
        self::assertCount(1, $infos);
        self::assertSame(['type' => 'order', 'id' => 42], $infos[0]['context']);
    }

    /** @return iterable<string, array{string|null}> */
    public static function unpaidStates(): iterable
    {
        yield 'cart' => ['cart'];
        yield 'awaiting_payment' => ['awaiting_payment'];
        yield 'partially_authorized' => ['partially_authorized'];
        yield 'authorized' => ['authorized'];
        yield 'partially_paid' => ['partially_paid'];
        yield 'cancelled' => ['cancelled'];
        yield 'refunded' => ['refunded'];
        yield 'état vide' => [''];
        yield 'état absent' => [null];
        yield 'casse différente' => ['PAID'];
    }

    public function testAPaidOrderIsSynchronized(): void
    {
        $client = new RecordingSalesforceClient();

        $this->handler($this->repositoryReturning($this->order('paid')), $client)(new SyncOrderToSalesforce(42));

        self::assertCount(1, $client->calls);
        self::assertSame([], $this->logger->records);
    }

    private function order(?string $paymentState = 'paid'): OrderInterface
    {
        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('SITE_DE');

        $order = $this->createStub(OrderInterface::class);
        $order->method('getPaymentState')->willReturn($paymentState);
        $order->method('getCurrencyCode')->willReturn('EUR');
        $order->method('getNumber')->willReturn('000000042');
        $order->method('getId')->willReturn(42);
        $order->method('getTotal')->willReturn(12345);
        $order->method('getChannel')->willReturn($channel);
        $order->method('getCheckoutCompletedAt')->willReturn(new \DateTimeImmutable('2026-03-15 10:00:00'));

        return $order;
    }

    /**
     * @return OrderRepositoryInterface<OrderInterface>
     */
    private function repositoryReturning(?OrderInterface $order): OrderRepositoryInterface
    {
        /** @var OrderRepositoryInterface<OrderInterface>&\PHPUnit\Framework\MockObject\Stub $repository */
        $repository = $this->createStub(OrderRepositoryInterface::class);
        $repository->method('find')->willReturn($order);

        return $repository;
    }

    /**
     * @param OrderRepositoryInterface<OrderInterface> $repository
     */
    private function handler(OrderRepositoryInterface $repository, RecordingSalesforceClient $client): SyncOrderToSalesforceHandler
    {
        return new SyncOrderToSalesforceHandler($repository, new OpportunityPayloadFactory(new MockClock('2026-01-01')), $client, $this->logger);
    }
}
