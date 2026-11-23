<?php

declare(strict_types=1);

namespace App\Formation\Module18Behat\Feature;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Formation M18 : écrit ticket-<N>.feature dans un dossier du projet, de façon idempotente et sans écraser par surprise.
 *
 * - même contenu déjà présent : aucune écriture (statut UpToDate) ;
 * - contenu différent sans $force : refus (FeatureWriteException) ;
 * - $dryRun : ni écriture ni création de dossier ;
 * - le dossier de sortie doit être « features » ou l'un de ses sous-dossiers : relatif, sans « .. », et rester dans la
 *   racine du projet (liens symboliques compris).
 */
final class FeatureWriter
{
    public const DEFAULT_OUTPUT_DIR = 'features/Formation';

    /** Premier segment obligatoire du dossier de sortie : le générateur n'écrit que sous features/. */
    public const FEATURES_ROOT = 'features';

    private readonly string $projectDir;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        string $projectDir,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
        $this->projectDir = rtrim(str_replace('\\', '/', $projectDir), '/');
    }

    public static function fileName(int $issue): string
    {
        return sprintf('ticket-%d.feature', $issue);
    }

    /** @throws FeatureWriteException */
    public function write(int $issue, string $content, string $outputDir = self::DEFAULT_OUTPUT_DIR, bool $force = false, bool $dryRun = false): WriteResult
    {
        $relativeDir = $this->normalizeOutputDir($outputDir);
        $relativePath = $relativeDir . '/' . self::fileName($issue);
        $absolutePath = $this->projectDir . '/' . $relativePath;

        $this->assertInsideProject($relativeDir);

        if ($this->filesystem->exists($absolutePath) || is_link($absolutePath)) {
            // Filesystem::dumpFile écrit À TRAVERS un lien symbolique : sa cible doit rester dans le projet.
            if (is_link($absolutePath)) {
                $this->assertLinkTargetInsideProject($absolutePath, $relativePath);
            }

            if (!is_file($absolutePath)) {
                throw FeatureWriteException::notAFile($relativePath);
            }

            try {
                $existing = $this->filesystem->readFile($absolutePath);
            } catch (IOExceptionInterface $exception) {
                throw FeatureWriteException::ioFailure($relativePath, $exception);
            }

            // Un fichier extrait avec des fins de ligne Windows reste « à jour ».
            if ($content === str_replace("\r\n", "\n", $existing)) {
                return new WriteResult(WriteStatus::UpToDate, $relativePath, $dryRun);
            }

            if (!$force && !$dryRun) {
                throw FeatureWriteException::differentContent($relativePath);
            }

            // Simulation sans --force : on montre ce qui serait écrit ; un lancement réel serait refusé.
            $status = $force ? WriteStatus::Overwritten : WriteStatus::WouldOverwrite;
        } else {
            $status = WriteStatus::Created;
        }

        if (!$dryRun) {
            try {
                // dumpFile crée le dossier au besoin et remplace le fichier de façon atomique
                $this->filesystem->dumpFile($absolutePath, $content);
            } catch (IOExceptionInterface $exception) {
                throw FeatureWriteException::ioFailure($relativePath, $exception);
            }
        }

        return new WriteResult($status, $relativePath, $dryRun);
    }

    /**
     * @throws FeatureWriteException
     */
    private function normalizeOutputDir(string $outputDir): string
    {
        $dir = str_replace('\\', '/', trim($outputDir));

        if ('' === $dir) {
            throw FeatureWriteException::forbiddenDirectory('chemin vide');
        }
        if (str_contains($dir, "\0")) {
            throw FeatureWriteException::forbiddenDirectory('caractère interdit dans le chemin');
        }
        if (str_starts_with($dir, '/') || 1 === preg_match('/^[A-Za-z]:/', $dir)) {
            throw FeatureWriteException::forbiddenDirectory('chemin absolu');
        }

        $segments = [];
        foreach (explode('/', $dir) as $segment) {
            if ('..' === $segment) {
                throw FeatureWriteException::forbiddenDirectory('« .. » interdit');
            }
            if ('' !== $segment && '.' !== $segment) {
                $segments[] = $segment;
            }
        }

        if ([] === $segments) {
            throw FeatureWriteException::forbiddenDirectory('chemin vide');
        }
        if (self::FEATURES_ROOT !== $segments[0]) {
            throw FeatureWriteException::forbiddenDirectory('seul le dossier features ou l\'un de ses sous-dossiers est admis');
        }

        return implode('/', $segments);
    }

    /**
     * @throws FeatureWriteException
     */
    private function assertLinkTargetInsideProject(string $absolutePath, string $relativePath): void
    {
        $root = realpath($this->projectDir);
        $real = realpath($absolutePath);

        if (false === $root) {
            throw FeatureWriteException::ioFailure($relativePath);
        }
        if (false === $real) {
            throw FeatureWriteException::forbiddenTarget($relativePath, 'lien symbolique cassé');
        }

        $root = rtrim(str_replace('\\', '/', $root), '/');
        $real = str_replace('\\', '/', $real);
        if (!str_starts_with($real, $root . '/')) {
            throw FeatureWriteException::forbiddenTarget($relativePath, 'lien symbolique qui sort du projet');
        }
    }

    /**
     * Le plus profond ancêtre existant du dossier doit se résoudre (liens symboliques suivis) sous la racine du projet.
     *
     * @throws FeatureWriteException
     */
    private function assertInsideProject(string $relativeDir): void
    {
        $root = realpath($this->projectDir);
        if (false === $root) {
            throw FeatureWriteException::ioFailure($relativeDir);
        }
        $root = rtrim(str_replace('\\', '/', $root), '/');

        $segments = explode('/', $relativeDir);
        while ([] !== $segments) {
            $candidate = $this->projectDir . '/' . implode('/', $segments);
            if (file_exists($candidate) || is_link($candidate)) {
                $real = realpath($candidate);
                if (false === $real) {
                    throw FeatureWriteException::forbiddenDirectory('lien symbolique invalide');
                }
                if (!is_dir($real)) {
                    throw FeatureWriteException::forbiddenDirectory('un élément du chemin n\'est pas un dossier');
                }
                $real = str_replace('\\', '/', $real);
                if ($real !== $root && !str_starts_with($real, $root . '/')) {
                    throw FeatureWriteException::forbiddenDirectory('le chemin sort du projet');
                }

                return;
            }
            array_pop($segments);
        }
    }
}
