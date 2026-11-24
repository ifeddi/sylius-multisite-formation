<?php

declare(strict_types=1);

namespace App\Tests\Formation\Behat\Context;

use App\Entity\Product\Product;
use App\Entity\Supplier\Supplier;
use Behat\Behat\Context\Context;
use Behat\Mink\Element\NodeElement;
use Behat\Mink\Selector\Xpath\Escaper;
use Behat\Mink\Session;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Behat\Service\SharedStorageInterface;
use Sylius\Component\Core\Formatter\StringInflector;
use Sylius\Component\Core\Model\AdminUserInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ChannelPricingInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Product\Generator\SlugGeneratorInterface;
use Sylius\Resource\Factory\FactoryInterface;
use Symfony\Component\Routing\RouterInterface;
use Webmozart\Assert\Assert;

/**
 * Étapes Behat du ticket #12 (S1-3) : fournisseur d'un produit, colonne et filtre dans la grille des produits
 * de l'administration, suppression d'un fournisseur.
 *
 * Les contextes Sylius de l'administration des produits ne sont pas chargés (leurs étapes entrent en conflit avec
 * celles de la boutique) : toutes les étapes de ce fichier sont donc définies ici. La navigation se fait avec la
 * session Mink « symfony » (BrowserKit, sans JavaScript).
 */
final class SupplierContext implements Context
{
    /** Classe de l'en-tête de colonne produite par la grille de Sylius (« sylius-table-column-<nom du champ> »). */
    private const SUPPLIER_COLUMN = 'sylius-table-column-supplier';

    private const BASE_URL = 'http://127.0.0.1:8080';

    private const ADMIN_LOCALE = 'fr_FR';

    private const NO_SUPPLIER_TEXT = 'Aucun fournisseur';

    private const PRODUCT_PRICE = 1000;

    private const ROW_XPATH = "//tr[contains(concat(' ', normalize-space(@class), ' '), ' item ')]";

    /**
     * @param ProductRepositoryInterface<ProductInterface> $productRepository
     * @param ProductFactoryInterface<ProductInterface>    $productFactory
     * @param FactoryInterface<ChannelPricingInterface>    $channelPricingFactory
     */
    public function __construct(
        private readonly SharedStorageInterface $sharedStorage,
        private readonly Session $session,
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ProductFactoryInterface $productFactory,
        private readonly FactoryInterface $channelPricingFactory,
        private readonly SlugGeneratorInterface $slugGenerator,
        private readonly RouterInterface $router,
    ) {
    }

    #[Given('there is a supplier :name')]
    public function thereIsASupplier(string $name): void
    {
        $code = StringInflector::nameToLowercaseCode($name);

        $supplier = new Supplier();
        $supplier->setCode($code);
        $supplier->setName($name);
        $supplier->setContactEmail($code . '@example.com');
        $supplier->setEnabled(true);

        $this->entityManager->persist($supplier);
        $this->entityManager->flush();

        $this->sharedStorage->set('supplier', $supplier);
    }

    #[Given('the store has a product :name supplied by :supplierName')]
    public function theStoreHasAProductSuppliedBy(string $name, string $supplierName): void
    {
        $supplier = $this->entityManager->getRepository(Supplier::class)->findOneBy(['name' => $supplierName]);
        if (!$supplier instanceof Supplier) {
            throw new \RuntimeException(sprintf('Le fournisseur "%s" doit être créé avant le produit "%s".', $supplierName, $name));
        }

        $product = $this->createProduct($name);
        $product->setSupplier($supplier);

        $this->productRepository->add($product);
        $this->sharedStorage->set('product', $product);
    }

    #[When('I want to browse products')]
    public function iWantToBrowseProducts(): void
    {
        $this->useFrenchAdministration();
        $this->visit('sylius_admin_product_index', 'la liste des produits');
    }

