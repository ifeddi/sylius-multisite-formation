<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module18Behat;

use App\Formation\Module18Behat\Ticket\AcceptanceCriteriaParser;
use App\Formation\Module18Behat\Ticket\TicketParsingException;
use App\Tests\Formation\Module18Behat\Support\TicketFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Formation M18 : extraction des critères d'acceptation d'un ticket Markdown. */
final class AcceptanceCriteriaParserTest extends TestCase
{
    public function testItReadsTheEightCriteriaOfTheB2TicketAndNothingElse(): void
    {
        self::assertSame(TicketFixtures::criteriaB2(), $this->parser()->parse(TicketFixtures::ticketB2()));
    }

    #[DataProvider('otherSections')]
    public function testItIgnoresCheckboxesOutsideTheCriteriaSection(string $heading): void
    {
        $markdown = implode("\n", [
            '- [ ] Avant la section',
            '## Critères d\'acceptation',
            '- [ ] Premier',
            '- [x] Second',
            $heading,
            '- [ ] Après la section',
            '- [x] Encore après',
        ]);

        self::assertSame(['Premier', 'Second'], $this->parser()->parse($markdown));
    }

    /** @return iterable<string, array{string}> */
    public static function otherSections(): iterable
    {
        yield 'titre de niveau 2' => ['## Pistes techniques'];
        yield 'titre de niveau 2 avec tabulation' => ["##\tSimulation agentique"];
        yield 'titre de niveau 1' => ['# Définition de terminé'];
    }

    public function testASubHeadingDoesNotEndTheSection(): void
    {
        $markdown = implode("\n", [
            '## Critères d\'acceptation',
            '- [ ] Avant',
            '### Détail',
            '- [ ] Dans le sous-titre',
            '#### Encore plus profond',
            '- [ ] Dernier',
            '## Fin',
            '- [ ] Exclu',
        ]);

        self::assertSame(['Avant', 'Dans le sous-titre', 'Dernier'], $this->parser()->parse($markdown));
    }

    public function testOnlyTheSectionOfTheCriteriaIsReadWhenItAppearsAfterOtherCheckboxes(): void
    {
        $markdown = "## Simulation agentique\n- [ ] Pas un critère\n## Critères d'acceptation\n- [ ] Un critère\n## Définition de terminé\n- [ ] Pas un critère\n";

        self::assertSame(['Un critère'], $this->parser()->parse($markdown));
    }

    #[DataProvider('sectionTitles')]
    public function testItAcceptsTitleVariants(string $title): void
    {
        self::assertSame(['Critère'], $this->parser()->parse($title . "\n- [ ] Critère\n"));
    }

    /** @return iterable<string, array{string}> */
    public static function sectionTitles(): iterable
    {
        yield 'forme canonique' => ['## Critères d\'acceptation'];
        yield 'apostrophe typographique' => ['## Critères d’acceptation'];
        yield 'majuscules' => ['## CRITÈRES D\'ACCEPTATION'];
        yield 'minuscules et apostrophe typographique' => ['## critères d’acceptation'];
        yield 'sans accent' => ['## Criteres d\'acceptation'];
        yield 'sans accent, majuscules' => ['## CRITERES D’ACCEPTATION'];
        yield 'tabulation après les dièses' => ["##\tCritères d'acceptation"];
        yield 'plusieurs espaces après les dièses' => ['##    Critères d\'acceptation'];
        yield 'espaces en fin de ligne' => ['## Critères d\'acceptation   '];
    }

    #[DataProvider('documentsWithoutTheSection')]
    public function testItRejectsATicketWithoutTheSection(string $markdown): void
    {
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('introuvable');

        $this->parser()->parse($markdown);
    }

    /** @return iterable<string, array{string}> */
    public static function documentsWithoutTheSection(): iterable
    {
        yield 'texte vide' => [''];
        yield 'seulement des espaces' => ["  \n\n"];
        yield 'cases sans section' => ['- [ ] Un critère orphelin'];
        yield 'niveau 1' => ["# Critères d'acceptation\n- [ ] x"];
        yield 'niveau 4' => ["#### Critères d'acceptation\n- [ ] x"];
        yield 'niveau 5' => ["##### Critères d'acceptation\n- [ ] x"];
        yield 'niveau 7' => ["####### Critères d'acceptation\n- [ ] x"];
        yield 'sans dièses' => ["Critères d'acceptation\n- [ ] x"];
        yield 'autre section' => ["## Pistes techniques\n- [ ] x\n## Définition de terminé\n- [x] y"];
    }

    #[DataProvider('sectionsWithoutCriteria')]
    public function testItRejectsASectionWithoutAnyCriterion(string $markdown): void
    {
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('Aucun critère');

        $this->parser()->parse($markdown);
    }

