<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module18Behat;

use App\Formation\Module18Behat\Feature\FeatureRenderer;
use App\Formation\Module18Behat\Ticket\AcceptanceCriteriaParser;
use App\Tests\Formation\Module18Behat\Support\TicketFixtures;
use Behat\Gherkin\Dialect\CucumberDialectProvider;
use Behat\Gherkin\GherkinCompatibilityMode;
use Behat\Gherkin\Lexer;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Formation M18 : le texte produit est lu sans erreur par l'analyseur Gherkin réel de Behat (vendor/behat/gherkin),
 * avec autant de scénarios que de critères, tous étiquetés @todo et complets (3 étapes).
 */
final class GherkinFidelityTest extends TestCase
{
    /** @return iterable<string, array{GherkinCompatibilityMode}> */
    public static function modes(): iterable
    {
        yield 'legacy' => [GherkinCompatibilityMode::LEGACY];
        yield 'gherkin 3.2' => [GherkinCompatibilityMode::GHERKIN_32];
        yield 'gherkin 4.2' => [GherkinCompatibilityMode::GHERKIN_42];
    }

    #[DataProvider('modes')]
    public function testTheB2TicketProducesAValidFeature(GherkinCompatibilityMode $mode): void
    {
        $criteria = (new AcceptanceCriteriaParser())->parse(TicketFixtures::ticketB2());
        self::assertCount(8, $criteria);

        $feature = $this->parse((new FeatureRenderer())->render(28, 'Générateur de squelettes Behat', $criteria), $mode);

        $this->assertWellFormed($feature, 28, 'Générateur de squelettes Behat', $criteria);
    }

    /**
     * @param non-empty-list<string> $criteria
     */
    #[DataProvider('aggressiveCorpus')]
    public function testAggressiveCriteriaProduceAValidFeature(GherkinCompatibilityMode $mode, array $criteria): void
    {
        $feature = $this->parse((new FeatureRenderer())->render(42, 'Corpus agressif', $criteria), $mode);

        $this->assertWellFormed($feature, 42, 'Corpus agressif', $criteria);
    }

    /** @return iterable<string, array{GherkinCompatibilityMode, non-empty-list<string>}> */
    public static function aggressiveCorpus(): iterable
    {
        $corpus = [
            'dièse en tête' => ['# Un faux commentaire', '#28 est lié à ce ticket'],
            'arobase en tête' => ['@todo est une étiquette', '@ticket-1 @autre'],
            'guillemets' => ['Le champ "nom" et \'prénom\' « typographiques » ‘ouvrante’', '"Tout entre guillemets"'],
            'triple guillemets' => ['"""', 'Texte """ au milieu', '"""suivi de texte'],
            'barres verticales' => ['|a|b|c|', 'a | b | c', '| début', 'fin |'],
            'deux-points' => ['Note : une valeur: autre: encore', ':', 'Heure 10:30:00'],
            'chevrons' => ['<numéro> et <nom du ticket>', '<>', 'a < b > c'],
            'accents' => ['Éléphant, œuvre, naïve, Noël, çà et là, ÀÉÎÕÜ', 'Ça marche à 100 % avec ñ, ß et 日本語'],
            'mots-clés dans le texte' => ['Scénario: faux titre', 'Fonctionnalité: faux', 'Étant donné que quelque chose', 'Quand je clique', 'Alors tout va bien', 'Et aussi', 'Mais pas', 'Exemples:', 'Contexte:', 'Plan du scénario: autre', 'Règle: R', 'Plan du Scénario:'],
            'doublons' => ['Même texte', 'Même texte', 'Même texte (2)', 'Même texte'],
            'mots-clés anglais' => ['Scenario: fake', 'Feature: fake', 'Given a thing', 'Examples:', '# language: en'],
            'pourcentages et symboles' => ['100 % de remise', 'Prix 5 € + 20 $', '*', '- tiret', '--dry-run et --force'],
            'texte très long' => [str_repeat('mot ', 500) . 'fin'],
        ];

        foreach (self::modes() as $modeName => [$mode]) {
            foreach ($corpus as $name => $criteria) {
                yield $modeName . ' : ' . $name => [$mode, $criteria];
            }
        }
    }

