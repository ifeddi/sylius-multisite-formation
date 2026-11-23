<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module17Salesforce;

use App\Formation\Module17Salesforce\Message\SyncCustomerToSalesforce;
use App\Formation\Module17Salesforce\Message\SyncOrderToSalesforce;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Formation M17 : garde de la configuration Messenger du module (config/packages/formation_m17_salesforce.yaml).
 * Les DSN passent par %env(...)% et ne sont pas résolus. Ce fichier se fusionne avec celui de Sylius :
 * il ne doit redéfinir ni le bus par défaut ni le transport d'échec global.
 */
final class MessengerConfigurationTest extends TestCase
{
    public function testTheSalesforceTransportRetriesWithABoundedBackoffThenFails(): void
    {
        $transport = $this->transport('salesforce');

        self::assertSame('%env(SALESFORCE_MESSENGER_DSN)%', $transport['dsn'] ?? null);
        self::assertSame('salesforce_failed', $transport['failure_transport'] ?? null);

        $retry = $transport['retry_strategy'] ?? null;
        self::assertIsArray($retry);
        self::assertSame(5, $retry['max_retries'] ?? null);
        self::assertSame(5000, $retry['delay'] ?? null);
        self::assertSame(3, $retry['multiplier'] ?? null);
        self::assertSame(600000, $retry['max_delay'] ?? null);
        self::assertArrayNotHasKey('service', $retry, 'Une stratégie personnalisée contournerait ces valeurs.');
        self::assertSame(['delay', 'jitter', 'max_delay', 'max_retries', 'multiplier'], $this->sortedKeys($retry));

        $jitter = $retry['jitter'] ?? null;
        self::assertIsFloat($jitter);
        self::assertGreaterThanOrEqual(0.0, $jitter);
        self::assertLessThanOrEqual(0.5, $jitter);
    }

    public function testTheFailureTransportExistsAndDoesNotRetryNorFailOverToItself(): void
    {
        $transport = $this->transport('salesforce_failed');

        self::assertSame('%env(SALESFORCE_MESSENGER_FAILED_DSN)%', $transport['dsn'] ?? null);
        self::assertArrayNotHasKey('failure_transport', $transport);
    }

    public function testOnlyTheTwoSalesforceTransportsAreDeclared(): void
    {
        $transports = $this->messenger()['transports'] ?? null;

        self::assertIsArray($transports);
        self::assertSame(['salesforce', 'salesforce_failed'], $this->sortedKeys($transports));
    }

    public function testBothMessagesAreRoutedToTheSalesforceTransport(): void
    {
        $routing = $this->messenger()['routing'] ?? null;

        self::assertIsArray($routing);
        self::assertSame('salesforce', $routing[SyncCustomerToSalesforce::class] ?? null);
        self::assertSame('salesforce', $routing[SyncOrderToSalesforce::class] ?? null);
        self::assertCount(2, $routing, 'Aucun autre message ne doit être routé par ce fichier.');
    }

    public function testTheDedicatedBusIsDeclaredAndTheDefaultBusIsLeftToSylius(): void
    {
        $messenger = $this->messenger();
        $buses = $messenger['buses'] ?? null;

        self::assertIsArray($buses);
        self::assertSame(['formation.salesforce.bus'], array_keys($buses), 'Seul le bus dédié est déclaré (pas de redéfinition de sylius.command_bus).');
        self::assertArrayNotHasKey('default_bus', $messenger);
    }

    public function testNoGlobalFailureTransportIsRedefined(): void
    {
        $messenger = $this->messenger();

        self::assertArrayNotHasKey('failure_transport', $messenger, 'Le transport d\'échec global appartient à Sylius.');
        self::assertSame(['buses', 'routing', 'transports'], $this->sortedKeys($messenger));
    }

    public function testTheTokenCachePoolIsDeclared(): void
    {
        $framework = $this->config()['framework'] ?? null;
        self::assertIsArray($framework);
        $cache = $framework['cache'] ?? null;
        self::assertIsArray($cache);
        $pools = $cache['pools'] ?? null;

        self::assertIsArray($pools);
        self::assertArrayHasKey('cache.salesforce_token', $pools);
    }

    /**
     * @return array<mixed>
     */
    private function config(): array
    {
        $path = dirname(__DIR__, 3) . '/config/packages/formation_m17_salesforce.yaml';
        self::assertFileExists($path);

        $config = Yaml::parseFile($path);
        self::assertIsArray($config);

        return $config;
    }

    /**
     * @return array<mixed>
     */
    private function messenger(): array
    {
        $framework = $this->config()['framework'] ?? null;
        self::assertIsArray($framework);
        $messenger = $framework['messenger'] ?? null;
        self::assertIsArray($messenger);

        return $messenger;
    }

    /**
     * @return array<mixed>
     */
    private function transport(string $name): array
    {
        $transports = $this->messenger()['transports'] ?? null;
        self::assertIsArray($transports);
        $transport = $transports[$name] ?? null;
        self::assertIsArray($transport, sprintf('Le transport « %s » doit être déclaré.', $name));

        return $transport;
    }

    /**
     * @param array<mixed> $array
     *
     * @return list<int|string>
     */
    private function sortedKeys(array $array): array
    {
        $keys = array_keys($array);
        sort($keys);

        return $keys;
    }
}
