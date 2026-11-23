<?php

declare(strict_types=1);

namespace App\Formation\Module18Behat\Feature;

/** Issue d'une écriture de fichier .feature (en simulation : ce qui se serait passé). */
enum WriteStatus: string
{
    case Created = 'created';
    case Overwritten = 'overwritten';
    case UpToDate = 'up-to-date';

    /** Simulation seulement : le fichier existe avec un contenu différent et un lancement réel exigerait --force. */
    case WouldOverwrite = 'would-overwrite';
}
