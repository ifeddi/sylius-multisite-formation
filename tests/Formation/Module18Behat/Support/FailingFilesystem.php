<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module18Behat\Support;

use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/** Système de fichiers dont l'écriture ou la lecture échoue, avec un message qui contient le chemin absolu. */
final class FailingFilesystem extends Filesystem
{
    public function __construct(private readonly bool $failReads, private readonly bool $failWrites)
    {
    }

    public function dumpFile(string $filename, $content): void
    {
        if ($this->failWrites) {
            throw new IOException(sprintf('Failed to write file "%s": disque plein.', $filename), 0, null, $filename);
        }

        parent::dumpFile($filename, $content);
    }

    public function readFile(string $filename): string
    {
        if ($this->failReads) {
            throw new IOException(sprintf('Failed to read file "%s": refusé.', $filename), 0, null, $filename);
        }

        return parent::readFile($filename);
    }
}
