# Roadmap : deux sprints de deux semaines

Cette roadmap fait évoluer les sites e-commerce du projet avec de nouvelles fonctionnalités, et elle sert de terrain d'entraînement : chaque ticket peut être **simulé sur une machine de développement** avec le [process agentique](process-agentique.md), en suivant le guide [Simuler un ticket](simuler-un-ticket.md). Le guide sera validé sur une machine vierge par le ticket S1-5 ; les tickets protégés s'arrêtent au plan, et ceux qui visent une autre plateforme (devcontainer, CI) ne se simulent qu'en partie.

## Objectifs

1. **Fonctionnalités** : enrichir les quatre sites (origine et fournisseur des produits, promotions B2B et de livraison, export des commandes, alerte de stock).
2. **Reproductibilité** : n'importe quel développeur obtient un poste opérationnel et lance les mêmes contrôles (`make qa` disponible, devcontainer à venir : S1-4).
3. **Process agentique** : pratiquer la boucle explorer, plan validé, implémentation, contrôle, relecture, pull request sur des tickets réels.
4. **Industrialisation** : worker Messenger, build du front et tests d'intégration en CI.

## Suivi

| Élément | Où |
|---|---|
| Tickets | Issues du dépôt, un jalon par sprint (**Sprint 1**, **Sprint 2**) |
| Tableau | Projet GitHub « Roadmap Sylius multi-sites » du propriétaire (privé) : Status, Sprint, Estimation, Nature |
| Labels | `sprint-1`, `sprint-2`, `tech`, `process`, `agentique`, `stretch`, `fichiers-protégés`, `taille-S`, `taille-M`, `taille-L`, `behat` (ticket qui demande des scénarios Behat, voir [behat.md](behat.md) ; l'existence du label sur le dépôt est non vérifiée) |
| Modèles | `.github/ISSUE_TEMPLATE/` (ticket, bug) et `.github/PULL_REQUEST_TEMPLATE.md` : le formulaire de ticket n'applique ni label, ni jalon, ni projet, à renseigner à la main |

## Sprint 1 : socle reproductible et premières fonctionnalités

Du lundi 23 novembre au vendredi 4 décembre 2026. Charge estimée : **7,5 jours** sur 10 (+ 1 jour de stretch).

| Ticket | Titre | Taille | Charge (j) | Nature | Dépend de | Protégé | Behat |
|---|---|---|---|---|---|---|---|
| [#10](https://github.com/ifeddi/sylius-multisite-formation/issues/10) S1-1 | Cibles `make qa` et `make test` dans le conteneur | S | 0,5 | Technique | | oui | non |
| [#11](https://github.com/ifeddi/sylius-multisite-formation/issues/11) S1-2 | Afficher l'origine du produit sur la fiche boutique (**réalisé**) | M | 1 | Fonctionnalité | | oui | oui (après coup) |
| [#12](https://github.com/ifeddi/sylius-multisite-formation/issues/12) S1-3 | Lier un fournisseur à un produit (relation, colonne, filtre) (**réalisé**) | M | 2 | Fonctionnalité | | non | oui |
| [#13](https://github.com/ifeddi/sylius-multisite-formation/issues/13) S1-4 | Environnement de développement reproductible (devcontainer) | L | 3 | Technique | S1-1 | oui | non |
| [#14](https://github.com/ifeddi/sylius-multisite-formation/issues/14) S1-5 | Valider le guide « Simuler un ticket » sur une machine vierge | M | 1 | Documentation | S1-1, S1-4 | non | non |
| [#15](https://github.com/ifeddi/sylius-multisite-formation/issues/15) S1-6 | Livraison offerte au-dessus d'un seuil, par channel (**stretch**) | M | 1 | Fonctionnalité | | non | oui |

**S1-2 est réalisé** : code, tests et documentation sont écrits (pull request [#27](https://github.com/ifeddi/sylius-multisite-formation/pull/27)). Il reste « protégé » parce qu'il a élargi le périmètre de l'agent `backend-dev` à `templates/shop/` (Twig Hooks uniquement), donc modifié des fichiers de `.claude/` et [process-agentique.md](process-agentique.md). Détails, décisions et vérification manuelle : [Simuler un ticket, section 9](simuler-un-ticket.md#9-ticket-guidé-afficher-lorigine-du-produit-s1-2).

**S1-3 est réalisé** : un produit peut avoir un fournisseur (champ dans le formulaire produit, colonne et filtre dans la grille des produits de l'administration), avec les scénarios Behat `features/Formation/ticket-12.feature`. Le numéro de pull request n'est pas indiqué ici (à compléter à la fusion). Il n'est pas « protégé » : aucun fichier de `.claude/`, `.github/`, `scripts/` ni `Makefile` n'est concerné. Détails, décisions et limites : [Simuler un ticket, section 10](simuler-un-ticket.md#10-ticket-réalisé-lier-un-fournisseur-à-un-produit-s1-3) ; scénarios et pièges : [Behat](behat.md#retour-dexpérience-du-ticket-s1-3).

Ordre recommandé : S1-1, S1-2, S1-3, S1-4, S1-5 (en dernier, pour documenter le flux final), puis S1-6 s'il reste de la capacité.

## Sprint 2 : fonctionnalités e-commerce et industrialisation

Du lundi 7 au vendredi 18 décembre 2026. Charge estimée : **8 jours** sur 10 (+ 3 jours de stretch).

| Ticket | Titre | Taille | Charge (j) | Nature | Dépend de | Protégé | Behat |
|---|---|---|---|---|---|---|---|
| [#16](https://github.com/ifeddi/sylius-multisite-formation/issues/16) S2-1 | Remise B2B par palier de quantité (groupe wholesale) | M | 1 | Fonctionnalité | | non | oui |
| [#17](https://github.com/ifeddi/sylius-multisite-formation/issues/17) S2-2 | Export CSV des commandes par channel | M | 1,5 | Fonctionnalité | | non | non |
| [#18](https://github.com/ifeddi/sylius-multisite-formation/issues/18) S2-3 | Worker Messenger comme service Docker Compose | M | 1 | Technique | | oui | non |
| [#19](https://github.com/ifeddi/sylius-multisite-formation/issues/19) S2-4 | Alerte de stock bas dans l'administration | M | 1,5 | Fonctionnalité | | non | oui |
| [#20](https://github.com/ifeddi/sylius-multisite-formation/issues/20) S2-5 | Build des assets front en CI | M | 1 | Technique | | oui | non |
| [#21](https://github.com/ifeddi/sylius-multisite-formation/issues/21) S2-6 | Test d'intégration avec vraie base de données pour `formation:sites:open` | M | 2 | Technique | S1-1 | oui | non |
| [#22](https://github.com/ifeddi/sylius-multisite-formation/issues/22) S2-7 | Import de produits depuis un CSV, idempotent, avec `--dry-run` (**stretch**) | L | 3 | Fonctionnalité | S1-3 | non | non |

Ordre recommandé : S2-1, S2-2, S2-3, S2-4, S2-5, S2-6, puis S2-7 s'il reste de la capacité (à scinder en deux si le sprint est serré).

## Backlog

Tickets hors des deux sprints : ils ne sont pas comptés dans les charges ci-dessus.

| Ticket | Titre | Taille | Charge (j) | Nature | Dépend de | Protégé | Behat |
|---|---|---|---|---|---|---|---|
| [#25](https://github.com/ifeddi/sylius-multisite-formation/issues/25) B-1 | Synchroniser les clients et les commandes payées vers Salesforce, de façon asynchrone (Messenger, RabbitMQ) | L | 3 | Fonctionnalité | | oui | non |
| [#28](https://github.com/ifeddi/sylius-multisite-formation/issues/28) B-2 | Générer des scénarios Behat depuis un ticket et les exécuter, avec l'étape « Scénarios » dans le process agentique | L | 3 | Technique | | oui | non |

Documentation de B-2 : [Scénarios Behat générés depuis un ticket](behat.md) (module M18). Pas de job Behat en CI : les scénarios se lancent à la main avec `make behat`.

Documentation de B-1 : [Synchronisation vers Salesforce](salesforce.md) (module M17). Le code est écrit et testé sans réseau, mais **jamais exécuté contre Salesforce** : aucune organisation de test n'est disponible.

**Recoupement avec S2-3 ([#18](https://github.com/ifeddi/sylius-multisite-formation/issues/18))** : B-1 crée un service `worker` (dans `compose.override.dist.yml`) qui consomme le transport `salesforce`. S2-3 se réduit donc aux transports Doctrine de Sylius (files `main` et `catalog_promotion_removal`, aujourd'hui consommées à la main) : le `worker` existant est à réutiliser ou à étendre, sans en créer un second sur le même transport.

## Dépendances et conflits

```mermaid
flowchart LR
    S11["S1-1 make qa"] --> S14["S1-4 devcontainer"]
    S11 --> S26["S2-6 test d'intégration"]
    S14 --> S15["S1-5 valider le guide"]
    S11 --> S15
    S13["S1-3 fournisseur"] --> S27["S2-7 import CSV (stretch)"]
    S16["S1-6 livraison offerte (stretch)"] -. "même fichier de fixtures" .- S21["S2-1 remise B2B"]
```

## Prêt et terminé

**Un ticket est prêt** quand il a : un contexte, un objectif, des critères d'acceptation testables, des pistes vérifiées dans le code (ou marquées « non vérifié »), ses dépendances et une estimation.

**Un ticket est terminé** quand : les critères d'acceptation sont vérifiés, les contrôles sont verts (ECS, PHPStan niveau 9, PHPUnit), la documentation est à jour, et la pull request liée (`Closes #N`) a été relue par un second agent puis validée par un humain.

## Scénarios Behat

La colonne « Behat » indique si le ticket demande des scénarios Behat (label `behat`, case dédiée du formulaire de ticket et section « Scénarios Behat » du ticket). Pour ces tickets, l'étape « Scénarios » vient **avant l'exploration et le plan** : `make behat-generate ISSUE=N` génère un squelette `@todo` par critère d'acceptation, les scénarios sont rédigés en Gherkin puis validés par un humain et figés, et `make behat` doit être vert avant la pull request (voir [Behat](behat.md)).

Choix faits pour les tickets du backlog : **oui** pour ce qui se voit dans la boutique ou l'administration (fournisseur dans la grille, livraison offerte, remise B2B, alerte de stock) ; **non** pour l'infrastructure, la documentation et la CI, et pour les commandes console (export, import, ouverture de site, test d'intégration), testées par PHPUnit parce que le profil Behat exclut les scénarios `@cli` (filtre `~@cli` de `behat.dist.php`). Un ticket peut changer de réponse : cocher la case, poser le label `behat` et mettre à jour cette colonne.

## Fichiers protégés

Les tickets marqués « protégé » touchent des fichiers désignés dans `.github/CODEOWNERS` (`.github/`, `scripts/`, `Makefile`, `compose*.yml`, `.claude/`, `CLAUDE.md`). Le prompt de l'agent `backend-dev` exclut ces fichiers de son périmètre, et les règles `ask` de `.claude/settings.json` demandent une confirmation pour plusieurs d'entre eux (`compose*.yml` n'est protégé que par CODEOWNERS). Chaque modification passe par une validation humaine, et la simulation peut s'arrêter au plan.

## Risques de la roadmap

- Les estimations viennent d'une exploration en lecture seule du code : elles sont à réviser après le premier ticket.
- Le Sprint 1 est chargé à environ 75 % et le Sprint 2 à 80 % : peu de marge pour les relectures et les imprévus.
- `composer.lock` et `yarn.lock` ne sont pas versionnés : le build du front et les caches de CI ne sont pas reproductibles (voir S2-5).
- Plusieurs éléments restent « non vérifiés » dans les tickets (comportement de Codespaces, règles de promotion par quantité, base de test) : chacun est signalé dans le ticket concerné.
- Les tickets S1-6 et S2-1 modifient le même fichier de fixtures : les traiter à la suite l'un de l'autre.

## Faire évoluer la roadmap

Un nouveau ticket utilise le modèle `ticket` (formulaire d'issue). Un changement de priorité ou de périmètre se fait dans le tableau et dans le ticket, puis dans ce document par pull request.
