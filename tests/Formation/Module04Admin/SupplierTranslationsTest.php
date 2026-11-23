<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module04Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** Formation S1-3 (ticket #12) : les trois sites (fr, en, de) disposent des libellés du fournisseur du produit. */
final class SupplierTranslationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        yield 'français' => ['fr'];
        yield 'anglais' => ['en'];
        yield 'allemand' => ['de'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keys(): iterable
    {
        yield 'colonne et champ' => ['supplier'];
        yield 'aucun fournisseur' => ['no_supplier'];
    }

    #[DataProvider('languages')]
    public function testTheSupplierLabelIsTranslated(string $language): void
    {
        $label = $this->ui($language)['supplier'] ?? null;

        self::assertIsString($label);
        self::assertNotSame('', trim($label));
    }

    #[DataProvider('languages')]
    public function testTheNoSupplierMessageIsTranslated(string $language): void
    {
        $label = $this->ui($language)['no_supplier'] ?? null;

        self::assertIsString($label);
        self::assertNotSame('', trim($label));
    }

    #[DataProvider('keys')]
    public function testEachMessageDiffersBetweenLanguages(string $key): void
    {
        $messages = [];
        foreach (['fr', 'en', 'de'] as $language) {
            $message = $this->ui($language)[$key] ?? null;
            self::assertIsString($message);
            $messages[$language] = $message;
        }

        self::assertCount(3, array_unique($messages), 'Un site ne doit pas afficher le texte d\'une autre langue.');
    }

    public function testTheFrenchLabelsMatchTheAcceptedScenarios(): void
    {
        // features/Formation/ticket-12.feature attend « Fournisseur » en en-tête de colonne.
        self::assertSame('Fournisseur', $this->ui('fr')['supplier'] ?? null);
        self::assertSame('Aucun fournisseur', $this->ui('fr')['no_supplier'] ?? null);
    }

    #[DataProvider('languages')]
    public function testTheMessagesTakeNoParameter(string $language): void
    {
        foreach (['supplier', 'no_supplier'] as $key) {
            $message = $this->ui($language)[$key] ?? null;
            self::assertIsString($message);
            self::assertStringNotContainsString('%', $message);
        }
    }

    /**
     * @return array<mixed>
     */
    private function ui(string $language): array
    {
        $path = sprintf('%s/translations/messages.%s.yaml', dirname(__DIR__, 3), $language);
        self::assertFileExists($path);

        $parsed = Yaml::parseFile($path);
        self::assertIsArray($parsed);
        $app = $parsed['app'] ?? null;
        self::assertIsArray($app);
        $ui = $app['ui'] ?? null;
        self::assertIsArray($ui);

        return $ui;
    }
}
