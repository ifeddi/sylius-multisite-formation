<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module07Catalog;

use App\Entity\Product\Product;
use App\Entity\Product\ProductTranslation;
use App\Entity\Supplier\Supplier;
use App\Formation\Module07Catalog\Fixture\ProductEnrichmentFixture;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * Formation S1-3 (ticket #12) : la fixture « product_enrichment » rattache les produits à leur fournisseur
 * (option « supplier » = code du fournisseur). Doubles pour l'EntityManager : aucune base de données.
 */
final class ProductEnrichmentFixtureTest extends TestCase
{
    private const NAMES = ['en_US' => 'Espresso Beans', 'fr_FR' => 'Café en grains espresso'];

    public function testTheProductIsLinkedToTheSupplierFoundByCode(): void
    {
        $product = $this->product('ESPRESSO_BEANS');
        $supplier = $this->supplier('maison_aurore');

        $this->load(
            ['ESPRESSO_BEANS' => ['origin' => 'Italie', 'supplier' => 'maison_aurore', 'names' => self::NAMES]],
            ['ESPRESSO_BEANS' => $product],
            ['maison_aurore' => $supplier],
        );

        self::assertSame($supplier, $product->getSupplier());
    }

    public function testTheSupplierIsLookedUpByItsCodeAndNotByItsName(): void
    {
        $product = $this->product('ESPRESSO_BEANS');
        $supplierRepository = $this->createMock(EntityRepository::class);
        $supplierRepository->expects(self::once())->method('findOneBy')->with(['code' => 'maison_aurore'])->willReturn($this->supplier('maison_aurore'));

        $this->load(
            ['ESPRESSO_BEANS' => ['origin' => 'Italie', 'supplier' => 'maison_aurore', 'names' => self::NAMES]],
            ['ESPRESSO_BEANS' => $product],
            [],
            $supplierRepository,
        );

        self::assertNotNull($product->getSupplier());
    }

    public function testAProductWithoutSupplierKeyHasNoSupplierAndNoLookupIsDone(): void
    {
        $product = $this->product('DARK_CHOCOLATE');
        $supplierRepository = $this->createMock(EntityRepository::class);
        $supplierRepository->expects(self::never())->method('findOneBy');

        $this->load(
            ['DARK_CHOCOLATE' => ['origin' => 'Belgique', 'names' => self::NAMES]],
            ['DARK_CHOCOLATE' => $product],
            ['maison_aurore' => $this->supplier('maison_aurore')],
            $supplierRepository,
        );

        self::assertNull($product->getSupplier());
        self::assertSame('Belgique', $product->getOrigin(), 'L\'origine est quand même renseignée.');
    }

    public function testEachProductGetsItsOwnSupplier(): void
    {
        $espresso = $this->product('ESPRESSO_BEANS');
        $tea = $this->product('GREEN_TEA');
        $chocolate = $this->product('DARK_CHOCOLATE');
        $roaster = $this->supplier('maison_aurore');
        $teaHouse = $this->supplier('jardins_de_the');

        $this->load(
            [
                'ESPRESSO_BEANS' => ['origin' => 'Italie', 'supplier' => 'maison_aurore', 'names' => self::NAMES],
                'GREEN_TEA' => ['origin' => 'Japon', 'supplier' => 'jardins_de_the', 'names' => self::NAMES],
                'DARK_CHOCOLATE' => ['origin' => 'Belgique', 'names' => self::NAMES],
            ],
            ['ESPRESSO_BEANS' => $espresso, 'GREEN_TEA' => $tea, 'DARK_CHOCOLATE' => $chocolate],
            ['maison_aurore' => $roaster, 'jardins_de_the' => $teaHouse],
        );

        self::assertSame($roaster, $espresso->getSupplier());
        self::assertSame($teaHouse, $tea->getSupplier());
        self::assertNull($chocolate->getSupplier());
    }

    public function testADisabledSupplierIsLinkedLikeAnyOther(): void
    {
        $product = $this->product('SPARKLING_WATER');
        $supplier = $this->supplier('source_claire');
        $supplier->setEnabled(false);

        $this->load(
            ['SPARKLING_WATER' => ['origin' => 'France', 'supplier' => 'source_claire', 'names' => self::NAMES]],
            ['SPARKLING_WATER' => $product],
            ['source_claire' => $supplier],
        );

        self::assertSame($supplier, $product->getSupplier());
    }

    public function testAnUnknownSupplierFailsWithAClearMessage(): void
    {
        $product = $this->product('ESPRESSO_BEANS');

        try {
            $this->load(
                ['ESPRESSO_BEANS' => ['origin' => 'Italie', 'supplier' => 'fournisseur_fantome', 'names' => self::NAMES]],
                ['ESPRESSO_BEANS' => $product],
                ['maison_aurore' => $this->supplier('maison_aurore')],
            );
            self::fail('Une RuntimeException était attendue.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('fournisseur_fantome', $exception->getMessage());
            self::assertStringContainsString('ESPRESSO_BEANS', $exception->getMessage());
            self::assertStringContainsString('supplier', $exception->getMessage(), 'Le message nomme la fixture à placer avant.');
        }

        self::assertNull($product->getSupplier());
    }

    public function testNothingIsFlushedNorClearedWhenASupplierIsUnknown(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturnCallback(fn (string $class): EntityRepository => match ($class) {
            Product::class => $this->repository(['ESPRESSO_BEANS' => $this->product('ESPRESSO_BEANS')]),
            Supplier::class => $this->repository([]),
            default => self::fail('Dépôt inattendu : ' . $class),
        });
        $entityManager->expects(self::never())->method('flush');
        $entityManager->expects(self::never())->method('clear');

        $this->expectException(\RuntimeException::class);

        (new ProductEnrichmentFixture($entityManager))->load([
            'products' => ['ESPRESSO_BEANS' => ['origin' => 'Italie', 'supplier' => 'inconnu', 'names' => self::NAMES]],
        ]);
    }

    public function testAnUnknownProductStillFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Produit "GHOST" introuvable');

        $this->load(
            ['GHOST' => ['origin' => 'Italie', 'supplier' => 'maison_aurore', 'names' => self::NAMES]],
            [],
            ['maison_aurore' => $this->supplier('maison_aurore')],
        );
    }

    public function testOriginAndTranslationsAreStillAppliedWithASupplier(): void
    {
        $product = $this->product('ESPRESSO_BEANS');

        $this->load(
            ['ESPRESSO_BEANS' => ['origin' => 'Italie', 'supplier' => 'maison_aurore', 'names' => self::NAMES]],
            ['ESPRESSO_BEANS' => $product],
            ['maison_aurore' => $this->supplier('maison_aurore')],
        );

        self::assertSame('Italie', $product->getOrigin());
        self::assertSame('Café en grains espresso', $product->getTranslation('fr_FR')->getName());
        self::assertSame('cafe-en-grains-espresso', $product->getTranslation('fr_FR')->getSlug());
        self::assertSame('Espresso Beans', $product->getTranslation('en_US')->getName());
    }

    public function testTheEntityManagerIsFlushedOnceThenClearedOnce(): void
    {
        $calls = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturnCallback(fn (string $class): EntityRepository => match ($class) {
            Product::class => $this->repository(['ESPRESSO_BEANS' => $this->product('ESPRESSO_BEANS')]),
            default => $this->repository(['maison_aurore' => $this->supplier('maison_aurore')]),
        });
        $entityManager->method('flush')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'flush';
        });
        $entityManager->method('clear')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'clear';
        });

        (new ProductEnrichmentFixture($entityManager))->load([
            'products' => ['ESPRESSO_BEANS' => ['origin' => 'Italie', 'supplier' => 'maison_aurore', 'names' => self::NAMES]],
        ]);

        self::assertSame(['flush', 'clear'], $calls, 'Le lien doit être enregistré avant de détacher les entités.');
    }

    public function testLoadingTwiceKeepsTheSameSupplier(): void
    {
        $product = $this->product('ESPRESSO_BEANS');
        $supplier = $this->supplier('maison_aurore');
        $options = ['ESPRESSO_BEANS' => ['origin' => 'Italie', 'supplier' => 'maison_aurore', 'names' => self::NAMES]];

        $this->load($options, ['ESPRESSO_BEANS' => $product], ['maison_aurore' => $supplier]);
        $this->load($options, ['ESPRESSO_BEANS' => $product], ['maison_aurore' => $supplier]);

        self::assertSame($supplier, $product->getSupplier());
    }

    public function testNoProductsMeansNothingToDo(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($this->repository([]));
        $entityManager->expects(self::once())->method('flush');

        (new ProductEnrichmentFixture($entityManager))->load([]);
    }

    public function testItIsRegisteredUnderTheNameUsedByTheFixtureSuites(): void
    {
        self::assertSame('product_enrichment', (new ProductEnrichmentFixture($this->createStub(EntityManagerInterface::class)))->getName());
    }

    public function testTheSupplierOptionIsOptionalInTheConfiguration(): void
    {
        $processed = $this->process(['products' => [
            'GREEN_TEA' => ['origin' => 'Japon', 'supplier' => 'jardins_de_the', 'names' => ['en_US' => 'Green Tea']],
            'DARK_CHOCOLATE' => ['origin' => 'Belgique', 'names' => ['en_US' => 'Dark Chocolate']],
        ]]);

        self::assertSame('jardins_de_the', $processed['products']['GREEN_TEA']['supplier'] ?? null);
        self::assertArrayNotHasKey('supplier', $processed['products']['DARK_CHOCOLATE']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptySuppliers(): iterable
    {
        yield 'chaîne vide' => [''];
        yield 'null' => ['null'];
    }

    #[DataProvider('emptySuppliers')]
    public function testAnEmptySupplierOptionIsRefused(string $kind): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['products' => [
            'GREEN_TEA' => ['origin' => 'Japon', 'supplier' => 'null' === $kind ? null : '', 'names' => ['en_US' => 'Green Tea']],
        ]]);
    }

    public function testTheOriginIsStillRequired(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['products' => ['GREEN_TEA' => ['supplier' => 'jardins_de_the', 'names' => ['en_US' => 'Green Tea']]]]);
    }

    public function testAnUnknownOptionIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['products' => ['GREEN_TEA' => ['origin' => 'Japon', 'fournisseur' => 'jardins_de_the', 'names' => ['en_US' => 'Green Tea']]]]);
    }

    /**
     * @param array<string, array{origin: string, supplier?: string, names: array<string, string>}> $products
     * @param array<string, Product>                                                                $knownProducts
     * @param array<string, Supplier>                                                               $knownSuppliers
     * @param EntityRepository<object>|null                                                         $supplierRepository
     */
    private function load(array $products, array $knownProducts, array $knownSuppliers, ?EntityRepository $supplierRepository = null): void
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturnCallback(
            fn (string $class): EntityRepository => match ($class) {
                Product::class => $this->repository($knownProducts),
                Supplier::class => $supplierRepository ?? $this->repository($knownSuppliers),
                default => self::fail('Dépôt inattendu : ' . $class),
            },
        );

        (new ProductEnrichmentFixture($entityManager))->load(['products' => $products]);
    }

    /**
     * @param array<string, object> $entitiesByCode
     *
     * @return EntityRepository<object>
     */
    private function repository(array $entitiesByCode): EntityRepository
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturnCallback(
            static function (array $criteria) use ($entitiesByCode): ?object {
                $code = $criteria['code'] ?? null;

                return is_string($code) ? ($entitiesByCode[$code] ?? null) : null;
            },
        );

        return $repository;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{products: array<string, array<string, mixed>>}
     */
    private function process(array $options): array
    {
        $fixture = new ProductEnrichmentFixture($this->createStub(EntityManagerInterface::class));

        /** @var array{products: array<string, array<string, mixed>>} $processed */
        $processed = (new Processor())->process($fixture->getConfigTreeBuilder()->buildTree(), [$options]);

        return $processed;
    }

    private function product(string $code): Product
    {
        $product = new Product();
        $product->setCode($code);
        $product->setCurrentLocale('en_US');
        $product->setFallbackLocale('en_US');

        // La fixture « product » du cœur crée une traduction par langue avant l'enrichissement.
        foreach (['en_US', 'fr_FR', 'de_DE'] as $locale) {
            $translation = new ProductTranslation();
            $translation->setLocale($locale);
            $product->addTranslation($translation);
        }

        return $product;
    }

    private function supplier(string $code): Supplier
    {
        $supplier = new Supplier();
        $supplier->setCode($code);
        $supplier->setName($code);

        return $supplier;
    }
}
