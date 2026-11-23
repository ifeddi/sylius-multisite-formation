<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module18Behat;

use App\Formation\Module18Behat\Command\GenerateBehatScenariosCommand;
use App\Formation\Module18Behat\Feature\FeatureRenderer;
use App\Formation\Module18Behat\Feature\FeatureWriter;
use App\Formation\Module18Behat\Ticket\AcceptanceCriteriaParser;
use App\Tests\Formation\Module18Behat\Support\TemporaryProject;
use App\Tests\Formation\Module18Behat\Support\TicketFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

/** Formation M18 : comportement de formation:behat:generate (succès, idempotence, simulation, erreurs, entrée standard). */
final class GenerateBehatScenariosCommandTest extends TestCase
{
    private const MAX_BYTES = 1_048_576;

    private TemporaryProject $tmp;

    protected function setUp(): void
    {
        $this->tmp = new TemporaryProject();
    }

    protected function tearDown(): void
    {
        $this->tmp->remove();
    }

    public function testItGeneratesTheFeatureFileAndReportsARelativePath(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);
        $display = $this->flat($tester->getDisplay());

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('features/Formation/ticket-28.feature', $display);
        self::assertStringContainsString('créé', $display);
        self::assertStringContainsString('8 scénario(s)', $display);
        self::assertStringContainsString('docs/formation/behat.md', $display);
        self::assertStringNotContainsString($this->tmp->root, $display);
        self::assertStringNotContainsString(sys_get_temp_dir(), $display);
        self::assertSame(['features', 'features/Formation', 'features/Formation/ticket-28.feature'], $this->tmp->listProject());

