<?php

declare(strict_types=1);

namespace App\Formation\Module18Behat\Feature;

/** Écriture refusée ou impossible. Les messages ne contiennent jamais de chemin absolu. */
final class FeatureWriteException extends \RuntimeException
{
    public static function forbiddenDirectory(string $reason): self
    {
        return new self(sprintf('Dossier de sortie refusé : %s. Le générateur n\'écrit que sous features/ (chemin relatif, sans « .. »).', $reason));
    }

    public static function differentContent(string $relativePath): self
    {
        return new self(sprintf('Le fichier %s existe déjà avec un contenu différent : il n\'est pas écrasé. Relancer avec --force pour le remplacer (--dry-run affiche le contenu qui serait écrit).', $relativePath));
    }

    public static function forbiddenTarget(string $relativePath, string $reason): self
    {
        return new self(sprintf('Fichier de sortie refusé (%s) : %s. Le générateur n\'écrit que dans le projet.', $relativePath, $reason));
    }

    public static function notAFile(string $relativePath): self
    {
        return new self(sprintf('%s existe mais n\'est pas un fichier ordinaire.', $relativePath));
    }

    public static function ioFailure(string $relativePath, ?\Throwable $previous = null): self
    {
        return new self(sprintf('Lecture ou écriture impossible pour %s (droits ou espace disque ?).', $relativePath), 0, $previous);
    }
}
