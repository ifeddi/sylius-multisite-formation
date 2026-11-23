<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module18Behat;

use Behat\Gherkin\Dialect\CucumberDialectProvider;
use Behat\Gherkin\GherkinCompatibilityMode;
use Behat\Gherkin\Lexer;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Parser;
use PHPUnit\Framework\TestCase;

/**
 * Formation M18 : les fichiers features/Formation/*.feature versionnés dans le dépôt (générés puis complétés à la main)
 * restent lisibles par l'analyseur Gherkin de Behat et fidèles à la convention du projet. Lecture seule du dépôt.
 */
final class VersionedFeaturesTest extends TestCase
{
    public function testEveryVersionedFeatureIsValidTaggedAndComplete(): void
    {
        $files = glob(dirname(__DIR__, 3) . '/features/Formation/*.feature');
        self::assertIsArray($files);
        if ([] === $files) {
            self::markTestSkipped('Aucun fichier features/Formation/*.feature dans le dépôt.');
        }
        sort($files);

        foreach ($files as $file) {
            $name = basename($file);
            if (1 !== preg_match('/^ticket-([1-9]\d*)\.feature$/', $name, $nameMatches)) {
                self::fail(sprintf('%s : le nom doit être ticket-<N>.feature.', $name));
            }

            foreach ([GherkinCompatibilityMode::LEGACY, GherkinCompatibilityMode::GHERKIN_42] as $mode) {
                $feature = $this->parse($file, $mode);

                $ticketTags = array_values(array_filter(
                    array_map(static fn (string $tag): string => ltrim($tag, '@'), $feature->getTags()),
                    static fn (string $tag): bool => str_starts_with($tag, 'ticket-'),
                ));
                self::assertSame(['ticket-' . $nameMatches[1]], $ticketTags, sprintf('%s : la fonctionnalité porte @ticket-%s, et lui seul.', $name, $nameMatches[1]));

                $scenarios = $feature->getScenarios();
                self::assertNotEmpty($scenarios, sprintf('%s : au moins un scénario.', $name));
                foreach ($scenarios as $scenario) {
                    self::assertNotEmpty($scenario->getSteps(), sprintf('%s : le scénario « %s » n\'a aucune étape.', $name, (string) $scenario->getTitle()));
                }
            }
        }
    }

    private function parse(string $file, GherkinCompatibilityMode $mode): FeatureNode
    {
        $feature = (new Parser(new Lexer(new CucumberDialectProvider()), $mode))->parseFile($file);

        self::assertInstanceOf(FeatureNode::class, $feature, sprintf('%s : aucune fonctionnalité trouvée.', basename($file)));

        return $feature;
    }
}
