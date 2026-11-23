<?php

declare(strict_types=1);

namespace App\Formation\Module04Admin\Form\Extension;

use App\Entity\Supplier\Supplier;
use Sylius\Bundle\ProductBundle\Form\Type\ProductType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Formation S1-3 : ajoute le champ « supplier » au formulaire produit (admin).
 *
 * La liste propose tous les fournisseurs, y compris les fournisseurs désactivés : sinon enregistrer
 * un produit lié à un fournisseur désactivé effacerait son lien.
 */
final class ProductSupplierTypeExtension extends AbstractTypeExtension
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('supplier', EntityType::class, [
            'class' => Supplier::class,
            'choice_label' => 'name',
            'label' => 'app.ui.supplier',
            'placeholder' => 'app.ui.no_supplier',
            'required' => false,
        ]);
    }

    public static function getExtendedTypes(): iterable
    {
        return [ProductType::class];
    }
}
