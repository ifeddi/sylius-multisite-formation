<?php

declare(strict_types=1);

namespace App\Tests\Formation\Behat;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MultisiteDatasetReaderTest extends TestCase
{
    private const DATASET = <<<'YAML'
        sylius_fixtures:
            suites:
                formation_multisite:
                    fixtures:
                        geographical:
                            options:
                                zones:
                                    EU: { name: 'Union européenne', countries: ['FR', 'DE'] }
                        channel:
                            options:
                                custom:
                                    site_fr:
                                        name: 'Site France'
                                        code: 'SITE_FR'
                                        default_locale: 'fr_FR'
                                        locales: ['fr_FR']
                                        base_currency: 'EUR'
                                        currencies: ['EUR']
                                        default_tax_zone: 'EU'
                                        shop_billing_data: { country_code: 'FR' }
                                    site_de:
                                        name: 'Site Deutschland'
                                        code: 'SITE_DE'
                                        default_locale: 'de_DE'
                                        locales: ['de_DE']
                                        base_currency: 'EUR'
                                        currencies: ['EUR']
                                        default_tax_zone: 'EU'
                                        enabled: false
                        cart_promotions:
                            name: promotion
                            options:
                                custom:
                                    welcome:
                                        code: 'welcome'
                                        channels: ['SITE_FR', 'SITE_DE']
                                        actions: [{ type: 'order_percentage_discount', configuration: { percentage: 10 } }]
                                    free_shipping_fr:
                                        code: 'free_shipping_fr'
                                        channels: ['SITE_FR']
                                        rules: [{ type: 'item_total', configuration: { SITE_FR: { amount: 60.00 } } }]
                                        actions: [{ type: 'shipping_percentage_discount', configuration: { percentage: 100 } }]
                                    free_shipping_de:
                                        code: 'free_shipping_de'
                                        channels: ['SITE_DE']
                                        actions: [{ type: 'shipping_percentage_discount', configuration: { percentage: 100 } }]
                                    free_shipping_de_bis:
                                        code: 'free_shipping_de_bis'
                                        channels: ['SITE_DE']
                                        actions: [{ type: 'shipping_percentage_discount', configuration: { percentage: 50 } }]
        YAML;

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testItReadsAChannelByItsCode(): void
    {
        self::assertSame([
            'code' => 'SITE_FR',
            'name' => 'Site France',
            'base_currency' => 'EUR',
            'default_locale' => 'fr_FR',
            'locales' => ['fr_FR'],
            'currencies' => ['EUR'],
            'default_tax_zone' => 'EU',
            'enabled' => true,
            'country_code' => 'FR',
        ], $this->reader()->channel('SITE_FR'));
    }

    public function testAChannelWithoutBillingDataHasNoCountryAndKeepsItsEnabledFlag(): void
    {
        $channel = $this->reader()->channel('SITE_DE');

        self::assertNull($channel['country_code']);
        self::assertFalse($channel['enabled']);
    }

    public function testAnUnknownChannelCodeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SITE_XX');

        $this->reader()->channel('SITE_XX');
    }

    public function testTheChannelCodeIsCaseSensitive(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->reader()->channel('site_fr');
    }

    public function testAChannelWithoutBaseCurrencyIsRejected(): void
    {
        $reader = $this->reader(<<<'YAML'
            sylius_fixtures:
                suites:
                    formation_multisite:
                        fixtures:
                            channel:
                                options:
                                    custom:
                                        site_fr: { name: 'Site France', code: 'SITE_FR', default_locale: 'fr_FR', locales: ['fr_FR'], currencies: ['EUR'], default_tax_zone: 'EU' }
            YAML);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('base_currency');

        $reader->channel('SITE_FR');
    }

    public function testItReadsACountryZone(): void
    {
        self::assertSame(
            ['code' => 'EU', 'name' => 'Union européenne', 'countries' => ['FR', 'DE']],
            $this->reader()->zone('EU'),
        );
    }

    public function testAnUnknownZoneIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->reader()->zone('US');
    }

    public function testItReturnsTheRawOptionsOfTheOnlyFreeShippingPromotionOfTheChannel(): void
    {
        // Promotion trouvée par sa fixture de nom « promotion » (clé cart_promotions) ; « welcome » n'est pas une livraison offerte
        $options = $this->reader()->freeShippingPromotionFor('SITE_FR');

        self::assertSame('free_shipping_fr', $options['code']);
        // Montant tel qu'écrit dans le YAML : la normalisation (× 100) revient à la fabrique de fixtures de Sylius
        self::assertSame([['type' => 'item_total', 'configuration' => ['SITE_FR' => ['amount' => 60.0]]]], $options['rules']);
    }

    public function testSeveralFreeShippingPromotionsForTheChannelAreRejected(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('free_shipping_de, free_shipping_de_bis');

        $this->reader()->freeShippingPromotionFor('SITE_DE');
    }

    #[DataProvider('channelsWithoutFreeShipping')]
    public function testAChannelWithoutFreeShippingPromotionIsRejected(string $channelCode): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Aucune promotion');

        $this->reader()->freeShippingPromotionFor($channelCode);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function channelsWithoutFreeShipping(): iterable
    {
        yield 'channel inconnu' => ['SITE_XX'];
        yield 'code vide' => [''];
    }

    public function testAMissingFileIsReportedClearly(): void
    {
        $reader = new MultisiteDatasetReader(sys_get_temp_dir() . '/formation-missing-' . uniqid() . '.yaml');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('introuvable');

        $reader->channel('SITE_FR');
    }

    public function testAFileWithoutTheSuiteIsRejected(): void
    {
        $reader = $this->reader("sylius_fixtures:\n    suites:\n        other_suite: { fixtures: {} }\n");

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('formation_multisite');

        $reader->channel('SITE_FR');
    }

    public function testTheProjectDatasetDefinesTheFreeShippingPromotionsOfTheTicket(): void
    {
        $reader = MultisiteDatasetReader::forProjectDir(dirname(__DIR__, 3));

        foreach (['HQ' => 'free_shipping_hq', 'SITE_FR' => 'free_shipping_fr', 'SITE_DE' => 'free_shipping_de', 'SITE_US' => 'free_shipping_us'] as $channel => $code) {
            self::assertSame($code, $reader->freeShippingPromotionFor($channel)['code'] ?? null);
            // La zone fiscale par défaut doit exister dans le bloc « geographical » et contenir le pays de facturation du site
            $definition = $reader->channel($channel);
            $zone = $reader->zone($definition['default_tax_zone']);
            if (null !== $definition['country_code']) {
                self::assertContains($definition['country_code'], $zone['countries'], sprintf('La zone %s doit contenir le pays du channel %s.', $zone['code'], $channel));
            }
        }

        foreach (['SITE_FR' => 'FR', 'SITE_DE' => 'DE', 'SITE_US' => 'US'] as $channel => $country) {
            self::assertSame($country, $reader->channel($channel)['country_code']);
        }
    }

    private function reader(string $yaml = self::DATASET): MultisiteDatasetReader
    {
        $file = tempnam(sys_get_temp_dir(), 'formation-dataset-');
        self::assertIsString($file);
        $this->files[] = $file;
        file_put_contents($file, $yaml);

        return new MultisiteDatasetReader($file);
    }
}
