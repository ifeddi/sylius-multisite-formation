<?php

declare(strict_types=1);

namespace App\Tests\Formation\Behat\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Garde centrale de la base de test : pure (aucun accès réseau, aucune base), appelée par tests/bootstrap.php.
 */
final class TestDatabaseGuardTest extends TestCase
{
    private const BEHAT = 'vendor/bin/behat';

    private const PHPUNIT = 'vendor/bin/phpunit';

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function acceptedProcesses(): iterable
    {
        // Behat : environnement test ET base sylius_test, exactement.
        yield 'behat, test, sylius_test' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'], self::BEHAT];
        yield 'behat, test, sylius_test avec mot de passe' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root:secret@mysql/sylius_test'], self::BEHAT];
        yield 'behat, test, paramètres de requête' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test?serverVersion=8&charset=utf8mb4'], self::BEHAT];
        yield 'behat, test, littéral %kernel.environment% résolu en test' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_%kernel.environment%'], self::BEHAT];
        yield 'behat, test, littéral et requête (URL de .env)' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@127.0.0.1/sylius_%kernel.environment%?serverVersion=8&charset=utf8mb4'], self::BEHAT];
        yield 'behat, test, dbname de la requête identique au chemin' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test?dbname=sylius_test'], self::BEHAT];
        yield 'behat, test, nom encodé' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius%5Ftest'], self::BEHAT];
        yield 'behat, espaces autour de l\'URL' => [['APP_ENV' => 'test', 'DATABASE_URL' => "  mysql://root@mysql/sylius_test \n"], self::BEHAT];
        yield 'behat, script du paquet' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'], 'vendor/behat/behat/bin/behat'];
        yield 'behat, phar' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'], 'behat.phar'];

        // Autres scripts (PHPUnit, console...) en environnement test : sylius_test ou sylius_test_cached.
        yield 'phpunit, test, sylius_test' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'], self::PHPUNIT];
        yield 'phpunit, test, sylius_test_cached' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test_cached'], self::PHPUNIT];
        yield 'phpunit, test, contexte de CI (base de .env)' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@127.0.0.1/sylius_%kernel.environment%?serverVersion=8&charset=utf8mb4'], self::PHPUNIT];
        yield 'phpunit, test, sans DATABASE_URL' => [['APP_ENV' => 'test'], self::PHPUNIT];
        yield 'phpunit, test, DATABASE_URL vide' => [['APP_ENV' => 'test', 'DATABASE_URL' => ''], self::PHPUNIT];
        yield 'phpunit, test, DATABASE_URL de type inattendu' => [['APP_ENV' => 'test', 'DATABASE_URL' => ['x']], self::PHPUNIT];
        yield 'phpunit, script inconnu, test, sylius_test' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'], ''];

        // Hors environnement test, hors Behat : rien n'est contrôlé (le développement normal n'est pas gêné).
        yield 'phpunit, dev, sylius_dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], self::PHPUNIT];
        yield 'console, dev, littéral' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_%kernel.environment%'], 'bin/console'];
        yield 'console, APP_ENV absente (dev par défaut)' => [['DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], 'bin/console'];
        yield 'console, prod' => [['APP_ENV' => 'prod', 'DATABASE_URL' => 'mysql://root@mysql/sylius_prod'], 'bin/console'];
        yield 'script vide, dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], ''];
        yield 'phpunit, dev, URL illisible' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'pas une url'], self::PHPUNIT];
    }

