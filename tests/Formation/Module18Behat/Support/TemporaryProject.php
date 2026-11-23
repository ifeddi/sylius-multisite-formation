<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module18Behat\Support;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Racine de projet jetable : un dossier temporaire unique, supprimé par remove().
 *
 * <racine>/project : racine de projet passée au FeatureWriter ou à la commande ;
 * <racine>/ticket.md et autres : fichiers hors du projet (tickets, cibles de liens symboliques).
 */
final class TemporaryProject
{
    public readonly string $root;

    public readonly string $project;

    public function __construct()
    {
        $root = rtrim(sys_get_temp_dir(), '/\\') . '/formation-m18-' . uniqid('', true);
        if (!mkdir($root . '/project', 0o777, true) && !is_dir($root . '/project')) {
            throw new \RuntimeException('Impossible de créer le dossier temporaire du test.');
        }

        $realRoot = realpath($root);
        if (false === $realRoot) {
            throw new \RuntimeException('Dossier temporaire introuvable.');
        }

        $this->root = str_replace('\\', '/', $realRoot);
        $this->project = $this->root . '/project';
    }

    public function remove(): void
    {
        (new Filesystem())->remove($this->root);
    }

    /** Écrit un fichier hors du projet et retourne son chemin absolu. */
    public function writeOutside(string $contents, string $name = 'ticket.md'): string
    {
        $path = $this->root . '/' . $name;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o777, true);
        }
        file_put_contents($path, $contents);

        return $path;
    }

    /** Écrit un fichier dans le projet (dossiers créés au besoin) et retourne son chemin absolu. */
    public function writeInProject(string $relativePath, string $contents): string
    {
        $path = $this->project . '/' . $relativePath;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o777, true);
        }
        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * Contenu du projet (fichiers et dossiers, liens non suivis), chemins relatifs triés.
     *
     * @return list<string>
     */
    public function listProject(): array
    {
        $entries = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->project, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $entry) {
            \assert($entry instanceof \SplFileInfo);
            $entries[] = substr($entry->getPathname(), strlen($this->project) + 1);
        }
        sort($entries);

        return $entries;
    }
}
