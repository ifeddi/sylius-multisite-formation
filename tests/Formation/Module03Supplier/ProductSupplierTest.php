<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module03Supplier;

use App\Entity\Product\Product;
use App\Entity\Supplier\Supplier;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\JoinColumnMapping;
use Doctrine\ORM\Mapping\ManyToOneAssociationMapping;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use PHPUnit\Framework\TestCase;

/**
 * Formation S1-3 (ticket #12) : lien optionnel produit vers fournisseur, porté par l'entité Product surchargée.
 * Le mapping est lu depuis les attributs, sans base de données.
 */
final class ProductSupplierTest extends TestCase
{
    public function testTheSupplierIsNullByDefault(): void
    {
        self::assertNull((new Product())->getSupplier());
    }

    public function testTheSupplierCanBeSetAndRead(): void
    {
        $supplier = new Supplier();
        $product = new Product();

        $product->setSupplier($supplier);

        self::assertSame($supplier, $product->getSupplier());
    }

    public function testTheSupplierCanBeReplacedAndReset(): void
    {
        $first = new Supplier();
        $second = new Supplier();
        $product = new Product();

        $product->setSupplier($first);
        $product->setSupplier($second);
        self::assertSame($second, $product->getSupplier());

        $product->setSupplier(null);
        self::assertNull($product->getSupplier());
    }

    public function testSettingTheSupplierDoesNotTouchTheOrigin(): void
    {
        $product = new Product();
        $product->setOrigin('Italie');

        $product->setSupplier(new Supplier());
        $product->setSupplier(null);

        self::assertSame('Italie', $product->getOrigin());
    }

    public function testTheSupplierIsAManyToOneAssociationToTheSupplierEntity(): void
    {
        $mapping = $this->mapping();

        self::assertInstanceOf(ManyToOneAssociationMapping::class, $mapping);
        self::assertSame(Supplier::class, $mapping->targetEntity);
        self::assertNull($mapping->inversedBy, 'Le fournisseur ne connaît pas ses produits : relation à sens unique.');
    }

    public function testTheJoinColumnIsNullableAndSetsNullOnDelete(): void
    {
        $joinColumns = $this->mapping()->joinColumns;

        self::assertCount(1, $joinColumns);
        $joinColumn = $joinColumns[0];
        self::assertInstanceOf(JoinColumnMapping::class, $joinColumn);
        self::assertSame('supplier_id', $joinColumn->name);
        self::assertTrue($joinColumn->nullable, 'Un produit peut ne pas avoir de fournisseur.');
        self::assertSame('SET NULL', $joinColumn->onDelete, 'Supprimer un fournisseur ne doit pas supprimer ses produits.');
    }

    public function testNoOperationCascadesFromTheProductToItsSupplier(): void
    {
        $mapping = $this->mapping();

        self::assertSame([], $mapping->cascade, 'Aucune cascade : supprimer un produit ne doit jamais supprimer son fournisseur.');
        self::assertFalse($mapping->orphanRemoval);
    }

    private function mapping(): ManyToOneAssociationMapping
    {
        $metadata = new ClassMetadata(Product::class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        (new AttributeDriver([dirname(__DIR__, 3) . '/src/Entity/Product']))->loadMetadataForClass(Product::class, $metadata);

        self::assertTrue($metadata->hasAssociation('supplier'));
        $mapping = $metadata->getAssociationMapping('supplier');
        self::assertInstanceOf(ManyToOneAssociationMapping::class, $mapping);

        return $mapping;
    }
}
