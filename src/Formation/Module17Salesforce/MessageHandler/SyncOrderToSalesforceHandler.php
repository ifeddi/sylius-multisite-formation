<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\MessageHandler;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\SalesforceClientInterface;
use App\Formation\Module17Salesforce\Exception\EntityNotFoundException;
use App\Formation\Module17Salesforce\Exception\OrderNotPaidException;
use App\Formation\Module17Salesforce\Message\SyncOrderToSalesforce;
use App\Formation\Module17Salesforce\Payload\OpportunityPayloadFactory;
use App\Formation\Module17Salesforce\Payload\SalesforceFields;
use Psr\Log\LoggerInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\OrderPaymentStates;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Formation M17 : envoie une commande payée vers Salesforce (upsert d'une Opportunity par identifiant externe).
 *
 * Commande introuvable : journal info puis EntityNotFoundException, une exception ordinaire : la retry_strategy du
 * transport s'applique (nombre d'essais borné par max_retries, puis transport d'échec « salesforce_failed »).
 * On n'utilise PAS RecoverableMessageHandlingException : Messenger la réessaie sans limite (il ignore max_retries).
 * Pourquoi ne pas abandonner en silence : avec un transport AMQP, le worker peut lire le message avant le commit
 * de la transaction englobante (course avec le commit) ; une synchronisation perdue sans trace est pire qu'un
 * message visible dans le transport d'échec.
 * Commande non payée (état de paiement différent de « paid ») : journal info puis OrderNotPaidException, aussi
 * ordinaire (tentatives bornées par la retry_strategy). L'écouteur publie avant le flush : une opportunité
 * « Closed Won » ne doit jamais partir pour un paiement non encore commité en base.
 * Erreur permanente (4xx) : le message n'est pas réessayé (UnrecoverableMessageHandlingException).
 * Erreur temporaire (réseau, 5xx, 429) : l'exception est relancée, la stratégie de retry du transport s'applique.
 */
#[AsMessageHandler(bus: 'formation.salesforce.bus')]
final class SyncOrderToSalesforceHandler
{
    /**
     * @param OrderRepositoryInterface<OrderInterface> $orderRepository
     */
    public function __construct(
        #[Autowire(service: 'sylius.repository.order')]
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OpportunityPayloadFactory $payloadFactory,
        private readonly SalesforceClientInterface $client,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(SyncOrderToSalesforce $message): void
    {
        $order = $this->orderRepository->find($message->orderId);

        if (!$order instanceof OrderInterface) {
            $this->logger->info('Synchronisation Salesforce différée : objet introuvable.', [
                'type' => 'order',
                'id' => $message->orderId,
            ]);

            throw new EntityNotFoundException(sprintf('Commande %d introuvable.', $message->orderId));
        }

        if (OrderPaymentStates::STATE_PAID !== $order->getPaymentState()) {
            $this->logger->info('Synchronisation Salesforce différée : commande non payée.', [
                'type' => 'order',
                'id' => $message->orderId,
            ]);

            throw new OrderNotPaidException(sprintf('Commande %d non payée.', $message->orderId));
        }

        try {
            $this->client->upsert(
                SalesforceFields::OPPORTUNITY,
                SalesforceFields::OPPORTUNITY_EXTERNAL_ID,
                (string) $message->orderId,
                $this->payloadFactory->create($order),
            );
        } catch (SalesforcePermanentException $exception) {
            throw new UnrecoverableMessageHandlingException($exception->getMessage(), 0, $exception);
        }
    }
}
