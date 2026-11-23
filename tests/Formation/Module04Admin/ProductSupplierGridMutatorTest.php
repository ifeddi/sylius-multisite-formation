<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module04Admin;

use App\Entity\Product\Product;
use App\Entity\Supplier\Supplier;
use App\Formation\Module04Admin\Grid\ProductSupplierGridMutator;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Grid\Attribute\AsGridMutator;
use Sylius\Component\Grid\Builder\GridBuilder;
use Sylius\Component\Grid\Builder\GridBuilderInterface;
use Sylius\Component\Grid\Mutator\GridMutatorInterface;

/**
 * Formation S1-3 (ticket #12) : colonne et filtre « Fournisseur » ajoutés à la grille des produits de l'administration.
 * Le mutateur est appliqué à un vrai constructeur de grille (sans noyau ni base) et on lit la définition obtenue.
 */
final class ProductSupplierGridMutatorTest extends TestCase
{
    private const GRID = 'sylius_admin_product';

    public function testItIsRegisteredOnTheAdminProductGridOnly(): void
    {
        $attributes = (new \ReflectionClass(ProductSupplierGridMutator::class))->getAttributes(AsGridMutator::class);

        self::assertCount(1, $attributes);
        self::assertSame(['grid' => self::GRID], $attributes[0]->getArguments());
        self::assertInstanceOf(GridMutatorInterface::class, new ProductSupplierGridMutator());
    }

    public function testItAddsTheSupplierColumnRenderedByTheTwigTemplate(): void
    {
        $field = $this->field();

        self::assertSame('twig', $field['type'] ?? null);
        self::assertSame('supplier', $field['path'] ?? null);
        self::assertSame('app.ui.supplier', $field['label'] ?? null);
        self::assertIsArray($field['options'] ?? null);
        self::assertSame('admin/product/grid/field/supplier.html.twig', $field['options']['template'] ?? null);
        self::assertFileExists(dirname(__DIR__, 3) . '/templates/admin/product/grid/field/supplier.html.twig');
    }

    public function testTheColumnIsNotSortable(): void
    {
        // Trier sur supplier.name ferait une jointure interne et masquerait les produits sans fournisseur.
        $field = $this->field();

        self::assertEmpty($field['sortable'] ?? null);
        self::assertIsArray($field['options'] ?? null);
        self::assertArrayNotHasKey('sortable', $field['options']);
    }

    public function testItAddsAnEntityFilterOnTheSupplierIdentifier(): void
    {
        $filter = $this->filter();

        self::assertSame('entity', $filter['type'] ?? null);
        self::assertSame('app.ui.supplier', $filter['label'] ?? null);
        self::assertIsArray($filter['options'] ?? null);
        self::assertSame(['supplier.id'], $filter['options']['fields'] ?? null);
        self::assertIsArray($filter['form_options'] ?? null);
        self::assertSame(Supplier::class, $filter['form_options']['class'] ?? null);
        self::assertSame('name', $filter['form_options']['choice_label'] ?? null);
    }

    public function testTheFilterListsAllSuppliersOneAtATime(): void
    {
        $formOptions = $this->filter()['form_options'] ?? null;

        self::assertIsArray($formOptions);
        self::assertArrayNotHasKey('query_builder', $formOptions);
        self::assertArrayNotHasKey('multiple', $formOptions, 'Un seul fournisseur à la fois.');
    }

    public function testItLeavesTheRestOfTheGridUntouched(): void
    {
        $definition = $this->definition();

        self::assertIsArray($definition['fields'] ?? null);
        self::assertIsArray($definition['filters'] ?? null);
        self::assertSame(['supplier'], array_keys($definition['fields']));
        self::assertSame(['supplier'], array_keys($definition['filters']));
        self::assertSame([], $definition['removals'] ?? null);
        self::assertArrayNotHasKey('sorting', $definition);
        self::assertArrayNotHasKey('actions', $definition);
        self::assertArrayNotHasKey('extends', $definition);
    }

    public function testApplyingTheMutatorTwiceDoesNotDuplicateTheColumnOrTheFilter(): void
    {
        $builder = $this->builder();
        (new ProductSupplierGridMutator())($builder);
        (new ProductSupplierGridMutator())($builder);

        self::assertEquals($this->definition(), $builder->toArray());
    }

    /**
     * @return array<string, mixed>
     */
    private function field(): array
    {
        $fields = $this->definition()['fields'] ?? null;
        self::assertIsArray($fields);
        $field = $fields['supplier'] ?? null;
        self::assertIsArray($field);

        return $field;
    }

    /**
     * @return array<string, mixed>
     */
    private function filter(): array
    {
        $filters = $this->definition()['filters'] ?? null;
        self::assertIsArray($filters);
        $filter = $filters['supplier'] ?? null;
        self::assertIsArray($filter);

        return $filter;
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        $builder = $this->builder();
        (new ProductSupplierGridMutator())($builder);

        return $builder->toArray();
    }

    private function builder(): GridBuilderInterface
    {
        return GridBuilder::create(self::GRID, Product::class);
    }
}
