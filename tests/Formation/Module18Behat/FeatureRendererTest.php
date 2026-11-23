<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module18Behat;

use App\Formation\Module18Behat\Feature\FeatureRenderer;
use App\Formation\Module18Behat\Ticket\AcceptanceCriteriaParser;
use App\Tests\Formation\Module18Behat\Support\TicketFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Formation M18 : texte Gherkin produit à partir des critères (déterminisme, une ligne par titre, doublons). */
final class FeatureRendererTest extends TestCase
{
    public function testItRendersTheExpectedFile(): void
    {
        $expected = implode("\n", [
            '# language: fr',
            '@ticket-7',
            'Fonctionnalité: Panier invité',
            '  Squelettes générés depuis le ticket #7 par formation:behat:generate.',
            '  Compléter les étapes de chaque scénario, puis retirer l\'étiquette @todo pour qu\'il soit exécuté.',
            '',
            '  @todo',
            '  Scénario: Le panier est conservé',
            '    Étant donné TODO le contexte',
            '    Quand TODO l\'action',
            '    Alors TODO le résultat attendu',
            '',
            '  @todo',
            '  Scénario: Le panier est vidé',
            '    Étant donné TODO le contexte',
            '    Quand TODO l\'action',
            '    Alors TODO le résultat attendu',
            '',
        ]);

        self::assertSame($expected, (new FeatureRenderer())->render(7, 'Panier invité', ['Le panier est conservé', 'Le panier est vidé']));
    }

    public function testTwoCallsGiveTheSameText(): void
    {
        $renderer = new FeatureRenderer();
        $criteria = TicketFixtures::criteriaB2();

        $first = $renderer->render(28, 'Générateur', $criteria);

        self::assertSame($first, $renderer->render(28, 'Générateur', $criteria));
        self::assertSame($first, (new FeatureRenderer())->render(28, 'Générateur', $criteria));
    }

    public function testTheOutputDoesNotDependOnTheCurrentTime(): void
    {
        $rendered = (new FeatureRenderer())->render(28, '', ['Un critère']);

        self::assertDoesNotMatchRegularExpression('/\d{4}-\d{2}-\d{2}|\d{2}:\d{2}/', $rendered);
    }

    public function testItWritesOneTaggedBlockPerCriterion(): void
    {
        $criteria = TicketFixtures::criteriaB2();
        $lines = explode("\n", (new FeatureRenderer())->render(28, '', $criteria));

        self::assertSame('# language: fr', $lines[0]);
        self::assertSame('@ticket-28', $lines[1]);
        self::assertCount(1, array_filter($lines, static fn (string $line): bool => str_starts_with($line, '@ticket-')));
        self::assertCount(1, array_filter($lines, static fn (string $line): bool => str_starts_with($line, 'Fonctionnalité:')));
        self::assertCount(count($criteria), array_filter($lines, static fn (string $line): bool => '  @todo' === $line));
        self::assertCount(count($criteria), array_filter($lines, static fn (string $line): bool => 1 === preg_match('/^  Scénario: /', $line)));
        self::assertCount(count($criteria), array_filter($lines, static fn (string $line): bool => 1 === preg_match('/^    Étant donné TODO /', $line)));
        self::assertCount(count($criteria), array_filter($lines, static fn (string $line): bool => 1 === preg_match('/^    Quand TODO /', $line)));
        self::assertCount(count($criteria), array_filter($lines, static fn (string $line): bool => 1 === preg_match('/^    Alors TODO /', $line)));
    }

    public function testEachScenarioTitleIsTheCriterionOnASingleLine(): void
    {
        $criteria = ['Premier critère', 'Second critère'];
        $lines = explode("\n", (new FeatureRenderer())->render(3, '', $criteria));

        $titles = [];
        foreach ($lines as $index => $line) {
            if (str_starts_with($line, '  Scénario: ')) {
                $titles[] = substr($line, strlen('  Scénario: '));
                self::assertSame('  @todo', $lines[$index - 1], 'Chaque scénario est précédé de son étiquette @todo.');
            }
        }

        self::assertSame($criteria, $titles);
    }

    /**
     * @param non-empty-list<string> $criteria
     * @param list<string>           $expectedTitles
     */
    #[DataProvider('duplicates')]
    public function testDuplicateTitlesAreSuffixedAndStayUnique(array $criteria, array $expectedTitles): void
    {
        $titles = $this->scenarioTitles((new FeatureRenderer())->render(1, '', $criteria));

        self::assertSame($expectedTitles, $titles);
        self::assertSame($titles, array_values(array_unique($titles)), 'Aucun titre de scénario ne se répète.');
    }