    /**
     * @param array<string, mixed> $env
     */
    #[DataProvider('acceptedProcesses')]
    public function testAcceptsSafeProcesses(array $env, string $script): void
    {
        TestDatabaseGuard::assertSafe($env, $script);

        $this->expectNotToPerformAssertions();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusedProcesses(): iterable
    {
        // Behat vise une base qui n'est pas sylius_test, ou n'est pas en environnement test.
        yield 'behat, dev, sylius_dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], self::BEHAT];
        yield 'behat, dev, littéral résolu en dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_%kernel.environment%'], self::BEHAT];
        yield 'behat, APP_ENV absente (dev par défaut), littéral' => [['DATABASE_URL' => 'mysql://root@mysql/sylius_%kernel.environment%'], self::BEHAT];
        yield 'behat, APP_ENV vide (dev par défaut), littéral' => [['APP_ENV' => '', 'DATABASE_URL' => 'mysql://root@mysql/sylius_%kernel.environment%'], self::BEHAT];
        yield 'behat, test mais base sylius_dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], self::BEHAT];
        yield 'behat, test, sylius_dev avec requête' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev?serverVersion=8'], self::BEHAT];
        yield 'behat, dev mais base sylius_test' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'], self::BEHAT];
        yield 'behat, test, sylius_test_cached (réservée à PHPUnit)' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test_cached'], self::BEHAT];
        yield 'behat, test, base proche' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test2'], self::BEHAT];
        yield 'behat, test, casse du nom de base' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/SYLIUS_TEST'], self::BEHAT];
        yield 'behat, APP_ENV avec espaces' => [['APP_ENV' => ' test ', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'], self::BEHAT];
        yield 'behat, APP_ENV en majuscules' => [['APP_ENV' => 'TEST', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'], self::BEHAT];
        yield 'behat, APP_ENV de type inattendu' => [['APP_ENV' => ['test'], 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'], self::BEHAT];
        yield 'behat, dbname de la requête vers sylius_dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test?dbname=sylius_dev'], self::BEHAT];
        yield 'behat, chemin sylius_dev et dbname sylius_test' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev?dbname=sylius_test'], self::BEHAT];
        yield 'behat, dbname vide dans la requête' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test?dbname='], self::BEHAT];
        yield 'behat, dbname sans chemin vers sylius_dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql?dbname=sylius_dev'], self::BEHAT];
        yield 'behat, nom encodé vers sylius_dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius%5Fdev'], self::BEHAT];
        yield 'behat, nom avec sous-chemin' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test/../sylius_dev'], self::BEHAT];

