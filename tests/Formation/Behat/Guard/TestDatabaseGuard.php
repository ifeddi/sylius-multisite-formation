<?php

declare(strict_types=1);

namespace App\Tests\Formation\Behat\Guard;

/**
 * Garde centrale du processus de test (chargée par tests/bootstrap.php, donc par Behat et par PHPUnit).
 *
 * Le hook Sylius « doctrine_orm » de Behat VIDE toute la base avant chaque scénario, sans rien vérifier : un appel direct
 * à vendor/bin/behat (ou avec un DATABASE_URL explicite) pourrait détruire sylius_dev. La garde du Makefile ne suffit
 * donc pas : celle-ci s'exécute dans le processus de test, avant toute connexion à la base.
 *
 * Règles :
 *  - script Behat (nom de fichier contenant « behat », sans tenir compte de la casse) : APP_ENV doit valoir exactement
 *    « test » ET la base exactement « sylius_test » ; en cas de doute (URL absente, vide, illisible), refus ;
 *  - autre script (PHPUnit, console...) : en environnement test seulement, la base doit être sylius_test ou
 *    sylius_test_cached (URL absente : acceptée) ; hors environnement test, rien n'est contrôlé.
 *
 * Les messages n'affichent jamais l'URL ni le mot de passe : seulement l'environnement et le nom de la base.
 */
final class TestDatabaseGuard
{
    public const BEHAT_DATABASE = 'sylius_test';

    /** Bases acceptées pour les processus qui ne sont pas Behat, en environnement test. */
    public const TEST_DATABASES = ['sylius_test', 'sylius_test_cached'];

    private const KERNEL_ENVIRONMENT_PLACEHOLDER = '%kernel.environment%';

    private const DEFAULT_ENVIRONMENT = 'dev';

    private const SAFE_COMMAND = 'make behat';

    /**
     * @param array<array-key, mixed> $env    variables d'environnement effectives (APP_ENV, DATABASE_URL)
     * @param string                  $script script lancé (argv[0]) : sert à reconnaître Behat
     *
     * @throws \RuntimeException si le processus risque de viser une base qui n'est pas la base de test
     */
    public static function assertSafe(array $env, string $script): void
    {
        $appEnv = self::appEnvironment($env);
        $url = self::databaseUrl($env);

        if (self::isBehat($script)) {
            self::assertBehatIsSafe($appEnv, $url);

            return;
        }

        if ('test' !== strtolower(trim($appEnv))) {
            return;
        }

        if (null === $url) {
            return;
        }

        $names = self::databaseNames($url, $appEnv);
        if (null === $names) {
            throw new \RuntimeException(self::message(
                'la variable DATABASE_URL est illisible (impossible d\'en déduire la base visée)',
                $appEnv,
                'illisible',
                'sylius_test ou sylius_test_cached',
            ));
        }

        if ([] === $names) {
            throw new \RuntimeException(self::message(
                'DATABASE_URL ne désigne aucune base de données',
                $appEnv,
                'aucune',
                'sylius_test ou sylius_test_cached',
            ));
        }

        foreach ($names as $name) {
            if (!\in_array($name, self::TEST_DATABASES, true)) {
                throw new \RuntimeException(self::message(
                    'en environnement test, la base doit être sylius_test ou sylius_test_cached',
                    $appEnv,
                    $name,
                    'sylius_test ou sylius_test_cached',
                ));
            }
        }
    }

    public static function isBehat(string $script): bool
    {
        $normalized = str_replace('\\', '/', trim($script));

        return false !== stripos(basename($normalized), 'behat');
    }

