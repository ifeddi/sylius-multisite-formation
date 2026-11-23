<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\EventListener\OrderPaidListener;
use App\Formation\Module17Salesforce\Message\SyncOrderToSalesforce;
use App\Formation\Module17Salesforce\Publisher\SalesforcePublisher;
use App\Tests\Formation\Module17Salesforce\Support\RecordingLogger;
use App\Tests\Formation\Module17Salesforce\Support\RecordingMessageBus;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

/** Formation M17 : le paiement complet d'une commande demande sa synchronisation. */
final class OrderPaidListenerTest extends TestCase
{
    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    public function testItPublishesTheOrderWhenItIsPaid(): void
    {
        $bus = new RecordingMessageBus();

        $this->listener($bus, true)($this->event($this->order(42)));

        self::assertEquals([new SyncOrderToSalesforce(42)], $bus->messages);
    }

    public function testItIgnoresAnOrderWithoutId(): void
    {
        $bus = new RecordingMessageBus();

        $this->listener($bus, true)($this->event($this->order(null)));

        self::assertSame([], $bus->messages);
    }

    public function testItIgnoresSubjectsThatAreNotOrders(): void
    {
        $bus = new RecordingMessageBus();
        $listener = $this->listener($bus, true);

        $listener($this->event(new \stdClass()));
        $listener($this->event($this->createStub(PaymentInterface::class)));

        self::assertSame([], $bus->messages);
    }

    public function testItPublishesNothingWhenDisabled(): void
    {
        $bus = new RecordingMessageBus();

        $this->listener($bus, false)($this->event($this->order(42)));

        self::assertSame([], $bus->messages);
    }

    public function testAFailingBusNeverBreaksThePayment(): void
    {
        $bus = new RecordingMessageBus(new \RuntimeException('broker down for jeanne@example.com amqp://user:p4ssw0rd@rabbitmq'));

        $this->listener($bus, true)($this->event($this->order(42)));

        $warnings = $this->logger->atLevel('warning');
        self::assertCount(1, $warnings);
        self::assertSame(['type' => 'order', 'id' => 42, 'exception' => \RuntimeException::class], $warnings[0]['context']);
        self::assertSame([], $bus->messages);
        self::assertStringNotContainsString('jeanne@example.com', $this->logger->dump());
        self::assertStringNotContainsString('p4ssw0rd', $this->logger->dump());
    }

    private function listener(RecordingMessageBus $bus, bool $enabled): OrderPaidListener
    {
        return new OrderPaidListener(new SalesforcePublisher($bus, $enabled, $this->logger));
    }

    private function order(?int $id): OrderInterface
    {
        $order = $this->createStub(OrderInterface::class);
        $order->method('getId')->willReturn($id);

        return $order;
    }

    private function event(object $subject): CompletedEvent
    {
        return new CompletedEvent($subject, new Marking(), new Transition('pay', 'awaiting_payment', 'paid'));
    }
}
