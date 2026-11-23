<?php

declare(strict_types=1);

namespace App\Tests\Formation\Behat\Context;

use App\Entity\Product\Product;
use Behat\Behat\Context\Context;
use Behat\Mink\Element\NodeElement;
use Behat\Mink\Selector\Xpath\Escaper;
use Behat\Mink\Session;
use Behat\Step\Given;
use Behat\Step\Then;
use Doctrine\Persistence\ObjectManager;
use Sylius\Behat\Service\SharedStorageInterface;
use Webmozart\Assert\Assert;

/**
 * Étapes Behat du ticket #11 (S1-2) : origine du produit sur la fiche produit de la boutique.
 */
final class ProductOriginContext implements Context
{
    /** Paragraphes de classe « mb-3 » : c'est la balise produite par le Twig Hook de l'origine. */
    private const ORIGIN_PARAGRAPH_XPATH = "//p[contains(concat(' ', normalize-space(@class), ' '), ' mb-3 ')]";

    public function __construct(
        private readonly SharedStorageInterface $sharedStorage,
        private readonly Session $session,
        private readonly ObjectManager $productManager,
    ) {
    }

    #[Given('this product has the origin :origin')]
    public function thisProductHasTheOrigin(string $origin): void
    {
        $product = $this->sharedStorage->get('product');
        // Seule l'entité surchargée du projet porte setOrigin()
        Assert::isInstanceOf($product, Product::class);

        $product->setOrigin($origin);
        $this->productManager->flush();
    }

    #[Then('I should see the origin line :text')]
    public function iShouldSeeTheOriginLine(string $text): void
    {
        $this->findOriginLine($text);
    }

    #[Then('I should not see any origin line')]
    public function iShouldNotSeeAnyOriginLine(): void
    {
        // « Origine : » est le libellé français (app.ui.product_origin) : ce scénario s'exécute sur le site français
        $lines = $this->session->getPage()->findAll(
            'xpath',
            self::ORIGIN_PARAGRAPH_XPATH . "[starts-with(normalize-space(.), 'Origine :')]",
        );

        if ([] !== $lines) {
            throw new \RuntimeException(sprintf('Aucune ligne d\'origine attendue, %d trouvée(s).', count($lines)));
        }
    }

    #[Then('the origin line :text is shown as plain text')]
    public function theOriginLineIsShownAsPlainText(string $text): void
    {
        $line = $this->findOriginLine($text);

        // XPath et non CSS : « css * » devient descendant-or-self::* et retournerait la ligne elle-même
        if ([] !== $line->findAll('xpath', './/*')) {
            throw new \RuntimeException(sprintf('La ligne d\'origine "%s" contient des éléments HTML au lieu de texte brut.', $text));
        }

        // Le HTML interne est resérialisé par le navigateur ou le DOM : seuls &, < et > y sont échappés (pas les guillemets)
        $escaped = htmlspecialchars($text, \ENT_NOQUOTES);
        if (!str_contains($line->getHtml(), $escaped)) {
            throw new \RuntimeException(sprintf('La ligne d\'origine "%s" n\'est pas échappée dans le HTML.', $text));
        }

        if ($escaped !== $text && str_contains($line->getHtml(), $text)) {
            throw new \RuntimeException(sprintf('La ligne d\'origine "%s" apparaît non échappée dans le HTML.', $text));
        }
    }

    private function findOriginLine(string $text): NodeElement
    {
        $literal = (new Escaper())->escapeLiteral($text);
        $lines = $this->session->getPage()->findAll(
            'xpath',
            self::ORIGIN_PARAGRAPH_XPATH . '[normalize-space(.) = ' . $literal . ']',
        );

        if (1 !== count($lines)) {
            throw new \RuntimeException(sprintf('Une seule ligne d\'origine "%s" attendue, %d trouvée(s).', $text, count($lines)));
        }

        return $lines[0];
    }
}