    /** @return iterable<string, array{string}> */
    public static function sectionsWithoutCriteria(): iterable
    {
        yield 'section vide en fin de texte' => ["## Critères d'acceptation\n"];
        yield 'section vide avant une autre' => ["## Critères d'acceptation\n\n## Pistes\n- [ ] hors section\n"];
        yield 'texte libre seulement' => ["## Critères d'acceptation\nDu texte, pas de case.\n"];
        yield 'puces sans case' => ["## Critères d'acceptation\n- un item\n* un autre\n"];
        yield 'cases mal formées' => ["## Critères d'acceptation\n- [] a\n- [ ]b\n1. [ ] c\n-[ ] d\n- [y] e\n"];
        yield 'case sans texte' => ["## Critères d'acceptation\n- [ ]\n- [x]   \n"];
        yield 'critères vides après nettoyage' => ["## Critères d'acceptation\n- [ ] [](http://x.y)\n- [ ] ![](a.png)\n- [ ] ` `\n"];
    }

    #[DataProvider('listMarkers')]
    public function testItAcceptsAllCheckboxMarkers(string $line, string $expected): void
    {
        self::assertSame([$expected], $this->parser()->parse("## Critères d'acceptation\n" . $line . "\n"));
    }

    /** @return iterable<string, array{string, string}> */
    public static function listMarkers(): iterable
    {
        yield 'tiret, case vide' => ['- [ ] a', 'a'];
        yield 'tiret, case cochée' => ['- [x] b', 'b'];
        yield 'tiret, case cochée en majuscule' => ['- [X] c', 'c'];
        yield 'étoile' => ['* [ ] d', 'd'];
        yield 'plus' => ['+ [x] e', 'e'];
        yield 'tabulations' => ["-\t[ ]\tf", 'f'];
        yield 'espaces multiples' => ['-   [ ]    g', 'g'];
    }

    public function testItIgnoresLinesThatAreNotCriteriaBetweenCriteria(): void
    {
        $markdown = implode("\n", [
            '## Critères d\'acceptation',
            'Un paragraphe d\'introduction.',
            '- [ ] A',
            'Du texte non indenté qui n\'est pas une suite.',
            '- un item sans case',
            '- [ ] B',
            ' une seule espace : pas une continuation',
            '- [ ] C',
        ]);

        self::assertSame(['A', 'B', 'C'], $this->parser()->parse($markdown));
    }

    public function testItKeepsTheOrderOfTheTicket(): void
    {
        $criteria = ['Zèbre', 'Abeille', 'Mouton', 'Abeille bis', 'Chat'];
        $markdown = TicketFixtures::withCriteria(...array_map(static fn (string $c): string => '- [ ] ' . $c, $criteria));

        self::assertSame($criteria, $this->parser()->parse($markdown));
    }

    public function testItKeepsDuplicateCriteriaAsTheyAre(): void
    {
        $markdown = TicketFixtures::withCriteria('- [ ] Doublon', '- [x] Doublon');

        self::assertSame(['Doublon', 'Doublon'], $this->parser()->parse($markdown));
    }

    #[DataProvider('lineEndings')]
    public function testItAcceptsAllLineEndingsAndABom(string $prefix, string $eol): void
    {
        $markdown = $prefix . implode($eol, [
            '## Critères d\'acceptation',
            '',
            '- [ ] Premier',
            '  suite du premier',
            '- [x] Second',
            '## Fin',
            '- [ ] Exclu',
            '',
        ]);

        self::assertSame(['Premier suite du premier', 'Second'], $this->parser()->parse($markdown));
    }

    /** @return iterable<string, array{string, string}> */
    public static function lineEndings(): iterable
    {
        yield 'LF' => ['', "\n"];
        yield 'CRLF' => ['', "\r\n"];
        yield 'CR seul' => ['', "\r"];
        yield 'BOM et LF' => ["\u{FEFF}", "\n"];
        yield 'BOM et CRLF' => ["\u{FEFF}", "\r\n"];
    }

    public function testAMultiLineCriterionIsJoinedWithASingleSpace(): void
    {
        $markdown = TicketFixtures::withCriteria(
            '- [ ] Première ligne',
            '  suite sur deux espaces',
            "\tsuite avec tabulation",
            '      suite très indentée',
            '- [ ] Suivant',
        );

        self::assertSame(
            ['Première ligne suite sur deux espaces suite avec tabulation suite très indentée', 'Suivant'],
            $this->parser()->parse($markdown),
        );
    }

    public function testMarkdownIsRemovedAfterTheContinuationLinesAreJoined(): void
    {
        $markdown = TicketFixtures::withCriteria(
            '- [ ] Un texte **en gras',
            '  sur deux lignes** et `du code',
            '  coupé` en deux',
        );

        self::assertSame(['Un texte en gras sur deux lignes et du code coupé en deux'], $this->parser()->parse($markdown));
    }