    #[DataProvider('modes')]
    public function testTheCriteriaAreReadBackThroughTheMarkdownParser(GherkinCompatibilityMode $mode): void
    {
        $markdown = TicketFixtures::withCriteria(
            '- [ ] #28 Un critère qui commence par un dièse',
            '- [ ] @todo Un critère qui commence par une arobase',
            '- [x] **Gras** et `code avec | barre et """ guillemets`',
            '- [ ] Scénario: faux titre',
            '- [ ] Même critère',
            '- [ ] Même critère',
        );
        $criteria = (new AcceptanceCriteriaParser())->parse($markdown);

        $feature = $this->parse((new FeatureRenderer())->render(77, '', $criteria), $mode);

        $this->assertWellFormed($feature, 77, 'Ticket #77', $criteria);
    }

    #[DataProvider('titlesOfTheFeature')]
    public function testTheFeatureTitleIsReadBackAsOneLine(string $title, string $expected): void
    {
        $feature = $this->parse((new FeatureRenderer())->render(5, $title, ['Un critère']), GherkinCompatibilityMode::GHERKIN_42);

        self::assertSame($expected, $feature->getTitle());
        self::assertCount(1, $feature->getScenarios());
    }

    /** @return iterable<string, array{string, string}> */
    public static function titlesOfTheFeature(): iterable
    {
        yield 'dièse au milieu' => ['Ticket #28 : vue # panier', 'Ticket #28 : vue # panier'];
        yield 'retour à la ligne' => ["Titre\nScénario: injecté", 'Titre Scénario: injecté'];
        yield 'défaut' => ['', 'Ticket #5'];
    }

    /**
     * @param list<string> $criteria
     */
    private function assertWellFormed(FeatureNode $feature, int $issue, string $title, array $criteria): void
    {
        self::assertSame('fr', $feature->getLanguage());
        self::assertSame($title, $feature->getTitle());
        self::assertSame(['ticket-' . $issue], self::tagNames($feature->getTags()));

        $scenarios = $feature->getScenarios();
        self::assertCount(count($criteria), $scenarios, 'Un scénario par critère, ni plus ni moins.');

        $titles = [];
        foreach ($scenarios as $scenario) {
            self::assertSame(['todo'], self::tagNames($scenario->getTags()));
            self::assertCount(3, $scenario->getSteps());
            self::assertSame(['Given', 'When', 'Then'], array_map(static fn ($step): string => $step->getKeywordType(), $scenario->getSteps()));
            foreach ($scenario->getSteps() as $step) {
                self::assertStringStartsWith('TODO ', $step->getText());
            }
            $titles[] = (string) $scenario->getTitle();
        }

        // Les titres relus sont les critères, aux doublons près (suffixés).
        self::assertSame(count($titles), count(array_unique($titles)), 'Les titres de scénario sont uniques.');
        foreach ($criteria as $index => $criterion) {
            if ('' === $criterion) {
                continue;
            }
            self::assertStringStartsWith($criterion, $titles[$index], sprintf('Le scénario %d reprend le critère : %s', $index + 1, $criterion));
        }
    }

    /**
     * Les modes de compatibilité 3.2 et 4.2 gardent l'arobase dans le nom des étiquettes, pas le mode historique.
     *
     * @param list<string> $tags
     *
     * @return list<string>
     */
    private static function tagNames(array $tags): array
    {
        return array_map(static fn (string $tag): string => ltrim($tag, '@'), $tags);
    }

    private function parse(string $text, GherkinCompatibilityMode $mode): FeatureNode
    {
        $parser = new Parser(new Lexer(new CucumberDialectProvider()), $mode);
        $feature = $parser->parse($text);

        self::assertInstanceOf(FeatureNode::class, $feature);

        return $feature;
    }
}
