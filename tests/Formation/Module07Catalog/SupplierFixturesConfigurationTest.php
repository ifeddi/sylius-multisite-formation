<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module07Catalog;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Formation S1-3 (ticket #12) : cohérence de la suite de fixtures « formation_multisite »
 * (config/packages/formation_m14_multisite_fixtures.yaml) pour les fournisseurs des produits.
 */
final class SupplierFixturesConfigurationTest extends TestCase
{
    private const WITHOUT_SUPPLIER = 'DARK_CHOCOLATE';

    public function testTheSuppliersAreLoadedBeforeTheEnrichmentThatLinksThem(): void
    {
        $names = array_keys($this->fixtures());

        $suppliers = array_search('catalog_suppliers', $names, true);
        $enrichment = array_search('catalog_enrichment', $names, true);
        $products = array_search('catalog_products', $names, true);

        self::assertIsInt($suppliers, 'catalog_suppliers doit être déclarée.');
        self::assertIsInt($enrichment, 'catalog_enrichment doit être déclarée.');
        self::assertIsInt($products);
        self::assertLessThan($enrichment, $suppliers, 'Sans fournisseurs en base, l\'enrichissement échoue.');
        self::assertLessThan($enrichment, $products, 'Les produits doivent exister avant leur enrichissement.');
    }

    public function testTheFixtureNamesStillTargetTheProjectFixtures(): void
    {
        self::assertSame('supplier', $this->fixture('catalog_suppliers')['name'] ?? null);
        self::assertSame('product_enrichment', $this->fixture('catalog_enrichment')['name'] ?? null);
    }

    public function testEverySupplierReferencedByAProductIsDefined(): void
    {
        $defined = $this->supplierCodes();

        foreach ($this->enrichedProducts() as $code => $data) {
            if (!array_key_exists('supplier', $data)) {
                continue;
            }

            self::assertIsString($data['supplier'], sprintf('Le fournisseur du produit %s doit être un code.', $code));
            self::assertContains($data['supplier'], $defined, sprintf('Le produit %s référence un fournisseur non défini.', $code));
        }
    }

    public function testExactlyNineteenProductsHaveASupplierAndDarkChocolateHasNone(): void
    {
        $products = $this->enrichedProducts();
        $linked = array_filter($products, static fn (array $data): bool => array_key_exists('supplier', $data));

        self::assertCount(20, $products);
        self::assertCount(19, $linked);
        self::assertArrayHasKey(self::WITHOUT_SUPPLIER, $products);
        self::assertArrayNotHasKey('supplier', $products[self::WITHOUT_SUPPLIER], 'Ce produit sert au cas « aucun fournisseur ».');
    }

    public function testEverySupplierCodeIsUniqueAndSuppliesAtLeastOneProduct(): void
    {
        $codes = $this->supplierCodes();

        self::assertSame($codes, array_values(array_unique($codes)), 'Un code fournisseur est déclaré deux fois.');

        $used = [];
        foreach ($this->enrichedProducts() as $data) {
            if (isset($data['supplier']) && is_string($data['supplier'])) {
                $used[$data['supplier']] = true;
            }
        }
        foreach ($codes as $code) {
            self::assertArrayHasKey($code, $used, sprintf('Le fournisseur %s ne fournit aucun produit.', $code));
        }
    }

    public function testADisabledSupplierSuppliesAtLeastOneProduct(): void
    {
        // Cas limite voulu : un fournisseur désactivé reste lié à ses produits et reste listé dans le formulaire.
        $options = $this->fixture('catalog_suppliers')['options'] ?? null;
        self::assertIsArray($options);
        $custom = $options['custom'] ?? null;
        self::assertIsArray($custom);

        $disabled = [];
        foreach ($custom as $supplier) {
            self::assertIsArray($supplier);
            if (false === ($supplier['enabled'] ?? true)) {
                $disabled[] = $supplier['code'] ?? null;
            }
        }

        self::assertNotSame([], $disabled);
        $linkedToADisabledSupplier = array_filter(
            $this->enrichedProducts(),
            static fn (array $data): bool => in_array($data['supplier'] ?? null, $disabled, true),
        );
        self::assertNotSame([], $linkedToADisabledSupplier);
    }

    public function testEveryEnrichedProductIsDeclaredInTheCatalog(): void
    {
        $options = $this->fixture('catalog_products')['options'] ?? null;
        self::assertIsArray($options);
        $custom = $options['custom'] ?? null;
        self::assertIsArray($custom);

        $catalog = [];
        foreach ($custom as $product) {
            self::assertIsArray($product);
            $catalog[] = $product['code'] ?? null;
        }

        foreach (array_keys($this->enrichedProducts()) as $code) {
            self::assertContains($code, $catalog, sprintf('Le produit %s n\'est pas créé par catalog_products.', $code));
        }
    }

    /**
     * @return list<string>
     */
    private function supplierCodes(): array
    {
        $options = $this->fixture('catalog_suppliers')['options'] ?? null;
        self::assertIsArray($options);
        $custom = $options['custom'] ?? null;
        self::assertIsArray($custom);

        $codes = [];
        foreach ($custom as $supplier) {
            self::assertIsArray($supplier);
            self::assertIsString($supplier['code'] ?? null);
            $codes[] = $supplier['code'];
        }

        return $codes;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function enrichedProducts(): array
    {
        $options = $this->fixture('catalog_enrichment')['options'] ?? null;
        self::assertIsArray($options);
        $products = $options['products'] ?? null;
        self::assertIsArray($products);

        $result = [];
        foreach ($products as $code => $data) {
            self::assertIsArray($data);
            $result[(string) $code] = $data;
        }

        return $result;
    }

    /**
     * @return array<mixed>
     */
    private function fixture(string $name): array
    {
        $fixture = $this->fixtures()[$name] ?? null;
        self::assertIsArray($fixture, sprintf('La fixture « %s » doit exister.', $name));

        return $fixture;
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