    #[DataProvider('inlineMarkdown')]
    public function testItRemovesInlineMarkdownButKeepsTheText(string $item, string $expected): void
    {
        self::assertSame([$expected], $this->parser()->parse(TicketFixtures::withCriteria('- [ ] ' . $item)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function inlineMarkdown(): iterable
    {
        yield 'code simple' => ['`a`', 'a'];
        yield 'code qui contient du gras' => ['`a **b**`', 'a **b**'];
        yield 'code qui contient italique et soulignés' => ['`_a_ et *b*`', '_a_ et *b*'];
        yield 'code qui contient un lien' => ['`[x](y)`', '[x](y)'];
        yield 'code qui contient une case' => ['(`- [ ] ...`)', '(- [ ] ...)'];
        yield 'code avec doubles accents graves' => ['``a ` b``', 'a ` b'];
        yield 'code puis gras à côté' => ['`a*b*c` et **d**', 'a*b*c et d'];
        yield 'gras contenant du code' => ['**`x`**', 'x'];
        yield 'gras étoiles' => ['**gras**', 'gras'];
        yield 'gras soulignés' => ['__gras__', 'gras'];
        yield 'gras dans une phrase' => ['un **très** bon', 'un très bon'];
        yield 'italique étoile' => ['*italique*', 'italique'];
        yield 'italique souligné' => ['_italique_', 'italique'];
        yield 'barré' => ['~~barré~~', 'barré'];
        yield 'mélange' => ['**gras** et *italique* et ~~barré~~ et `code`', 'gras et italique et barré et code'];
        yield 'lien' => ['voir [la doc](https://example.org/a_b) ici', 'voir la doc ici'];
        yield 'image' => ['![schéma](img/a.png)', 'schéma'];
        yield 'image sans texte alternatif' => ['![](a.png) puis du texte', 'puis du texte'];
        yield 'soulignés d\'un identifiant' => ['le champ snake_case_name reste', 'le champ snake_case_name reste'];
        yield 'étoiles de multiplication' => ['2 * 3 * 4', '2 * 3 * 4'];
        yield 'accents' => ['Éléphant garde l\'œuvre d\'été à Noël', 'Éléphant garde l\'œuvre d\'été à Noël'];
        yield 'guillemets français et apostrophe typographique' => ['« garde » l’œuvre', '« garde » l’œuvre'];
        yield 'guillemets droits' => ['Le champ "nom" et \'prénom\'', 'Le champ "nom" et \'prénom\''];
        yield 'dièse et arobase' => ['#28 et @todo restent', '#28 et @todo restent'];
        yield 'chevrons et tilde' => ['étiquette @ticket-<numéro> ~@todo', 'étiquette @ticket-<numéro> ~@todo'];
        yield 'barre verticale et triple guillemets' => ['a | b """ c', 'a | b """ c'];
        yield 'espaces multiples' => ["a    b \t c", 'a b c'];
        yield 'espaces autour et dans le code' => ['`  a   b  `', 'a b'];
        yield 'caractère de contrôle' => ["a\u{0007}b", 'a b'];
        yield 'marqueurs internes saisis par l\'utilisateur' => ["`x` et \u{E000}0\u{E001}", 'x et 0'];
    }

    #[DataProvider('fences')]
    public function testFencedCodeBlocksHideHeadingsCheckboxesAndBlankLines(string $open, string $close): void
    {
        $markdown = implode("\n", [
            '## Critères d\'acceptation',
            '- [ ] Avant',
            $open,
            '## Faux titre',
            '# Faux titre de niveau 1',
            '- [ ] Fausse case',
            '',
            '- [x] Autre fausse case',
            $close,
            '- [ ] Après',
            '## Fin',
            '- [ ] Exclu',
        ]);

        self::assertSame(['Avant', 'Après'], $this->parser()->parse($markdown));
    }

    /** @return iterable<string, array{string, string}> */
    public static function fences(): iterable
    {
        yield 'accents graves' => ['```', '```'];
        yield 'accents graves et langage' => ['```php', '```'];
        yield 'tildes' => ['~~~', '~~~'];
        yield 'tildes et texte' => ['~~~ texte', '~~~'];
        yield 'fermeture plus longue, accents graves' => ['```', '`````'];
        yield 'fermeture plus longue, tildes' => ['~~~~', '~~~~~~'];
        yield 'ouverture longue et fermeture égale' => ['`````', '`````'];
        yield 'fermeture suivie d\'espaces' => ['```', '```   '];
    }

    public function testAFenceIsNotClosedByAShorterOrDifferentOrDecoratedLine(): void
    {
        $markdown = implode("\n", [
            '## Critères d\'acceptation',
            '- [ ] Avant',
            '````',
            '```',
            '~~~~',
            '```texte',
            '## Faux titre',
            '- [ ] Fausse case',
            '````',
            '- [ ] Après',
            '```',
            '~~~',
            '~~~~~~',
            '- [ ] Fausse case 2',
            '```',
            '- [ ] Dernier',
            '## Fin',
            '- [ ] Exclu',
        ]);

        self::assertSame(['Avant', 'Après', 'Dernier'], $this->parser()->parse($markdown));
    }

    public function testACodeBlockBeforeTheSectionCannotOpenIt(): void
    {
        $markdown = implode("\n", [
            '```markdown',
            '## Critères d\'acceptation',
            '- [ ] Faux critère',
            '```',
            '',
            '## Critères d\'acceptation',
            '- [ ] Vrai critère',
        ]);

        self::assertSame(['Vrai critère'], $this->parser()->parse($markdown));
    }

    public function testASectionTitleThatExistsOnlyInACodeBlockIsMissing(): void
    {
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('introuvable');

        $this->parser()->parse("~~~\n## Critères d'acceptation\n- [ ] Faux critère\n~~~\n");
    }

    public function testAnInlineTripleBacktickIsNotAFence(): void
    {
        $markdown = "## Critères d'acceptation\n- [ ] A\n```inline``` texte\n- [ ] B\n## Fin\n- [ ] Exclu\n";

        self::assertSame(['A', 'B'], $this->parser()->parse($markdown));
    }

    public function testAnIndentedCodeBlockStaysInsideTheCriterionThatContainsIt(): void
    {
        $markdown = implode("\n", [
            '## Critères d\'acceptation',
            '- [ ] Critère',
            '  ```',
            '  ## Titre',
            '',
            '  - [ ] case',
            '  ```',
            '- [ ] Suivant',
        ]);

        self::assertSame(['Critère ## Titre - [ ] case', 'Suivant'], $this->parser()->parse($markdown));
    }

    #[DataProvider('levelThreeTitles')]
    public function testALevelThreeTitleOpensTheSection(string $title): void
    {
        self::assertSame(['Critère'], $this->parser()->parse($title . "\n\n- [ ] Critère\n"));
    }

    /** @return iterable<string, array{string}> */
    public static function levelThreeTitles(): iterable
    {
        yield 'forme canonique' => ['### Critères d\'acceptation'];
        yield 'apostrophe typographique' => ['### Critères d’acceptation'];
        yield 'majuscules' => ['### CRITÈRES D\'ACCEPTATION'];
        yield 'sans accent' => ['### Criteres d\'acceptation'];
        yield 'tabulation' => ["###\tCritères d'acceptation"];
        yield 'espaces en fin de ligne' => ['### Critères d\'acceptation  '];
    }

    #[DataProvider('endsOfALevelThreeSection')]
    public function testALevelThreeSectionEndsAtAHeadingOfTheSameOrAHigherLevel(string $heading): void
    {
        $markdown = implode("\n", [
            '### Critères d\'acceptation',
            '- [ ] Premier',
            '- [x] Second',
            $heading,
            '- [ ] Exclu',
        ]);

        self::assertSame(['Premier', 'Second'], $this->parser()->parse($markdown));
    }

    /** @return iterable<string, array{string}> */
    public static function endsOfALevelThreeSection(): iterable
    {
        yield 'niveau 3' => ['### Pistes techniques'];
        yield 'niveau 3 avec tabulation' => ["###\tFichiers protégés"];
        yield 'niveau 2' => ['## Pistes techniques'];
        yield 'niveau 1' => ['# Pistes techniques'];
    }

    public function testALevelThreeSectionContinuesThroughDeeperHeadings(): void
    {
        $markdown = implode("\n", [
            '### Critères d\'acceptation',
            '- [ ] Avant',
            '#### Détail',
            '- [ ] Dans le niveau 4',
            '##### Encore plus profond',
            '- [ ] Dans le niveau 5',
            '### Fin',
            '- [ ] Exclu',
        ]);

        self::assertSame(['Avant', 'Dans le niveau 4', 'Dans le niveau 5'], $this->parser()->parse($markdown));
    }

    public function testALevelTwoSectionContinuesThroughLevelThreeAndDeeperHeadings(): void
    {
        $markdown = implode("\n", [
            '## Critères d\'acceptation',
            '- [ ] Avant',
            '### Niveau 3',
            '- [ ] Dans le niveau 3',
            '#### Niveau 4',
            '- [ ] Dans le niveau 4',
            '## Fin',
            '- [ ] Exclu',
        ]);

        self::assertSame(['Avant', 'Dans le niveau 3', 'Dans le niveau 4'], $this->parser()->parse($markdown));
    }

    public function testACodeBlockContainingALevelThreeHeadingDoesNotEndALevelThreeSection(): void
    {
        $markdown = implode("\n", [
            '### Critères d\'acceptation',
            '- [ ] Avant',
            '```markdown',
            '### Faux titre',
            '## Autre faux titre',
            '- [ ] Fausse case',
            '```',
            '~~~',
            '### Encore un faux titre',
            '~~~',
            '- [ ] Après',
            '### Fin',
            '- [ ] Exclu',
        ]);

        self::assertSame(['Avant', 'Après'], $this->parser()->parse($markdown));
    }

    public function testTheFirstCriteriaSectionWins(): void
    {
        $markdown = "### Critères d'acceptation\n- [ ] A\n## Critères d'acceptation\n- [ ] B\n";

        self::assertSame(['A'], $this->parser()->parse($markdown));
    }

    public function testItReadsACompleteGithubIssueFormBody(): void
    {
        $markdown = implode("\r\n", [
            '### Contexte',
            '',
            'Afficher l\'origine du produit sur la fiche boutique.',
            '- [ ] Case du contexte, pas un critère',
            '',
            '### Critères d\'acceptation',
            '',
            '- [ ] La fiche affiche « Origine : pays » pour un produit qui en a une.',
            '- [x] Un produit **sans** origine n\'affiche `rien`.',
            '- [ ] L\'origine est échappée',
            '  même si elle contient du HTML.',
            '',
            '### Pistes techniques',
            '',
            '- [ ] Un Twig Hook sur la fiche produit',
            '- [ ] Un test unitaire du service',
            '',
            '### Fichiers protégés',
            '',
            '- [ ] `.claude/` n\'est pas modifié',
            '- [x] `.github/` n\'est pas modifié',
            '',
            '### Simulation agentique',
            '',
            '- [ ] Lancer l\'agent explorer',
            '',
        ]);

        self::assertSame(
            [
                'La fiche affiche « Origine : pays » pour un produit qui en a une.',
                'Un produit sans origine n\'affiche rien.',
                'L\'origine est échappée même si elle contient du HTML.',
            ],
            $this->parser()->parse($markdown),
        );
    }

    public function testTheMissingSectionMessageMentionsLevelsTwoAndThree(): void
    {
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('titre de niveau 2 ou 3 attendu');

        $this->parser()->parse("#### Critères d'acceptation\n- [ ] x\n");
    }

    public function testAnHtmlCommentHidesItsCheckbox(): void
    {
        $markdown = TicketFixtures::withCriteria('- [ ] A', '<!-- - [ ] caché -->', '- [ ] B');

        self::assertSame(['A', 'B'], $this->parser()->parse($markdown));
    }

    public function testAMultiLineHtmlCommentHidesCheckboxesAndHeadings(): void
    {
        $markdown = implode("\n", [
            '## Critères d\'acceptation',
            '- [ ] A',
            '<!--',
            '- [ ] caché',
            '## Faux titre de fin',
            '-->',
            '- [ ] B',
            '## Fin',
            '- [ ] Exclu',
        ]);

        self::assertSame(['A', 'B'], $this->parser()->parse($markdown));
    }

    public function testAnUnclosedHtmlCommentRemovesTheRestOfTheText(): void
    {
        $markdown = TicketFixtures::withCriteria('- [ ] A', '<!-- début de note - [ ] caché', '- [ ] B', '- [ ] C');

        self::assertSame(['A'], $this->parser()->parse($markdown));
    }

    public function testASectionContainingOnlyCommentsHasNoCriterion(): void
    {
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('Aucun critère');

        $this->parser()->parse("## Critères d'acceptation\n<!-- - [ ] exemple à remplacer -->\n<!--\n- [ ] autre exemple\n-->\n");
    }

    public function testAnInlineHtmlCommentIsRemovedFromTheCriterion(): void
    {
        self::assertSame(['A fin', 'B C'], $this->parser()->parse(TicketFixtures::withCriteria('- [ ] A <!-- note --> fin', '- [ ] B<!-- x --> C')));
    }

    public function testACommentedSectionTitleDoesNotOpenTheSection(): void
    {
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('introuvable');

        $this->parser()->parse("<!--\n## Critères d'acceptation\n- [ ] Modèle\n-->\n");
    }

    public function testAFormTemplateCommentBetweenTheTitleAndTheCheckboxesIsIgnored(): void
    {
        $markdown = "### Critères d'acceptation\n<!-- Une case par critère, au format - [ ] texte -->\n- [ ] Un critère\n";

        self::assertSame(['Un critère'], $this->parser()->parse($markdown));
    }

    #[DataProvider('pathologicalCriteria')]
    public function testPathologicalInputsAreParsedQuickly(string $criterion): void
    {
        $markdown = TicketFixtures::withCriteria('- [ ] ' . $criterion);
        self::assertLessThanOrEqual(66_000, strlen($markdown));

        $start = microtime(true);

        try {
            $this->parser()->parse($markdown);
        } catch (TicketParsingException) {
            // un critère vide après nettoyage est une réponse acceptable : seul le temps compte ici
        }
        $elapsed = microtime(true) - $start;

        self::assertLessThan(2.0, $elapsed, sprintf('Analyse en %.2f s (borne : 2 s).', $elapsed));
    }

    /** @return iterable<string, array{string}> */
    public static function pathologicalCriteria(): iterable
    {
        foreach (['`', '*', '[', ']', '(', '_', '~', '!', '<', '-', '#', ' ', 'é', "\x1b", "\t"] as $character) {
            yield 'répétition de ' . json_encode($character) => [str_repeat($character, intdiv(60_000, strlen($character)))];
        }
        yield 'accents graves et lettres' => ['a' . str_repeat('`a', 30_000)];
        yield 'accents graves et espaces' => [str_repeat('` ', 30_000)];
        yield 'étoiles doubles fermées' => [str_repeat('**a** ', 10_000)];
        yield 'liens fermés' => [str_repeat('[a](b) ', 9_000)];
        yield 'liens ouverts' => [str_repeat('[a](', 15_000)];
        yield 'images ouvertes' => [str_repeat('![', 30_000)];
        yield 'commentaires ouverts' => [str_repeat('<!--', 15_000)];
        yield 'commentaires fermés' => [str_repeat('<!-- -->', 7_500)];
        yield 'étoiles doubles collées' => [str_repeat('**a', 20_000)];
        yield 'tildes doubles collés' => [str_repeat('~~a', 20_000)];
    }

    /** @param non-empty-string $unit */
    #[DataProvider('unclosedEmphasisUnits')]
    public function testRepeatedUnclosedEmphasisMarkersTooLongAreRefusedQuickly(string $unit, int $times): void
    {
        $markdown = TicketFixtures::withCriteria('- [ ] ' . str_repeat($unit, $times));

        $start = microtime(true);

        try {
            $this->parser()->parse($markdown);
            self::fail('Un critère de plus de 2 000 caractères doit être refusé.');
        } catch (TicketParsingException $exception) {
            self::assertStringContainsString('est trop long', $exception->getMessage());
        }
        $elapsed = microtime(true) - $start;

        self::assertLessThan(1.0, $elapsed, sprintf('Refus en %.2f s (borne : 1 s).', $elapsed));
    }

    /** @param non-empty-string $unit */
    #[DataProvider('unclosedEmphasisUnits')]
    public function testRepeatedUnclosedEmphasisMarkersWithinTheLimitAreParsedQuickly(string $unit, int $times): void
    {
        $criterion = str_repeat($unit, intdiv(self::maxCriterionLength() - 100, strlen($unit)));
        self::assertLessThan(self::maxCriterionLength(), strlen($criterion));

        $start = microtime(true);
        $criteria = $this->parser()->parse(TicketFixtures::withCriteria('- [ ] ' . $criterion));
        $elapsed = microtime(true) - $start;

        self::assertCount(1, $criteria);
        self::assertLessThan(0.2, $elapsed, sprintf('Analyse en %.3f s (borne : 0,2 s).', $elapsed));
    }

    /** @return iterable<string, array{non-empty-string, int}> */
    public static function unclosedEmphasisUnits(): iterable
    {
        yield 'gras étoiles' => ['**a ', 15_000];
        yield 'gras soulignés' => ['__a ', 15_000];
        yield 'italique étoile' => ['*a ', 20_000];
        yield 'italique souligné' => ['_a ', 20_000];
        yield 'barré' => ['~~a ', 15_000];
    }

    public function testTwoHundredCriteriaAreAccepted(): void
    {
        $criteria = $this->parser()->parse($this->ticketWithCriteria(200));

        self::assertCount(200, $criteria);
        self::assertSame('Critère 1', $criteria[0]);
        self::assertSame('Critère 200', $criteria[199]);
    }

    public function testMoreThanTwoHundredCriteriaAreRefusedWithTheirCount(): void
    {
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('Trop de critères d\'acceptation : 201 (maximum 200). Scinder le ticket.');

        $this->parser()->parse($this->ticketWithCriteria(201));
    }

    public function testTheCriteriaCountIsCheckedBeforeAnyCleaning(): void
    {
        // 201 cases qui seraient toutes vides après nettoyage : le refus porte sur le nombre, pas sur « aucun critère ».
        $lines = array_fill(0, 201, '- [ ] [](http://x.y)');

        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('Trop de critères d\'acceptation : 201 (maximum 200)');

        $this->parser()->parse(TicketFixtures::withCriteria(...$lines));
    }

    public function testTheLimitsAreExposed(): void
    {
        self::assertSame(200, AcceptanceCriteriaParser::MAX_CRITERIA);
        self::assertSame(2000, AcceptanceCriteriaParser::MAX_CRITERION_LENGTH);
    }

    public function testACriterionOfExactlyTheMaximumLengthIsAccepted(): void
    {
        $criterion = str_repeat('a', 2000);

        self::assertSame([$criterion], $this->parser()->parse(TicketFixtures::withCriteria('- [ ] ' . $criterion)));
    }

    public function testACriterionOfTheMaximumLengthInMultibyteCharactersIsAccepted(): void
    {
        $criterion = str_repeat('é', 2000);

        self::assertSame(4000, strlen($criterion));
        self::assertSame([$criterion], $this->parser()->parse(TicketFixtures::withCriteria('- [ ] ' . $criterion)));
    }

    public function testACriterionOneCharacterOverTheMaximumIsRefusedWithItsRank(): void
    {
        $markdown = TicketFixtures::withCriteria('- [ ] Court', '- [x] Autre court', '- [ ] ' . str_repeat('a', 2001), '- [ ] ' . str_repeat('b', 5000));

        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('Le critère n°3 est trop long : 2001 caractères (maximum 2000). Le raccourcir ou le scinder.');

        $this->parser()->parse($markdown);
    }

    public function testTheLengthIsMeasuredInCharactersNotBytes(): void
    {
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('Le critère n°1 est trop long : 2001 caractères');

        $this->parser()->parse(TicketFixtures::withCriteria('- [ ] ' . str_repeat('é', 2001)));
    }

    public function testTheLengthIsMeasuredBeforeTheMarkdownIsRemoved(): void
    {
        // 1 999 lettres entre deux paires d'étoiles : 2 003 caractères bruts, 1 999 après nettoyage.
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('Le critère n°1 est trop long : 2003 caractères');

        $this->parser()->parse(TicketFixtures::withCriteria('- [ ] **' . str_repeat('a', 1999) . '**'));
    }

    public function testAContinuationLineCanPushACriterionOverTheMaximum(): void
    {
        $markdown = TicketFixtures::withCriteria('- [ ] ' . str_repeat('a', 1990), '  ' . str_repeat('b', 20));

        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('Le critère n°1 est trop long : 2011 caractères (maximum 2000)');

        $this->parser()->parse($markdown);
    }

    public function testAContinuationLineThatReachesExactlyTheMaximumIsAccepted(): void
    {
        $markdown = TicketFixtures::withCriteria('- [ ] ' . str_repeat('a', 1990), '  ' . str_repeat('b', 9));

        self::assertSame([str_repeat('a', 1990) . ' ' . str_repeat('b', 9)], $this->parser()->parse($markdown));
    }

    #[DataProvider('emphasisCases')]
    public function testEmphasisIsRemovedOnlyWhenMarkersArePaired(string $item, string $expected): void
    {
        self::assertSame([$expected], $this->parser()->parse(TicketFixtures::withCriteria('- [ ] ' . $item)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function emphasisCases(): iterable
    {
        yield 'gras contenant un italique' => ['**a *b* c**', 'a b c'];
        yield 'identifiant avec soulignés' => ['snake_case', 'snake_case'];
        yield 'identifiant avec plusieurs soulignés' => ['le champ my_long_field_name', 'le champ my_long_field_name'];
        yield 'multiplication' => ['2*3*4', '2*3*4'];
        yield 'étoiles collées à un mot' => ['a*b*', 'a*b*'];
        yield 'étoile jamais fermée' => ['*x non fermé', '*x non fermé'];
        yield 'souligné jamais fermé' => ['_x non fermé', '_x non fermé'];
        yield 'gras jamais fermé' => ['**x non fermé', '**x non fermé'];
        yield 'gras soulignés' => ['__a__', 'a'];
        yield 'barré' => ['~~a~~', 'a'];
        yield 'gras et italique ensemble' => ['***a***', 'a'];
        yield 'deux italiques' => ['*a* *b*', 'a b'];
        yield 'deux italiques soulignés' => ['_a_ et _b_', 'a et b'];
        yield 'étoiles entourées d\'espaces' => ['x * y * z', 'x * y * z'];
        yield 'fermeture précédée d\'une espace' => ['*a *', '*a *'];
        yield 'ouverture suivie d\'une espace' => ['* a*', '* a*'];
        yield 'accents dans l\'emphase' => ['**éléphant « œuvre »**', 'éléphant « œuvre »'];
    }

    #[DataProvider('codeSpanCases')]
    public function testCodeSpansAreClosedByARunOfTheSameLength(string $item, string $expected): void
    {
        self::assertSame([$expected], $this->parser()->parse(TicketFixtures::withCriteria('- [ ] ' . $item)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function codeSpanCases(): iterable
    {
        yield 'un accent grave' => ['`a`', 'a'];
        yield 'deux accents graves contenant un accent grave' => ['``a`b``', 'a`b'];
        yield 'trois accents graves contenant deux accents graves' => ['```x``y```', 'x``y'];
        yield 'un accent grave contenant deux accents graves' => ['`a``b`', 'a``b'];
        yield 'deux extraits côte à côte' => ['`a` et ``b``', 'a et b'];
        yield 'markdown conservé dans le code' => ['``a **b** `c` ``', 'a **b** `c`'];
        yield 'ouverture sans fermeture de même longueur' => ['a ``b` c', 'a ``b` c'];
        yield 'accent grave jamais fermé' => ['`a puis du texte', '`a puis du texte'];
        yield 'extrait puis accent grave isolé' => ['`a` puis `b', 'a puis `b'];
    }

    #[DataProvider('linkCases')]
    public function testLinksAndImagesKeepTheirText(string $item, string $expected): void
    {
        self::assertSame([$expected], $this->parser()->parse(TicketFixtures::withCriteria('- [ ] ' . $item)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function linkCases(): iterable
    {
        yield 'deux liens' => ['[a](u) puis [b](v)', 'a puis b'];
        yield 'crochet ouvrant isolé avant un lien' => ['voir [a [b](u)', 'voir [a b'];
        yield 'image puis lien collés' => ['![x](i.png)[y](l)', 'xy'];
        yield 'lien dont l\'adresse contient des soulignés' => ['[doc](https://exemple.test/a_b_c)', 'doc'];
        yield 'lien sans adresse' => ['[a]()', 'a'];
        yield 'parenthèses sans crochets' => ['(a)(b)', '(a)(b)'];
        yield 'crochets sans parenthèses' => ['[a] et [b]', '[a] et [b]'];
        yield 'lien dans du gras' => ['**[a](u)**', 'a'];
    }

    public function testAHugeUnclosedHtmlCommentIsRemovedQuickly(): void
    {
        $markdown = "## Critères d'acceptation\n- [ ] A\n" . str_repeat('<!--', 262_144);
        self::assertGreaterThanOrEqual(1_048_576, strlen($markdown));

        $start = microtime(true);
        $criteria = $this->parser()->parse($markdown);
        $elapsed = microtime(true) - $start;

        self::assertSame(['A'], $criteria);
        self::assertLessThan(1.0, $elapsed, sprintf('Analyse en %.2f s (borne : 1 s).', $elapsed));
    }

    public function testAHugeNumberOfClosedHtmlCommentsIsRemovedQuickly(): void
    {
        $markdown = "## Critères d'acceptation\n- [ ] A\n" . str_repeat('<!-- -->', 131_072) . "- [ ] B\n";
        self::assertGreaterThanOrEqual(1_048_576, strlen($markdown));

        $start = microtime(true);
        $criteria = $this->parser()->parse($markdown);
        $elapsed = microtime(true) - $start;

        self::assertSame(['A', 'B'], $criteria);
        self::assertLessThan(1.0, $elapsed, sprintf('Analyse en %.2f s (borne : 1 s).', $elapsed));
    }

    public function testTwoHundredIdenticalCriteriaAreParsedQuickly(): void
    {
        $markdown = TicketFixtures::withCriteria(...array_fill(0, 200, '- [ ] Doublon'));

        $start = microtime(true);
        $criteria = $this->parser()->parse($markdown);
        $elapsed = microtime(true) - $start;

        self::assertSame(array_fill(0, 200, 'Doublon'), $criteria);
        self::assertLessThan(1.0, $elapsed, sprintf('Analyse en %.2f s (borne : 1 s).', $elapsed));
    }

    public function testTwoHundredCriteriaOfUnclosedEmphasisAtTheMaximumLengthAreParsedWithinTheBound(): void
    {
        $units = ['**a ', '__a ', '*a ', '_a ', '~~a '];
        $lines = [];
        for ($i = 0; $i < 200; ++$i) {
            $unit = $units[$i % count($units)];
            $lines[] = '- [ ] ' . mb_substr(str_repeat($unit, intdiv(2000, strlen($unit)) + 1), 0, 2000);
        }

        $start = microtime(true);
        $criteria = $this->parser()->parse(TicketFixtures::withCriteria(...$lines));
        $elapsed = microtime(true) - $start;

        self::assertCount(200, $criteria);
        self::assertLessThan(5.0, $elapsed, sprintf('Analyse en %.2f s (borne : 5 s ; pire cas connu : environ 0,4 s).', $elapsed));
    }

    private function ticketWithCriteria(int $count): string
    {
        $lines = [];
        for ($i = 1; $i <= $count; ++$i) {
            $lines[] = '- [ ] Critère ' . $i;
        }

        return TicketFixtures::withCriteria(...$lines);
    }

    private static function maxCriterionLength(): int
    {
        return AcceptanceCriteriaParser::MAX_CRITERION_LENGTH;
    }

    public function testItRejectsInvalidUtf8(): void
    {
        $this->expectException(TicketParsingException::class);
        $this->expectExceptionMessage('UTF-8');

        $this->parser()->parse("## Critères d'acceptation\n- [ ] Octet invalide \xFF\xFE\n");
    }

    public function testItIsStateless(): void
    {
        $parser = $this->parser();
        $first = $parser->parse(TicketFixtures::ticketB2());

        self::assertSame(['Seul'], $parser->parse(TicketFixtures::withCriteria('- [ ] Seul')));
        self::assertSame($first, $parser->parse(TicketFixtures::ticketB2()));
    }

    private function parser(): AcceptanceCriteriaParser
    {
        return new AcceptanceCriteriaParser();
    }
}
