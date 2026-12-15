<?php

declare(strict_types=1);

namespace App\Tests\Formation\Behat;

use Symfony\Component\Yaml\Yaml;

/**
 * Lit la suite de fixtures « formation_multisite » (config/packages/formation_m14_multisite_fixtures.yaml) pour les
 * contextes Behat : un scénario reproduit ainsi un site et sa promotion tels qu'ils sont livrés, sans les recopier.
 *
 * Les fixtures sont retrouvées par leur nom Sylius (clé « name », sinon la clé de la fixture), comme le fait le chargeur
 * de fixtures : une fixture renommée (ex. « catalog_products » de nom « product ») reste prise en compte.
 */
final class MultisiteDatasetReader
{
    public const FIXTURES_FILE = 'config/packages/formation_m14_multisite_fixtures.yaml';

    public const SUITE = 'formation_multisite';

    public const FREE_SHIPPING_ACTION = 'shipping_percentage_discount';

    /** @var array<mixed>|null */
    private ?array $fixtures = null;

    public function __construct(private readonly string $fixturesFile)
    {
    }

    public static function forProjectDir(string $projectDir): self
    {
        return new self(rtrim($projectDir, '/') . '/' . self::FIXTURES_FILE);
    }

    /**
     * @return array{
     *     code: string,
     *     name: string,
     *     base_currency: string,
     *     default_locale: string,
     *     locales: list<string>,
     *     currencies: list<string>,
     *     default_tax_zone: string,
     *     enabled: bool,
     *     country_code: string|null,
     * }
     */
    public function channel(string $code): array
    {
        $matches = array_values(array_filter(
            $this->customResources('channel'),
            static fn (array $channel): bool => ($channel['code'] ?? null) === $code,
        ));

        if ([] === $matches) {
            throw new \InvalidArgumentException(sprintf('Aucun channel de code "%s" dans la suite de fixtures "%s".', $code, self::SUITE));
        }
        if (1 < count($matches)) {
            throw new \RuntimeException(sprintf('Le channel "%s" est déclaré %d fois dans les fixtures.', $code, count($matches)));
        }

        $channel = $matches[0];
        $enabled = $channel['enabled'] ?? true;
        if (!is_bool($enabled)) {
            throw new \RuntimeException(sprintf('Le champ "enabled" du channel "%s" doit être un booléen.', $code));
        }

        $billingData = $channel['shop_billing_data'] ?? null;
        $countryCode = is_array($billingData) && is_string($billingData['country_code'] ?? null) ? $billingData['country_code'] : null;

        return [
            'code' => $code,
            'name' => $this->requiredString($channel, 'name', 'channel ' . $code),
            'base_currency' => $this->requiredString($channel, 'base_currency', 'channel ' . $code),
            'default_locale' => $this->requiredString($channel, 'default_locale', 'channel ' . $code),
            'locales' => $this->requiredStringList($channel, 'locales', 'channel ' . $code),
            'currencies' => $this->requiredStringList($channel, 'currencies', 'channel ' . $code),
            'default_tax_zone' => $this->requiredString($channel, 'default_tax_zone', 'channel ' . $code),
            'enabled' => $enabled,
            'country_code' => $countryCode,
        ];
    }

    /**
     * Zone de pays du bloc « geographical » (les zones de provinces ou de zones ne sont pas prises en charge).
     *
     * @return array{code: string, name: string, countries: list<string>}
     */
    public function zone(string $code): array
    {
        $found = [];
        foreach ($this->fixturesNamed('geographical') as $fixture) {
            $zones = $this->options($fixture)['zones'] ?? [];
            if (is_array($zones) && array_key_exists($code, $zones)) {
                $found[] = $zones[$code];
            }
        }

        if ([] === $found) {
            throw new \InvalidArgumentException(sprintf('Aucune zone de code "%s" dans la suite de fixtures "%s".', $code, self::SUITE));
        }
        if (1 < count($found) || !is_array($found[0])) {
            throw new \RuntimeException(sprintf('La zone "%s" doit être déclarée une seule fois, sous forme de tableau.', $code));
        }

        $zone = $found[0];

        return [
            'code' => $code,
            'name' => $this->requiredString($zone, 'name', 'zone ' . $code),
            'countries' => $this->requiredStringList($zone, 'countries', 'zone ' . $code),
        ];
    }

