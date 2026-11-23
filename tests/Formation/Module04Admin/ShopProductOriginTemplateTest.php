<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module04Admin;

use App\Entity\Product\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\TwigHooks\Bag\DataBag;
use Sylius\TwigHooks\Bag\ScalarDataBag;
use Sylius\TwigHooks\Hook\Metadata\HookMetadata;
use Sylius\TwigHooks\Hookable\Metadata\HookableMetadata;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Formation M4 (S1-2, ticket #11) : rendu du vrai template « Origine : pays » de la fiche produit,
 * avec un vrai Twig (mode strict, échappement automatique) et le vrai traducteur, sans noyau ni base.
 */
final class ShopProductOriginTemplateTest extends TestCase
{
    private const TEMPLATE = 'shop/product/show/content/info/summary/origin.html.twig';

    public function testItRendersTheOriginInFrench(): void
    {
        self::assertSame('<p class="mb-3">Origine : Italie</p>', $this->render('Italie', 'fr_FR'));
    }

    public function testItRendersTheOriginInEnglish(): void
    {
        self::assertSame('<p class="mb-3">Origin: Italie</p>', $this->render('Italie', 'en_US'));
    }

    public function testItRendersTheOriginInGerman(): void
    {
        self::assertSame('<p class="mb-3">Herkunft: Italie</p>', $this->render('Italie', 'de_DE'));
    }

    public function testAnUnknownLocaleFallsBackToEnglishWithoutShowingTheRawKey(): void
    {
        $output = $this->render('Italie', 'it_IT', ['en_US', 'en']);

        self::assertSame('<p class="mb-3">Origin: Italie</p>', $output);
        self::assertStringNotContainsString('app.ui.product_origin', $output);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function emptyOrigins(): iterable
    {
        yield 'null' => [null];
        yield 'chaîne vide' => [''];
        yield 'espaces' => ['   '];
        yield 'tabulation' => ["\t"];
        yield 'sauts de ligne' => ["\n\r\n"];
        yield 'mélange de blancs' => [" \t\n \r\n\t "];
    }

    #[DataProvider('emptyOrigins')]
    public function testNothingIsRenderedWithoutARealOrigin(?string $origin): void
    {
        foreach (['fr_FR', 'en_US', 'de_DE'] as $locale) {
            self::assertSame('', $this->render($origin, $locale), sprintf('Locale %s', $locale));
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dangerousOrigins(): iterable
    {
        yield 'balise de mise en forme' => ['<b>gras</b>', '&lt;b&gt;gras&lt;/b&gt;', '<b>'];
        yield 'script' => ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;', '<script>'];
        yield 'attribut' => ['"><img src=x onerror=alert(1)>', '&quot;&gt;&lt;img src=x onerror=alert(1)&gt;', '<img'];
    }

    #[DataProvider('dangerousOrigins')]
    public function testTheOriginIsEscapedAndNeverInterpretedAsHtml(string $origin, string $expectedFragment, string $forbiddenFragment): void
    {
        $output = $this->render($origin, 'fr_FR');

        self::assertStringContainsString($expectedFragment, $output);
        self::assertStringNotContainsString($forbiddenFragment, $output);
        self::assertSame(1, substr_count($output, '<p '), 'Un seul paragraphe attendu.');
    }

    public function testSpecialCharactersAreEscapedExactlyOnce(): void
    {
        $output = $this->render('Côte d\'Ivoire & "Sud"', 'fr_FR');

        self::assertSame(
            '<p class="mb-3">Origine : Côte d&#039;Ivoire &amp; &quot;Sud&quot;</p>',
            $output,
        );
        self::assertStringNotContainsString('&amp;amp;', $output);
        self::assertStringNotContainsString('&amp;#039;', $output);
        self::assertStringNotContainsString('&amp;quot;', $output);
    }

    public function testAnOriginWrittenAsZeroIsNotTreatedAsEmpty(): void
    {
        self::assertSame('<p class="mb-3">Origine : 0</p>', $this->render('0', 'fr_FR'));
    }

    public function testSurroundingWhitespaceIsNotDisplayed(): void
    {
        self::assertSame('<p class="mb-3">Origine : Italie</p>', $this->render("  \tItalie \n", 'fr_FR'));
    }

    public function testAnOriginLookingLikeATranslationParameterIsLeftUntouched(): void
    {
        self::assertSame('<p class="mb-3">Origine : %origin%</p>', $this->render('%origin%', 'fr_FR'));
    }

    /**
     * @param list<string> $fallbackLocales
     */
    private function render(?string $origin, string $locale, array $fallbackLocales = []): string
    {
        $product = new Product();
        $product->setOrigin($origin);

        $translations = dirname(__DIR__, 3) . '/translations';
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());
        foreach (['fr', 'en', 'de'] as $language) {
            $translator->addResource('yaml', sprintf('%s/messages.%s.yaml', $translations, $language), $language, 'messages');
        }
        $translator->setFallbackLocales($fallbackLocales);

        $twig = new Environment(
            new FilesystemLoader(dirname(__DIR__, 3) . '/templates'),
            ['strict_variables' => true, 'autoescape' => 'html', 'cache' => false],
        );
        $twig->addExtension(new TranslationExtension($translator));

        $metadata = new HookableMetadata(
            new HookMetadata('sylius_shop.product.show.content.info.summary', new DataBag()),
            new DataBag(['product' => $product]),
            new ScalarDataBag(),
        );

        return trim($twig->render(self::TEMPLATE, ['hookable_metadata' => $metadata]));
    }
}
