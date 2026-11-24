<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module03Supplier;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Formation S1-3 (ticket #12) : la migration qui ajoute sylius_product.supplier_id.
 * Les requêtes sont lues sans être exécutées (aucune base) : la connexion est un double.
 */
final class ProductSupplierMigrationTest extends TestCase
{
    private const MIGRATION = 'DoctrineMigrations\Version20261123183310';

    public function testUpAddsTheColumnTheForeignKeyAndTheIndex(): void
    {
        $queries = $this->queries('up');

        self::assertCount(3, $queries);
        self::assertSame('ALTER TABLE sylius_product ADD supplier_id INT DEFAULT NULL', $queries[0], 'Colonne nullable : les produits existants restent valides.');
        self::assertStringStartsWith('ALTER TABLE sylius_product ADD CONSTRAINT ', $queries[1]);
        self::assertStringContainsString('FOREIGN KEY (supplier_id) REFERENCES app_supplier (id) ON DELETE SET NULL', $queries[1]);
        self::assertStringStartsWith('CREATE INDEX ', $queries[2]);
        self::assertStringEndsWith('ON sylius_product (supplier_id)', $queries[2]);
    }

    public function testUpTouchesNothingElse(): void
    {
        foreach ($this->queries('up') as $query) {
            self::assertStringNotContainsString('DROP', $query);
            self::assertStringNotContainsString('messenger_messages', $query);
            self::assertStringContainsString('sylius_product', $query);
        }
    }

    public function testDownRemovesTheForeignKeyThenTheIndexThenTheColumn(): void
    {
        $queries = $this->queries('down');

        self::assertCount(3, $queries);
        self::assertStringStartsWith('ALTER TABLE sylius_product DROP FOREIGN KEY ', $queries[0]);
        self::assertStringStartsWith('DROP INDEX ', $queries[1]);
        self::assertStringEndsWith('ON sylius_product', $queries[1]);
        self::assertSame('ALTER TABLE sylius_product DROP supplier_id', $queries[2]);
    }

    public function testUpAndDownUseTheSameConstraintAndIndexNames(): void
    {
        $up = $this->queries('up');
        $down = $this->queries('down');

        $constraint = [];
        $index = [];
        self::assertSame(1, preg_match('/ADD CONSTRAINT (\w+) FOREIGN KEY/', $up[1], $constraint));
        self::assertSame(1, preg_match('/CREATE INDEX (\w+) ON/', $up[2], $index));

        self::assertSame(sprintf('ALTER TABLE sylius_product DROP FOREIGN KEY %s', $constraint[1] ?? ''), $down[0]);
        self::assertSame(sprintf('DROP INDEX %s ON sylius_product', $index[1] ?? ''), $down[1]);
    }

    public function testItHasADescription(): void
    {
        self::assertNotSame('', $this->migration()->getDescription());
    }

    /**
     * @return list<string>
     */
    private function queries(string $direction): array
    {
        $migration = $this->migration();
        $schema = new Schema();

        if ('up' === $direction) {
            $migration->up($schema);
        } else {
            $migration->down($schema);
        }

        return array_values(array_map(static fn ($query): string => $query->getStatement(), $migration->getSql()));
    }

    private function migration(): AbstractMigration
    {
        // Les migrations ne sont pas dans l'autoload de Composer : le fichier est chargé explicitement.
        $file = dirname(__DIR__, 3) . '/migrations/Version20261123183310.php';
        self::assertFileExists($file);
        require_once $file;

        $class = self::MIGRATION;
        self::assertTrue(class_exists($class));
        $migration = new $class($this->createStub(Connection::class), new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);

        return $migration;
    }
}