        $content = (string) file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature');
        self::assertStringContainsString('@ticket-28', $content);
        self::assertStringContainsString('Fonctionnalité: Ticket #28', $content);
        self::assertSame(8, substr_count($content, "\n  @todo\n  Scénario: "));
        self::assertStringNotContainsString('Piste', $content, 'Les cases hors de la section des critères sont ignorées.');
    }

    public function testRunningItAgainReportsThatTheFileIsUpToDate(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());
        $this->tester()->execute(['issue' => '28', '--file' => $ticket]);

        $path = $this->tmp->project . '/features/Formation/ticket-28.feature';
        $past = time() - 86_400;
        touch($path, $past);
        clearstatcache();
        $before = file_get_contents($path);

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);
        clearstatcache();

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('déjà à jour', $this->flat($tester->getDisplay()));
        self::assertSame($past, filemtime($path), 'Le fichier n\'est pas réécrit.');
        self::assertSame($before, file_get_contents($path));
    }

    public function testItRefusesToOverwriteADifferentFileWithoutForce(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());
        $path = $this->tmp->writeInProject('features/Formation/ticket-28.feature', "# contenu écrit à la main\n");

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);
        $display = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('--force', $display);
        self::assertStringContainsString('features/Formation/ticket-28.feature', $display);
        self::assertStringNotContainsString($this->tmp->root, $display);
        self::assertSame("# contenu écrit à la main\n", file_get_contents($path));
    }

    public function testForceReplacesADifferentFile(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());
        $path = $this->tmp->writeInProject('features/Formation/ticket-28.feature', "# contenu écrit à la main\n");

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket, '--force' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('remplacé', $this->flat($tester->getDisplay()));
        self::assertStringContainsString('@ticket-28', (string) file_get_contents($path));
        self::assertStringNotContainsString('contenu écrit à la main', (string) file_get_contents($path));
    }

    public function testDryRunWritesNothingAndPrintsTheFile(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket, '--dry-run' => true]);
        $display = $tester->getDisplay();

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertSame([], $this->tmp->listProject(), 'Ni fichier ni dossier créé.');
        self::assertStringContainsString('SIMULATION', $this->flat($display));
        self::assertStringContainsString('Aucune écriture', $this->flat($display));
        self::assertStringContainsString('features/Formation/ticket-28.feature', $this->flat($display));
        self::assertStringContainsString((new FeatureRenderer())->render(28, '', TicketFixtures::criteriaB2()), $display, 'Le contenu complet du fichier est affiché tel quel.');
    }

    public function testDryRunOnAnUpToDateFileChangesNothing(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());
        $this->tester()->execute(['issue' => '28', '--file' => $ticket]);
        $path = $this->tmp->project . '/features/Formation/ticket-28.feature';
        $past = time() - 86_400;
        touch($path, $past);
        clearstatcache();

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket, '--dry-run' => true]);
        clearstatcache();

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('déjà à jour', $this->flat($tester->getDisplay()));
        self::assertSame($past, filemtime($path));
    }

    public function testDryRunWithForceShowsTheReplacementButKeepsTheFile(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());
        $path = $this->tmp->writeInProject('features/Formation/ticket-28.feature', "# à la main\n");

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket, '--dry-run' => true, '--force' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('remplacé', $this->flat($tester->getDisplay()));
        self::assertSame("# à la main\n", file_get_contents($path));
    }

    public function testDryRunWithoutForceOnADifferentFileSucceedsAndShowsWhatWouldBeWritten(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());
        $path = $this->tmp->writeInProject('features/Formation/ticket-28.feature', "# à la main\n");
        $past = time() - 86_400;
        touch($path, $past);
        clearstatcache();

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket, '--dry-run' => true]);
        $display = $tester->getDisplay();
        $flat = $this->flat($display);
        clearstatcache();

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('SIMULATION : features/Formation/ticket-28.feature serait remplacé', $flat);
        self::assertStringContainsString('Le fichier existant diffère : un lancement réel exigerait --force.', $flat);
        self::assertStringContainsString('Aucune écriture', $flat);
        self::assertStringContainsString((new FeatureRenderer())->render(28, '', TicketFixtures::criteriaB2()), $display, 'Le contenu qui serait écrit est affiché.');
        self::assertStringNotContainsString($this->tmp->root, $flat);
        self::assertSame("# à la main\n", file_get_contents($path));
        self::assertSame($past, filemtime($path));
    }

    public function testDryRunWithForceDoesNotMentionThatForceIsRequired(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());
        $this->tmp->writeInProject('features/Formation/ticket-28.feature', "# à la main\n");

        $tester = $this->tester();
        $tester->execute(['issue' => '28', '--file' => $ticket, '--dry-run' => true, '--force' => true]);

        self::assertStringNotContainsString('exigerait --force', $this->flat($tester->getDisplay()));
    }

    public function testDryRunOnANewFileDoesNotMentionAnExistingFile(): void
    {
        $tester = $this->tester();
        $tester->execute(['issue' => '28', '--file' => $this->tmp->writeOutside(TicketFixtures::ticketB2()), '--dry-run' => true]);

        $flat = $this->flat($tester->getDisplay());

        self::assertStringContainsString('serait créé', $flat);
        self::assertStringNotContainsString('diffère', $flat);
    }

    #[DataProvider('symlinkModes')]
    public function testASymlinkedFeatureFileLeavingTheProjectIsRefusedWithoutAbsolutePath(bool $force, bool $dryRun): void
    {
        $outside = $this->tmp->writeOutside("contenu extérieur\n", 'cible.txt');
        mkdir($this->tmp->project . '/features/Formation', 0o777, true);
        if (!@symlink($outside, $this->tmp->project . '/features/Formation/ticket-28.feature')) {
            self::markTestSkipped('Les liens symboliques ne sont pas disponibles ici.');
        }

        $input = ['issue' => '28', '--file' => $this->tmp->writeOutside(TicketFixtures::ticketB2(), 'ticket-source.md')];
        if ($force) {
            $input['--force'] = true;
        }
        if ($dryRun) {
            $input['--dry-run'] = true;
        }

        $tester = $this->tester();
        $exitCode = $tester->execute($input);
        $flat = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Fichier de sortie refusé', $flat);
        self::assertStringNotContainsString($this->tmp->root, $flat);
        self::assertSame("contenu extérieur\n", file_get_contents($outside));
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function symlinkModes(): iterable
    {
        yield 'exécution réelle' => [false, false];
        yield 'avec --force' => [true, false];
        yield 'simulation' => [false, true];
        yield 'simulation avec --force' => [true, true];
    }

    #[DataProvider('invalidIssues')]
    public function testItRejectsAnInvalidIssueNumber(string $issue): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => $issue, '--file' => $ticket]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Numéro d\'issue invalide', $this->flat($tester->getDisplay()));
        self::assertSame([], $this->tmp->listProject());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidIssues(): iterable
    {
        yield 'zéro' => ['0'];
        yield 'zéros' => ['000'];
        yield 'négatif' => ['-1'];
        yield 'lettres' => ['abc'];
        yield 'décimal' => ['1.5'];
        yield 'notation scientifique' => ['1e3'];
        yield 'vide' => [''];
        yield 'espaces' => ['  '];
        yield 'espace avant' => [' 28'];
        yield 'espace après' => ['28 '];
        yield 'avec une lettre' => ['28a'];
        yield 'préfixe dièse' => ['#28'];
        yield 'trop long' => ['1234567890'];
        yield 'très long' => [str_repeat('9', 40)];
        yield 'chemin' => ['../28'];
    }

    #[DataProvider('validIssues')]
    public function testItAcceptsValidIssueNumbers(string $issue, string $expectedFile): void
    {
        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => $issue, '--file' => $this->tmp->writeOutside(TicketFixtures::ticketB2())]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertFileExists($this->tmp->project . '/features/Formation/' . $expectedFile);
    }

    /** @return iterable<string, array{string, string}> */
    public static function validIssues(): iterable
    {
        yield 'un' => ['1', 'ticket-1.feature'];
        yield 'deux chiffres' => ['28', 'ticket-28.feature'];
        yield 'neuf chiffres' => ['999999999', 'ticket-999999999.feature'];
        yield 'zéros de tête' => ['007', 'ticket-7.feature'];
    }

    public function testAnInvalidIssueIsReportedBeforeAMissingFileOption(): void
    {
        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => 'abc']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Numéro d\'issue invalide', $this->flat($tester->getDisplay()));
    }

    #[DataProvider('missingFileOptions')]
    public function testTheFileOptionIsMandatory(?string $file): void
    {
        $tester = $this->tester();
        $exitCode = $tester->execute($file === null ? ['issue' => '28'] : ['issue' => '28', '--file' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('--file', $this->flat($tester->getDisplay()));
        self::assertSame([], $this->tmp->listProject());
    }

    /** @return iterable<string, array{string|null}> */
    public static function missingFileOptions(): iterable
    {
        yield 'option absente' => [null];
        yield 'valeur vide' => [''];
        yield 'espaces' => ['   '];
    }

    public function testAMissingFileFailsWithoutRevealingItsPath(): void
    {
        $missing = $this->tmp->root . '/n-existe-pas.md';

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $missing]);
        $display = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('introuvable', $display);
        self::assertStringNotContainsString($this->tmp->root, $display);
        self::assertStringNotContainsString('n-existe-pas', $display);
        self::assertSame([], $this->tmp->listProject());
    }

    public function testADirectoryInPlaceOfTheFileFailsWithoutRevealingItsPath(): void
    {
        mkdir($this->tmp->root . '/dossier-ticket');

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $this->tmp->root . '/dossier-ticket']);
        $display = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringNotContainsString($this->tmp->root, $display);
        self::assertStringNotContainsString('dossier-ticket', $display);
    }

    public function testAnUnreadableFileFailsWithoutRevealingItsPath(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2(), 'illisible-secret.md');
        chmod($ticket, 0o000);

        try {
            if (is_readable($ticket)) {
                self::markTestSkipped('Le fichier reste lisible (superutilisateur ou système de fichiers sans droits).');
            }

            $tester = $this->tester();
            $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);
            $display = $this->flat($tester->getDisplay());

            self::assertSame(Command::FAILURE, $exitCode);
            self::assertStringNotContainsString($this->tmp->root, $display);
            self::assertStringNotContainsString('illisible-secret', $display);
            self::assertSame([], $this->tmp->listProject());
        } finally {
            chmod($ticket, 0o644);
        }
    }

    public function testATicketWithoutTheSectionFails(): void
    {
        $ticket = $this->tmp->writeOutside("## Contexte\n- [ ] Une case ailleurs\n");

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);
        $display = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Section « ## Critères d\'acceptation » introuvable', $display);
        self::assertSame([], $this->tmp->listProject());
    }

    public function testATicketWithoutAnyCriterionFails(): void
    {
        $ticket = $this->tmp->writeOutside("## Critères d'acceptation\n\nÀ définir.\n\n## Pistes\n- [ ] hors section\n");

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Aucun critère d\'acceptation', $this->flat($tester->getDisplay()));
        self::assertSame([], $this->tmp->listProject());
    }

    public function testATicketThatIsNotValidUtf8Fails(): void
    {
        $ticket = $this->tmp->writeOutside("## Critères d'acceptation\n- [ ] Octet invalide \xFF\n");

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('UTF-8', $this->flat($tester->getDisplay()));
        self::assertSame([], $this->tmp->listProject());
    }

    public function testATicketWithTooManyCriteriaFailsWithAClearMessage(): void
    {
        $lines = [];
        for ($i = 1; $i <= 201; ++$i) {
            $lines[] = '- [ ] Critère ' . $i;
        }
        $ticket = $this->tmp->writeOutside(TicketFixtures::withCriteria(...$lines));

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);
        $flat = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Trop de critères d\'acceptation : 201 (maximum 200). Scinder le ticket.', $flat);
        self::assertStringNotContainsString($this->tmp->root, $flat);
        self::assertSame([], $this->tmp->listProject());
    }

    public function testATicketWithAnOverlongCriterionFailsWithAClearMessage(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::withCriteria('- [ ] Court', '- [ ] ' . str_repeat('x', 2001)));

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket, '--dry-run' => true]);
        $flat = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Le critère n°2 est trop long : 2001 caractères (maximum 2000). Le raccourcir ou le scinder.', $flat);
        self::assertStringNotContainsString($this->tmp->root, $flat);
        self::assertSame([], $this->tmp->listProject());
    }

    public function testTheLimitsAlsoApplyToStandardInput(): void
    {
        [$exitCode, $display] = $this->runWithStdin(TicketFixtures::withCriteria('- [ ] ' . str_repeat('x', 2001)), ['issue' => '28', '--file' => '-']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('est trop long', $this->flat($display));
        self::assertSame([], $this->tmp->listProject());
    }

    public function testATicketAtBothLimitsIsAccepted(): void
    {
        $lines = [];
        for ($i = 1; $i <= 200; ++$i) {
            $lines[] = '- [ ] ' . $i . ' ' . str_repeat('y', 1990);
        }
        $ticket = $this->tmp->writeOutside(TicketFixtures::withCriteria(...$lines));

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('200 scénario(s)', $this->flat($tester->getDisplay()));
    }

    public function testAFileOfExactlyOneMebibyteIsAccepted(): void
    {
        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $this->tmp->writeOutside($this->ticketOfSize(self::MAX_BYTES))]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertFileExists($this->tmp->project . '/features/Formation/ticket-28.feature');
    }

    public function testAFileOfMoreThanOneMebibyteIsRefused(): void
    {
        $ticket = $this->tmp->writeOutside($this->ticketOfSize(self::MAX_BYTES + 1));

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket]);
        $display = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('trop volumineux', $display);
        self::assertStringNotContainsString($this->tmp->root, $display);
        self::assertSame([], $this->tmp->listProject());
    }

    public function testItReadsTheTicketFromStandardInput(): void
    {
        [$exitCode, $display] = $this->runWithStdin(TicketFixtures::ticketB2(), ['issue' => '28', '--file' => '-']);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('8 scénario(s)', $this->flat($display));
        self::assertFileExists($this->tmp->project . '/features/Formation/ticket-28.feature');
    }

    public function testStandardInputAndFileGiveTheSameFeature(): void
    {
        $this->runWithStdin(TicketFixtures::ticketB2(), ['issue' => '28', '--file' => '-']);
        $fromStdin = file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature');

        $this->tester()->execute([
            'issue' => '28',
            '--file' => $this->tmp->writeOutside(TicketFixtures::ticketB2()),
            '--output-dir' => 'features/autre',
        ]);

        self::assertSame($fromStdin, file_get_contents($this->tmp->project . '/features/autre/ticket-28.feature'));
    }

    public function testAnEmptyStandardInputFails(): void
    {
        [$exitCode, $display] = $this->runWithStdin('', ['issue' => '28', '--file' => '-']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('introuvable', $this->flat($display));
        self::assertSame([], $this->tmp->listProject());
    }

    public function testStandardInputWithoutCriteriaFails(): void
    {
        [$exitCode, $display] = $this->runWithStdin("## Critères d'acceptation\n", ['issue' => '28', '--file' => '-']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Aucun critère', $this->flat($display));
    }

    public function testStandardInputOfExactlyOneMebibyteIsAcceptedAndOneByteMoreIsRefused(): void
    {
        [$okCode] = $this->runWithStdin($this->ticketOfSize(self::MAX_BYTES), ['issue' => '28', '--file' => '-']);
        [$tooBigCode, $display] = $this->runWithStdin($this->ticketOfSize(self::MAX_BYTES + 1), ['issue' => '29', '--file' => '-']);

        self::assertSame(Command::SUCCESS, $okCode);
        self::assertSame(Command::FAILURE, $tooBigCode);
        self::assertStringContainsString('trop volumineux', $this->flat($display));
        self::assertFileDoesNotExist($this->tmp->project . '/features/Formation/ticket-29.feature');
    }

    public function testDryRunWorksWithStandardInput(): void
    {
        [$exitCode, $display] = $this->runWithStdin(TicketFixtures::ticketB2(), ['issue' => '28', '--file' => '-', '--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('Scénario: Les scénarios générés sont des squelettes étiquetés @todo', $display);
        self::assertSame([], $this->tmp->listProject());
    }

    #[DataProvider('forbiddenOutputDirectories')]
    public function testAForbiddenOutputDirectoryFailsWithoutWriting(string $directory): void
    {
        $tester = $this->tester();
        $exitCode = $tester->execute([
            'issue' => '28',
            '--file' => $this->tmp->writeOutside(TicketFixtures::ticketB2()),
            '--output-dir' => $directory,
        ]);
        $display = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Dossier de sortie refusé', $display);
        self::assertStringNotContainsString($this->tmp->root, $display);
        self::assertSame([], $this->tmp->listProject());
        self::assertSame([], glob($this->tmp->root . '/*/ticket-28.feature') ?: []);
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenOutputDirectories(): iterable
    {
        yield 'parent' => ['..'];
        yield 'remontée' => ['a/../../x'];
        yield 'absolu' => ['/tmp/formation-m18-interdit'];
        yield 'absolu windows' => ['C:\\x'];
        yield 'vide' => [''];
        yield 'hors de features' => ['src'];
        yield 'dossier caché' => ['.cache'];
        yield 'casse différente' => ['Features/x'];
        yield 'préfixe commun' => ['features2'];
    }

    public function testADirectoryOutsideFeaturesIsExplainedWithoutAbsolutePath(): void
    {
        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $this->tmp->writeOutside(TicketFixtures::ticketB2()), '--output-dir' => 'src/Formation']);
        $flat = $this->flat($tester->getDisplay());

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('seul le dossier features ou l\'un de ses sous-dossiers est admis', $flat);
        self::assertStringNotContainsString($this->tmp->root, $flat);
        self::assertSame([], $this->tmp->listProject());
    }

    public function testACustomOutputDirectoryIsUsed(): void
    {
        $tester = $this->tester();
        $exitCode = $tester->execute([
            'issue' => '28',
            '--file' => $this->tmp->writeOutside(TicketFixtures::ticketB2()),
            '--output-dir' => 'features/Autre',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('features/Autre/ticket-28.feature', $this->flat($tester->getDisplay()));
        self::assertFileExists($this->tmp->project . '/features/Autre/ticket-28.feature');
        self::assertFileDoesNotExist($this->tmp->project . '/features/Formation/ticket-28.feature');
    }

    public function testTheTitleOptionNamesTheFeature(): void
    {
        $this->tester()->execute([
            'issue' => '28',
            '--file' => $this->tmp->writeOutside(TicketFixtures::ticketB2()),
            '--title' => 'Générateur de squelettes',
        ]);

        $content = (string) file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature');

        self::assertStringContainsString("\nFonctionnalité: Générateur de squelettes\n", $content);
        self::assertStringNotContainsString('Fonctionnalité: Ticket #28', $content);
    }

    #[DataProvider('absentTitles')]
    public function testTheDefaultTitleIsTicketNumber(?string $title): void
    {
        $input = ['issue' => '28', '--file' => $this->tmp->writeOutside(TicketFixtures::ticketB2())];
        if (null !== $title) {
            $input['--title'] = $title;
        }

        $this->tester()->execute($input);

        self::assertStringContainsString("\nFonctionnalité: Ticket #28\n", (string) file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature'));
    }

    /** @return iterable<string, array{string|null}> */
    public static function absentTitles(): iterable
    {
        yield 'option absente' => [null];
        yield 'titre vide' => [''];
        yield 'titre d\'espaces' => ['   '];
    }

    public function testFormattingTagsOfTheTicketAreNotInterpretedInTheOutput(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::withCriteria(
            '- [ ] Afficher <error>boom</error> et <info>ok</info> sans interprétation',
            '- [ ] Un second <comment>critère</comment>',
        ));

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket, '--dry-run' => true, '--title' => '<info>Titre</info>']);
        $display = $tester->getDisplay();

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('Scénario: Afficher <error>boom</error> et <info>ok</info> sans interprétation', $display);
        self::assertStringContainsString('Scénario: Un second <comment>critère</comment>', $display);
        self::assertStringContainsString('Fonctionnalité: <info>Titre</info>', $display);
    }

    public function testFormattingTagsInTheOutputDirectoryAreNotInterpretedInTheReport(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());

        $created = $this->tester();
        $createdCode = $created->execute(['issue' => '28', '--file' => $ticket, '--output-dir' => 'features/<error>x</error>']);

        self::assertSame(Command::SUCCESS, $createdCode);
        $this->assertShownLiterally('features/<error>x</error>/ticket-28.feature', $created->getDisplay());

        $again = $this->tester();
        $againCode = $again->execute(['issue' => '28', '--file' => $ticket, '--output-dir' => 'features/<error>x</error>']);

        self::assertSame(Command::SUCCESS, $againCode);
        $this->assertShownLiterally('features/<error>x</error>/ticket-28.feature', $again->getDisplay());

        $dry = $this->tester();
        $dry->execute(['issue' => '29', '--file' => $ticket, '--output-dir' => 'features/<info>y</info>', '--dry-run' => true]);

        $this->assertShownLiterally('features/<info>y</info>/ticket-29.feature', $dry->getDisplay());
    }

    public function testFormattingTagsInAnErrorMessageAreNotInterpreted(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());
        mkdir($this->tmp->project . '/features/<error>x</error>/ticket-28.feature', 0o777, true);

        $tester = $this->tester();
        $exitCode = $tester->execute(['issue' => '28', '--file' => $ticket, '--output-dir' => 'features/<error>x</error>']);

        self::assertSame(Command::FAILURE, $exitCode);
        $this->assertShownLiterally('features/<error>x</error>/ticket-28.feature', $tester->getDisplay());
    }

    public function testTheRawDryRunOutputAndTheWrittenFileNeverContainEscapeOrFormatCharacters(): void
    {
        $ticket = $this->tmp->writeOutside(TicketFixtures::withCriteria(
            "- [ ] \x1b[31mRouge\x1b[0m puis \x1b]0;titre\x07normal",
            "- [ ] Nul\0 et bidi \u{202E}inversé\u{200B} et fin\x1b[2J",
            "- [ ] Tabulation\tet\x1b[1;1Hposition",
        ));
        $title = "Titre \x1b[1mgras\x1b[0m\u{202E} \x1b]8;;http://x.test\x1b\\lien\x1b]8;;\x1b\\";

        $dry = $this->tester();
        $dryCode = $dry->execute(['issue' => '28', '--file' => $ticket, '--title' => $title, '--dry-run' => true]);
        $display = $dry->getDisplay();

        self::assertSame(Command::SUCCESS, $dryCode);
        self::assertSame(1, preg_match('/^Fonctionnalité: Titre gras lien$/m', $display), 'Le titre est nettoyé.');
        self::assertSame(0, preg_match('/[\p{Cc}\p{Cf}]/u', str_replace(["\n", "\r"], '', $display)), 'Aucun caractère de contrôle ou de format dans l\'affichage.');
        self::assertStringNotContainsString("\x1b", $display);
        self::assertStringNotContainsString("\0", $display);

        $this->tester()->execute(['issue' => '28', '--file' => $ticket, '--title' => $title]);
        $written = (string) file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature');

        self::assertSame(0, preg_match('/[\p{Cc}\p{Cf}]/u', str_replace("\n", '', $written)));
        self::assertSame(3, substr_count($written, "\n  @todo\n  Scénario: "));
    }

    public function testTheRealRepositoryIsNeverTouched(): void
    {
        $before = $this->snapshotOfTheRepositoryFeatures();
        $ticket = $this->tmp->writeOutside(TicketFixtures::ticketB2());

        $this->tester()->execute(['issue' => '28', '--file' => $ticket]);
        $this->tester()->execute(['issue' => '28', '--file' => $ticket, '--force' => true]);
        $this->tester()->execute(['issue' => '28', '--file' => $ticket, '--dry-run' => true]);
        $this->tester()->execute(['issue' => '29', '--file' => $ticket, '--output-dir' => '../x']);
        $this->runWithStdin(TicketFixtures::ticketB2(), ['issue' => '11', '--file' => '-', '--force' => true]);

        self::assertSame($before, $this->snapshotOfTheRepositoryFeatures());
        self::assertFileExists($this->tmp->project . '/features/Formation/ticket-11.feature');
    }

    public function testTheCommandIsNamedAndDocumented(): void
    {
        $command = $this->command();

        self::assertSame('formation:behat:generate', $command->getName());
        foreach (['file', 'title', 'output-dir', 'force', 'dry-run'] as $option) {
            self::assertTrue($command->getDefinition()->hasOption($option), $option);
        }
        self::assertTrue($command->getDefinition()->getArgument('issue')->isRequired());
        self::assertSame('features/Formation', $command->getDefinition()->getOption('output-dir')->getDefault());
    }

    private function command(): GenerateBehatScenariosCommand
    {
        return new GenerateBehatScenariosCommand(
            new AcceptanceCriteriaParser(),
            new FeatureRenderer(),
            new FeatureWriter($this->tmp->project),
        );
    }

    private function tester(): CommandTester
    {
        return new CommandTester($this->command());
    }

    /**
     * Exécute la commande avec une entrée standard simulée (flux en mémoire, comme StreamableInputInterface::setStream).
     *
     * @param array<string, string|bool> $input
     *
     * @return array{int, string} code de retour et sortie
     */
    private function runWithStdin(string $stdin, array $input): array
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $stdin);
        rewind($stream);

        $arrayInput = new ArrayInput($input);
        $arrayInput->setStream($stream);
        $arrayInput->setInteractive(false);
        $output = new BufferedOutput();

        $exitCode = $this->command()->run($arrayInput, $output);
        fclose($stream);

        return [$exitCode, $output->fetch()];
    }

    /** Texte du ticket B-2 complété pour atteindre exactement la taille demandée, en octets. */
    private function ticketOfSize(int $bytes): string
    {
        $head = "## Contexte\n";
        $tail = "\n" . TicketFixtures::withCriteria('- [ ] Un critère');
        $padding = str_repeat('x', $bytes - strlen($head) - strlen($tail));
        $ticket = $head . $padding . $tail;

        self::assertSame($bytes, strlen($ticket));

        return $ticket;
    }

    /** Les messages d'un bloc SymfonyStyle sont découpés à la largeur du terminal : on compare à espaces normalisées. */
    private function flat(string $display): string
    {
        return trim((string) preg_replace('/\s+/', ' ', str_replace(' ! ', ' ', $display)));
    }

    /** La balise est affichée telle quelle : ni interprétée (elle serait absente), ni précédée d'un antislash d'échappement. */
    private function assertShownLiterally(string $expected, string $display): void
    {
        $flat = $this->flat($display);

        self::assertStringContainsString($expected, $flat);
        self::assertStringNotContainsString('\\<', $flat);
        self::assertStringNotContainsString('\\>', $flat);
    }

    /** @return array<string, string> empreinte de chaque fichier ou dossier de features/ du vrai dépôt */
    private function snapshotOfTheRepositoryFeatures(): array
    {
        $directory = dirname(__DIR__, 3) . '/features';
        if (!is_dir($directory)) {
            return [];
        }

        $snapshot = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $entry) {
            \assert($entry instanceof \SplFileInfo);
            $snapshot[$entry->getPathname()] = $entry->isFile()
                ? md5_file($entry->getPathname()) . '@' . $entry->getMTime()
                : 'dir@' . $entry->getMTime();
        }
        ksort($snapshot);

        return $snapshot;
    }
}
