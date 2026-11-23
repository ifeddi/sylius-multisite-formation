<?php

declare(strict_types=1);

namespace App\Formation\Module04Admin\Grid;

use App\Entity\Supplier\Supplier;
use Sylius\Bundle\GridBundle\Builder\Field\TwigField;
use Sylius\Bundle\GridBundle\Builder\Filter\EntityFilter;
use Sylius\Component\Grid\Attribute\AsGridMutator;
use Sylius\Component\Grid\Builder\GridBuilderInterface;
use Sylius\Component\Grid\Mutator\GridMutatorInterface;

/**
 * Formation S1-3 : ajoute la colonne et le filtre « Fournisseur » à la grille des produits de l'admin.
 *
 * Un mutateur (grid-bundle 1.16) complète la grille du cœur sans la copier.
 * La colonne n'est volontairement pas triable : un tri sur « supplier.name » ferait une jointure
 * interne et masquerait les produits sans fournisseur.
 */
#[AsGridMutator(grid: 'sylius_admin_product')]
final class ProductSupplierGridMutator implements GridMutatorInterface
{
    public function __invoke(GridBuilderInterface $gridBuilder): void
    {
        $gridBuilder
            ->addField(
                TwigField::create('supplier', 'admin/product/grid/field/supplier.html.twig')
                    ->setLabel('app.ui.supplier')
                    ->setPath('supplier'),
            )
            ->addFilter(
                EntityFilter::create('supplier', Supplier::class, fields: ['supplier.id'])
                    ->setLabel('app.ui.supplier')
                    ->addFormOption('choice_label', 'name'),
            )
        ;
    }
}
