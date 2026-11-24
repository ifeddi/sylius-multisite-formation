<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Formation S1-3 (ticket #12) : lien optionnel produit vers fournisseur (sylius_product.supplier_id).
 *
 * Migration relue et réduite à ce changement : le « doctrine:migrations:diff » avait aussi
 * généré des modifications sans rapport (plugins Mollie / Refund, table messenger_messages).
 */
final class Version20261123183310 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Formation : sylius_product.supplier_id (clé étrangère vers app_supplier, ON DELETE SET NULL)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sylius_product ADD supplier_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE sylius_product ADD CONSTRAINT FK_677B9B742ADD6D8C FOREIGN KEY (supplier_id) REFERENCES app_supplier (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_677B9B742ADD6D8C ON sylius_product (supplier_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sylius_product DROP FOREIGN KEY FK_677B9B742ADD6D8C');
        $this->addSql('DROP INDEX IDX_677B9B742ADD6D8C ON sylius_product');
        $this->addSql('ALTER TABLE sylius_product DROP supplier_id');
    }
}
