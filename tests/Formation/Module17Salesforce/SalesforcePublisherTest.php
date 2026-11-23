<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\Message\SyncCustomerToSalesforce;
use App\Formation\Module17Salesforce\Message\SyncOrderToSalesforce;
use App\Formation\Module17Salesforce\Publisher\SalesforcePublisher;
use App\Tests\Formation\Module17Salesforce\Support\RecordingLogger;
use App\Tests\Formation\Module17Salesforce\Support\RecordingMessageBus;
use PHPUnit\Framework\TestCase;

/** Formation M17 : l'éditeur ne publie que s'il est activé et n'échoue jamais, même si le bus est en panne. */
final class SalesforcePublisherTest extends TestCase
{
    public function testItPublishesNothingWhenDisabled(): void
    {
        $bus = new RecordingMessageBus();
        $publisher = new SalesforcePublisher($bus, false, new RecordingLogger());

        $publisher->publishCustomer(42, 'SITE_FR');
        $publisher->publishOrder(7);

        self::assertFalse($publisher->isEnabled());
        self::assertSame([], $bus->messages);
    }

    public function testItPublishesACustomerMessageWhenEnabled(): void
    {
        $bus = new RecordingMessageBus();
        $publisher = new SalesforcePublisher($bus, true, new RecordingLogger());

        $publisher->publishCustomer(42, 'SITE_FR');

        self::assertTrue($publisher->isEnabled());
        self::assertEquals([new SyncCustomerToSalesforce(42, 'SITE_FR')], $bus->messages);
    }

    public function testItPublishesACustomerMessageWithoutSite(): void
    {
        $bus = new RecordingMessageBus();

        (new SalesforcePublisher($bus, true, new RecordingLogger()))->publishCustomer(42, null);

        self::assertEquals([new SyncCustomerToSalesforce(42, null)], $bus->messages);
    }

    public function testItPublishesAnOrderMessageWhenEnabled(): void
    {
        $bus = new RecordingMessageBus();

        (new SalesforcePublisher($bus, true, new RecordingLogger()))->publishOrder(7);

        self::assertEquals([new SyncOrderToSalesforce(7)], $bus->messages);
    }

    public function testABusFailureIsSwallowedAndLoggedWithoutPersonalData(): void
    {
        $failure = new \RuntimeException('Connection to amqp://user:p4ssw0rd@rabbitmq failed for jeanne@example.com');
        $logger = new RecordingLogger();
        $publisher = new SalesforcePublisher(new RecordingMessageBus($failure), true, $logger);

        $publisher->publishCustomer(42, 'SITE_FR');
        $publisher->publishOrder(7);

        $warnings = $logger->atLevel('warning');
        self::assertCount(2, $warnings);
        self::assertSame(['type' => 'customer', 'id' => 42, 'exception' => \RuntimeException::class], $warnings[0]['context']);
        self::assertSame(['type' => 'order', 'id' => 7, 'exception' => \RuntimeException::class], $warnings[1]['context']);
        self::assertStringNotContainsString('jeanne@example.com', $logger->dump());
        self::assertStringNotContainsString('p4ssw0rd', $logger->dump());
        self::assertStringNotContainsString('SITE_FR', $logger->dump());
    }

    public function testEvenAnErrorIsSwallowed(): void
    {
        $logger = new RecordingLogger();
        $publisher = new SalesforcePublisher(new RecordingMessageBus(new \TypeError('boom')), true, $logger);

        $publisher->publishOrder(7);

        self::assertSame(\TypeError::class, $logger->atLevel('warning')[0]['context']['exception']);
    }

    public function testItDoesNotLogAnythingOnSuccess(): void
    {
        $logger = new RecordingLogger();

        (new SalesforcePublisher(new RecordingMessageBus(), true, $logger))->publishOrder(7);

        self::assertSame([], $logger->records);
    }
}
