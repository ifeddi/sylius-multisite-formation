<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\MessageHandler;

use App\Formation\Module17Salesforce\Client\Exception\SalesforcePermanentException;
use App\Formation\Module17Salesforce\Client\SalesforceClientInterface;
use App\Formation\Module17Salesforce\Exception\EntityNotFoundException;
use App\Formation\Module17Salesforce\Message\SyncCustomerToSalesforce;
use App\Formation\Module17Salesforce\Payload\ContactPayloadFactory;
use App\Formation\Module17Salesforce\Payload\SalesforceFields;
use Psr\Log\LoggerInterface;
use Sylius\Component\Core\Model\CustomerInterface;
use Sylius\Component\Core\Repository\CustomerRepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Formation M17 : envoie un client vers Salesforce (upsert d'un Contact par identifiant externe).
 *
 * Client introuvable : journal info puis EntityNotFoundException, une exception ordinaire : la retry_strategy du
 * transport s'applique (nombre d'essais borné par max_retries, puis transport d'échec « salesforce_failed »).
 * On n'utilise PAS RecoverableMessageHandlingException : Messenger la réessaie sans limite (il ignore max_retries).
 * Pourquoi ne pas abandonner en silence : avec un transport AMQP, le worker peut lire le message avant le commit
 * de la transaction englobante (course avec le commit) ; une synchronisation perdue sans trace est pire qu'un
 * message visible dans le transport d'échec.
 * Erreur permanente (4xx) : le message n'est pas réessayé (UnrecoverableMessageHandlingException).
 * Erreur temporaire (réseau, 5xx, 429) : l'exception est relancée, la stratégie de retry du transport s'applique.
 */
#[AsMessageHandler(bus: 'formation.salesforce.bus')]
final class SyncCustomerToSalesforceHandler
{
    /**
     * @param CustomerRepositoryInterface<CustomerInterface> $customerRepository
     */
    public function __construct(
        #[Autowire(service: 'sylius.repository.customer')]
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly ContactPayloadFactory $payloadFactory,
        private readonly SalesforceClientInterface $client,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(SyncCustomerToSalesforce $message): void
    {
        $customer = $this->customerRepository->find($message->customerId);

        if (!$customer instanceof CustomerInterface) {
            $this->logger->info('Synchronisation Salesforce différée : objet introuvable.', [
                'type' => 'customer',
                'id' => $message->customerId,
            ]);

            throw new EntityNotFoundException(sprintf('Client %d introuvable.', $message->customerId));
        }

        try {
            $this->client->upsert(
                SalesforceFields::CONTACT,
                SalesforceFields::CONTACT_EXTERNAL_ID,
                (string) $message->customerId,
                $this->payloadFactory->create($customer, $message->originSite),
            );
        } catch (SalesforcePermanentException $exception) {
            throw new UnrecoverableMessageHandlingException($exception->getMessage(), 0, $exception);
        }
    }
}