        // En cas de doute, Behat est refusé.
        yield 'behat, test, sans DATABASE_URL' => [['APP_ENV' => 'test'], self::BEHAT];
        yield 'behat, test, DATABASE_URL vide' => [['APP_ENV' => 'test', 'DATABASE_URL' => ''], self::BEHAT];
        yield 'behat, test, DATABASE_URL en espaces' => [['APP_ENV' => 'test', 'DATABASE_URL' => "  \t "], self::BEHAT];
        yield 'behat, test, DATABASE_URL de type inattendu' => [['APP_ENV' => 'test', 'DATABASE_URL' => ['mysql://root@mysql/sylius_test']], self::BEHAT];
        yield 'behat, dev, sans DATABASE_URL ni APP_ENV' => [[], self::BEHAT];
        yield 'behat, test, URL illisible (pas de schéma)' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'pas une url'], self::BEHAT];
        yield 'behat, test, URL illisible (port invalide)' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql:port/sylius_test'], self::BEHAT];
        yield 'behat, test, URL illisible (hôte vide)' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'http://:80'], self::BEHAT];
        yield 'behat, test, sans chemin' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql'], self::BEHAT];
        yield 'behat, test, chemin vide' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/'], self::BEHAT];
        yield 'behat, test, sans chemin avec requête' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql?serverVersion=8'], self::BEHAT];

        // Reconnaissance du script Behat.
        yield 'script du paquet, dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], 'vendor/behat/behat/bin/behat'];
        yield 'phar, dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], 'behat.phar'];
        yield 'script en majuscules, dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], 'VENDOR/BIN/BEHAT'];
        yield 'script absolu Windows, dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], 'C:\\p\\sylius\\vendor\\bin\\behat'];
        yield 'script avec espaces, dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], '  /app/vendor/bin/behat  '];

        // Autres scripts en environnement test : refus d'une base qui n'est pas celle de test.
        yield 'phpunit, test, sylius_dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], self::PHPUNIT];
        yield 'phpunit, test, littéral et base de dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev?serverVersion=8'], self::PHPUNIT];
        yield 'phpunit, test, base proche' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test_old'], self::PHPUNIT];
        yield 'phpunit, test, dbname de la requête vers sylius_dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test?dbname=sylius_dev'], self::PHPUNIT];
        yield 'phpunit, test, URL illisible' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'pas une url'], self::PHPUNIT];
        yield 'phpunit, test, sans chemin' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql'], self::PHPUNIT];
        yield 'phpunit, TEST en majuscules, sylius_dev' => [['APP_ENV' => 'TEST', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], self::PHPUNIT];
        yield 'console, test, sylius_dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], 'bin/console'];
    }

    /**
     * @param array<string, mixed> $env
     */
    #[DataProvider('refusedProcesses')]
    public function testRefusesUnsafeProcesses(array $env, string $script): void
    {
        $message = $this->refusalMessage($env, $script);

        self::assertStringContainsString('make behat', $message);
        self::assertStringContainsString('Garde de test', $message);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function urlsWithAPassword(): iterable
    {
        yield 'behat, dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root:secret@mysql/sylius_dev'], self::BEHAT];
        yield 'behat, test, base de dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root:secret@mysql/sylius_dev?serverVersion=8'], self::BEHAT];
        yield 'behat, littéral en dev' => [['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root:secret@mysql/sylius_%kernel.environment%'], self::BEHAT];
        yield 'behat, dbname de la requête' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root:secret@mysql/sylius_test?dbname=sylius_dev'], self::BEHAT];
        yield 'behat, sans chemin' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root:secret@mysql'], self::BEHAT];
        yield 'behat, port invalide' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root:secret@mysql:port/sylius_test'], self::BEHAT];
        yield 'behat, sans schéma' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'root:secret@mysql/sylius_dev'], self::BEHAT];
        yield 'behat, sans schéma ni utilisateur' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'secret@@mysql/sylius_dev'], self::BEHAT];
        yield 'phpunit, test, base de dev' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root:secret@mysql/sylius_dev'], self::PHPUNIT];
        yield 'phpunit, test, sans schéma' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'root:secret@mysql/sylius_dev'], self::PHPUNIT];
        yield 'phpunit, test, sans chemin' => [['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root:secret@mysql'], self::PHPUNIT];
    }

    /**
     * @param array<string, mixed> $env
     */
    #[DataProvider('urlsWithAPassword')]
    public function testTheMessageNeverRevealsThePasswordNorTheUrl(array $env, string $script): void
    {
        $message = $this->refusalMessage($env, $script);

        self::assertStringNotContainsString('secret', $message);
        self::assertStringNotContainsString('mysql://', $message);
        self::assertStringNotContainsString('root', $message);
        self::assertStringNotContainsString('@', $message);
    }

    public function testTheMessageNamesTheEnvironmentAndTheDatabaseOnly(): void
    {
        $message = $this->refusalMessage(
            ['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root:secret@mysql/sylius_%kernel.environment%?serverVersion=8'],
            self::BEHAT,
        );

        self::assertStringContainsString('« dev »', $message);
        self::assertStringContainsString('« sylius_dev »', $message);
        self::assertStringContainsString('« sylius_test »', $message);
        self::assertStringContainsString('« make behat »', $message);
        self::assertStringNotContainsString('serverVersion', $message);
        self::assertStringNotContainsString('%kernel.environment%', $message);
    }

    public function testAnUnexpectedEnvironmentValueIsNotEchoedWhenItLooksLikeAnUrl(): void
    {
        $message = $this->refusalMessage(
            ['APP_ENV' => 'mysql://root:secret@mysql/sylius_dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_test'],
            self::BEHAT,
        );

        self::assertStringNotContainsString('secret', $message);
        self::assertStringContainsString('valeur illisible', $message);
    }

    public function testTheMessageForAnOtherScriptNamesTheTestDatabases(): void
    {
        $message = $this->refusalMessage(['APP_ENV' => 'test', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], self::PHPUNIT);

        self::assertStringContainsString('« sylius_dev »', $message);
        self::assertStringContainsString('sylius_test_cached', $message);
    }

    public function testTheGuardIsIdempotent(): void
    {
        $env = ['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'];

        self::assertSame(
            $this->refusalMessage($env, self::BEHAT),
            $this->refusalMessage($env, self::BEHAT),
        );
        self::assertSame(['APP_ENV' => 'dev', 'DATABASE_URL' => 'mysql://root@mysql/sylius_dev'], $env);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function scripts(): iterable
    {
        yield 'vendor/bin/behat' => ['vendor/bin/behat', true];
        yield 'paquet' => ['vendor/behat/behat/bin/behat', true];
        yield 'phar' => ['behat.phar', true];
        yield 'casse' => ['Vendor/Bin/BEHAT', true];
        yield 'Windows' => ['C:\\projet\\vendor\\bin\\behat', true];
        yield 'espaces' => [' vendor/bin/behat ', true];
        yield 'phpunit' => ['vendor/bin/phpunit', false];
        yield 'console' => ['bin/console', false];
        yield 'vide' => ['', false];
        // Seul le nom du fichier compte : un dossier « behat » ne rend pas un script Behat.
        yield 'dossier behat' => ['tests/Formation/Behat/Guard/phpunit', false];
        yield 'dossier behat Windows' => ['C:\\behat\\vendor\\bin\\phpunit', false];
    }

    #[DataProvider('scripts')]
    public function testItRecognizesTheBehatScript(string $script, bool $expected): void
    {
        self::assertSame($expected, TestDatabaseGuard::isBehat($script));
    }

    /**
     * @param array<string, mixed> $env
     */
    private function refusalMessage(array $env, string $script): string
    {
        try {
            TestDatabaseGuard::assertSafe($env, $script);
        } catch (\RuntimeException $exception) {
            return $exception->getMessage();
        }

        self::fail('La garde aurait dû refuser ce processus.');
    }
}
