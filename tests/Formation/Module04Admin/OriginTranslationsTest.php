<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module04Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** Formation M4 (S1-2, ticket #11) : les trois sites (fr, en, de) disposent des libellés d'origine. */
final class OriginTranslationsTest extends TestCase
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

    #[DataProvider('languages')]
    public function testTheOriginLabelIsTranslated(string $language): void
    {
        $label = $this->ui($language)['origin'] ?? null;

        self::assertIsString($label);
        self::assertNotSame('', trim($label));
    }

    #[DataProvider('languages')]
    public function testTheProductOriginMessageKeepsItsPlaceholder(string $language): void
    {
        $message = $this->ui($language)['product_origin'] ?? null;

        self::assertIsString($message);
        self::assertSame(1, substr_count($message, '%origin%'));
    }

    public function testTheProductOriginMessagesDifferBetweenLanguages(): void
    {
        $messages = [];
        foreach (['fr', 'en', 'de'] as $language) {
            $message = $this->ui($language)['product_origin'] ?? null;
            self::assertIsString($message);
            $messages[$language] = $message;
        }

        self::assertCount(3, array_unique($messages), 'Un site ne doit pas afficher le texte d\'une autre langue.');
    }

    public function testTheGermanTranslationFileExists(): void
    {
        self::assertFileExists($this->path('de'), 'Sans messages.de.yaml, le site allemand retomberait sur l\'anglais.');
    }

    /**
     * @return array<mixed>
     */
    private function ui(string $language): array
    {
        $parsed = Yaml::parseFile($this->path($language));
        self::assertIsArray($parsed);
        $app = $parsed['app'] ?? null;
        self::assertIsArray($app);
        $ui = $app['ui'] ?? null;
        self::assertIsArray($ui);

        return $ui;
    }

    private function path(string $language): string
    {
        return sprintf('%s/translations/messages.%s.yaml', dirname(__DIR__, 3), $language);
    }
}
