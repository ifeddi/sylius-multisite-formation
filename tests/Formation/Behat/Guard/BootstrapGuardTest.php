<?php

declare(strict_types=1);

namespace App\Tests\Formation\Behat\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Le câblage de la garde dans tests/bootstrap.php : un processus PHP séparé charge le vrai bootstrap, en simulant le script
 * lancé (vendor/bin/behat ou autre). Aucune base ni réseau : le bootstrap ne démarre pas le noyau.
 */
final class BootstrapGuardTest extends TestCase
{
    private const REACHED = 'BOOTSTRAP-OK';

    /** @return iterable<string, array{string, string, string, bool}> */
    public static function launches(): iterable
    {
        yield 'behat en dev refusé' => ['vendor/bin/behat', 'dev', 'mysql://root:secret@mysql/sylius_dev', false];
        yield 'behat en test sur sylius_dev refusé' => ['vendor/bin/behat', 'test', 'mysql://root:secret@mysql/sylius_dev', false];
        yield 'behat du paquet en dev refusé' => ['vendor/behat/behat/bin/behat', 'dev', 'mysql://root@mysql/sylius_%kernel.environment%', false];
        yield 'behat en test sur sylius_test accepté' => ['vendor/bin/behat', 'test', 'mysql://root:secret@mysql/sylius_test', true];
        yield 'phpunit en test sur sylius_dev refusé' => ['vendor/bin/phpunit', 'test', 'mysql://root:secret@mysql/sylius_dev', false];
        yield 'phpunit en test sur sylius_test accepté' => ['vendor/bin/phpunit', 'test', 'mysql://root@mysql/sylius_test', true];
        yield 'phpunit en dev accepté' => ['vendor/bin/phpunit', 'dev', 'mysql://root@mysql/sylius_dev', true];
    }

    #[DataProvider('launches')]
    public function testTheBootstrapAppliesTheGuard(string $script, string $appEnv, string $databaseUrl, bool $accepted): void
    {
        $process = $this->runBootstrap(\sprintf('$_SERVER[\'argv\'] = [%s];', var_export($script, true)), $appEnv, $databaseUrl);

        $this->assertOutcome($process, $accepted);
    }

    public function testTheBehatBinaryConstantIsUsedWhenTheScriptNameIsNotInformative(): void
    {
        // Lancement indirect (le premier argument n'est pas Behat) : la constante définie par le binaire de Behat suffit.
        $process = $this->runBootstrap(
            '$_SERVER[\'argv\'] = [\'lanceur.php\']; define(\'BEHAT_BIN_PATH\', \'/app/vendor/behat/behat/bin/behat\');',
            'dev',
            'mysql://root@mysql/sylius_dev',
        );

        $this->assertOutcome($process, false);
    }

    private function assertOutcome(Process $process, bool $accepted): void
    {
        if ($accepted) {
            self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
            self::assertStringContainsString(self::REACHED, $process->getOutput());

            return;
        }

        self::assertSame(1, $process->getExitCode());
        // Le code après le bootstrap ne s'exécute jamais : Behat ne continue pas.
        self::assertStringNotContainsString(self::REACHED, $process->getOutput());
        self::assertStringContainsString('Garde de test', $process->getErrorOutput());
        self::assertStringContainsString('make behat', $process->getErrorOutput());
        self::assertStringNotContainsString('secret', $process->getErrorOutput());
        self::assertStringNotContainsString('mysql://', $process->getErrorOutput());
    }

    private function runBootstrap(string $prelude, string $appEnv, string $databaseUrl): Process
    {
        $root = \dirname(__DIR__, 4);
        $code = $prelude . ' require ' . var_export($root . '/tests/bootstrap.php', true) . '; echo ' . var_export(self::REACHED, true) . ';';

        $process = new Process([\PHP_BINARY, '-r', $code], $root, [
            'APP_ENV' => $appEnv,
            'DATABASE_URL' => $databaseUrl,
            // Sinon le Dotenv du processus enfant réécrirait les variables chargées par celui du processus parent.
            'SYMFONY_DOTENV_VARS' => false,
        ]);
        $process->setTimeout(60);
        $process->run();

        return $process;
    }
}