    private static function assertBehatIsSafe(string $appEnv, ?string $url): void
    {
        $required = 'environnement « test » et base « ' . self::BEHAT_DATABASE . ' »';

        if ('test' !== $appEnv) {
            throw new \RuntimeException(self::message(
                'Behat vide toute la base avant chaque scénario : il ne doit tourner qu\'en environnement test',
                $appEnv,
                self::databaseNameForDisplay($url, $appEnv),
                self::BEHAT_DATABASE,
                $required,
            ));
        }

        if (null === $url) {
            throw new \RuntimeException(self::message(
                'Behat vide toute la base avant chaque scénario : DATABASE_URL est absente ou vide, la base visée est inconnue',
                $appEnv,
                'inconnue',
                self::BEHAT_DATABASE,
                $required,
            ));
        }

        $names = self::databaseNames($url, $appEnv);
        if (null === $names) {
            throw new \RuntimeException(self::message(
                'Behat vide toute la base avant chaque scénario : DATABASE_URL est illisible, la base visée est inconnue',
                $appEnv,
                'illisible',
                self::BEHAT_DATABASE,
                $required,
            ));
        }

        if ([] === $names) {
            throw new \RuntimeException(self::message(
                'Behat vide toute la base avant chaque scénario : DATABASE_URL ne désigne aucune base',
                $appEnv,
                'aucune',
                self::BEHAT_DATABASE,
                $required,
            ));
        }

        foreach ($names as $name) {
            if (self::BEHAT_DATABASE !== $name) {
                throw new \RuntimeException(self::message(
                    'Behat vide toute la base avant chaque scénario : la base visée n\'est pas la base de test',
                    $appEnv,
                    $name,
                    self::BEHAT_DATABASE,
                    $required,
                ));
            }
        }
    }

    /** @param array<array-key, mixed> $env */
    private static function appEnvironment(array $env): string
    {
        $value = $env['APP_ENV'] ?? null;

        // Pas de trim : « test » avec des espaces n'est pas l'environnement test pour Symfony.
        return \is_string($value) && '' !== $value ? $value : self::DEFAULT_ENVIRONMENT;
    }

    /** @param array<array-key, mixed> $env */
    private static function databaseUrl(array $env): ?string
    {
        $value = $env['DATABASE_URL'] ?? null;
        if (!\is_string($value)) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : $value;
    }

    /**
     * Noms de base effectivement visés : celui du chemin de l'URL et celui du paramètre de requête « dbname » s'il existe
     * (Doctrine DBAL fusionne la requête dans les paramètres : elle peut remplacer le chemin).
     *
     * @return list<string>|null null si l'URL est illisible ; liste vide si aucune base n'est désignée
     */
    private static function databaseNames(string $url, string $appEnv): ?array
    {
        $resolved = str_replace(self::KERNEL_ENVIRONMENT_PLACEHOLDER, $appEnv, $url);

        $parts = parse_url($resolved);
        if (false === $parts || !isset($parts['scheme']) || '' === $parts['scheme']) {
            return null;
        }

        $names = [];

        $path = ltrim(rawurldecode($parts['path'] ?? ''), '/');
        if ('' !== $path) {
            $names[] = $path;
        }

        if (isset($parts['query'])) {
            $query = [];
            parse_str($parts['query'], $query);
            if (\array_key_exists('dbname', $query)) {
                $dbname = $query['dbname'];
                if (!\is_string($dbname)) {
                    return null;
                }

                // Une valeur vide ne désigne pas une base : elle est refusée par la comparaison au nom attendu.
                $names[] = $dbname;
            }
        }

        return $names;
    }

    private static function databaseNameForDisplay(?string $url, string $appEnv): string
    {
        if (null === $url) {
            return 'inconnue';
        }

        $names = self::databaseNames($url, $appEnv);
        if (null === $names) {
            return 'illisible';
        }

        return [] === $names ? 'aucune' : implode(', ', $names);
    }

    private static function message(string $reason, string $appEnv, string $database, string $expectedDatabase, ?string $required = null): string
    {
        $expected = $required ?? 'base « ' . $expectedDatabase . ' »';

        return \sprintf(
            "Garde de test : %s.\nEnvironnement : « %s », base : « %s ».\nAttendu : %s.\nUtilisez « %s » (jamais d'appel direct à vendor/bin/behat).",
            $reason,
            self::displayable($appEnv),
            self::displayable($database),
            $expected,
            self::SAFE_COMMAND,
        );
    }

    /** N'affiche qu'un identifiant court et sûr (jamais un fragment d'URL qui pourrait contenir un secret). */
    private static function displayable(string $value): string
    {
        if (1 === preg_match('/^[A-Za-z0-9_.\-]{1,64}(, [A-Za-z0-9_.\-]{1,64})*$/', $value)) {
            return $value;
        }

        return '' === $value ? 'aucune' : 'valeur illisible';
    }
}
