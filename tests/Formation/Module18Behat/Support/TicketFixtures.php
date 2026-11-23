<?php

declare(strict_types=1);

namespace App\Tests\Formation\Module18Behat\Support;

/** Textes de tickets partagés par les tests du module 18. */
final class TicketFixtures
{
    /** Corps (extrait) du ticket B-2 : cases hors de la section des critères comprises. */
    public static function ticketB2(): string
    {
        return <<<'MARKDOWN'
            ## Contexte

            - [ ] Case du contexte, avant la section : pas un critère.

            ## Critères d'acceptation

            - [ ] Une commande `formation:behat:generate` lit le texte d'un ticket (fichier ou entrée standard, sans appel réseau) et produit un fichier `.feature` dans `features/Formation/` : un scénario par critère d'acceptation (`- [ ] ...`), nommé d'après le critère, avec une étiquette `@ticket-<numéro>`.
            - [ ] Les scénarios générés sont des squelettes étiquetés `@todo` : le profil Behat les ignore (`~@todo`) tant que les étapes ne sont pas écrites.
            - [ ] La commande est idempotente, a une option `--dry-run` qui n'écrit rien, et refuse d'écraser un fichier existant sans `--force`.
            - [ ] Un ticket sans critère d'acceptation, ou un numéro invalide, donne une erreur claire et un code de retour non nul.
            - [ ] Une base de test `sylius_test` se crée et se prépare par une commande documentée (schéma seul), sans toucher à `sylius_dev`.
            - [ ] `make behat` lance Behat dans le conteneur en environnement `test` ; au moins un scénario du ticket S1-2 est complété avec ses étapes et **passe**, sur la session `symfony` (sans navigateur ni Chrome).
            - [ ] Les tests PHPUnit du générateur n'utilisent ni réseau ni base de données ; `make qa` reste vert.
            - [ ] Documentation : comment générer, compléter, lancer et déboguer un scénario (`docs/formation/behat.md`).

            ## Pistes techniques

            - [ ] Piste : décorer le contexte Behat.
            - [ ] Piste : un second profil Behat.

            ## Simulation agentique

            - [ ] Lancer l'agent explorer en lecture seule.

            ## Définition de terminé

            - [x] Revue faite.
            - [ ] Pull request fusionnée.
            MARKDOWN;
    }

    /** @return non-empty-list<string> */
    public static function criteriaB2(): array
    {
        return [
            'Une commande formation:behat:generate lit le texte d\'un ticket (fichier ou entrée standard, sans appel réseau) et produit un fichier .feature dans features/Formation/ : un scénario par critère d\'acceptation (- [ ] ...), nommé d\'après le critère, avec une étiquette @ticket-<numéro>.',
            'Les scénarios générés sont des squelettes étiquetés @todo : le profil Behat les ignore (~@todo) tant que les étapes ne sont pas écrites.',
            'La commande est idempotente, a une option --dry-run qui n\'écrit rien, et refuse d\'écraser un fichier existant sans --force.',
            'Un ticket sans critère d\'acceptation, ou un numéro invalide, donne une erreur claire et un code de retour non nul.',
            'Une base de test sylius_test se crée et se prépare par une commande documentée (schéma seul), sans toucher à sylius_dev.',
            'make behat lance Behat dans le conteneur en environnement test ; au moins un scénario du ticket S1-2 est complété avec ses étapes et passe, sur la session symfony (sans navigateur ni Chrome).',
            'Les tests PHPUnit du générateur n\'utilisent ni réseau ni base de données ; make qa reste vert.',
            'Documentation : comment générer, compléter, lancer et déboguer un scénario (docs/formation/behat.md).',
        ];
    }

    /** Un ticket minimal : la section des critères suivie des lignes données (déjà au format Markdown). */
    public static function withCriteria(string ...$lines): string
    {
        return "## Critères d'acceptation\n\n" . implode("\n", $lines) . "\n";
    }
}