    /**
     * Options de la promotion de panier « livraison offerte » (action shipping_percentage_discount) du channel, telles
     * qu'écrites dans le YAML : la fabrique de fixtures de Sylius les normalise (montants × 100, pourcentages ÷ 100).
     *
     * @return array<string, mixed>
     */
    public function freeShippingPromotionFor(string $channelCode): array
    {
        $matches = [];
        $codes = [];
        foreach ($this->customResources('promotion') as $promotion) {
            $channels = $promotion['channels'] ?? null;
            if (!is_array($channels) || !in_array($channelCode, $channels, true) || !$this->hasFreeShippingAction($promotion)) {
                continue;
            }

            $matches[] = $promotion;
            $codes[] = is_string($promotion['code'] ?? null) ? $promotion['code'] : '(sans code)';
        }

        if ([] === $matches) {
            throw new \RuntimeException(sprintf('Aucune promotion de panier "%s" pour le channel "%s".', self::FREE_SHIPPING_ACTION, $channelCode));
        }
        if (1 < count($matches)) {
            throw new \RuntimeException(sprintf(
                'Plusieurs promotions de panier "%s" pour le channel "%s" : %s.',
                self::FREE_SHIPPING_ACTION,
                $channelCode,
                implode(', ', $codes),
            ));
        }

        $options = [];
        foreach ($matches[0] as $name => $value) {
            $options[(string) $name] = $value;
        }

        return $options;
    }

    /**
     * @param array<mixed> $promotion
     */
    private function hasFreeShippingAction(array $promotion): bool
    {
        $actions = $promotion['actions'] ?? null;
        if (!is_array($actions)) {
            return false;
        }

        foreach ($actions as $action) {
            if (is_array($action) && self::FREE_SHIPPING_ACTION === ($action['type'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ressources « custom » de toutes les fixtures du nom donné, dans l'ordre du YAML.
     *
     * @return list<array<mixed>>
     */
    private function customResources(string $fixtureName): array
    {
        $resources = [];
        foreach ($this->fixturesNamed($fixtureName) as $fixture) {
            $custom = $this->options($fixture)['custom'] ?? [];
            if (!is_array($custom)) {
                throw new \RuntimeException(sprintf('Les options "custom" de la fixture "%s" doivent être un tableau.', $fixtureName));
            }

            foreach ($custom as $key => $resource) {
                if (!is_array($resource)) {
                    throw new \RuntimeException(sprintf('La ressource "%s" de la fixture "%s" doit être un tableau.', $key, $fixtureName));
                }
                $resources[] = $resource;
            }
        }

        return $resources;
    }

    /**
     * @param array<mixed> $fixture
     *
     * @return array<mixed>
     */
    private function options(array $fixture): array
    {
        $options = $fixture['options'] ?? [];

        return is_array($options) ? $options : [];
    }

    /**
     * @return list<array<mixed>>
     */
    private function fixturesNamed(string $name): array
    {
        $found = [];
        foreach ($this->fixtures() as $key => $fixture) {
            if (!is_array($fixture)) {
                continue;
            }

            $fixtureName = $fixture['name'] ?? $key;
            if ($fixtureName === $name) {
                $found[] = $fixture;
            }
        }

        return $found;
    }

    /**
     * @return array<mixed>
     */
    private function fixtures(): array
    {
        if (null !== $this->fixtures) {
            return $this->fixtures;
        }

        if (!is_file($this->fixturesFile)) {
            throw new \RuntimeException(sprintf('Fichier de fixtures introuvable : %s.', $this->fixturesFile));
        }

        $parsed = Yaml::parseFile($this->fixturesFile);
        $fixtures = is_array($parsed) ? $this->path($parsed, ['sylius_fixtures', 'suites', self::SUITE, 'fixtures']) : null;
        if (!is_array($fixtures)) {
            throw new \RuntimeException(sprintf('Bloc sylius_fixtures.suites.%s.fixtures absent de %s.', self::SUITE, $this->fixturesFile));
        }

        return $this->fixtures = $fixtures;
    }

    /**
     * @param array<mixed> $data
     * @param list<string> $keys
     */
    private function path(array $data, array $keys): mixed
    {
        $current = $data;
        foreach ($keys as $key) {
            if (!is_array($current) || !array_key_exists($key, $current)) {
                return null;
            }
            $current = $current[$key];
        }

        return $current;
    }

    /**
     * @param array<mixed> $data
     */
    private function requiredString(array $data, string $key, string $owner): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || '' === $value) {
            throw new \RuntimeException(sprintf('Le champ "%s" (%s) doit être une chaîne non vide.', $key, $owner));
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    private function requiredStringList(array $data, string $key, string $owner): array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value) || [] === $value) {
            throw new \RuntimeException(sprintf('Le champ "%s" (%s) doit être une liste non vide.', $key, $owner));
        }

        $list = [];
        foreach ($value as $item) {
            if (!is_string($item) || '' === $item) {
                throw new \RuntimeException(sprintf('Le champ "%s" (%s) ne doit contenir que des codes.', $key, $owner));
            }
            $list[] = $item;
        }

        return $list;
    }
}
