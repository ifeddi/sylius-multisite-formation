<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module04Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Formation S1-3 (ticket #12) : le champ « Fournisseur » est injecté dans le formulaire produit
 * (création et modification) par un Twig Hook, à la suite de l'origine
 * (config/packages/formation_m04_twig_hooks.yaml).
 */
final class SupplierHookConfigurationTest extends TestCase
{
    private const SUPPLIER_TEMPLATE = 'admin/product/form/sections/general/supplier.html.twig';

    private const ORIGIN_TEMPLATE = 'admin/product/form/sections/general/origin.html.twig';

    /**
     * @return iterable<string, array{string}>
     */
    public static function adminHooks(): iterable
    {
        yield 'création' => ['sylius_admin.product.create.content.form.sections.general'];
        yield 'modification' => ['sylius_admin.product.update.content.form.sections.general'];
    }

    #[DataProvider('adminHooks')]
    public function testTheSupplierHookableIsDeclaredWithAnExistingTemplate(string $hook): void
    {
        $supplier = $this->hookable($hook, 'supplier');

        self::assertSame(self::SUPPLIER_TEMPLATE, $supplier['template'] ?? null);
        self::assertSame(40, $supplier['priority'] ?? null);
        self::assertSame(['priority', 'template'], $this->sortedKeys($supplier), 'Aucune clé supplémentaire (component, props, disabled...).');
        self::assertFileExists(dirname(__DIR__, 3) . '/templates/' . self::SUPPLIER_TEMPLATE);
    }

    #[DataProvider('adminHooks')]
    public function testTheOriginHookableIsStillThereBeforeTheSupplier(string $hook): void
    {
        $origin = $this->hookable($hook, 'origin');
        $supplier = $this->hookable($hook, 'supplier');

        self::assertSame(self::ORIGIN_TEMPLATE, $origin['template'] ?? null);
        self::assertSame(50, $origin['priority'] ?? null);
        // Sylius affiche la priorité la plus haute en premier : le fournisseur vient après l'origine.
        self::assertIsInt($origin['priority']);
        self::assertIsInt($supplier['priority']);
        self::assertGreaterThan($supplier['priority'], $origin['priority']);
    }

    public function testCreationAndModificationDeclareTheSameSupplierHookable(): void
    {
        self::assertSame(
            $this->hookable('sylius_admin.product.create.content.form.sections.general', 'supplier'),
            $this->hookable('sylius_admin.product.update.content.form.sections.general', 'supplier'),
        );
    }

    public function testTheSupplierTemplateRendersTheSupplierFormField(): void
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/templates/' . self::SUPPLIER_TEMPLATE);

        self::assertIsString($source);
        self::assertStringContainsString('form_row(form.supplier)', $source);
    }

    /**
     * @return array<mixed>
     */
    private function hookable(string $hook, string $name): array
    {
        $path = dirname(__DIR__, 3) . '/config/packages/formation_m04_twig_hooks.yaml';
        self::assertFileExists($path);

        $parsed = Yaml::parseFile($path);
        self::assertIsArray($parsed);
        $config = $parsed['sylius_twig_hooks'] ?? null;
        self::assertIsArray($config);
        $hooks = $config['hooks'] ?? null;
        self::assertIsArray($hooks);
        $hookables = $hooks[$hook] ?? null;
        self::assertIsArray($hookables, sprintf('Le hook « %s » doit être déclaré.', $hook));
        $hookable = $hookables[$name] ?? null;
        self::assertIsArray($hookable, sprintf('Le hookable « %s » doit exister dans « %s ».', $name, $hook));

        return $hookable;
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
