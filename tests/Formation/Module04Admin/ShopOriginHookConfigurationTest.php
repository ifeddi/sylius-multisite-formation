<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module04Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Formation M4 (S1-2, ticket #11) : garde de la configuration des Twig Hooks du module
 * (config/packages/formation_m04_twig_hooks.yaml).
 */
final class ShopOriginHookConfigurationTest extends TestCase
{
    private const SHOP_HOOK = 'sylius_shop.product.show.content.info.summary';

    private const SHOP_TEMPLATE = 'shop/product/show/content/info/summary/origin.html.twig';

    private const ADMIN_TEMPLATE = 'admin/product/form/sections/general/origin.html.twig';

    private const ADMIN_HOOKS = [
        'sylius_admin.product.create.content.form.sections.general',
        'sylius_admin.product.update.content.form.sections.general',
    ];

    public function testTheShopOriginHookableIsDeclaredWithAnExistingTemplate(): void
    {
        $origin = $this->hookable($this->hooks(), self::SHOP_HOOK, 'origin');

        self::assertSame(self::SHOP_TEMPLATE, $origin['template'] ?? null);
        self::assertFileExists(dirname(__DIR__, 3) . '/templates/' . self::SHOP_TEMPLATE);
        self::assertSame(150, $origin['priority'] ?? null);
        self::assertSame(['priority', 'template'], $this->sortedKeys($origin), 'Aucune clé supplémentaire (component, props, disabled...).');
    }

    public function testTheShopPriorityPlacesTheOriginBetweenPromotionsAndAddToCart(): void
    {
        $origin = $this->hookable($this->hooks(), self::SHOP_HOOK, 'origin');
        $sylius = $this->syliusSummaryHookables();

        $addToCart = $this->priority($sylius, 'add_to_cart');
        $promotions = $this->priority($sylius, 'catalog_promotions');
        $priority = $origin['priority'] ?? null;

        self::assertIsInt($priority);
        self::assertGreaterThan($addToCart, $priority, 'L\'origine doit rester avant le formulaire d\'ajout au panier.');
        self::assertLessThan($promotions, $priority, 'L\'origine doit rester après les promotions.');
    }

    public function testTheTwoAdminHooksStillExist(): void
    {
        $hooks = $this->hooks();

        foreach (self::ADMIN_HOOKS as $hook) {
            $origin = $this->hookable($hooks, $hook, 'origin');

            self::assertSame(self::ADMIN_TEMPLATE, $origin['template'] ?? null, $hook);
            self::assertSame(50, $origin['priority'] ?? null, $hook);
        }

        self::assertFileExists(dirname(__DIR__, 3) . '/templates/' . self::ADMIN_TEMPLATE);
    }

    public function testTheThreeExpectedHooksContainOnlyTheExpectedHookables(): void
    {
        $hooks = $this->hooks();

        // Back-office : l'origine (S1-2) puis le fournisseur (S1-3), dans cet ordre de déclaration.
        foreach (self::ADMIN_HOOKS as $name) {
            $hookables = $hooks[$name] ?? null;

            self::assertIsArray($hookables, sprintf('Le hook « %s » doit être déclaré.', $name));
            self::assertSame(['origin', 'supplier'], array_keys($hookables), sprintf('Le hook « %s » ne doit contenir que « origin » et « supplier ».', $name));
        }

        // Boutique : inchangée, l'origine seule.
        $shop = $hooks[self::SHOP_HOOK] ?? null;
        self::assertIsArray($shop, sprintf('Le hook « %s » doit être déclaré.', self::SHOP_HOOK));
        self::assertSame(['origin'], array_keys($shop), sprintf('Le hook « %s » ne doit contenir que « origin ».', self::SHOP_HOOK));
    }

    /**
     * @return array<mixed>
     */
    private function hooks(): array
    {
        $path = dirname(__DIR__, 3) . '/config/packages/formation_m04_twig_hooks.yaml';
        self::assertFileExists($path);

        return $this->hooksOf(Yaml::parseFile($path));
    }

    /**
     * @return array<mixed>
     */
    private function syliusSummaryHookables(): array
    {
        $path = dirname(__DIR__, 3) . '/vendor/sylius/sylius/src/Sylius/Bundle/ShopBundle/Resources/config/app/twig_hooks/product/show.yaml';
        self::assertFileExists($path);

        return $this->hookable($this->hooksOf(Yaml::parseFile($path)), self::SHOP_HOOK);
    }

    /**
     * @return array<mixed>
     */
    private function hooksOf(mixed $parsed): array
    {
        self::assertIsArray($parsed);
        $config = $parsed['sylius_twig_hooks'] ?? null;
        self::assertIsArray($config);
        $hooks = $config['hooks'] ?? null;
        self::assertIsArray($hooks);

        return $hooks;
    }

    /**
     * @param array<mixed> $hooks
     *
     * @return array<mixed>
     */
    private function hookable(array $hooks, string $hook, ?string $name = null): array
    {
        $hookables = $hooks[$hook] ?? null;
        self::assertIsArray($hookables, sprintf('Le hook « %s » doit être déclaré.', $hook));

        if (null === $name) {
            return $hookables;
        }

        $hookable = $hookables[$name] ?? null;
        self::assertIsArray($hookable, sprintf('Le hookable « %s » doit exister dans « %s ».', $name, $hook));

        return $hookable;
    }

    /**
     * @param array<mixed> $hookables
     */
    private function priority(array $hookables, string $name): int
    {
        $hookable = $hookables[$name] ?? null;
        self::assertIsArray($hookable, sprintf('Sylius ne déclare plus « %s » : revoir la priorité de l\'origine.', $name));
        $priority = $hookable['priority'] ?? null;
        self::assertIsInt($priority);

        return $priority;
    }

    /**
     * @param array<mixed> $array
     *
     * @return list<int|string>
     */
    private function sortedKeys(array $array): array
    {
        $keys = array_keys($array);
        sort($keys);

        return $keys;
    }
}
