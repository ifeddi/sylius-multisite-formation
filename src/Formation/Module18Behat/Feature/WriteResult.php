<?php

declare(strict_types=1);

namespace App\Formation\Module18Behat\Feature;

/** Résultat d'une écriture : statut, chemin relatif à la racine du projet (jamais absolu) et mode simulation. */
final readonly class WriteResult
{
    public function __construct(
        public WriteStatus $status,
        public string $relativePath,
        public bool $dryRun,
    ) {
    }
}
