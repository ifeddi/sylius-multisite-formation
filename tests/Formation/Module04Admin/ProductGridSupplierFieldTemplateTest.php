<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module04Admin;

use App\Entity\Supplier\Supplier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Formation S1-3 (ticket #12) : rendu du vrai gabarit de la cellule « Fournisseur » de la grille des produits,
 * avec un vrai Twig (mode strict, échappement automatique) et le vrai traducteur, sans noyau ni base.
 */
final class ProductGridSupplierFieldTemplateTest extends TestCase
{
    private const TEMPLATE = 'admin/product/grid/field/supplier.html.twig';

    public function testItRendersTheSupplierName(): void
    {
        self::assertSame('Maison Dupont', $this->render($this->supplier('Maison Dupont'), 'fr_FR'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function noSupplierMessages(): iterable
    {
        yield 'français' => ['fr_FR', 'Aucun fournisseur'];
        yield 'anglais' => ['en_US', 'No supplier'];
        yield 'allemand' => ['de_DE', 'Kein Lieferant'];
    }

    #[DataProvider('noSupplierMessages')]
    public function testWithoutSupplierItRendersTheTranslatedMessage(string $locale, string $expected): void
    {
        $output = $this->render(null, $locale);

        self::assertSame('<span class="text-muted">' . $expected . '</span>', $output);
        self::assertStringNotContainsString('app.ui.no_supplier', $output);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dangerousNames(): iterable
    {
        yield 'balise de mise en forme' => ['<b>x</b>', '&lt;b&gt;x&lt;/b&gt;', '<b>'];
        yield 'script' => ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;', '<script>'];
        yield 'attribut' => ['"><img src=x onerror=alert(1)>', '&quot;&gt;&lt;img src=x onerror=alert(1)&gt;', '<img'];
    }

    #[DataProvider('dangerousNames')]
    public function testTheSupplierNameIsEscapedAndNeverInterpretedAsHtml(string $name, string $expectedFragment, string $forbiddenFragment): void
    {
        $output = $this->render($this->supplier($name), 'fr_FR');

        self::assertSame($expectedFragment, $output);
        self::assertStringNotContainsString($forbiddenFragment, $output);
    }

    public function testSpecialCharactersAreEscapedExactlyOnce(): void
    {
        $output = $this->render($this->supplier('Nord Gewürze & Fils "Bio"'), 'fr_FR');

        self::assertSame('Nord Gewürze &amp; Fils &quot;Bio&quot;', $output);
        self::assertStringNotContainsString('&amp;amp;', $output);
    }

    public function testASupplierWithoutNameRendersNothingAndDoesNotFail(): void
    {
        self::assertSame('', $this->render(new Supplier(), 'fr_FR'));
    }

    public function testTheNoSupplierMessageIsNeverShownForARealSupplier(): void
    {
        self::assertStringNotContainsString('text-muted', $this->render($this->supplier('Olio Italia'), 'fr_FR'));
    }

    private function supplier(string $name): Supplier
    {
        $supplier = new Supplier();
        $supplier->setName($name);

        return $supplier;
    }

    private function render(?Supplier $supplier, string $locale): string
    {
        $translations = dirname(__DIR__, 3) . '/translations';
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());
        foreach (['fr', 'en', 'de'] as $language) {
            $translator->addResource('yaml', sprintf('%s/messages.%s.yaml', $translations, $language), $language, 'messages');
        }
        $translator->setFallbackLocales(['en']);

        $twig = new Environment(
            new FilesystemLoader(dirname(__DIR__, 3) . '/templates'),
            ['strict_variables' => true, 'autoescape' => 'html', 'cache' => false],
        );
        $twig->addExtension(new TranslationExtension($translator));

        return trim($twig->render(self::TEMPLATE, ['data' => $supplier]));
    }
}
