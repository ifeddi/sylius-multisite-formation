<?php

declare(strict_types=1);

namespace App\Formation\Module17Salesforce\Payload;

use Sylius\Component\Core\Model\OrderInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Formation M17 : construit les champs d'une Opportunity Salesforce « Closed Won » à partir d'une commande payée.
 * Minimisation : numéro, montant, devise, date et site uniquement (aucune donnée de carte, aucune adresse).
 */
final class OpportunityPayloadFactory
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    /**
     * @return array<string, string|float>
     */
    public function create(OrderInterface $order): array
    {
        $closeDate = $order->getCheckoutCompletedAt() ?? $this->clock->now();

        $fields = [
            'Name' => sprintf('Commande %s', $order->getNumber() ?? (string) $order->getId()),
            // Le total Sylius est en centimes : la division par 100 n'est valable que pour les devises à deux décimales.
            // Toujours un float (la division de deux entiers exacts renverrait un int).
            'Amount' => round($order->getTotal() / 100, 2),
            'CloseDate' => $closeDate->format('Y-m-d'),
            'StageName' => SalesforceFields::OPPORTUNITY_STAGE_CLOSED_WON,
        ];

        $channelCode = $order->getChannel()?->getCode();
        if (null !== $channelCode && '' !== $channelCode) {
            $fields[SalesforceFields::OPPORTUNITY_SITE] = $channelCode;
        }

        $currencyCode = $order->getCurrencyCode();
        if (null !== $currencyCode && '' !== $currencyCode) {
            $fields[SalesforceFields::OPPORTUNITY_CURRENCY] = $currencyCode;
        }

        return $fields;
    }
}
