<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module04Admin;

use App\Entity\Supplier\Supplier;
use App\Formation\Module04Admin\Form\Extension\ProductSupplierTypeExtension;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\ProductBundle\Form\Type\ProductType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Formation S1-3 (ticket #12) : le champ « supplier » ajouté au formulaire produit de l'administration.
 * Le constructeur de formulaire est un double : on vérifie ce que l'extension déclare, sans base ni noyau.
 */
final class ProductSupplierTypeExtensionTest extends TestCase
{
    public function testItExtendsOnlyTheProductForm(): void
    {
        self::assertSame([ProductType::class], [...ProductSupplierTypeExtension::getExtendedTypes()]);
    }

    public function testItAddsExactlyOneFieldNamedSupplier(): void
    {
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->expects(self::once())->method('add')->with('supplier', EntityType::class, self::anything());

        (new ProductSupplierTypeExtension())->buildForm($builder, []);
    }

    public function testTheFieldIsAnOptionalChoiceAmongSuppliers(): void
    {
        $options = $this->fieldOptions();

        self::assertSame(Supplier::class, $options['class'] ?? null);
        self::assertSame('name', $options['choice_label'] ?? null);
        self::assertFalse($options['required'] ?? null, 'Un produit peut ne pas avoir de fournisseur.');
    }

    public function testTheEmptyChoiceAndTheLabelAreTranslationKeys(): void
    {
        $options = $this->fieldOptions();

        self::assertSame('app.ui.no_supplier', $options['placeholder'] ?? null);
        self::assertSame('app.ui.supplier', $options['label'] ?? null);
    }

    public function testEverySupplierIsListedIncludingDisabledOnes(): void
    {
        $options = $this->fieldOptions();

        // Un query_builder (par exemple « enabled = true ») ferait disparaître un fournisseur désactivé
        // de la liste : enregistrer un produit qui lui est lié effacerait alors silencieusement le lien.
        self::assertArrayNotHasKey('query_builder', $options);
        self::assertArrayNotHasKey('choices', $options);
        self::assertArrayNotHasKey('choice_filter', $options);
    }

    public function testTheFieldIsNotMultipleAndNotExpanded(): void
    {
        $options = $this->fieldOptions();

        self::assertArrayNotHasKey('multiple', $options);
        self::assertArrayNotHasKey('expanded', $options);
    }

    public function testBuildingTheFormTwiceGivesTheSameField(): void
    {
        self::assertSame($this->fieldOptions(), $this->fieldOptions());
    }

    /**
     * @return array<string, mixed>
     */
    private function fieldOptions(): array
    {
        $captured = null;
        $builder = $this->createStub(FormBuilderInterface::class);
        $builder->method('add')->willReturnCallback(
            static function (string $name, ?string $type, array $options) use (&$captured, $builder): FormBuilderInterface {
                $captured = ['name' => $name, 'type' => $type, 'options' => $options];

                return $builder;
            },
        );

        (new ProductSupplierTypeExtension())->buildForm($builder, []);

        self::assertIsArray($captured);
        self::assertSame('supplier', $captured['name']);
        self::assertSame(EntityType::class, $captured['type']);

        /** @var array<string, mixed> $options */
        $options = $captured['options'];

        return $options;
    }
}
