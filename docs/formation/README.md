# Formation Sylius : instance locale multi-sites et modules de code

Projet `sylius-standard` 2.3.1 avec une instance **multi-sites / multi-marchés** (un channel par site)
et un module de code par cours de la formation (cours, exercice et correction du [support PowerPoint](Formation_Sylius_3_jours.pptx)).

Autres documents : [données et hotfix](donnees-et-hotfix.md) · [principes SOLID](solid.md) · [ouverture d'un site](ouverture-site.md) · [architecture Docker (DAT)](architecture-docker.md) · [process agentique](process-agentique.md) · [roadmap](roadmap.md) · [simuler un ticket](simuler-un-ticket.md) · [synchronisation Salesforce (M17)](salesforce.md) · [scénarios Behat (M18)](behat.md).

![Architecture du projet : Docker, Sylius, code de formation, données et livraison](diagrams/architecture-projet.png)

*Architecture du projet (source modifiable : [`diagrams/architecture-projet.svg`](diagrams/architecture-projet.svg)). Détail des images et des conteneurs : [architecture Docker](architecture-docker.md).*

## Démarrage

### Initialisation complète en une commande (recommandé)

```bash
scripts/formation/init-local.sh                # démarre, installe ce qui manque, charge le jeu de données
scripts/formation/init-local.sh --reset        # supprime la base, la recrée, recharge le jeu de données
scripts/formation/init-local.sh --no-fixtures  # base migrée mais vide
```

> **`make init` n'installe pas ce jeu de données** : il charge la suite de démonstration par défaut de Sylius.
> Après `make clean` (qui supprime aussi les volumes `vendor` et base), relancer `init-local.sh`.
> Données partagées, instantanés, anonymisation et correctifs de données : [donnees-et-hotfix.md](donnees-et-hotfix.md).

### Étape par étape

```bash
make up                       # conteneurs : php, nginx, mysql, mailhog, rabbitmq, worker (et nodejs, travail ponctuel)
make php-shell                # shell dans le conteneur PHP : les commandes ci-dessous s'y lancent
                              # (depuis le terminal de l'hôte : make console ARGS="<commande>")

php bin/console doctrine:migrations:migrate -n
php bin/console lexik:jwt:generate-keypair --skip-if-exists   # clés JWT de l'API (ignorées par Git)
php bin/console sylius:fixtures:load formation_multisite -n   # jeu de données complet (environ 3 à 4 minutes)
php bin/console messenger:consume main catalog_promotion_removal --time-limit=40   # applique la promotion de catalogue
php bin/console formation:sites:list
```

Recharger les fixtures **efface et recrée** toutes les données (produits, clients, commandes, promotions, fournisseurs).

> Les commandes `php bin/console ...` se lancent **dans le conteneur** (PHP 8.3) : dans `make php-shell`, ou depuis l'hôte avec `make console ARGS='formation:sites:list'` (équivalent : `scripts/formation/console.sh formation:sites:list`). Lancé directement dans un terminal Windows, `php` est celui du poste, souvent trop ancien (voir le Dépannage).
> Sous Git Bash, le script n'ouvre pas de terminal interactif : ajouter `--no-interaction` (`-n`) aux commandes qui posent des questions, ou `CONSOLE_FORCE_TTY=1` (avec winpty). Avec `make`, mettre `ARGS` entre guillemets simples pour passer plusieurs arguments.
> Sous Windows, `bin/console` n'est pas exécutable : toujours l'appeler par `php bin/console ...`.

### Sites locaux

| Site | URL | Channel | Devise | Langue |
|---|---|---|---|---|
| Portail global | http://localhost | `HQ` | EUR / USD | en_US, fr_FR, de_DE |
| France | http://fr.sylius.localhost | `SITE_FR` | EUR | fr_FR |
| Allemagne | http://de.sylius.localhost | `SITE_DE` | EUR | de_DE |
| États-Unis | http://us.sylius.localhost | `SITE_US` | USD | en_US |

Les domaines `*.localhost` pointent vers la machine locale dans les navigateurs modernes ; sinon, ajouter
les hostnames au fichier `hosts`.

### Jeu de données

Défini dans `config/packages/formation_m14_multisite_fixtures.yaml` (suite `formation_multisite`).

| Donnée | Contenu |
|---|---|
| Catalogue | 20 produits alimentaires (boissons : café, thé, eau ; épicerie : huiles, épices, produits sucrés), 10 catégories en arbre, images, 3 attributs (marque, bio, durée de conservation) |
| Variantes | 2 produits configurables (café en grains, café moulu) avec l'option « conditionnement » 250 g / 500 g / 1 kg : 24 variantes au total |
| Langues | noms, slugs et descriptions traduits en fr / de / en (fixture `product_enrichment`) ; catégories traduites |
| Visibilité par site | HQ : 20 produits · France : 17 · Allemagne : 17 · États-Unis : 16 (sirop d'érable, beurre de cacahuète et sauce piquante vendus aux États-Unis seulement ; infusion verveine, huile d'olive, huile de colza et pâte à tartiner absents des États-Unis) |
| Prix | un prix par variante et par site (valeurs aléatoires de Sylius, différentes d'un site à l'autre) ; TVA 20 % en Europe, taxe de vente 7 % aux États-Unis |
| Origine et fournisseurs | champ `origin` renseigné sur chaque produit ; 6 fournisseurs (dont 1 désactivé) visibles dans `/admin/suppliers/` ; 19 produits sur 20 rattachés à un fournisseur (`DARK_CHOCOLATE` n'en a pas), visibles dans la colonne « Fournisseur » de `/admin/products/` (ticket S1-3) |
| Clients | 10 clients : 7 particuliers (groupe `retail`) et 3 acheteurs professionnels (groupe `wholesale`) |
| Commandes | 31 commandes réparties sur les 4 sites, terminées (`fulfilled`) et en cours (`new`) |
| Promotions | code `WELCOME10` (-10 %, tous sites) · France : -10 % dès 50 EUR · livraison offerte par site : HQ dès 75 EUR, France dès 60 EUR, Allemagne dès 80 EUR, États-Unis dès 75 USD (seuil sur le total des articles après remises, seuil inclus) · groupe B2B : -15 % · promotion de catalogue « Journées du café » : -15 % sur le café |
| Paiement et livraison | virement et paiement à la livraison sur tous les sites ; livraison forfaitaire Europe (590 à 790) et États-Unis (999), en centimes |

Les images sont des visuels de démonstration générés (`data/formation/images/`).

### Liens d'administration et outils

L'administration est commune aux 4 sites (un seul back-office pour tous les channels) : le même compte
fonctionne sur n'importe quel hostname.

| Accès | Lien |
|---|---|
| Administration (connexion) | http://localhost/admin/login |
| Administration via le site France | http://fr.sylius.localhost/admin |
| Administration via le site Allemagne | http://de.sylius.localhost/admin |
| Administration via le site États-Unis | http://us.sylius.localhost/admin |
| Channels (sites) | http://localhost/admin/channels/ |
| Produits | http://localhost/admin/products/ |
| Commandes | http://localhost/admin/orders/ |
| Clients et groupes de clients | http://localhost/admin/customers/ · http://localhost/admin/customer-groups/ |
| Fournisseurs (module 3 et 4) | http://localhost/admin/suppliers/ |
| Connexion client (boutique) | http://localhost/en_US/login · http://fr.sylius.localhost/fr_FR/login |
| Documentation de l'API (Swagger) | http://localhost/api/v2/docs |
| API Shop (exemple) | http://fr.sylius.localhost/api/v2/shop/products |
| Courrier de test (Mailhog) | http://localhost:8025 |

### Comptes d'accès (développement local uniquement)

Ces comptes sont créés par la suite de fixtures `formation_multisite`
(`config/packages/formation_m14_multisite_fixtures.yaml`, source de vérité). **Ne jamais les utiliser
en staging ou en production.** Recharger les fixtures remet ces comptes à l'état d'origine.

| Rôle | Identifiant | Mot de passe | Où se connecter |
|---|---|---|---|
| Administrateur | `sylius@example.com` (utilisateur `sylius`) | `sylius` | `/admin/login` |
| Administrateur API | `api@example.com` (utilisateur `api`) | `sylius-api` | jeton API Admin : `POST /api/v2/admin/administrators/token` |
| Client retail (test général) | `shop@example.com` | `sylius` | boutique, `/<locale>/login` |
| Client retail France | `marie.dupont@example.com`, `lucas.martin@example.com` | `sylius` | boutique France |
| Client retail Allemagne | `hans.mueller@example.com`, `anna.schmidt@example.com` | `sylius` | boutique Allemagne |
| Client retail États-Unis | `john.smith@example.com`, `emily.johnson@example.com` | `sylius` | boutique États-Unis |
| Acheteurs B2B (groupe `wholesale`) | `buyer@wholesale.example.com`, `bistro.gourmet@wholesale.example.com`, `hotel.alpes@wholesale.example.com` | `sylius` | boutique, `/<locale>/login` |

Les commandes de démonstration sont rattachées à ces clients : Marie Dupont et Lucas Martin (France), Hans
Müller et Anna Schmidt (Allemagne), John Smith et Emily Johnson (États-Unis), les trois acheteurs B2B
(portail global). Jeton API Admin, exemple :

```bash
curl -s -X POST http://localhost/api/v2/admin/administrators/token \
  -H 'Content-Type: application/json' \
  -d '{"email":"api@example.com","password":"sylius-api"}'
```

Le parcours complet de l'API Shop est dans `scripts/formation/api-parcours.sh` (variables `SITE`, `LOCALE`,
`ADMIN_EMAIL`, `ADMIN_PASSWORD`).

### Performance sous Windows

Le dossier du projet est monté dans Docker par un système de fichiers lent (9p). Dans `compose.override.yml`
(fichier local, non versionné), `vendor/` et `var/` sont des **volumes Docker** (ext4) : les dépendances
vivent donc dans le volume `vendor-data` (installées par `composer install` dans le conteneur) et non dans
le dossier `vendor/` de Windows. Pour utiliser un IDE, configurer l'interpréteur PHP distant Docker (service
`php`). Un `composer install` côté Windows exige PHP 8.3 sur le poste. Avec ce `compose.override.yml`, un `vendor/`
laissé sur Windows par un ancien `make init` est masqué dans le conteneur : seul le PHP du poste le lit.

