<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\EventListener;

use App\Formation\Module17Salesforce\Publisher\SalesforcePublisher;
use Sylius\Component\Core\Model\OrderInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Formation M17 : demande la synchronisation d'une commande entièrement payée.
 *
 * Workflow « sylius_order_payment », transition « pay » (Sylius 2.3, Symfony Workflow : événement
 * workflow.<workflow>.completed.<transition>). Les écouteurs de Sylius sur cet événement ont les priorités
 * 200 (stock) et 100 (état de la commande) : priorité 0 pour passer après eux.
 * Un paiement partiel (« partially_pay ») n'est pas concerné.
 */
final class OrderPaidListener
{
    public function __construct(private readonly SalesforcePublisher $publisher)
    {
    }

    #[AsEventListener(event: 'workflow.sylius_order_payment.completed.pay', priority: 0)]
    public function __invoke(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof OrderInterface) {
            return;
        }

        $orderId = $order->getId();
        if (null === $orderId) {
            return;
        }

        $this->publisher->publishOrder((int) $orderId);
    }
}
