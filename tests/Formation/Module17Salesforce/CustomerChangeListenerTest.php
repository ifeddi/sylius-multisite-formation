<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\EventListener\CustomerChangeListener;
use App\Formation\Module17Salesforce\Message\SyncCustomerToSalesforce;
use App\Formation\Module17Salesforce\Publisher\SalesforcePublisher;
use App\Tests\Formation\Module17Salesforce\Support\RecordingLogger;
use App\Tests\Formation\Module17Salesforce\Support\RecordingMessageBus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnClearEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\CustomerInterface;

/** Formation M17 : l'écouteur Doctrine regroupe les changements de clients et publie une fois par flush. */
final class CustomerChangeListenerTest extends TestCase
{
    private RecordingMessageBus $bus;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->bus = new RecordingMessageBus();
        $this->logger = new RecordingLogger();
    }

    public function testItDoesNothingWhenDisabled(): void
    {
        $channelContext = $this->createMock(ChannelContextInterface::class);
        $channelContext->expects(self::never())->method('getChannel');
        $listener = $this->listener(false, $channelContext);

        $listener->postPersist($this->persisted($this->customer(1)));
        $listener->postUpdate($this->updated($this->customer(2), ['email' => ['a', 'b']]));
        $listener->postFlush($this->flushed());

        self::assertSame([], $this->bus->messages);
    }

    public function testACreatedCustomerIsPublishedOnceAtPostFlushWithItsSite(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));

        $listener->postPersist($this->persisted($this->customer(42)));
        self::assertSame([], $this->bus->messages, 'Rien ne part avant la fin du flush.');

        $listener->postFlush($this->flushed());

        self::assertEquals([new SyncCustomerToSalesforce(42, 'SITE_FR')], $this->bus->messages);
    }

    public function testTheSameCreatedCustomerIsNotPublishedTwice(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));
        $customer = $this->customer(42);

        $listener->postPersist($this->persisted($customer));
        $listener->postPersist($this->persisted($customer));
        $listener->postFlush($this->flushed());

        self::assertCount(1, $this->bus->messages);
    }

    public function testSeveralCustomersInTheSameFlushGiveOneMessageEach(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_DE'));

        $listener->postPersist($this->persisted($this->customer(1)));
        $listener->postPersist($this->persisted($this->customer(2)));
        $listener->postUpdate($this->updated($this->customer(3), ['lastName' => ['A', 'B']]));
        $listener->postFlush($this->flushed());

        self::assertEquals(
            [new SyncCustomerToSalesforce(1, 'SITE_DE'), new SyncCustomerToSalesforce(2, 'SITE_DE'), new SyncCustomerToSalesforce(3, null)],
            $this->bus->messages,
        );
    }

    public function testAnUnknownSiteGivesANullOriginSite(): void
    {
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willThrowException(new ChannelNotFoundException());
        $listener = $this->listener(true, $channelContext);

        $listener->postPersist($this->persisted($this->customer(42)));
        $listener->postFlush($this->flushed());

        self::assertEquals([new SyncCustomerToSalesforce(42, null)], $this->bus->messages);
        self::assertSame([], $this->logger->records);
    }

    public function testAnyErrorWhileResolvingTheChannelGivesANullOriginSite(): void
    {
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willThrowException(new \RuntimeException('pas de requête'));
        $listener = $this->listener(true, $channelContext);

        $listener->postPersist($this->persisted($this->customer(42)));
        $listener->postFlush($this->flushed());

        self::assertEquals([new SyncCustomerToSalesforce(42, null)], $this->bus->messages);
    }

    public function testAChannelWithoutCodeGivesANullOriginSite(): void
    {
        $listener = $this->listener(true, $this->channelContext(null));

        $listener->postPersist($this->persisted($this->customer(42)));
        $listener->postFlush($this->flushed());

        self::assertEquals([new SyncCustomerToSalesforce(42, null)], $this->bus->messages);
    }

    /**
     * @param array<string, array{mixed, mixed}> $changeSet
     */
    #[DataProvider('relevantChanges')]
    public function testAnUpdateOfASyncedFieldIsPublishedWithoutSite(array $changeSet): void
    {
        $channelContext = $this->createMock(ChannelContextInterface::class);
        $channelContext->expects(self::never())->method('getChannel');
        $listener = $this->listener(true, $channelContext);

        $listener->postUpdate($this->updated($this->customer(42), $changeSet));
        $listener->postFlush($this->flushed());

        self::assertEquals([new SyncCustomerToSalesforce(42, null)], $this->bus->messages);
    }

    /** @return iterable<string, array{array<string, array{mixed, mixed}>}> */
    public static function relevantChanges(): iterable
    {
        yield 'prénom' => [['firstName' => ['Jeanne', 'Jeanne-Marie']]];
        yield 'nom' => [['lastName' => ['Martin', 'Durand']]];
        yield 'e-mail' => [['email' => ['a@example.com', 'b@example.com']]];
        yield 'téléphone' => [['phoneNumber' => [null, '0102030405']]];
        yield 'pertinent parmi d\'autres' => [['updatedAt' => [null, 'x'], 'phoneNumber' => ['1', '2'], 'birthday' => [null, 'y']]];
    }

    /**
     * @param array<string, array{mixed, mixed}> $changeSet
     */
    #[DataProvider('irrelevantChanges')]
    public function testAnUpdateWithoutASyncedFieldPublishesNothing(array $changeSet): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));

        $listener->postUpdate($this->updated($this->customer(42), $changeSet));
        $listener->postFlush($this->flushed());

        self::assertSame([], $this->bus->messages);
    }

    /** @return iterable<string, array{array<string, array{mixed, mixed}>}> */
    public static function irrelevantChanges(): iterable
    {
        yield 'jeu de changements vide' => [[]];
        yield 'date de mise à jour' => [['updatedAt' => [null, 'x']]];
        yield 'date de naissance et genre' => [['birthday' => [null, 'x'], 'gender' => ['u', 'f']]];
        yield 'newsletter' => [['subscribedToNewsletter' => [false, true]]];
        yield 'nom de champ proche (casse différente)' => [['Email' => ['a', 'b'], 'emailCanonical' => ['a', 'b']]];
    }

    public function testCreateThenUpdateInTheSameFlushGivesOneMessageWithTheCreationSite(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_US'));
        $customer = $this->customer(42);

        $listener->postPersist($this->persisted($customer));
        $listener->postUpdate($this->updated($customer, ['email' => ['a', 'b']]));
        $listener->postFlush($this->flushed());

        self::assertEquals([new SyncCustomerToSalesforce(42, 'SITE_US')], $this->bus->messages);
    }

    public function testUpdateThenSecondUpdateGivesOneMessage(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_US'));
        $customer = $this->customer(42);

        $listener->postUpdate($this->updated($customer, ['firstName' => ['a', 'b']]));
        $listener->postUpdate($this->updated($customer, ['lastName' => ['a', 'b']]));
        $listener->postFlush($this->flushed());

        self::assertEquals([new SyncCustomerToSalesforce(42, null)], $this->bus->messages);
    }

    public function testThePendingListIsEmptiedByTheFlush(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));

        $listener->postPersist($this->persisted($this->customer(42)));
        $listener->postFlush($this->flushed());
        $listener->postFlush($this->flushed());

        self::assertCount(1, $this->bus->messages);
    }

    public function testANestedFlushDuringPublicationDoesNotRepublish(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));
        $this->bus->onDispatch = fn () => $listener->postFlush($this->flushed());

        $listener->postPersist($this->persisted($this->customer(1)));
        $listener->postPersist($this->persisted($this->customer(2)));
        $listener->postFlush($this->flushed());

        self::assertCount(2, $this->bus->messages);
    }

    public function testOnClearForgetsPendingCustomers(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));

        $listener->postPersist($this->persisted($this->customer(42)));
        $listener->postUpdate($this->updated($this->customer(43), ['email' => ['a', 'b']]));
        $listener->onClear(new OnClearEventArgs($this->createStub(EntityManagerInterface::class)));
        $listener->postFlush($this->flushed());

        self::assertSame([], $this->bus->messages);
    }

    public function testObjectsThatAreNotCustomersAreIgnored(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));

        $listener->postPersist($this->persisted(new \stdClass()));
        $listener->postUpdate($this->updated(new \stdClass(), ['email' => ['a', 'b']]));
        $listener->postFlush($this->flushed());

        self::assertSame([], $this->bus->messages);
    }

    public function testACustomerWithoutIdIsIgnored(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));

        $listener->postPersist($this->persisted($this->customer(null)));
        $listener->postUpdate($this->updated($this->customer(null), ['email' => ['a', 'b']]));
        $listener->postFlush($this->flushed());

        self::assertSame([], $this->bus->messages);
    }

    public function testAPostFlushWithNothingPendingPublishesNothing(): void
    {
        $this->listener(true, $this->channelContext('SITE_FR'))->postFlush($this->flushed());

        self::assertSame([], $this->bus->messages);
    }

    public function testAFailingBusNeverBreaksTheFlush(): void
    {
        $this->bus = new RecordingMessageBus(new \RuntimeException('broker down for jeanne@example.com'));
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));

        $listener->postPersist($this->persisted($this->customer(1)));
        $listener->postUpdate($this->updated($this->customer(2), ['email' => ['a', 'b']]));
        $listener->postFlush($this->flushed());

        self::assertCount(2, $this->logger->atLevel('warning'));
        self::assertStringNotContainsString('jeanne@example.com', $this->logger->dump());
    }

    public function testAFailureWhileReadingTheChangeSetIsSwallowedAndLogged(): void
    {
        $listener = $this->listener(true, $this->channelContext('SITE_FR'));
        $unitOfWork = $this->createStub(UnitOfWork::class);
        $unitOfWork->method('getEntityChangeSet')->willThrowException(new \RuntimeException('secret detail jeanne@example.com'));
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);

        $listener->postUpdate(new PostUpdateEventArgs($this->customer(42), $entityManager));
        $listener->postFlush($this->flushed());

        self::assertSame([], $this->bus->messages);
        $warnings = $this->logger->atLevel('warning');
        self::assertCount(1, $warnings);
        self::assertSame(['event' => 'postUpdate', 'exception' => \RuntimeException::class], $warnings[0]['context']);
        self::assertStringNotContainsString('jeanne@example.com', $this->logger->dump());
    }

    private function listener(bool $enabled, ChannelContextInterface $channelContext): CustomerChangeListener
    {
        return new CustomerChangeListener(new SalesforcePublisher($this->bus, $enabled, $this->logger), $channelContext, $this->logger);
    }

    private function channelContext(?string $code): ChannelContextInterface
    {
        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn($code);

        $context = $this->createStub(ChannelContextInterface::class);
        $context->method('getChannel')->willReturn($channel);

        return $context;
    }

    private function customer(?int $id): CustomerInterface
    {
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getId')->willReturn($id);

        return $customer;
    }

    private function persisted(object $entity): PostPersistEventArgs
    {
        return new PostPersistEventArgs($entity, $this->createStub(EntityManagerInterface::class));
    }

    /**
     * @param array<string, array{mixed, mixed}> $changeSet
     */
    private function updated(object $entity, array $changeSet): PostUpdateEventArgs
    {
        $unitOfWork = $this->createStub(UnitOfWork::class);
        $unitOfWork->method('getEntityChangeSet')->willReturn($changeSet);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);

        return new PostUpdateEventArgs($entity, $entityManager);
    }

    private function flushed(): PostFlushEventArgs
    {
        return new PostFlushEventArgs($this->createStub(EntityManagerInterface::class));
    }
}