    #[When('I filter the products by the supplier :name')]
    public function iFilterTheProductsByTheSupplier(string $name): void
    {
        $page = $this->session->getPage();

        $select = $page->find('css', 'select[name="criteria[supplier]"]');
        if (null === $select) {
            throw new \RuntimeException('Le filtre « Fournisseur » (champ criteria[supplier]) est absent de la grille des produits.');
        }

        $option = $select->find('xpath', './/option[normalize-space(.) = ' . (new Escaper())->escapeLiteral($name) . ']');
        if (null === $option) {
            throw new \RuntimeException(sprintf('Le fournisseur "%s" n\'est pas proposé dans le filtre de la grille.', $name));
        }
        $value = $option->getValue();
        Assert::string($value);
        $select->selectOption($value);

        // Le formulaire de filtres est celui qui contient la liste déroulante (GET) ; le libellé du bouton dépend de la langue.
        foreach ($page->findAll('css', 'form') as $form) {
            if (null === $form->find('css', 'select[name="criteria[supplier]"]')) {
                continue;
            }

            $submit = $form->find('css', 'button[type="submit"]');
            if (null === $submit) {
                throw new \RuntimeException('Le formulaire de filtres de la grille n\'a pas de bouton de validation.');
            }
            $submit->press();
            $this->assertPageIsOk('le filtrage des produits');

            return;
        }

        throw new \RuntimeException('Le formulaire de filtres de la grille des produits est introuvable.');
    }

    #[When('I delete the supplier :name')]
    public function iDeleteTheSupplier(string $name): void
    {
        $this->visit('app_admin_supplier_index', 'la liste des fournisseurs');

        $row = $this->findSingleRow($name);

        // Le formulaire de confirmation est dans la ligne (fenêtre modale Bootstrap) : sans JavaScript il reste soumis tel quel.
        $form = $row->find('css', 'form[action*="/admin/suppliers/"]');
        if (null === $form) {
            throw new \RuntimeException(sprintf('Aucun formulaire de suppression dans la ligne du fournisseur "%s".', $name));
        }
        $submit = $form->find('css', 'button[type="submit"]');
        if (null === $submit) {
            throw new \RuntimeException(sprintf('Aucun bouton de suppression dans la ligne du fournisseur "%s".', $name));
        }
        $submit->press();
        $this->assertPageIsOk(sprintf('la suppression du fournisseur "%s"', $name));

        if ($this->entityManager->getRepository(Supplier::class)->count(['name' => $name]) > 0) {
            throw new \RuntimeException(sprintf('Le fournisseur "%s" existe encore après sa suppression.', $name));
        }
    }

    #[Then('I should see the :column column in the products grid')]
    public function iShouldSeeTheColumnInTheProductsGrid(string $column): void
    {
        $headers = $this->session->getPage()->findAll('css', 'th.' . self::SUPPLIER_COLUMN);

        if (1 !== count($headers)) {
            throw new \RuntimeException(sprintf('Une seule colonne « %s » attendue dans la grille des produits, %d trouvée(s).', $column, count($headers)));
        }

        $label = $this->normalize($headers[0]->getText());
        if ($column !== $label) {
            throw new \RuntimeException(sprintf('L\'en-tête de la colonne fournisseur vaut "%s" au lieu de "%s".', $label, $column));
        }
    }

    #[Then('the product :name should show the supplier :supplierName in the grid')]
    public function theProductShouldShowTheSupplierInTheGrid(string $name, string $supplierName): void
    {
        $text = $this->supplierCellText($name);

        if ($supplierName !== $text) {
            throw new \RuntimeException(sprintf('Le produit "%s" affiche le fournisseur "%s" au lieu de "%s".', $name, $text, $supplierName));
        }
    }

    #[Then('the product :name should show no supplier in the grid')]
    public function theProductShouldShowNoSupplierInTheGrid(string $name): void
    {
        $text = $this->supplierCellText($name);

        if (self::NO_SUPPLIER_TEXT !== $text) {
            throw new \RuntimeException(sprintf('Le produit "%s" affiche "%s" au lieu de « %s ».', $name, $text, self::NO_SUPPLIER_TEXT));
        }
    }

