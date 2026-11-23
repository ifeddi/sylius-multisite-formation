<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module18Behat;

use App\Formation\Module18Behat\Feature\FeatureWriteException;
use App\Formation\Module18Behat\Feature\FeatureWriter;
use App\Formation\Module18Behat\Feature\WriteStatus;
use App\Tests\Formation\Module18Behat\Support\FailingFilesystem;
use App\Tests\Formation\Module18Behat\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Exception\IOException;

/** Formation M18 : écriture idempotente, sans écrasement par surprise, confinée au projet. */
final class FeatureWriterTest extends TestCase
{
    private const CONTENT = "# language: fr\n@ticket-28\nFonctionnalité: Ticket #28\n";

    private const OTHER_CONTENT = "# language: fr\n@ticket-28\nFonctionnalité: Autre\n";

    private TemporaryProject $tmp;

    protected function setUp(): void
    {
        $this->tmp = new TemporaryProject();
    }

    protected function tearDown(): void
    {
        $this->tmp->remove();
    }

    public function testItCreatesTheFileAndItsDirectory(): void
    {
        $result = $this->writer()->write(28, self::CONTENT);

        self::assertSame(WriteStatus::Created, $result->status);
        self::assertSame('features/Formation/ticket-28.feature', $result->relativePath);
        self::assertFalse($result->dryRun);
        self::assertSame(self::CONTENT, file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature'));
        self::assertSame(['features', 'features/Formation', 'features/Formation/ticket-28.feature'], $this->tmp->listProject());
    }

    public function testTheFileNameDependsOnTheIssueNumber(): void
    {
        self::assertSame('ticket-28.feature', FeatureWriter::fileName(28));
        self::assertSame('ticket-1.feature', FeatureWriter::fileName(1));

        $writer = $this->writer();
        $writer->write(1, "un\n");
        $writer->write(2, "deux\n");

        self::assertSame("un\n", file_get_contents($this->tmp->project . '/features/Formation/ticket-1.feature'));
        self::assertSame("deux\n", file_get_contents($this->tmp->project . '/features/Formation/ticket-2.feature'));
    }

    public function testItWritesInACustomDirectory(): void
    {
        $result = $this->writer()->write(5, self::CONTENT, 'features/Autre/Sous');

        self::assertSame('features/Autre/Sous/ticket-5.feature', $result->relativePath);
        self::assertFileExists($this->tmp->project . '/features/Autre/Sous/ticket-5.feature');
    }

    public function testASecondWriteWithTheSameContentIsUpToDateAndDoesNotTouchTheFile(): void
    {
        $writer = $this->writer();
        $writer->write(28, self::CONTENT);
        $path = $this->tmp->project . '/features/Formation/ticket-28.feature';
        $past = time() - 86_400;
        self::assertTrue(touch($path, $past));
        clearstatcache();

        $second = $writer->write(28, self::CONTENT);
        $third = $writer->write(28, self::CONTENT);
        clearstatcache();

        self::assertSame(WriteStatus::UpToDate, $second->status);
        self::assertSame(WriteStatus::UpToDate, $third->status);
        self::assertSame($past, filemtime($path), 'Le fichier n\'a pas été réécrit.');
        self::assertSame(self::CONTENT, file_get_contents($path));
    }

    public function testADifferentContentIsRefusedWithoutForce(): void
    {
        $this->writer()->write(28, self::CONTENT);
        $path = $this->tmp->project . '/features/Formation/ticket-28.feature';

        try {
            $this->writer()->write(28, self::OTHER_CONTENT);
            self::fail('Un contenu différent doit être refusé sans --force.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('--force', $exception->getMessage());
            self::assertStringContainsString('features/Formation/ticket-28.feature', $exception->getMessage());
            $this->assertNoAbsolutePath($exception->getMessage());
        }

        self::assertSame(self::CONTENT, file_get_contents($path), 'Le fichier existant est intact.');
    }

    public function testForceOverwritesADifferentContentAtomically(): void
    {
        $this->writer()->write(28, self::CONTENT);

        $result = $this->writer()->write(28, self::OTHER_CONTENT, force: true);

        self::assertSame(WriteStatus::Overwritten, $result->status);
        self::assertSame(self::OTHER_CONTENT, file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature'));
        self::assertSame(['features', 'features/Formation', 'features/Formation/ticket-28.feature'], $this->tmp->listProject(), 'Aucun fichier temporaire ne reste.');
    }

    public function testForceDoesNotRewriteAnUpToDateFile(): void
    {
        $this->writer()->write(28, self::CONTENT);
        $path = $this->tmp->project . '/features/Formation/ticket-28.feature';
        $past = time() - 86_400;
        touch($path, $past);
        clearstatcache();

        $result = $this->writer()->write(28, self::CONTENT, force: true);
        clearstatcache();

        self::assertSame(WriteStatus::UpToDate, $result->status);
        self::assertSame($past, filemtime($path));
    }

    public function testAnExistingFileWithWindowsLineEndingsIsUpToDate(): void
    {
        $path = $this->tmp->writeInProject('features/Formation/ticket-28.feature', str_replace("\n", "\r\n", self::CONTENT));

        $result = $this->writer()->write(28, self::CONTENT);

        self::assertSame(WriteStatus::UpToDate, $result->status);
        self::assertSame(str_replace("\n", "\r\n", self::CONTENT), file_get_contents($path), 'Le fichier CRLF n\'est pas réécrit.');
    }

    public function testAnExistingFileWithWindowsLineEndingsAndAnotherContentIsRefused(): void
    {
        $this->tmp->writeInProject('features/Formation/ticket-28.feature', str_replace("\n", "\r\n", self::OTHER_CONTENT));

        $this->expectException(FeatureWriteException::class);
        $this->expectExceptionMessage('--force');

        $this->writer()->write(28, self::CONTENT);
    }

    public function testDryRunCreatesNeitherFileNorDirectory(): void
    {
        $result = $this->writer()->write(28, self::CONTENT, dryRun: true);

        self::assertSame(WriteStatus::Created, $result->status);
        self::assertTrue($result->dryRun);
        self::assertSame([], $this->tmp->listProject());
        self::assertDirectoryDoesNotExist($this->tmp->project . '/features');
    }

    public function testDryRunOnAnUpToDateFileReportsItAndChangesNothing(): void
    {
        $this->writer()->write(28, self::CONTENT);
        $path = $this->tmp->project . '/features/Formation/ticket-28.feature';
        $past = time() - 86_400;
        touch($path, $past);
        clearstatcache();

        $result = $this->writer()->write(28, self::CONTENT, dryRun: true);
        clearstatcache();

        self::assertSame(WriteStatus::UpToDate, $result->status);
        self::assertTrue($result->dryRun);
        self::assertSame($past, filemtime($path));
    }

    public function testDryRunWithForceReportsTheOverwriteButKeepsTheFile(): void
    {
        $this->writer()->write(28, self::CONTENT);

        $result = $this->writer()->write(28, self::OTHER_CONTENT, force: true, dryRun: true);

        self::assertSame(WriteStatus::Overwritten, $result->status);
        self::assertTrue($result->dryRun);
        self::assertSame(self::CONTENT, file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature'));
    }

    public function testDryRunWithoutForceOnADifferentFileReportsWouldOverwriteAndKeepsTheFile(): void
    {
        $this->writer()->write(28, self::CONTENT);
        $path = $this->tmp->project . '/features/Formation/ticket-28.feature';
        $past = time() - 86_400;
        touch($path, $past);
        clearstatcache();

        $result = $this->writer()->write(28, self::OTHER_CONTENT, dryRun: true);
        clearstatcache();

        self::assertSame(WriteStatus::WouldOverwrite, $result->status);
        self::assertTrue($result->dryRun);
        self::assertSame('features/Formation/ticket-28.feature', $result->relativePath);
        self::assertSame(self::CONTENT, file_get_contents($path));
        self::assertSame($past, filemtime($path));
        self::assertSame(['features', 'features/Formation', 'features/Formation/ticket-28.feature'], $this->tmp->listProject());
    }

    public function testARealRunWithoutForceStillRefusesADifferentFile(): void
    {
        $this->writer()->write(28, self::CONTENT);

        try {
            $this->writer()->write(28, self::OTHER_CONTENT, dryRun: false);
            self::fail('Un contenu différent doit être refusé sans --force.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('--force', $exception->getMessage());
        }

        self::assertSame(self::CONTENT, file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature'));
    }

    #[DataProvider('forbiddenDirectories')]
    public function testItRefusesForbiddenOutputDirectories(string $directory): void
    {
        try {
            $this->writer()->write(28, self::CONTENT, $directory);
            self::fail(sprintf('Le dossier %s doit être refusé.', json_encode($directory)));
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('refusé', $exception->getMessage());
            $this->assertNoAbsolutePath($exception->getMessage());
        }

        self::assertSame([], $this->tmp->listProject(), 'Rien n\'est créé dans le projet.');
        self::assertSame([], glob($this->tmp->root . '/*.feature') ?: []);
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenDirectories(): iterable
    {
        yield 'vide' => [''];
        yield 'espaces' => ['   '];
        yield 'point seul' => ['.'];
        yield 'points et barres' => ['././/'];
        yield 'racine' => ['/'];
        yield 'absolu unix' => ['/x'];
        yield 'absolu unix profond' => ['/tmp/formation'];
        yield 'absolu unix sous features' => ['/features/x'];
        yield 'absolu antislash' => ['\x'];
        yield 'absolu windows antislash' => ['C:\x'];
        yield 'absolu windows barre' => ['C:/x'];
        yield 'lecteur windows minuscule' => ['d:x'];
        yield 'octet nul' => ["features\0/x"];
        yield 'octet nul seul' => ["\0"];
        yield 'parent' => ['..'];
        yield 'parent puis dossier' => ['../x'];
        yield 'dossier puis parent' => ['a/..'];
        yield 'remontée au-delà de la racine' => ['a/../../x'];
        yield 'parent au milieu' => ['features/../x'];
        yield 'parent sous features' => ['features/..'];
        yield 'parent et retour dans features' => ['features/../features/x'];
        yield 'parent avec antislash' => ['a\..\x'];
        yield 'parent et point' => ['./../x'];
        yield 'parent entouré d\'espaces de tête' => ['  ../x'];
    }

    #[DataProvider('directoriesOutsideFeatures')]
    public function testItOnlyWritesUnderTheFeaturesDirectory(string $directory): void
    {
        try {
            $this->writer()->write(28, self::CONTENT, $directory);
            self::fail(sprintf('Le dossier %s est hors de features/ et doit être refusé.', $directory));
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('seul le dossier features ou l\'un de ses sous-dossiers est admis', $exception->getMessage());
            $this->assertNoAbsolutePath($exception->getMessage());
        }

        self::assertSame([], $this->tmp->listProject(), 'Rien n\'est créé dans le projet.');
    }

    /** @return iterable<string, array{string}> */
    public static function directoriesOutsideFeatures(): iterable
    {
        yield 'dossier caché' => ['.cache'];
        yield 'sources' => ['src'];
        yield 'sources profondes' => ['src/Formation'];
        yield 'majuscule' => ['Features/x'];
        yield 'tout en majuscules' => ['FEATURES'];
        yield 'préfixe commun' => ['features2'];
        yield 'préfixe commun avec sous-dossier' => ['featuresx/y'];
        yield 'features en sous-dossier' => ['x/features'];
        yield 'features en sous-sous-dossier' => ['a/b/features/c'];
        yield 'racine du projet par un point' => ['./src'];
        yield 'antislash hors features' => ['src\features'];
        yield 'deux points au milieu d\'un nom' => ['a..b'];
        yield 'features suivi d\'un point' => ['features.'];
    }

    #[DataProvider('acceptedDirectories')]
    public function testItAcceptsFeaturesAndItsSubdirectories(string $directory, string $expectedRelativePath): void
    {
        $result = $this->writer()->write(3, self::CONTENT, $directory);

        self::assertSame($expectedRelativePath, $result->relativePath);
        self::assertFileExists($this->tmp->project . '/' . $expectedRelativePath);
    }

    /** @return iterable<string, array{string, string}> */
    public static function acceptedDirectories(): iterable
    {
        yield 'features seul' => ['features', 'features/ticket-3.feature'];
        yield 'features/Formation' => ['features/Formation', 'features/Formation/ticket-3.feature'];
        yield 'sous-dossiers' => ['features/a/b', 'features/a/b/ticket-3.feature'];
        yield 'point en tête' => ['./features/x', 'features/x/ticket-3.feature'];
        yield 'point et barres redondantes' => ['./features//Formation/', 'features/Formation/ticket-3.feature'];
        yield 'antislash converti' => ['features\a\b', 'features/a/b/ticket-3.feature'];
        yield 'espaces autour' => ['  features/x  ', 'features/x/ticket-3.feature'];
        yield 'deux points au milieu d\'un nom' => ['features/a..b', 'features/a..b/ticket-3.feature'];
        yield 'deux points en tête d\'un nom' => ['features/..a', 'features/..a/ticket-3.feature'];
        yield 'deux points en fin de nom' => ['features/a../b', 'features/a../b/ticket-3.feature'];
        yield 'trois points' => ['features/...', 'features/.../ticket-3.feature'];
        yield 'dossier caché sous features' => ['features/.cache', 'features/.cache/ticket-3.feature'];
        yield 'majuscules dans un sous-dossier' => ['features/Features', 'features/Features/ticket-3.feature'];
    }

    public function testASymlinkLeavingTheProjectIsRefused(): void
    {
        $outside = $this->tmp->root . '/outside';
        mkdir($outside);
        mkdir($this->tmp->project . '/features');
        $this->symlinkOrSkip($outside, $this->tmp->project . '/features/sortie');

        foreach (['features/sortie', 'features/sortie/profond/encore'] as $directory) {
            try {
                $this->writer()->write(28, self::CONTENT, $directory);
                self::fail(sprintf('Le dossier %s sort du projet et doit être refusé.', $directory));
            } catch (FeatureWriteException $exception) {
                self::assertStringContainsString('sort du projet', $exception->getMessage());
                $this->assertNoAbsolutePath($exception->getMessage());
            }
        }

        self::assertSame([], array_values(array_diff((array) scandir($outside), ['.', '..'])), 'Rien n\'est écrit hors du projet.');
    }

    public function testASymlinkLeavingTheProjectIsRefusedEvenInDryRun(): void
    {
        $outside = $this->tmp->root . '/outside';
        mkdir($outside);
        mkdir($this->tmp->project . '/features');
        $this->symlinkOrSkip($outside, $this->tmp->project . '/features/sortie');

        try {
            $this->writer()->write(28, self::CONTENT, 'features/sortie', dryRun: true);
            self::fail('Un lien sortant doit être refusé, même en simulation.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('sort du projet', $exception->getMessage());
        }
    }

    public function testASymlinkAtTheRootOfFeaturesLeavingTheProjectIsRefused(): void
    {
        $outside = $this->tmp->root . '/outside';
        mkdir($outside);
        $this->symlinkOrSkip($outside, $this->tmp->project . '/features');

        try {
            $this->writer()->write(28, self::CONTENT, 'features/Formation');
            self::fail('Un dossier features qui est un lien sortant doit être refusé.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('sort du projet', $exception->getMessage());
        }

        self::assertSame([], array_values(array_diff((array) scandir($outside), ['.', '..'])));
    }

    public function testASymlinkInsideTheProjectIsAccepted(): void
    {
        mkdir($this->tmp->project . '/features/reel', 0o777, true);
        $this->symlinkOrSkip($this->tmp->project . '/features/reel', $this->tmp->project . '/features/alias');

        $result = $this->writer()->write(28, self::CONTENT, 'features/alias/sous');

        self::assertSame('features/alias/sous/ticket-28.feature', $result->relativePath);
        self::assertFileExists($this->tmp->project . '/features/reel/sous/ticket-28.feature');
    }

    public function testADanglingSymlinkIsRefused(): void
    {
        mkdir($this->tmp->project . '/features');
        $this->symlinkOrSkip($this->tmp->root . '/n-existe-pas', $this->tmp->project . '/features/casse');

        try {
            $this->writer()->write(28, self::CONTENT, 'features/casse');
            self::fail('Un lien symbolique cassé doit être refusé.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('lien symbolique invalide', $exception->getMessage());
        }
    }

    /** @return iterable<string, array{bool, bool}> force et dry-run */
    public static function allModes(): iterable
    {
        yield 'exécution réelle' => [false, false];
        yield 'avec --force' => [true, false];
        yield 'simulation' => [false, true];
        yield 'simulation avec --force' => [true, true];
    }

    #[DataProvider('allModes')]
    public function testAFeatureFileThatIsASymlinkLeavingTheProjectIsRefusedAndNeverWrittenThrough(bool $force, bool $dryRun): void
    {
        $outsideFile = $this->tmp->writeOutside("contenu extérieur\n", 'cible.txt');
        mkdir($this->tmp->project . '/features/Formation', 0o777, true);
        $link = $this->tmp->project . '/features/Formation/ticket-28.feature';
        $this->symlinkOrSkip($outsideFile, $link);

        try {
            $this->writer()->write(28, self::CONTENT, force: $force, dryRun: $dryRun);
            self::fail('Un lien symbolique qui sort du projet doit être refusé.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('refusé', $exception->getMessage());
            self::assertStringContainsString('features/Formation/ticket-28.feature', $exception->getMessage());
            $this->assertNoAbsolutePath($exception->getMessage());
        }

        self::assertSame("contenu extérieur\n", file_get_contents($outsideFile), 'Le fichier visé par le lien, hors du projet, n\'est pas modifié.');
        self::assertTrue(is_link($link));
        self::assertSame(['cible.txt', 'project'], array_values(array_diff((array) scandir($this->tmp->root), ['.', '..'])));
    }

    #[DataProvider('allModes')]
    public function testAFeatureFileThatIsABrokenSymlinkIsRefusedAndNothingIsCreated(bool $force, bool $dryRun): void
    {
        mkdir($this->tmp->project . '/features/Formation', 0o777, true);
        $link = $this->tmp->project . '/features/Formation/ticket-28.feature';
        $this->symlinkOrSkip($this->tmp->root . '/cible-absente.txt', $link);

        try {
            $this->writer()->write(28, self::CONTENT, force: $force, dryRun: $dryRun);
            self::fail('Un lien symbolique cassé doit être refusé.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('refusé', $exception->getMessage());
            self::assertStringContainsString('cassé', $exception->getMessage());
            $this->assertNoAbsolutePath($exception->getMessage());
        }

        self::assertFileDoesNotExist($this->tmp->root . '/cible-absente.txt');
        self::assertTrue(is_link($link));
    }

    public function testAFeatureFileThatIsASymlinkInsideTheProjectIsOverwrittenThroughWithForce(): void
    {
        $target = $this->tmp->writeInProject('reel/cible.feature', self::CONTENT);
        mkdir($this->tmp->project . '/features/Formation', 0o777, true);
        $link = $this->tmp->project . '/features/Formation/ticket-28.feature';
        $this->symlinkOrSkip($target, $link);

        $result = $this->writer()->write(28, self::OTHER_CONTENT, force: true);

        self::assertSame(WriteStatus::Overwritten, $result->status);
        self::assertSame(self::OTHER_CONTENT, file_get_contents($target), 'La vraie cible est écrasée.');
        self::assertTrue(is_link($link), 'Le lien lui-même est conservé.');
    }

    public function testAFeatureFileThatIsASymlinkInsideTheProjectFollowsTheUsualRules(): void
    {
        $target = $this->tmp->writeInProject('reel/cible.feature', self::CONTENT);
        mkdir($this->tmp->project . '/features/Formation', 0o777, true);
        $this->symlinkOrSkip($target, $this->tmp->project . '/features/Formation/ticket-28.feature');

        self::assertSame(WriteStatus::UpToDate, $this->writer()->write(28, self::CONTENT)->status);
        self::assertSame(WriteStatus::WouldOverwrite, $this->writer()->write(28, self::OTHER_CONTENT, dryRun: true)->status);
        self::assertSame(self::CONTENT, file_get_contents($target));

        try {
            $this->writer()->write(28, self::OTHER_CONTENT);
            self::fail('Un contenu différent doit être refusé sans --force.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('--force', $exception->getMessage());
        }

        self::assertSame(self::CONTENT, file_get_contents($target));
    }

    public function testAFileInPlaceOfTheOutputDirectoryFailsWithoutAbsolutePath(): void
    {
        $this->tmp->writeInProject('features', 'je suis un fichier');

        foreach (['features', 'features/Formation'] as $directory) {
            try {
                $this->writer()->write(28, self::CONTENT, $directory);
                self::fail('Un fichier à la place du dossier doit provoquer une erreur.');
            } catch (FeatureWriteException $exception) {
                $this->assertNoAbsolutePath($exception->getMessage());
            }
        }

        self::assertSame('je suis un fichier', file_get_contents($this->tmp->project . '/features'));
    }

    public function testADirectoryInPlaceOfTheFeatureFileIsRefused(): void
    {
        mkdir($this->tmp->project . '/features/Formation/ticket-28.feature', 0o777, true);

        try {
            $this->writer()->write(28, self::CONTENT, force: true);
            self::fail('Un dossier à la place du fichier doit provoquer une erreur.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('features/Formation/ticket-28.feature', $exception->getMessage());
            $this->assertNoAbsolutePath($exception->getMessage());
        }

        self::assertDirectoryExists($this->tmp->project . '/features/Formation/ticket-28.feature');
    }

    public function testAWriteFailureIsReportedWithoutAbsolutePath(): void
    {
        $writer = new FeatureWriter($this->tmp->project, new FailingFilesystem(failReads: false, failWrites: true));

        try {
            $writer->write(28, self::CONTENT);
            self::fail('Un échec d\'écriture doit lever une exception.');
        } catch (FeatureWriteException $exception) {
            self::assertStringContainsString('features/Formation/ticket-28.feature', $exception->getMessage());
            $this->assertNoAbsolutePath($exception->getMessage());
            self::assertInstanceOf(IOException::class, $exception->getPrevious());
        }
    }

    public function testAReadFailureOnAnExistingFileIsReportedWithoutAbsolutePath(): void
    {
        $this->tmp->writeInProject('features/Formation/ticket-28.feature', self::CONTENT);
        $writer = new FeatureWriter($this->tmp->project, new FailingFilesystem(failReads: true, failWrites: false));

        try {
            $writer->write(28, self::CONTENT);
            self::fail('Un échec de lecture doit lever une exception.');
        } catch (FeatureWriteException $exception) {
            $this->assertNoAbsolutePath($exception->getMessage());
        }

        self::assertSame(self::CONTENT, file_get_contents($this->tmp->project . '/features/Formation/ticket-28.feature'));
    }

    public function testARealUnwritableDirectoryIsReportedWithoutAbsolutePath(): void
    {
        $directory = $this->tmp->project . '/features/Formation';
        mkdir($directory, 0o777, true);
        chmod($directory, 0o555);

        try {
            if (is_writable($directory)) {
                self::markTestSkipped('Le dossier reste modifiable (superutilisateur ou système de fichiers sans droits).');
            }

            try {
                $this->writer()->write(28, self::CONTENT);
                self::fail('Écrire dans un dossier en lecture seule doit lever une exception.');
            } catch (FeatureWriteException $exception) {
                $this->assertNoAbsolutePath($exception->getMessage());
            }
        } finally {
            chmod($directory, 0o755);
        }
    }

    public function testAMissingProjectRootFailsWithoutAbsolutePath(): void
    {
        $writer = new FeatureWriter($this->tmp->root . '/absent');

        try {
            $writer->write(28, self::CONTENT);
            self::fail('Une racine de projet absente doit lever une exception.');
        } catch (FeatureWriteException $exception) {
            $this->assertNoAbsolutePath($exception->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->tmp->root . '/absent');
    }

    public function testATrailingSlashOnTheProjectRootIsTolerated(): void
    {
        $writer = new FeatureWriter($this->tmp->project . '/');

        $result = $writer->write(28, self::CONTENT);

        self::assertSame('features/Formation/ticket-28.feature', $result->relativePath);
        self::assertFileExists($this->tmp->project . '/features/Formation/ticket-28.feature');
    }

    private function writer(): FeatureWriter
    {
        return new FeatureWriter($this->tmp->project);
    }

    private function symlinkOrSkip(string $target, string $link): void
    {
        if (!@symlink($target, $link)) {
            self::markTestSkipped('Les liens symboliques ne sont pas disponibles ici.');
        }
    }

    private function assertNoAbsolutePath(string $message): void
    {
        self::assertStringNotContainsString($this->tmp->root, $message);
        self::assertStringNotContainsString(sys_get_temp_dir(), $message);
        self::assertDoesNotMatchRegularExpression('~(?:^|[\s"\'(«])(?:/|[A-Za-z]:[\\\\/])~u', $message, 'Le message ne doit contenir aucun chemin absolu.');
    }
}
