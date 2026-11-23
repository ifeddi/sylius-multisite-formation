<?php

declare(strict_types=1);

use App\Tests\Formation\Behat\Guard\TestDatabaseGuard;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__) . '/.env');

// Garde centrale (Behat vide toute la base avant chaque scénario) : elle s'exécute avant tout démarrage du noyau, donc
// avant toute connexion à la base. Ordre de priorité des variables comme Symfony : $_ENV, puis $_SERVER, puis getenv().
// Sur refus, on s'arrête ici : une exception non gérée ne doit jamais laisser Behat continuer.
(static function (): void {
    $environment = array_merge(getenv(), $_SERVER, $_ENV);
    $script = defined('BEHAT_BIN_PATH') ? (string) constant('BEHAT_BIN_PATH') : '';
    if ('' === $script) {
        $argv = $_SERVER['argv'] ?? null;
        $script = is_array($argv) && is_string($argv[0] ?? null) ? $argv[0] : '';
    }

    try {
        TestDatabaseGuard::assertSafe($environment, $script);
    } catch (RuntimeException $exception) {
        $message = $exception->getMessage() . \PHP_EOL;
        if (defined('STDERR')) {
            fwrite(\STDERR, $message);
        } else {
            error_log($message);
        }

        exit(1);
    }
})();

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