    /** @return iterable<string, array{non-empty-list<string>, list<string>}> */
    public static function duplicates(): iterable
    {
        yield 'deux identiques' => [['A', 'A'], ['A', 'A (2)']];
        yield 'trois identiques' => [['A', 'A', 'A'], ['A', 'A (2)', 'A (3)']];
        yield 'doublons séparés' => [['A', 'B', 'A', 'B', 'A'], ['A', 'B', 'A (2)', 'B (2)', 'A (3)']];
        yield 'espaces différents mais même texte' => [['A  b', 'A b', " A\tb "], ['A b', 'A b (2)', 'A b (3)']];
        yield 'suffixe déjà présent avant le doublon' => [['Doublon (2)', 'Doublon', 'Doublon'], ['Doublon (2)', 'Doublon', 'Doublon (3)']];
        yield 'suffixe déjà présent entre les doublons' => [['Doublon', 'Doublon (2)', 'Doublon'], ['Doublon', 'Doublon (2)', 'Doublon (3)']];
        yield 'suffixe déjà présent après les doublons' => [['Doublon', 'Doublon', 'Doublon (2)'], ['Doublon', 'Doublon (2)', 'Doublon (2) (2)']];
        yield 'aucun doublon' => [['A', 'B', 'C'], ['A', 'B', 'C']];
    }

