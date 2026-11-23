<?php

declare(strict_types=1);

namespace App\Formation\Module18Behat\Feature;

/**
 * Formation M18 : produit le texte d'un fichier Gherkin (français) à partir des critères d'un ticket.
 *
 * Classe pure et déterministe : même entrée, même sortie (ordre du ticket, fins de ligne LF, UTF-8 sans BOM,
 * un seul saut de ligne final, ni horodatage ni chemin). Mots-clés français vérifiés dans
 * vendor/behat/gherkin/i18n.php (entrée « fr »). Le texte d'un critère suit toujours le mot-clé « Scénario: » :
 * un « # » ou un « @ » en début de critère n'y est donc ni un commentaire ni une étiquette.
 */
final class FeatureRenderer
{
    public const TODO_TAG = '@todo';

    /**
     * @param non-empty-list<string> $criteria
     */
    public function render(int $issue, string $title, array $criteria): string
    {
        if ($issue < 1) {
            throw new \InvalidArgumentException('Le numéro d\'issue doit être un entier supérieur ou égal à 1.');
        }

        $title = $this->singleLine($title);
        if ('' === $title) {
            $title = self::defaultTitle($issue);
        }

        $lines = [
            '# language: fr',
            sprintf('@ticket-%d', $issue),
            sprintf('Fonctionnalité: %s', $title),
            sprintf('  Squelettes générés depuis le ticket #%d par formation:behat:generate.', $issue),
            sprintf('  Compléter les étapes de chaque scénario, puis retirer l\'étiquette %s pour qu\'il soit exécuté.', self::TODO_TAG),
        ];

        $used = [];
        $nextSuffix = [];
        foreach ($criteria as $index => $criterion) {
            $criterion = $this->singleLine($criterion);
            if ('' === $criterion) {
                throw new \InvalidArgumentException(sprintf('Le critère n°%d est vide : un scénario sans titre n\'est pas valide.', $index + 1));
            }

            $name = $this->uniqueTitle($criterion, $used, $nextSuffix);
            $used[$name] = true;

            array_push(
                $lines,
                '',
                '  ' . self::TODO_TAG,
                sprintf('  Scénario: %s', $name),
                '    Étant donné TODO le contexte',
                '    Quand TODO l\'action',
                '    Alors TODO le résultat attendu',
            );
        }

        return implode("\n", $lines) . "\n";
    }

    public static function defaultTitle(int $issue): string
    {
        return sprintf('Ticket #%d', $issue);
    }

    /**
     * Une seule ligne : séquences ANSI retirées, retours à la ligne et tabulations changés en espace, autres
     * caractères de contrôle (\p{Cc}, dont ESC) et de format (\p{Cf}, dont les marques bidirectionnelles) retirés,
     * espaces multiples ramenés à une espace. Le texte écrit ou affiché ne peut donc contenir ni ESC ni NUL.
     */
    private function singleLine(string $text): string
    {
        $text = preg_replace('/\x1b(?:\[[0-?]*[ -\/]*[@-~]|\][^\x07\x1b]*(?:\x07|\x1b\\\\)?|[@-Z\\\\-_])/', '', $text) ?? $text;
        $text = preg_replace('/[\t\n\v\f\r\x{85}]/u', ' ', $text) ?? $text;
        $text = preg_replace('/[\p{Cc}\p{Cf}]/u', '', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * Premier titre libre : « Titre », puis « Titre (2) », « Titre (3) »… en sautant les titres déjà pris, y compris
     * ceux écrits tels quels dans le ticket (« Titre (2) » explicite). Un compteur par titre de base évite de
     * repartir de (2) à chaque doublon : temps linéaire. Les titres pris ne se libérant jamais, repartir du
     * dernier suffixe attribué donne exactement les mêmes titres qu'un balayage depuis (2).
     *
     * @param array<array-key, true> $used
     * @param array<array-key, int>  $nextSuffix
     */
    private function uniqueTitle(string $title, array $used, array &$nextSuffix): string
    {
        if (!isset($used[$title])) {
            return $title;
        }

        $n = $nextSuffix[$title] ?? 2;
        while (isset($used[sprintf('%s (%d)', $title, $n)])) {
            ++$n;
        }
        $nextSuffix[$title] = $n + 1;

        return sprintf('%s (%d)', $title, $n);
    }
}
