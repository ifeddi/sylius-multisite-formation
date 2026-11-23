<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\EventListener;

use App\Formation\Module17Salesforce\Publisher\SalesforcePublisher;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnClearEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Psr\Log\LoggerInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\CustomerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Formation M17 : détecte la création et la modification des clients, quel que soit le point d'entrée
 * (boutique, administration, API, checkout invité), puis demande la synchronisation Salesforce.
 *
 * Écouteur Doctrine plutôt qu'événements de ressource Sylius : ces derniers ne sont pas déclenchés par l'API
 * ni par la création du client invité au checkout.
 *
 * - postPersist / postUpdate : mémorisent l'id (dédoublonné) ; l'id existe déjà à ce moment.
 *   Lors d'une mise à jour, le jeu de changements est lisible (UnitOfWork::postCommitCleanup ne le vide
 *   qu'après postFlush).
 * - postFlush : vide la liste AVANT de publier (un flush imbriqué ne doit pas republier), puis publie.
 * - onClear : oublie la liste.
 * - Aucune exception ne sort de l'écouteur : il ne doit jamais casser un flush.
 */
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::postFlush)]
#[AsDoctrineListener(event: Events::onClear)]
final class CustomerChangeListener
{
    /** Champs envoyés à Salesforce (voir ContactPayloadFactory) : seule leur modification déclenche une synchronisation. */
    private const SYNCED_FIELDS = ['firstName', 'lastName', 'email', 'phoneNumber'];

    /** @var array<int, string|null> id du client => code du site d'origine (null si inconnu) */
    private array $pending = [];

    public function __construct(
        private readonly SalesforcePublisher $publisher,
        #[Autowire(service: 'sylius.context.channel', lazy: true)]
        private readonly ChannelContextInterface $channelContext,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        try {
            $customer = $args->getObject();
            if (!$customer instanceof CustomerInterface || !$this->publisher->isEnabled()) {
                return;
            }

            $id = $customer->getId();
            if (null === $id) {
                return;
            }

            $this->pending[(int) $id] = $this->resolveCurrentSite();
        } catch (\Throwable $exception) {
            $this->logFailure('postPersist', $exception);
        }
    }

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        try {
            $customer = $args->getObject();
            if (!$customer instanceof CustomerInterface || !$this->publisher->isEnabled()) {
                return;
            }

            $id = $customer->getId();
            if (null === $id || !$this->hasSyncedFieldChanged($args, $customer)) {
                return;
            }

            // Créé puis modifié dans le même flush : on garde le site de la création.
            if (!array_key_exists((int) $id, $this->pending)) {
                $this->pending[(int) $id] = null;
            }
        } catch (\Throwable $exception) {
            $this->logFailure('postUpdate', $exception);
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ([] === $this->pending) {
            return;
        }

        // Liste vidée d'abord : le bus ou un flush imbriqué ne doit pas republier.
        $pending = $this->pending;
        $this->pending = [];

        try {
            foreach ($pending as $customerId => $originSite) {
                $this->publisher->publishCustomer($customerId, $originSite);
            }
        } catch (\Throwable $exception) {
            $this->logFailure('postFlush', $exception);
        }
    }

    public function onClear(OnClearEventArgs $args): void
    {
        $this->pending = [];
    }

    private function hasSyncedFieldChanged(PostUpdateEventArgs $args, CustomerInterface $customer): bool
    {
        $changeSet = $args->getObjectManager()->getUnitOfWork()->getEntityChangeSet($customer);

        return [] !== array_intersect(self::SYNCED_FIELDS, array_keys($changeSet));
    }

    private function resolveCurrentSite(): ?string
    {
        // Hors requête (CLI) ou sans channel résolu : site inconnu.
        try {
            return $this->channelContext->getChannel()->getCode();
        } catch (\Throwable) {
            return null;
        }
    }

    private function logFailure(string $event, \Throwable $exception): void
    {
        $this->logger->warning('Écouteur Salesforce des clients en échec : ignoré.', [
            'event' => $event,
            'exception' => $exception::class,
        ]);
    }
}
