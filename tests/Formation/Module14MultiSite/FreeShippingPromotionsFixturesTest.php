<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module14MultiSite;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Formation S1-6 (ticket #15) : promotions « livraison offerte » de la suite de fixtures « formation_multisite »
 * (config/packages/formation_m14_multisite_fixtures.yaml), une par site, chacune dans la devise de son channel.
 */
final class FreeShippingPromotionsFixturesTest extends TestCase
{
    private const FREE_SHIPPING_ACTION = 'shipping_percentage_discount';

    /**
     * @return iterable<string, array{string, string, float, string}>
     */
    public static function sites(): iterable
    {
        yield 'HQ' => ['HQ', 'free_shipping_hq', 75.0, 'EUR'];
        yield 'France' => ['SITE_FR', 'free_shipping_fr', 60.0, 'EUR'];
        yield 'Allemagne' => ['SITE_DE', 'free_shipping_de', 80.0, 'EUR'];
        yield 'États-Unis' => ['SITE_US', 'free_shipping_us', 75.0, 'USD'];
    }

    #[DataProvider('sites')]
    public function testEachSiteHasItsOwnFreeShippingPromotionAboveItsThreshold(string $channel, string $code, float $threshold, string $currency): void
    {
        $promotion = $this->promotion($code);

        self::assertSame($code, $promotion['code'] ?? null);
        self::assertSame([$channel], $promotion['channels'] ?? null, 'La promotion doit viser ce seul channel.');
        self::assertNotTrue($promotion['coupon_based'] ?? false, 'La livraison offerte ne doit pas exiger de coupon.');
        self::assertArrayNotHasKey('coupons', $promotion);

        $rules = $promotion['rules'] ?? null;
        self::assertIsArray($rules);
        self::assertCount(1, $rules, 'Une seule règle attendue : le seuil du panier.');
        $rule = $rules[0] ?? null;
        self::assertIsArray($rule);
        self::assertSame('item_total', $rule['type'] ?? null);
        // Configuration par channel : un autre code de channel ferait appliquer un seuil étranger (autre devise)
        self::assertSame([$channel => ['amount' => $threshold]], $rule['configuration'] ?? null);

        $actions = $promotion['actions'] ?? null;
        self::assertIsArray($actions);
        self::assertCount(1, $actions);
        $action = $actions[0] ?? null;
        self::assertIsArray($action);
        self::assertSame(self::FREE_SHIPPING_ACTION, $action['type'] ?? null);
        $configuration = $action['configuration'] ?? null;
        self::assertIsArray($configuration);
        self::assertSame(100, $configuration['percentage'] ?? null, 'Livraison offerte : 100 % de remise sur les frais de port.');
    }

    #[DataProvider('sites')]
    public function testThePromotionChannelExistsWithTheExpectedBaseCurrency(string $channel, string $code, float $threshold, string $currency): void
    {
        // Un code de channel inconnu ne fait pas échouer le chargement : la promotion serait silencieusement inactive
        $definition = $this->channel($channel);

        self::assertSame($currency, $definition['base_currency'] ?? null);
        self::assertSame(true, $definition['enabled'] ?? true);
    }

    #[DataProvider('sites')]
    public function testEachSiteHasExactlyOneFreeShippingPromotion(string $channel): void
    {
        $matching = array_filter(
            $this->promotions(),
            fn (array $promotion): bool => in_array($channel, $this->arrayValue($promotion, 'channels'), true) &&
                $this->hasFreeShippingAction($promotion),
        );

        self::assertCount(1, $matching, sprintf('Le channel %s doit avoir exactement une promotion de livraison offerte.', $channel));
    }

    public function testEveryCartPromotionIsExplicitlyNotExclusive(): void
    {
        // Sans valeur, PromotionExampleFactory tire « exclusive » au hasard (faker->boolean(25)) à chaque chargement
        $promotions = $this->promotions();
        self::assertNotSame([], $promotions);

        foreach ($promotions as $key => $promotion) {
            self::assertArrayHasKey('exclusive', $promotion, sprintf('La promotion %s doit fixer « exclusive ».', $key));
            self::assertFalse($promotion['exclusive'], sprintf('La promotion %s doit être non exclusive.', $key));
        }
    }

    public function testTheGermanThresholdIsAboveTheFrenchOne(): void
    {
        // Condition du 3e scénario de features/Formation/ticket-15.feature (panier de 70 EUR)
        self::assertGreaterThan($this->threshold('free_shipping_fr', 'SITE_FR'), $this->threshold('free_shipping_de', 'SITE_DE'));
    }

    private function threshold(string $code, string $channel): float
    {
        $rules = $this->promotion($code)['rules'] ?? null;
        self::assertIsArray($rules);
        $rule = $rules[0] ?? null;
        self::assertIsArray($rule);
        $configuration = $rule['configuration'] ?? null;
        self::assertIsArray($configuration);
        $channelConfiguration = $configuration[$channel] ?? null;
        self::assertIsArray($channelConfiguration);
        $amount = $channelConfiguration['amount'] ?? null;
        self::assertTrue(is_int($amount) || is_float($amount));

        return (float) $amount;
    }

    /**
     * @param array<mixed> $promotion
     */
    private function hasFreeShippingAction(array $promotion): bool
    {
        foreach ($this->arrayValue($promotion, 'actions') as $action) {
            if (is_array($action) && self::FREE_SHIPPING_ACTION === ($action['type'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function arrayValue(array $data, string $key): array
    {
        $value = $data[$key] ?? [];

        return is_array($value) ? $value : [];
    }

    /**
     * @return array<mixed>
     */
    private function promotion(string $code): array
    {
        $promotion = $this->promotions()[$code] ?? null;
        self::assertIsArray($promotion, sprintf('La promotion « %s » doit être déclarée.', $code));

        return $promotion;
    }

    /**
     * @return array<mixed>
     */
    private function channel(string $code): array
    {
        $found = [];
        foreach ($this->custom('channel') as $channel) {
            self::assertIsArray($channel);
            if (($channel['code'] ?? null) === $code) {
                $found[] = $channel;
            }
        }

        self::assertCount(1, $found, sprintf('Le channel %s doit être déclaré une fois dans le bloc « channel ».', $code));

        return $found[0];
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function promotions(): array
    {
        $promotions = [];
        foreach ($this->custom('promotion') as $key => $promotion) {
            self::assertIsArray($promotion);
            $promotions[(string) $key] = $promotion;
        }

        return $promotions;
    }

    /**
     * @return array<mixed>
     */
    private function custom(string $fixtureName): array
    {
        $fixture = $this->fixtures()[$fixtureName] ?? null;
        self::assertIsArray($fixture, sprintf('La fixture « %s » doit exister.', $fixtureName));
        $options = $fixture['options'] ?? null;
        self::assertIsArray($options);
        $custom = $options['custom'] ?? null;
        self::assertIsArray($custom);

        return $custom;
    }

    /**
     * @return array<mixed>
     */
    private function fixtures(): array
    {
        $path = dirname(__DIR__, 3) . '/config/packages/formation_m14_multisite_fixtures.yaml';
        self::assertFileExists($path);

        $parsed = Yaml::parseFile($path);
        self::assertIsArray($parsed);
        $config = $parsed['sylius_fixtures'] ?? null;
        self::assertIsArray($config);
        $suites = $config['suites'] ?? null;
        self::assertIsArray($suites);
        $suite = $suites['formation_multisite'] ?? null;
        self::assertIsArray($suite);
        $fixtures = $suite['fixtures'] ?? null;
        self::assertIsArray($fixtures);

        return $fixtures;
    }
}
