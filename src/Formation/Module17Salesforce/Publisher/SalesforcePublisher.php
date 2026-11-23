<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Publisher;

use App\Formation\Module17Salesforce\Message\SyncCustomerToSalesforce;
use App\Formation\Module17Salesforce\Message\SyncOrderToSalesforce;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Formation M17 : point d'entrée unique pour demander une synchronisation vers Salesforce.
 *
 * - Désactivé (SALESFORCE_ENABLED faux) : ne fait rien.
 * - Publie sur le bus dédié « formation.salesforce.bus » : le routage des messages est global, un message
 *   publié sur le bus par défaut serait renvoyé au worker, qui n'a pas de handler sur ce bus.
 * - Une panne du courtier ou de la base de messages ne doit jamais faire échouer une inscription ou un
 *   paiement : toute exception est journalisée (type, id, classe, sans message ni donnée personnelle) puis avalée.
 */
final class SalesforcePublisher
{
    public function __construct(
        #[Autowire(service: 'formation.salesforce.bus')]
        private readonly MessageBusInterface $bus,
        #[Autowire('%env(bool:SALESFORCE_ENABLED)%')]
        private readonly bool $enabled,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function publishCustomer(int $customerId, ?string $originSite): void
    {
        if (!$this->enabled) {
            return;
        }

        $this->publish(new SyncCustomerToSalesforce($customerId, $originSite), 'customer', $customerId);
    }

    public function publishOrder(int $orderId): void
    {
        if (!$this->enabled) {
            return;
        }

        $this->publish(new SyncOrderToSalesforce($orderId), 'order', $orderId);
    }

    private function publish(object $message, string $type, int $id): void
    {
        try {
            $this->bus->dispatch($message);
        } catch (\Throwable $exception) {
            $this->logger->warning('Publication Salesforce impossible : la synchronisation est abandonnée.', [
                'type' => $type,
                'id' => $id,
                'exception' => $exception::class,
            ]);
        }
    }
}