    #[DataProvider('featureTitles')]
    public function testTheFeatureTitleStaysOnASingleLine(string $title, string $expectedLine): void
    {
        $lines = explode("\n", (new FeatureRenderer())->render(12, $title, ['Un critère']));

        self::assertSame($expectedLine, $lines[2]);
        self::assertCount(1, array_filter($lines, static fn (string $line): bool => str_starts_with($line, 'Fonctionnalité:')));
        self::assertSame('@ticket-12', $lines[1]);
        self::assertSame('# language: fr', $lines[0]);
        self::assertCount(1, array_filter($lines, static fn (string $line): bool => 1 === preg_match('/^\s*Scénario:/', $line)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function featureTitles(): iterable
    {
        yield 'titre simple' => ['Origine du produit', 'Fonctionnalité: Origine du produit'];
        yield 'défaut si vide' => ['', 'Fonctionnalité: Ticket #12'];
        yield 'défaut si espaces' => ["  \t ", 'Fonctionnalité: Ticket #12'];
        yield 'défaut si retours à la ligne' => ["\n\r\n", 'Fonctionnalité: Ticket #12'];
        yield 'dièse dans le titre' => ['Ticket #28 : vue # panier', 'Fonctionnalité: Ticket #28 : vue # panier'];
        yield 'dièse en tête de titre' => ['# language: en', 'Fonctionnalité: # language: en'];
        yield 'arobase en tête de titre' => ['@todo @ticket-99', 'Fonctionnalité: @todo @ticket-99'];
        yield 'retour à la ligne LF' => ["Première ligne\nseconde", 'Fonctionnalité: Première ligne seconde'];
        yield 'retour à la ligne CRLF' => ["Première\r\nseconde", 'Fonctionnalité: Première seconde'];
        yield 'retour à la ligne puis mot-clé' => ["Titre\nScénario: injecté\n  @todo", 'Fonctionnalité: Titre Scénario: injecté @todo'];
        yield 'espaces multiples' => ["  Titre   avec \t espaces  ", 'Fonctionnalité: Titre avec espaces'];
    }

    public function testTheDefaultTitleIsExposed(): void
    {
        self::assertSame('Ticket #28', FeatureRenderer::defaultTitle(28));
    }

    public function testACriterionWithNewlinesCannotInjectLines(): void
    {
        $rendered = (new FeatureRenderer())->render(5, '', ["Un critère\n    Alors injecté\n  Scénario: faux\r\n@ticket-1"]);
        $lines = explode("\n", $rendered);

        self::assertSame(['Un critère Alors injecté Scénario: faux @ticket-1'], $this->scenarioTitles($rendered));
        self::assertCount(1, array_filter($lines, static fn (string $line): bool => '  @todo' === $line));
        self::assertCount(1, array_filter($lines, static fn (string $line): bool => 1 === preg_match('/^    Alors /', $line)));
        self::assertStringNotContainsString("\r", $rendered);
    }

    public function testAVeryLongCriterionStaysOnOneLine(): void
    {
        $long = trim(str_repeat('un critère très long avec des accents éèà ', 400));
        $rendered = (new FeatureRenderer())->render(5, '', [$long]);

        self::assertSame([$long], $this->scenarioTitles($rendered));
        self::assertGreaterThan(10_000, strlen($long));
        self::assertCount(1, array_filter(explode("\n", $rendered), static fn (string $line): bool => str_starts_with($line, '  Scénario: ')));
    }

    public function testTheTextIsUtf8WithoutBomWithLfAndASingleFinalNewline(): void
    {
        $rendered = (new FeatureRenderer())->render(9, 'Titre éàç', ['Critère « accentué » œuvre', 'Autre']);

        self::assertTrue(mb_check_encoding($rendered, 'UTF-8'));
        self::assertStringNotContainsString("\xEF\xBB\xBF", $rendered);
        self::assertStringNotContainsString("\r", $rendered);
        self::assertStringEndsWith("\n", $rendered);
        self::assertStringEndsNotWith("\n\n", $rendered);
        self::assertStringContainsString('Scénario: Critère « accentué » œuvre', $rendered);
    }

    public function testBlocksAreSeparatedByExactlyOneBlankLine(): void
    {
        $rendered = (new FeatureRenderer())->render(9, '', ['A', 'B', 'C']);

        self::assertStringNotContainsString("\n\n\n", $rendered);
        self::assertSame(3, substr_count($rendered, "\n\n  @todo\n  Scénario: "));
    }

    /** @param non-empty-list<string> $criteria */
    #[DataProvider('emptyCriteria')]
    public function testItRejectsAnEmptyOrBlankCriterion(array $criteria): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('vide');

        (new FeatureRenderer())->render(5, '', $criteria);
    }

    /** @return iterable<string, array{non-empty-list<string>}> */
    public static function emptyCriteria(): iterable
    {
        yield 'chaîne vide seule' => [['']];
        yield 'espaces' => [['   ']];
        yield 'tabulations et retours à la ligne' => [["\t\n \r\n"]];
        yield 'vide après un critère valide' => [['Valide', '']];
        yield 'espaces entre deux critères valides' => [['Valide', '  ', 'Autre']];
        yield 'séquence ANSI seule' => [["\x1b[31m\x1b[0m"]];
        yield 'octet nul seul' => [["\0\0"]];
        yield 'caractères de format seuls' => [["\u{200B}\u{202E}\u{FEFF}"]];
    }

    #[DataProvider('unsafeTexts')]
    public function testItStripsControlAndFormatCharactersFromCriteriaAndTitle(string $text, string $expected): void
    {
        $rendered = (new FeatureRenderer())->render(5, $text, [$text]);

        self::assertSame([$expected], $this->scenarioTitles($rendered));
        self::assertContains('Fonctionnalité: ' . $expected, explode("\n", $rendered));
        self::assertSame(0, preg_match('/[\p{Cc}\p{Cf}]/u', str_replace("\n", '', $rendered)), 'Ni ESC, ni NUL, ni caractère de format dans le texte.');
        self::assertStringNotContainsString("\x1b", $rendered);
        self::assertStringNotContainsString("\0", $rendered);
        self::assertStringNotContainsString("\r", $rendered);
    }

    /** @return iterable<string, array{string, string}> */
    public static function unsafeTexts(): iterable
    {
        yield 'couleur CSI' => ["\x1b[31mrouge\x1b[0m", 'rouge'];
        yield 'CSI avec paramètres' => ["a\x1b[1;38;5;196mb\x1b[2Jc", 'abc'];
        yield 'effacement d\'écran' => ["avant\x1b[2J\x1b[Haprès", 'avantaprès'];
        yield 'OSC terminé par BEL' => ["a\x1b]0;titre de fenêtre\x07b", 'ab'];
        yield 'OSC terminé par ST' => ["a\x1b]8;;http://exemple.test\x1b\\lien\x1b]8;;\x1b\\b", 'alienb'];
        yield 'ESC isolé' => ["a\x1bb", 'ab'];
        yield 'octet nul' => ["a\0b", 'ab'];
        yield 'marques bidirectionnelles' => ["a\u{202E}b\u{2066}c\u{200F}d", 'abcd'];
        yield 'largeur nulle et BOM' => ["a\u{200B}b\u{200D}c\u{FEFF}d\u{2060}e", 'abcde'];
        yield 'tabulation et retours changés en espace' => ["a\tb\x0Bc\x0Cd\u{0085}e\nf\r\ng", 'a b c d e f g'];
        yield 'espaces multiples après nettoyage' => ["a \x1b[0m  \u{200B} b", 'a b'];
        yield 'accents conservés' => ["\x1b[1mÉléphant « œuvre » à Noël\x1b[0m", 'Éléphant « œuvre » à Noël'];
        yield 'caractères de contrôle C0 et DEL' => ["a\x01\x02\x07\x08\x7Fb", 'ab'];
    }

    public function testManyIdenticalCriteriaAreRenderedQuickly(): void
    {
        $start = microtime(true);
        $rendered = (new FeatureRenderer())->render(5, '', array_fill(0, 8_000, 'Doublon'));
        $elapsed = microtime(true) - $start;

        $titles = $this->scenarioTitles($rendered);

        self::assertLessThan(2.0, $elapsed, sprintf('Rendu en %.2f s (borne : 2 s).', $elapsed));
        self::assertCount(8_000, $titles);
        self::assertSame('Doublon', $titles[0]);
        self::assertSame('Doublon (2)', $titles[1]);
        self::assertSame('Doublon (8000)', $titles[7_999]);
        self::assertCount(8_000, array_unique($titles));
    }

    public function testIdenticalCriteriaMixedWithExplicitSuffixesStayUniqueAndInOrder(): void
    {
        $criteria = ['Doublon', 'Doublon (3)', 'Doublon', 'Doublon', 'Doublon (3)', 'Doublon', 'Autre', 'Doublon (2)'];

        self::assertSame(
            ['Doublon', 'Doublon (3)', 'Doublon (2)', 'Doublon (4)', 'Doublon (3) (2)', 'Doublon (5)', 'Autre', 'Doublon (2) (2)'],
            $this->scenarioTitles((new FeatureRenderer())->render(5, '', $criteria)),
        );
    }

    public function testTwoHundredIdenticalCriteriaAreParsedAndRenderedQuickly(): void
    {
        $lines = array_fill(0, 200, '- [ ] Doublon');

        $start = microtime(true);
        $criteria = (new AcceptanceCriteriaParser())->parse(TicketFixtures::withCriteria(...$lines));
        $rendered = (new FeatureRenderer())->render(5, '', $criteria);
        $elapsed = microtime(true) - $start;

        $titles = $this->scenarioTitles($rendered);

        self::assertLessThan(1.0, $elapsed, sprintf('Analyse et rendu en %.2f s (borne : 1 s).', $elapsed));
        self::assertCount(200, $titles);
        self::assertSame('Doublon (200)', $titles[199]);
    }

    public function testAThousandIdenticalCriteriaGetUniqueSuffixes(): void
    {
        $titles = $this->scenarioTitles((new FeatureRenderer())->render(5, '', array_fill(0, 1_000, 'Même critère')));

        self::assertCount(1_000, $titles);
        self::assertCount(1_000, array_unique($titles));
        self::assertSame('Même critère', $titles[0]);
        self::assertSame('Même critère (1000)', $titles[999]);
    }

    public function testTheTitleOfTheFeatureFallsBackToTheDefaultWhenOnlyEscapesAreGiven(): void
    {
        $lines = explode("\n", (new FeatureRenderer())->render(8, "\x1b[31m\x1b[0m\u{200B}", ['A']));

        self::assertSame('Fonctionnalité: Ticket #8', $lines[2]);
    }

    #[DataProvider('invalidIssues')]
    public function testItRejectsAnIssueNumberBelowOne(int $issue): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new FeatureRenderer())->render($issue, '', ['A']);
    }

    /** @return iterable<string, array{int}> */
    public static function invalidIssues(): iterable
    {
        yield 'zéro' => [0];
        yield 'négatif' => [-1];
        yield 'très négatif' => [\PHP_INT_MIN];
    }

    /** @return list<string> */
    private function scenarioTitles(string $rendered): array
    {
        $titles = [];
        foreach (explode("\n", $rendered) as $line) {
            if (str_starts_with($line, '  Scénario: ')) {
                $titles[] = substr($line, strlen('  Scénario: '));
            }
        }

        return $titles;
    }
}