### Dépannage

Les commandes `php bin/console` de ce tableau se lancent dans le conteneur (voir plus haut).

| Symptôme | Cause et solution |
|---|---|
| `502 Bad Gateway` après `docker compose up -d php` | nginx garde l'ancienne adresse du conteneur PHP : `docker compose restart nginx` |
| `Composer detected issues in your platform: Your Composer dependencies require a PHP version ">= 8.3.0". You are running 8.2.x` | la commande a été lancée avec le PHP du poste (XAMPP 8.2 par exemple) au lieu du conteneur : utiliser `make console ARGS='formation:sites:list'`, `scripts/formation/console.sh formation:sites:list` ou `make php-shell` |
| Commandes console lentes | Xdebug est actif : utiliser `make console ARGS='...'` (Xdebug coupé) ou `docker compose exec -e XDEBUG_MODE=off php php bin/console ...` |
| `Unable to create the "cache" directory` | droits sur `var/` : le volume `var-data` doit appartenir à l'utilisateur 1000 (`docker compose exec -u root php chown -R 1000:1000 var vendor`) |
| `make clean` vide `vendor/` | les volumes sont supprimés : relancer `docker compose exec php composer install` |
| `An error occurred while trying to encode the JWT token` (jeton API) | clés JWT absentes : `php bin/console lexik:jwt:generate-keypair --skip-if-exists` (les régénérer avec `--overwrite` invalide tous les jetons en circulation) |
| La remise « Journées du café » n'apparaît pas | les promotions de catalogue sont appliquées par Messenger : `php bin/console messenger:consume main catalog_promotion_removal --time-limit=40` |
| Fixtures : `Column 'name' cannot be null` (table `sylius_product_translation`) | la fixture `order` du cœur charge les produits avec une seule langue ; garder la fixture `entity_manager_clear` entre les lots de commandes et ne pas mélanger plusieurs langues dans un même lot (voir `ClearEntityManagerFixture`) |
| Page de la boutique : `Fatal error: Maximum execution time of 30 seconds exceeded` dans `vendor/symfony/filesystem/Filesystem.php` | le cache de développement est reconstruit pendant la requête web (après un changement de configuration, de template, de traduction ou de branche) et dépasse 30 secondes sur ce poste Windows : le préchauffer en ligne de commande avec `make cr` (équivalent : `docker compose exec -T -e XDEBUG_MODE=off php php bin/console cache:warmup`), puis recharger la page (détails : [simuler un ticket](simuler-un-ticket.md#8-dépannage)) |
| `Unknown database 'sylius_dev'` | `docker compose exec mysql mysql -uroot -e "CREATE DATABASE sylius_dev"` puis `php bin/console doctrine:migrations:migrate -n` |

## Carte des modules

![Process de formation : 6 étapes, boucle d'un module, 16 modules sur 3 jours](diagrams/process-formation.png)

*Process de formation et briques par jour (source : [`diagrams/process-formation.svg`](diagrams/process-formation.svg)).*

| Module | Sujet | Code |
|---|---|---|
| M1 | Installation et socle | `Makefile`, `compose*.yml`, fixtures `formation_multisite` |
| M2 | Surcharge d'entité : `Product::origin` | `src/Entity/Product/Product.php`, `src/Formation/Module02Origin/`, migration `migrations/Version20261109215353.php`, `tests/Formation/Module02Origin/` |
| M3 | Ressource personnalisée `Supplier` et événements | `src/Entity/Supplier/`, `src/Formation/Module03Supplier/`, `config/packages/formation_m03_supplier.yaml` ; lien produit vers fournisseur (ticket S1-3) : `Product::supplier` dans `src/Entity/Product/Product.php`, migration `migrations/Version20261123183310.php`, `tests/Formation/Module03Supplier/` |
| M4 | Back-office : grid, menu, formulaire, Twig Hooks | `src/Formation/Module04Admin/`, `config/routes/formation_admin.yaml`, `config/packages/formation_m04_twig_hooks.yaml` (hooks du back-office et hook boutique `sylius_shop.product.show.content.info.summary`, priorité 150), `templates/admin/`, `templates/shop/product/show/content/info/summary/origin.html.twig` (« Origine : pays » sur la fiche produit, ticket S1-2), `translations/messages.de.yaml` (partiel, repli sur l'anglais), `tests/Formation/Module04Admin/` (voir [simuler un ticket](simuler-un-ticket.md#9-ticket-guidé-afficher-lorigine-du-produit-s1-2)). Ticket S1-3 : champ « Fournisseur » du formulaire produit (`src/Formation/Module04Admin/Form/Extension/ProductSupplierTypeExtension.php`, hook de priorité 40, `templates/admin/product/form/sections/general/supplier.html.twig`), colonne et filtre dans la grille des produits (`src/Formation/Module04Admin/Grid/ProductSupplierGridMutator.php`, `templates/admin/product/grid/field/supplier.html.twig`), voir [simuler un ticket, section 10](simuler-un-ticket.md#10-ticket-réalisé-lier-un-fournisseur-à-un-produit-s1-3) |
| M5 | Workflow : paiement complété | `src/Formation/Module05Workflow/` |
| M6 | Validation et traductions | `config/validator/formation_validation.yaml`, `translations/` |
| M7 | Catalogue, prix, taxes (par channel) | fixtures `formation_multisite` (taxons, options, attributs, produits, promotions, TVA UE / sales tax US), `src/Formation/Module07Catalog/Fixture/` (fixtures personnalisées : fournisseurs, enrichissement des produits, nettoyage de l'EntityManager), `data/formation/images/` |
| M8 | API Shop / Admin | `scripts/formation/api-parcours.sh`, `config/serialization/formation_product_origin.yaml` (champ `origin` dans l'API) |
| M9 | Rollout | `scripts/formation/deploy.sh`, `scripts/formation/init-local.sh`, `scripts/formation/db-dump.sh`, `scripts/formation/db-restore.sh` |
| M10 | Maintenance, montées de version et correctifs de données | `scripts/formation/upgrade-check.sh`, `docs/formation/donnees-et-hotfix.md`, commande modèle `formation:products:set-origin --dry-run` |
| M11 | Démarrage de projet, CI | `.github/workflows/formation-qa.yaml`, `CLAUDE.md`, `Makefile` (`make qa`), `scripts/formation/qa.sh` |
| M12 | Développer avec l'IA | `CLAUDE.md`, `.claude/agents/`, `.claude/settings.json`, `docs/formation/process-agentique.md`, `docs/formation/m12-claude-settings.example.json` (exemple pédagogique, plus court que les réglages réels) |
| M13 | Poste et pipeline | `Makefile` (`make qa`), `scripts/formation/qa.sh`, `.github/workflows/formation-qa.yaml`, `compose.override.yml` (volumes) |
| M14 | Plateforme multi-sites | `config/packages/formation_m14_multisite_fixtures.yaml`, `src/Formation/Module14MultiSite/`, `docs/formation/ouverture-site.md` (commande `formation:sites:open`) |
| M16 | Principes SOLID dans Sylius | `docs/formation/solid.md` (erreur et correction par principe, écarts de Sylius, check-list de revue) ; exemples réels dans `src/Formation/` et `tests/Formation/` |
| M15 | Sécurité (secrets, clés, pipeline) | `scripts/formation/secrets-audit.sh`, `scripts/formation/db-anonymize.sh` + `anonymize.sql`, `.gitignore` (clé de chiffrement, dumps) |
| M17 | Synchronisation des clients et des commandes payées vers Salesforce, asynchrone (Messenger, RabbitMQ). **Module complémentaire, hors du programme des 3 jours** | `src/Formation/Module17Salesforce/`, `config/packages/formation_m17_salesforce.yaml`, `docs/formation/salesforce.md`, `docker/php/Dockerfile` (extension `amqp`) |
| M18 | Scénarios Behat générés depuis les critères d'acceptation d'un ticket, exécutés sur une base de test. **Module complémentaire, hors du programme des 3 jours** | `src/Formation/Module18Behat/` (commande `formation:behat:generate`), `scripts/formation/behat-generate.sh`, `Makefile` (`make test-db`, `make behat`, `make behat-generate`), `behat.dist.php` (suites `formation` et `formation_api`), `tests/bootstrap.php` et `tests/Formation/Behat/Guard/` (garde : Behat ne tourne que sur `sylius_test`), `config/services_test.yaml`, `features/Formation/` (`ticket-11.feature`, `ticket-12.feature`, `ticket-15.feature`), `tests/Formation/Behat/` (contextes `ProductOriginContext`, `SupplierContext` et `MultisiteDatasetContext`), `tests/Formation/Module18Behat/`, `docs/formation/behat.md` |

Le module M17 est complémentaire : le programme reste celui des 16 modules ci-dessus. `make qa` et `make test` ne changent pas (ils exécutent aussi les tests du module M17, dans `tests/Formation/Module17Salesforce/`). La fonction est désactivée par défaut et n'a jamais été exécutée contre Salesforce : voir [la documentation du module](salesforce.md).

Le module M18 est lui aussi complémentaire. Il ajoute l'étape « Scénarios » du [process agentique](process-agentique.md) pour les tickets étiquetés `behat`. Ses tests PHPUnit tournent avec `make test` et `make qa` ; en revanche Behat lui-même n'est pas lancé par la CI : voir [la documentation du module](behat.md).

## Développement avec l'IA (M12)

![Développement agentique : cadrer, explorer, planifier, implémenter, contrôler, relire, livrer](diagrams/developpement-agentique.png)

*Boucle de développement avec des agents, avec validation humaine des scénarios (tickets `behat`), du plan et de la fusion (source : [`diagrams/developpement-agentique.svg`](diagrams/developpement-agentique.svg)). Les règles données à l'assistant sont dans `CLAUDE.md`.*

![L'agentique sur ce projet : le flux du ticket à la fusion, l'humain, les agents, l'outillage, les garde-fous et les limites](diagrams/agentique-implementation.png)

*Mise en œuvre de l'agentique sur ce projet : qui fait quoi, avec quels outils et sous quelles règles (source : [`diagrams/agentique-implementation.svg`](diagrams/agentique-implementation.svg)). L'interprétation du schéma est dans le [README du dépôt](../../README.md#comment-lagentique-est-mise-en-œuvre-sur-ce-projet) ; le détail des fichiers et des règles dans le [process agentique](process-agentique.md).*

## Contrôles

```bash
make qa                                  # ECS + PHPStan + PHPUnit, dans le conteneur php
make test                                # PHPUnit seul
make test-db                             # crée la base sylius_test (schéma seul), une fois, pour Behat
make behat                               # Behat (suites « formation » puis « formation_api »), environnement test, base sylius_test
make behat-generate ISSUE=28             # squelettes de scénarios Behat d'un ticket (CLI gh requise)
scripts/formation/secrets-audit.sh        # inventaire des secrets suivis par Git
```

`make behat` et `make test-db` imposent l'environnement `test` et la base `sylius_test` : le hook de Sylius vide la base avant chaque scénario, il ne doit jamais viser `sylius_dev`. Une garde dans `tests/bootstrap.php` refuse aussi tout lancement direct de Behat hors de `test` et de `sylius_test`. Détails, dépannage et limites : [scénarios Behat (M18)](behat.md).

## CI/CD (M9, M11, M13)

![CI/CD : pull request, GitHub Actions, protection de main, runbook de déploiement](diagrams/ci-cd.png)

*Contrôles automatiques sur chaque pull request et runbook de déploiement manuel (source : [`diagrams/ci-cd.svg`](diagrams/ci-cd.svg)). Il n'y a pas encore de déploiement automatique.*