    #[Then('I should see a single product in the list')]
    public function iShouldSeeASingleProductInTheList(): void
    {
        $rows = $this->session->getPage()->findAll('xpath', self::ROW_XPATH);

        if (1 !== count($rows)) {
            throw new \RuntimeException(sprintf('Un seul produit attendu dans la liste, %d trouvé(s).', count($rows)));
        }
    }

    #[Then('I should see the product :name in the list')]
    public function iShouldSeeTheProductInTheList(string $name): void
    {
        $this->findSingleRow($name);
    }

    private function createProduct(string $name): Product
    {
        $channel = $this->sharedStorage->get('channel');
        Assert::isInstanceOf($channel, ChannelInterface::class);

        $product = $this->productFactory->createWithVariant();
        // Seule l'entité surchargée du projet porte setSupplier()
        Assert::isInstanceOf($product, Product::class);

        $product->setCode(StringInflector::nameToUppercaseCode($name));
        $product->addChannel($channel);

        foreach ($channel->getLocales() as $locale) {
            $product->setFallbackLocale((string) $locale->getCode());
            $product->setCurrentLocale((string) $locale->getCode());
            $product->setName($name);
            $product->setSlug($this->slugGenerator->generate($name));
        }

        $variant = $product->getEnabledVariants()->first();
        Assert::isInstanceOf($variant, ProductVariantInterface::class);

        $pricing = $this->channelPricingFactory->createNew();
        $pricing->setPrice(self::PRODUCT_PRICE);
        $pricing->setChannelCode($channel->getCode());
        $variant->addChannelPricing($pricing);
        $variant->setCode($product->getCode());
        $variant->setName($name);

        return $product;
    }

    /** L'administrateur de test est créé en anglais : les scénarios attendent les libellés français. */
    private function useFrenchAdministration(): void
    {
        $administrator = $this->sharedStorage->get('administrator');
        Assert::isInstanceOf($administrator, AdminUserInterface::class);

        // Recharge l'entité : le noyau peut avoir été redémarré depuis sa création
        $managed = $this->entityManager->find($administrator::class, $administrator->getId());
        Assert::isInstanceOf($managed, AdminUserInterface::class);

        $managed->setLocaleCode(self::ADMIN_LOCALE);
        $this->entityManager->flush();
    }

    private function visit(string $route, string $description): void
    {
        // Même hôte que le « base_url » de Mink (behat.dist.php) : la connexion de l'administrateur repose sur un cookie lié à cet hôte
        $this->session->visit(self::BASE_URL . $this->router->generate($route));
        $this->assertPageIsOk($description);
    }

    private function assertPageIsOk(string $description): void
    {
        $status = $this->session->getStatusCode();

        if (200 !== $status) {
            throw new \RuntimeException(sprintf('Échec de %s : code HTTP %d (adresse %s).', $description, $status, $this->session->getCurrentUrl()));
        }
    }

    private function supplierCellText(string $productName): string
    {
        $page = $this->session->getPage();

        $headers = $page->findAll('css', 'th.' . self::SUPPLIER_COLUMN);
        if (1 !== count($headers)) {
            throw new \RuntimeException(sprintf('Une seule colonne fournisseur attendue dans la grille, %d trouvée(s).', count($headers)));
        }
        $index = count($headers[0]->findAll('xpath', './preceding-sibling::th'));

        $cells = $this->findSingleRow($productName)->findAll('xpath', './td');
        if (!isset($cells[$index])) {
            throw new \RuntimeException(sprintf('La ligne du produit "%s" n\'a pas de cellule fournisseur.', $productName));
        }

        return $this->normalize($cells[$index]->getText());
    }

    private function findSingleRow(string $text): NodeElement
    {
        $literal = (new Escaper())->escapeLiteral($text);
        $rows = $this->session->getPage()->findAll('xpath', self::ROW_XPATH . '[.//td[contains(normalize-space(.), ' . $literal . ')]]');

        if (1 !== count($rows)) {
            throw new \RuntimeException(sprintf('Une seule ligne contenant "%s" attendue, %d trouvée(s).', $text, count($rows)));
        }

        return $rows[0];
    }

    private function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
