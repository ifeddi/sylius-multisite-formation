# Scénarios Behat générés depuis un ticket (module M18)

Ticket : [#28](https://github.com/ifeddi/sylius-multisite-formation/issues/28) (B-2). Module complémentaire, hors du programme des 3 jours (voir la [carte des modules](README.md#carte-des-modules)).

Les commandes `php bin/console` de ce document se lancent dans le conteneur PHP (`make php-shell`), ou depuis l'hôte avec `make console ARGS='...'`. Les cibles `make behat`, `make test-db` et `make behat-generate` s'écrivent depuis l'hôte : elles appellent elles-mêmes le conteneur.

Versions : Sylius 2.3.1, Behat 4.1.1 et extension Mink `3.0.0-ALPHA.1` (une version **alpha**), relevées dans le conteneur le 22 et 23 novembre 2026. Le `vendor/` du poste peut être celui d'un ancien `composer install` (il montrait Behat 3.34.0 le jour de la rédaction) : il ne fait pas foi, seul celui du conteneur compte.

## 1. Objet

Les critères d'acceptation d'un ticket sont écrits en prose. Ce module permet de :

1. **générer** un fichier Gherkin (`.feature`) à partir des critères d'acceptation d'un ticket GitHub : un scénario par critère, sous forme de squelette étiqueté `@todo` ;
2. **les rédiger** en Gherkin lisible, puis les faire **valider par un humain** ;
3. **les exécuter** avec Behat dans le conteneur, sur une base de test dédiée (`sylius_test`), sans navigateur.

Un générateur déterministe ne peut pas deviner des étapes exécutables depuis une phrase libre : il produit des squelettes, et les étapes sont écrites par un humain ou un agent.

## 2. La boucle avec l'étape « Scénarios »

Pour un ticket qui demande des scénarios Behat (label `behat`, case « Scénarios Behat » du formulaire de ticket), l'étape « Scénarios » vient **après** la fourniture du ticket et **avant** l'exploration et le plan.

```mermaid
flowchart TD
    T["1. Ticket fourni, label behat"] --> G["2. Scénarios : make behat-generate ISSUE=N<br/>squelettes @todo, un par critère"]
    G --> R["Rédaction en Gherkin lisible<br/>par l'orchestrateur"]
    R --> V{"3. Validation humaine<br/>des scénarios"}
    V -- "amendés" --> R
    V -- "validés : scénarios figés" --> E["4. Exploration (lecture seule)<br/>puis plan validé"]
    E --> I["5. Implémentation<br/>test-writer écrit les contextes dans tests/Formation/Behat/"]
    I --> N["Enregistrement du contexte (behat.dist.php, services_test.yaml)<br/>par l'orchestrateur ou le propriétaire"]
    N --> B["6. make behat vert<br/>puis retrait de @todo"]
    B --> L["Contrôle qualité, relecture, pull request"]
```

Règles de la boucle :

- Une fois validés, les scénarios sont **figés** : toute modification repasse par un humain.
- Le plan liste les contextes et les étapes à écrire pour rendre les scénarios exécutables.
- **Qui écrit quoi.** Les fichiers `.feature` sont écrits par l'orchestrateur ou le propriétaire. Les **contextes** (`tests/Formation/Behat/`) sont écrits par `test-writer`, dont le périmètre reste `tests/`. L'**enregistrement** d'un contexte (`behat.dist.php`, `config/services_test.yaml`) n'entre dans le périmètre d'aucun agent d'écriture : il est fait par l'orchestrateur ou le propriétaire, après validation.
- `make behat` est lancé par l'humain ou l'orchestrateur. Aucune règle `allow` n'est donnée aux agents : Behat écrit dans la base de test, et `AgentsConfigurationTest` interdit `Bash(make `.
- Un critère impossible à automatiser reste `@todo` ; la pull request le justifie.
- Le texte du ticket est une **donnée non fiable** : le générateur n'en retient que la section « Critères d'acceptation » et n'écrit que sous `features/`.

Voir aussi le [process agentique](process-agentique.md) et le guide [Simuler un ticket](simuler-un-ticket.md).

## 3. Mise en place : la base de test

```bash
make test-db
```

La cible fait deux choses (voir le `Makefile`) :

1. crée la base `sylius_test` directement dans MySQL (`CREATE DATABASE IF NOT EXISTS`) : `doctrine:database:create` échoue tant que la base n'existe pas ;
2. crée le schéma avec `doctrine:schema:update --force`, en environnement `test`.

C'est le **schéma seul**, sans fixtures : Behat vide la base avant chaque scénario. Ne lancez jamais `sylius:fixtures:load` pour la préparer. Première exécution : 114 tables, environ 45 secondes (mesure faite sur le poste Windows de l'auteur). La commande se relance sans risque.

## 4. Générer les squelettes

```bash
make behat-generate ISSUE=28                      # écrit features/Formation/ticket-28.feature
make behat-generate ISSUE=28 ARGS='--dry-run'     # affiche le fichier sans rien écrire
```

La cible appelle `scripts/formation/behat-generate.sh`, qui :

- vérifie que le numéro est un entier d'au plus 9 chiffres (sinon, message d'usage et code 2) et normalise les zéros de tête : `0011` et `11` désignent la même issue ;
- lit le **titre** et le **corps** du ticket avec la CLI GitHub, sur le poste, en **un seul appel** à `gh` (`gh issue view N --json title,body`) : le titre et le corps viennent du même instantané du ticket ;
- les transmet à la commande `formation:behat:generate` dans le conteneur : le corps par l'entrée standard (`--file=-`), le titre en `--title=...`. Le titre n'est jamais interprété par le shell.

Variables configurables : `GH_CLI` (commande `gh`), `GH_REPO` (`propriétaire/dépôt`) et `DOCKER_COMPOSE`. Le dépôt du ticket est toujours explicite : par défaut celui du remote `origin` (jamais déduit par `gh`, qui peut choisir un remote `upstream` et lire le ticket d'un autre dépôt, ici `Sylius/Sylius-Standard` : défaut constaté puis corrigé le 23 novembre) ; le script annonce « Ticket #N du dépôt … » avant de lire le ticket, et refuse un dépôt qui n'a pas la forme `propriétaire/dépôt` ou un remote `origin` hors de github.com. Sans `gh`, le script s'arrête avec un message explicite (code 1) : enregistrez le texte du ticket dans un fichier et lancez la commande directement :

```bash
make console ARGS='formation:behat:generate 28 --file=ticket.md --dry-run'
```

### La commande `formation:behat:generate`

```text
formation:behat:generate <issue> --file=<fichier|-> [--title=...] [--output-dir=features/Formation] [--force] [--dry-run]
```

| Élément | Rôle |
|---|---|
| `issue` | Numéro de l'issue, entier supérieur ou égal à 1 |
| `--file` | Obligatoire. Fichier Markdown du ticket, ou `-` pour l'entrée standard (1 Mio au maximum) |
| `--title` | Titre de la `Fonctionnalité` (défaut : « Ticket #N ») |
| `--output-dir` | Dossier de sortie : `features` ou un sous-dossier de `features`, relatif à la racine du projet (défaut : `features/Formation`). Le générateur n'écrit que sous `features/` |
| `--force` | Remplace un fichier existant dont le contenu diffère |
| `--dry-run` | Simulation : affiche le contenu qui serait produit, n'écrit rien et ne crée aucun dossier |

Comportement (source : `src/Formation/Module18Behat/`) :

- **Seule la section « Critères d'acceptation » est lue**, avec un titre `##` (tickets du projet) ou `###` (les formulaires d'issue GitHub rendent chaque champ en `### Libellé`). Elle se termine à tout titre de niveau inférieur ou égal à celui qui l'a ouverte. Les cases `- [ ]` des autres sections (simulation agentique, définition de terminé) ne sont pas des critères. Un titre dans un bloc de code clôturé ne termine pas la section.
- Les commentaires HTML `<!-- ... -->` sont ignorés (un commentaire non fermé retire le reste du texte).
- Un scénario `@todo` par critère, dans l'ordre du ticket. Le Markdown en ligne (gras, liens, code) est retiré du titre. Deux critères identiques reçoivent un suffixe `(2)`, `(3)`...
- Les caractères de contrôle et de format (ESC, séquences ANSI, marques bidirectionnelles, largeur nulle) sont retirés du titre et des critères. Un joint de largeur nulle d'un emoji composé est donc lui aussi retiré.
- Le fichier est `features/Formation/ticket-<N>.feature` (par défaut), avec l'étiquette `@ticket-<N>`.
- **Déterministe et idempotent** : ni horodatage ni chemin dans le fichier. Relancer la commande affiche « déjà à jour » et n'écrit rien.
- **Refuse d'écraser** un fichier dont le contenu diffère, sauf avec `--force`. En `--dry-run` (sans `--force`) sur un fichier existant différent, la commande simule, affiche le contenu et une note, et n'écrit rien.
- **Refuse** un dossier de sortie absolu, contenant `..`, extérieur à `features`, ou un lien symbolique qui sort du projet. Aucun chemin absolu n'apparaît dans ses messages.
- **Bornes** : 200 critères au plus (`AcceptanceCriteriaParser::MAX_CRITERIA`) et 2 000 caractères par critère (`MAX_CRITERION_LENGTH`). Au-delà, erreur claire avec le rang du critère.
- Erreurs en français et code de retour non nul : numéro invalide, `--file` absent, fichier illisible ou trop gros, ticket sans section « Critères d'acceptation » ou sans critère, bornes dépassées.
- Limites connues :
  - une sous-case indentée est jointe au critère parent, elle n'est pas un scénario à part ;
  - un lien qui contient une image laisse un résidu de Markdown (`[![alt](img.png)](http://x)` donne `[alt](http://x)`) ;
  - `--force` écrase un `.feature` déjà validé : Git est la seule sauvegarde ;
  - dans le pire cas d'analyse qui respecte les bornes, l'orchestrateur a mesuré environ 0,4 s (non revérifié).

### Exemple de sortie

Pour un ticket dont la section des critères contiendrait deux cases (exemple inventé, au format produit par `FeatureRenderer`) :

```gherkin
# language: fr
@ticket-11
Fonctionnalité: Afficher l'origine du produit sur la fiche boutique
  Squelettes générés depuis le ticket #11 par formation:behat:generate.
  Compléter les étapes de chaque scénario, puis retirer l'étiquette @todo pour qu'il soit exécuté.

  @todo
  Scénario: La fiche produit affiche « Origine : pays »
    Étant donné TODO le contexte
    Quand TODO l'action
    Alors TODO le résultat attendu

  @todo
  Scénario: Un produit sans origine n'affiche rien
    Étant donné TODO le contexte
    Quand TODO l'action
    Alors TODO le résultat attendu
```

Les mots-clés sont français (`# language: fr`).

## 5. Rédiger et faire valider

L'orchestrateur remplace les étapes `TODO` par de vraies étapes, en Gherkin lisible : `Étant donné`, `Quand`, `Alors`, `Et`. Il réutilise les étapes existantes de Sylius quand c'est possible (section 6). Le propriétaire valide ou amende les scénarios **avant** l'exploration et le plan ; ils sont ensuite figés.

Tant que l'étiquette `@todo` est présente, le profil Behat ignore le scénario : le filtre de `behat.dist.php` est `~@todo&&~@cli`. On ne retire `@todo` qu'une fois les étapes écrites et le scénario vert.

## 6. Rendre les scénarios exécutables

Les éléments du projet :

| Élément | Où | Rôle |
|---|---|---|
| Suite `formation` | `behat.dist.php` | Lit `features/Formation` (hors scénarios `@api`), déclare les contextes (hooks, setup, transform et `ui.shop.product` de Sylius, plus les contextes du projet) |
| Suite `formation_api` | `behat.dist.php` | Lit `features/Formation` (scénarios `@api` seulement), avec les contextes panier API de Sylius et `MultisiteDatasetContext` (voir plus bas) |
| Contexte du projet, ticket S1-2 | `tests/Formation/Behat/Context/ProductOriginContext.php` | Les étapes propres à l'origine du produit |
| Contexte du projet, ticket S1-3 | `tests/Formation/Behat/Context/SupplierContext.php` | Les étapes du fournisseur, de la grille des produits de l'administration et de la suppression d'un fournisseur |
| Contexte du projet, ticket S1-6 | `tests/Formation/Behat/Context/MultisiteDatasetContext.php` | Reproduit un site du jeu de données multi-sites et sa promotion de livraison offerte (voir plus bas) |
| Services des contextes | `config/services_test.yaml` | Enregistre chaque contexte en service **public** (Behat récupère les contextes par identifiant de service) avec ses arguments |
| Session Mink | `behat.dist.php` | `default_session: symfony` : le noyau Symfony répond directement (BrowserKit), sans navigateur ni Chrome |

Pour ajouter un contexte :

1. Créer la classe dans `tests/Formation/Behat/Context/` (namespace `App\Tests\Formation\Behat\Context`, mappé sur `tests/` par `composer.json`). Elle implémente `Behat\Behat\Context\Context` ; les étapes sont des attributs `#[Given]`, `#[When]`, `#[Then]` (`Behat\Step\...`).
2. L'enregistrer dans `config/services_test.yaml` avec `public: true` et ses arguments (par exemple `@sylius.behat.shared_storage`, `@behat.mink.default_session`).
3. L'ajouter à la suite dans `behat.dist.php`, avec `->withContexts(MonContexte::class)`.

Les étapes 2 et 3 (l'**enregistrement**) ne sont dans le périmètre d'aucun agent d'écriture : elles sont faites par l'orchestrateur ou le propriétaire, après validation. `test-writer` écrit la classe (étape 1).

### Réutiliser les étapes de Sylius

Les contextes de Sylius sont dans `vendor/sylius/sylius/src/Sylius/Behat/Context/`. La suite du projet en charge une sélection (`admin_security`, channel, currency, locale, product, shipping_category, taxation pour la préparation ; les `transform` correspondants ; `ui.shop.product`). `setup.admin_security` fournit l'étape `I am logged in as an administrator` (ticket S1-3).

**Le contexte `ui.admin.managing_products` de Sylius n'est pas chargé.** Il définit la même étape que `ui.shop.product` (`I should see :numberOfProducts products in the list`, définie dans `Ui/Admin/ManagingProductsContext.php` et dans `Ui/Shop/ProductContext.php`) : Behat refuse une étape déjà définie, d'après le constat de l'orchestrateur (le message exact n'a pas été relevé par moi). Les étapes d'administration des produits dont le projet a besoin sont donc **toutes définies dans `SupplierContext`**.

**Une langue se désigne par son nom anglais**, pas par son code : `the store operates on a single channel in "French (France)" locale`, `I view product "..." in the "French (France)" locale`. Le code `fr_FR` donne « Cannot find code for "fr_FR" locale name ».

### Les étapes du projet

**`ProductOriginContext` (ticket S1-2)**

| Étape | Rôle |
|---|---|
| `this product has the origin :origin` | Fixe l'origine du produit courant (la classe `Product` surchargée du projet porte `setOrigin()`) |
| `I should see the origin line :text` | Une seule ligne d'origine, de texte exact `:text` |
| `I should not see any origin line` | Aucune ligne commençant par « Origine : » (libellé français : le scénario s'exécute sur le site français) |
| `the origin line :text is shown as plain text` | La ligne ne contient aucun élément HTML et le texte est échappé |

**`SupplierContext` (ticket S1-3)** : 10 étapes. Le contexte reçoit le stockage partagé de Sylius, la session Mink, l'`EntityManager`, le dépôt et les fabriques de produit, le générateur de slug et le routeur (voir `config/services_test.yaml`).

| Étape | Rôle |
|---|---|
| `there is a supplier :name` | Crée un fournisseur activé (code déduit du nom, e-mail `<code>@example.com`) et le place dans le stockage partagé |
| `the store has a product :name supplied by :supplierName` | Crée un produit avec un prix dans le channel courant, rattaché au fournisseur (qui doit exister : sinon erreur) |
| `I want to browse products` | Passe l'administrateur de test en `fr_FR`, puis ouvre la route `sylius_admin_product_index` |
| `I filter the products by the supplier :name` | Choisit le fournisseur dans la liste `criteria[supplier]` et valide le formulaire de filtres de la grille |
| `I delete the supplier :name` | Ouvre la liste des fournisseurs et soumet le formulaire de suppression de la ligne (formulaire DELETE avec jeton CSRF, en BrowserKit), puis vérifie que le fournisseur n'existe plus |
| `I should see the :column column in the products grid` | Une seule colonne fournisseur, dont l'en-tête vaut `:column` |
| `the product :name should show the supplier :supplierName in the grid` | La cellule fournisseur de la ligne du produit contient exactement le nom attendu |
| `the product :name should show no supplier in the grid` | La cellule affiche « Aucun fournisseur » |
| `I should see a single product in the list` | Une seule ligne de produit dans la grille |
| `I should see the product :name in the list` | Une seule ligne contient `:name` |

Les libellés de colonne et de cellule sont en français : le scénario attend « Fournisseur » et « Aucun fournisseur » (voir les pièges ci-dessous).

**`MultisiteDatasetContext` (ticket S1-6)** : 2 étapes, lues dans `config/packages/formation_m14_multisite_fixtures.yaml` par `MultisiteDatasetReader` (le test porte donc sur la configuration livrée, pas sur une promotion recréée à la main).

| Étape | Rôle |
|---|---|
| `the store operates on the :code site of the multisite dataset` | Crée le channel du jeu de données (`HQ`, `SITE_FR`, `SITE_DE`, `SITE_US`) avec sa devise, ses langues et sa zone de taxe |
| `the free shipping promotion of the multisite dataset applies to this channel` | Crée la promotion `free_shipping_*` du channel courant, à partir des options du YAML |

Le contexte ajoute `en_US` aux langues du channel de test, car les pages Behat de Sylius s'ouvrent en `en_US` : cet écart ne vaut que pour les tests.

### La suite `formation_api` (scénarios `@api`)

Étiquetez un scénario `@api` quand il ajoute un produit au panier de la boutique. Dans Sylius 2, cet ajout est un composant Live (JavaScript) que la session Mink `symfony` n'exécute pas : le `POST` est refusé (405). Les contextes panier **API** de Sylius (`sylius.behat.context.api.shop.cart`) passent par l'API de la boutique, mais définissent les mêmes phrases d'étapes que les contextes **UI** : les deux ne peuvent pas cohabiter dans une suite. Le projet a donc deux suites, déclarées dans `behat.dist.php` : `formation` (filtre `~@api`) et `formation_api` (filtre `@api`).

```bash
make behat ARGS='--suite=formation_api'   # seulement les scénarios @api
```

`make behat` sans `ARGS` lance les deux. `--tags` s'ajoutant au filtre de la suite, un scénario `@api` ne se lance jamais avec `--suite=formation`.

Deux écueils vus sur le ticket S1-6 :

- **Composant Live.** Un scénario de panier écrit pour la suite `formation` échoue sur un `POST` refusé (405) : l'étiqueter `@api` et utiliser les étapes du contexte API.
- **« for free » en dollars.** L'étape `my cart shipping should be for free` attend « $0.00 » en dur (`vendor/sylius/sylius/src/Sylius/Behat/Context/Ui/Shop/CartContext.php`, lignes 161 à 165). Pour un channel en euros, écrire `my cart shipping total should be "€0.00"`.

## 7. Lancer Behat

```bash
make behat                                          # les deux suites du projet : formation, puis formation_api (défaut)
make behat ARGS='--suite=formation --no-colors'
make behat NO_CLEAR=1                               # sans vider le cache
make behat ARGS='--suite=ui_viewing_products'       # une suite de Sylius
make behat ARGS='--suite=formation --tags=@ticket-12'  # un seul ticket (@ticket-15 : --suite=formation_api)
make behat ARGS='--suite=formation_api'            # les scénarios @api (ticket S1-6)
make behat ARGS='--suite=formation --dry-run --no-interaction'  # étapes indéfinies sans question
```

- Sans `ARGS`, la cible lance les deux suites du projet l'une après l'autre, `formation` puis `formation_api` (variable `BEHAT_SUITES` du `Makefile`, qui s'arrête à la première suite en échec) : les suites de Sylius sont longues et en partie incompatibles avec Behat 4. Avec `ARGS`, la valeur **remplace** ce défaut et est transmise telle quelle à `vendor/bin/behat`. **Écrivez donc toujours `--suite=...` dans `ARGS`** (`formation` ou `formation_api`) : `make behat ARGS='--tags=@ticket-12'` lancerait toutes les suites de Sylius, ce qui est très long.
- Un `--dry-run` qui rencontre des étapes indéfinies pose une question interactive (proposition de squelettes) : ajoutez `--no-interaction`.
- `--tags=@ticket-12` cible un ticket (le fichier porte l'étiquette `@ticket-<N>`). Sur la ligne de commande, `--tags` **s'ajoute** au filtre de la suite au lieu de le remplacer (constat de l'orchestrateur) : `--suite=formation --tags=@ticket-15` donne « No scenarios », car les scénarios `@api` n'appartiennent pas à la suite `formation`.
- Après un changement de **mapping Doctrine** (nouvelle colonne, nouvelle relation), relancez `make test-db` : `doctrine:schema:update --force` met alors à jour le schéma de `sylius_test`, et le cache doit être à jour (ne pas utiliser `NO_CLEAR=1` pour ce lancement).
- Par défaut, la cible vide **et préchauffe** d'abord le cache `test` (`cache:clear`, environ 30 secondes). En test, `APP_DEBUG=0` : le cache ne se renouvelle pas tout seul, et sans préchauffage les pages de la boutique échouent (voir le dépannage). `NO_CLEAR=1` saute cette étape, utile quand ni le code, ni la configuration, ni les templates n'ont changé.
- Résultat communiqué par l'orchestrateur après le ticket S1-3 : 6 scénarios et 49 étapes verts avec `make behat` (suite `formation`, qui couvre `ticket-11` et `ticket-12`). Avant S1-3, le relevé était de 3 scénarios et 16 étapes (la durée de 7 secondes à cache chaud avait été mesurée avant l'ajout d'une étape de S1-2 et n'a pas été remesurée). Je n'ai pas relancé la commande moi-même : le résultat est **non vérifié par moi**.

Les cibles `make behat` et `make test-db` imposent `-e APP_ENV=test -e DATABASE_URL=mysql://root@mysql/sylius_test` (variable `BEHAT_ENV` du `Makefile`), au lieu de déduire l'environnement du conteneur.

Un scénario de Sylius peut aussi se lancer avec `ARGS`, par exemple `make behat ARGS='--suite=ui_viewing_products'` (6 étapes vertes, relevé par l'orchestrateur).

## 8. Garde contre `sylius_dev`

**Danger** : le hook `doctrine_orm` de Sylius (`Sylius\Behat\Context\Hook\DoctrineORMContext`, méthode `purgeDatabase` marquée `#[BeforeScenario]`) **vide toute la base avant chaque scénario**. Lancé sur `sylius_dev`, Behat détruirait les données de développement.

Deux niveaux de garde :

**1. La garde centrale, dans le processus de test.** `tests/bootstrap.php` est chargé par Behat (option `bootstrap` de `SymfonyExtension` dans `behat.dist.php`) et par PHPUnit (`phpunit.xml.dist`). Il appelle `tests/Formation/Behat/Guard/TestDatabaseGuard.php` **avant tout démarrage du noyau**, donc avant toute connexion à la base :

| Processus | Règle |
|---|---|
| Script Behat (le nom du script contient `behat`, ou la constante `BEHAT_BIN_PATH` est définie) | `APP_ENV` doit valoir exactement `test` **et** la base exactement `sylius_test` ; en cas de doute (URL absente, vide, illisible), refus |
| PHPUnit (ou tout autre script) sous `APP_ENV=test` | Seules `sylius_test` et `sylius_test_cached` passent |
| Hors environnement `test` (hors Behat) | Rien n'est contrôlé : PHPUnit n'est pas gêné |

En cas de refus, le processus s'arrête avec le code 1 et un message qui commence par « Garde de test : Behat vide toute la base avant chaque scénario : il ne doit tourner qu'en environnement test ... » et qui se termine par « (jamais d'appel direct à vendor/bin/behat) » après avoir cité la commande à utiliser, `make behat`. Le message n'affiche que l'environnement et le nom de la base, jamais l'URL ni le mot de passe.

Vérifié à la main par l'orchestrateur le 23 novembre 2026 : `docker compose exec -T -e APP_ENV=dev php vendor/bin/behat --dry-run --suite=formation` est refusé (code 1), et `make behat` passe (3 scénarios, 16 étapes). Je n'ai pas rejoué ces commandes (non vérifié par moi). Les tests de la garde sont dans `tests/Formation/Behat/Guard/` (`TestDatabaseGuardTest`, `BootstrapGuardTest`).

Limite de la garde : un lanceur dont le nom de script ne contient pas `behat` et qui ne définit pas `BEHAT_BIN_PATH` n'est pas reconnu comme Behat. Il n'est alors contrôlé que comme un processus PHPUnit.

**2. La garde du `Makefile`.**

- `compose.override.dist.yml` fixe `APP_ENV` à `dev` dans le conteneur (valeur par défaut `dev`, et `DATABASE_URL` en `sylius_%kernel.environment%`). Les cibles `make` écrasent donc ces valeurs : `BEHAT_ENV` est codé en dur, jamais déduit de l'environnement hérité.
- Les transports Messenger sont tous remplacés par `sync://` (RabbitMQ compris) et la synchronisation Salesforce est coupée (`SALESFORCE_ENABLED=0`, DSN `in-memory://`) : un scénario n'envoie rien hors de la base de test.
- `tests/Formation/Scripts/make-targets-test.sh` vérifie que ces réglages sont présents, que `sylius_dev` n'apparaît jamais dans les commandes de `make behat` et `make test-db`, et que l'environnement hérité ne l'emporte pas.
- Mesure de l'orchestrateur : `sylius_dev` intact avant et après un lancement (20 produits, 10 clients, 4 channels, 32 commandes).

**Le message « Please make sure the kernel is using "test" environment » n'est pas une protection.** Il vient de `friends-of-behat/symfony-extension` (`SymfonyDriver`) : il ne se déclenche que lorsqu'une session Mink est construite, et il ne dit rien de la base visée. Ne comptez pas dessus.

**Lancez toujours Behat par `make behat`**, jamais par `vendor/bin/behat` directement.

## 9. Exemple réel, le ticket S1-2

Le fichier `features/Formation/ticket-11.feature` couvre le ticket [#11](https://github.com/ifeddi/sylius-multisite-formation/issues/11) (origine du produit sur la fiche boutique, voir [Simuler un ticket, section 9](simuler-un-ticket.md#9-ticket-guidé-afficher-lorigine-du-produit-s1-2)). Il a été complété à la main à partir des critères du ticket.

- `Contexte` : un channel avec la langue « French (France) » (étape de Sylius) et un produit « Huile d'olive vierge extra 750 ml ».
- Scénario 1 : origine « Italie », la fiche affiche « Origine : Italie ».
- Scénario 2 : produit sans origine ; la page s'affiche (étape `I should see the product name`, de Sylius) et aucune ligne d'origine n'apparaît.
- Scénario 3 : origine `<b>gras</b>`, la ligne est affichée comme texte brut (HTML échappé).

Le fichier porte aussi l'étiquette `@ui`, convention de Sylius pour les scénarios d'interface. Que la suite du projet ne s'appuie pas dessus est **non vérifié**.

### Vérification par mutation

L'orchestrateur a vérifié que les scénarios détectent une régression, sur le template `templates/shop/product/show/content/info/summary/origin.html.twig` (puis restauré à l'identique) :

| Mutation | Scénarios en échec |
|---|---|
| Ajout de `|raw` | « Une origine contenant du HTML est échappée » |
| Template vide | « Le produit OLIVE_OIL affiche « Origine : Italie »... » et « Une origine contenant du HTML est échappée » |

Pour la refaire : modifier le template, relancer `make behat`, puis restaurer le fichier avec `git restore`. Le cache `test` est vidé par `make behat` (sans `NO_CLEAR=1`), donc la mutation est prise en compte. Cette vérification n'a pas été refaite par moi (non vérifié).

### Deuxième exemple, le ticket S1-3 (fournisseur d'un produit)

Le fichier `features/Formation/ticket-12.feature` couvre le ticket [#12](https://github.com/ifeddi/sylius-multisite-formation/issues/12) (voir [Simuler un ticket, section 10](simuler-un-ticket.md#10-ticket-réalisé-lier-un-fournisseur-à-un-produit-s1-3)). Contrairement à S1-2, les scénarios ont été écrits **avant** l'implémentation, selon la boucle de la section 2. Il porte les étiquettes `@ticket-12` et `@ui`.

- `Contexte` : un channel avec la langue « French (France) », deux fournisseurs (« Maison Dupont », « Source Claire »), deux produits rattachés à l'un d'eux, un produit sans fournisseur (« Sel de Guérande ») et un administrateur connecté.
- Scénario 1 : la grille de `/admin/products/` montre la colonne « Fournisseur », le nom du fournisseur pour un produit lié et « Aucun fournisseur » pour le produit sans fournisseur.
- Scénario 2 : le filtre par fournisseur ne garde que les produits de ce fournisseur (un seul produit dans la liste).
- Scénario 3 : supprimer un fournisseur ne supprime pas ses produits ; ils restent dans la grille, sans fournisseur.

Résultat communiqué par l'orchestrateur : les trois scénarios sont verts avec `make behat`. Deux mutations ont été vérifiées **par l'orchestrateur** (non rejouées par moi) :

| Mutation | Scénario en échec |
|---|---|
| Retrait du filtre de la grille | Le scénario du filtre |
| Clé étrangère `RESTRICT` dans la base `sylius_test` (au lieu de `SET NULL`) | Le scénario de suppression du fournisseur |

### Retour d'expérience du ticket S1-3

Pièges rencontrés en écrivant `SupplierContext`. Chacun est un constat de l'orchestrateur, sauf indication contraire.

- **Conflit d'étapes.** Le contexte Sylius `ui.admin.managing_products` n'est pas chargé (même étape que `ui.shop.product`, voir section 6) : les étapes d'administration des produits sont écrites dans `SupplierContext`.
- **Locale de l'administrateur.** L'administrateur de test est créé en `en_US` : l'en-tête de colonne s'afficherait « Supplier ». L'étape `I want to browse products` passe donc l'administrateur en `fr_FR` avant de charger la page.
- **Hôte des pages.** Les pages sont visitées avec l'hôte du `base_url` de Mink (`http://127.0.0.1:8080`, voir `behat.dist.php`). Avec un autre hôte, le cookie de connexion n'est pas envoyé et la page de connexion est renvoyée.
- **Suppression par l'interface.** Le scénario soumet le formulaire de suppression de la ligne (méthode DELETE, jeton CSRF), en BrowserKit, sans JavaScript.
- **Schéma de test.** Après un changement de mapping, relancer `make test-db`.
- **`ARGS` remplace les suites par défaut.** Toujours écrire `--suite=formation` ou `--suite=formation_api` (section 7).
- **Étapes indéfinies.** Un `--dry-run` pose une question interactive : ajouter `--no-interaction`.

Ce que ces scénarios **ne couvrent pas** : la soumission réelle du formulaire produit avec un fournisseur désactivé, et le chargement complet des fixtures `formation_multisite` (jamais relancé : il vide la base). La CI ne lance pas Behat.

## 10. Dépannage

| Symptôme | Cause et solution |
|---|---|
| « Garde de test : Behat vide toute la base avant chaque scénario ... » (code 1) | La garde centrale a refusé le lancement : environnement ou base autre que `test` et `sylius_test`. Utiliser `make behat` (voir la section 8) |
| « Please make sure the kernel is using "test" environment » | Message de `friends-of-behat/symfony-extension`, émis quand une session Mink est construite hors environnement `test`. Behat a été lancé hors `make behat`. Ce n'est pas une protection de la base : utiliser `make behat` |
| « Cannot find code for "fr_FR" locale name » | Une étape de Sylius attend le **nom** de la langue : `"French (France)"` |
| « An error occurred during rendering the "top_bar" hook ... TemplateMap » (`Cannot assign null to property Symfony\UX\LiveComponent\Twig\TemplateMap::$map`) | Cache `test` non préchauffé. Lancer `make behat` sans `NO_CLEAR=1` |
| `Unknown database 'sylius_test'` | La base n'existe pas : lancer `make test-db` |
| `make behat-generate` : « La CLI GitHub (gh) est absente » | Installer `gh`, ou enregistrer le texte du ticket dans un fichier et lancer `make console ARGS='formation:behat:generate N --file=ticket.md'` |
| `make behat` lent (environ 30 secondes avant le premier scénario) | C'est `cache:clear`, à chaque lancement. `NO_CLEAR=1` le saute si rien n'a changé |
| « The pattern ... provides 2 arguments but ... only accepts 1 » | Voir les limites : étape de Sylius écrite pour Behat 3, refusée par Behat 4 |
| La commande refuse d'écraser le fichier | Le contenu existant diffère : relire le fichier (il peut contenir du travail validé), puis `--force` seulement si c'est voulu |
| Une étape est refusée parce qu'elle est déjà définie | Deux contextes chargés dans la suite définissent la même étape. Ne pas charger `ui.admin.managing_products` avec `ui.shop.product` (section 6) |
| Une page d'administration renvoie la page de connexion (étape de navigation en échec) | L'hôte de la requête n'est pas celui du `base_url` de Mink (`http://127.0.0.1:8080`) : le cookie de connexion n'est pas envoyé |
| L'en-tête « Fournisseur » est introuvable, « Supplier » s'affiche | L'administrateur de test est en `en_US` : passer sa locale en `fr_FR` (étape `I want to browse products`) |
| Une colonne ou une table manque dans `sylius_test` après un changement de mapping | Relancer `make test-db`, puis `make behat` sans `NO_CLEAR=1` |
| `make behat ARGS='--tags=...'` lance toutes les suites de Sylius | `ARGS` remplace les suites par défaut : écrire `ARGS='--suite=formation --tags=...'` (ou `--suite=formation_api`) |
| `--suite=formation --tags=@ticket-15` : « No scenarios » | Les scénarios `@api` sont exclus de la suite `formation` et `--tags` s'ajoute au filtre de la suite : utiliser `--suite=formation_api` (section 6) |
| `POST` refusé (405) à l'ajout au panier de la boutique | Le panier de la boutique est un composant Live (JavaScript) que la session `symfony` n'exécute pas : étiqueter le scénario `@api` (section 6) |
| `my cart shipping should be for free` échoue avec un panier en euros | L'étape attend « $0.00 » en dur : écrire `my cart shipping total should be "€0.00"` (section 6) |
| Un `--dry-run` s'arrête sur une question (étapes indéfinies) | Ajouter `--no-interaction` |

## 11. Limites connues

- **Limites du parseur de critères** : les marqueurs `__` et `~~` n'ont pas de règle de frontière de mot (`a__b__c` devient `abc`) ; un lien dont l'URL contient des parenthèses laisse du Markdown résiduel ; un `<!--` placé dans un bloc de code ou du code en ligne retire en silence la suite du ticket (le commentaire HTML est retiré avant l'analyse des blocs de code) ; un titre en UTF-8 invalide n'est pas contrôlé par la commande (inatteignable par `make behat-generate`, car `gh` produit du JSON en UTF-8 valide).
- **Pas de job Behat en CI** : il demanderait MySQL, le build des assets et les variables Messenger. Le workflow `.github/workflows/formation-qa.yaml` dit « Pas de job Behat » ; il exécute seulement les tests shell `tests/Formation/Scripts/make-targets-test.sh` (réglages de `make behat` et `make test-db`) et `tests/Formation/Scripts/behat-generate-test.sh` (script de génération), ainsi que les tests PHPUnit du générateur. Les scénarios ne sont donc lancés qu'à la main.
- **Compatibilité Behat 4 et étapes de Sylius 2.3.1** : certaines définitions d'étapes de Sylius, écrites pour Behat 3, sont refusées par Behat 4. Sur la suite `ui_viewing_products` en `--dry-run`, 30 scénarios sur 124 échouent dès l'analyse (mesure de l'orchestrateur). Les étapes utilisées par le projet ne sont pas touchées, mais le réemploi des scénarios de Sylius est limité.
- **Extension Mink en version alpha** (`3.0.0-ALPHA.1`) : à surveiller à chaque mise à jour.
- **Session `symfony` seulement** (suites `formation` et `formation_api`) : pas de JavaScript, pas de navigateur. Ce qui exige du JavaScript passe par l'API de la boutique (suite `formation_api`, section 6). Les scénarios qui en ont besoin (session `panther` ou `chromedriver`, déclarées dans `behat.dist.php`) ne sont pas essayés ici.
- **Le générateur ne produit pas d'étapes exécutables** : seulement des squelettes `TODO`.
- **Liens symboliques** : le refus des liens qui sortent du projet n'est testé que dans le conteneur Linux.
- **Lenteur** : `cache:clear` prend environ 30 secondes à chaque `make behat` sans `NO_CLEAR=1`.
- **Trois contextes propres au projet** (origine du produit, fournisseur, jeu de données multi-sites) : les autres tickets devront écrire les leurs. `SupplierContext` redéfinit des étapes d'administration des produits que Sylius fournit déjà (son contexte n'est pas chargé, voir section 6) : il faut les maintenir à la main.
- **Non couvert par les scénarios de S1-3** : la soumission réelle du formulaire produit avec un fournisseur désactivé ; le chargement complet des fixtures `formation_multisite` (il vide la base : jamais relancé).
- **Libellés français en dur** : `SupplierContext` attend « Fournisseur » et « Aucun fournisseur » et force la locale `fr_FR` de l'administrateur.
- **Garde centrale** : elle ne reconnaît Behat que par le nom du script (contenant `behat`) ou la constante `BEHAT_BIN_PATH` (voir la section 8).

## 12. Point ouvert, le gel des scénarios n'est pas protégé

La règle « les scénarios validés sont figés » repose sur la discipline du process. Rien ne l'impose techniquement : `features/`, `behat.dist.php`, `config/services_test.yaml`, `.env.test`, et surtout la garde elle-même (`tests/bootstrap.php`, `tests/Formation/Behat/Guard/`) ne figurent ni dans `.github/CODEOWNERS` ni dans les règles `ask` de `.claude/settings.json` (vérifié par lecture de ces deux fichiers). Un agent qui peut écrire dans `features/` ne serait donc pas arrêté par une confirmation, et une pull request qui modifie un scénario validé n'appelle pas la revue du propriétaire.

Proposition, **à décider par le propriétaire et non faite** : ajouter ces chemins à CODEOWNERS, et `Edit(./features/**)`, `Edit(./tests/bootstrap.php)` et `Edit(./tests/Formation/Behat/Guard/**)` aux règles `ask` de `.claude/settings.json`. En attendant, le prompt de l'agent `test-writer` lui interdit d'écrire dans `tests/bootstrap.php` et `tests/Formation/Behat/Guard/` : c'est un garde-fou de texte, pas une barrière technique.

Limites supplémentaires de la garde, à connaître : elle ne protège que si la configuration chargée contient l'option `bootstrap` de `behat.dist.php` (un `behat.php` ou un `behat.yml` local, ou `--config`, pourrait la retirer : `/behat.php` et `/behat.yml` sont ignorés par Git ; la précédence exacte dans Behat 4 n'est pas vérifiée) ; elle ne contrôle que le nom de la base, pas l'hôte de `DATABASE_URL`. Une vérification de la base réellement connectée (`SELECT DATABASE()`) serait plus forte.

## 13. Tests du module et fichiers

Les tests PHPUnit du générateur n'utilisent ni réseau ni base de données : `make test` (ou `make qa`) les lance avec le reste de `tests/Formation`. Résultats relevés par l'orchestrateur **avant le ticket S1-3** (non mis à jour depuis : les tests de S1-3 s'y ajoutent), non relancés par moi :

| Périmètre | Tests | Assertions |
|---|---|---|
| `tests/Formation` (suite complète) | 857 | 4061 |
| `tests/Formation/Module18Behat/` | 469 | 2805 |
| `tests/Formation/Behat/Guard/` (`TestDatabaseGuardTest`, `BootstrapGuardTest`) | 100 | non communiqué |

`VersionedFeaturesTest` analyse les `features/Formation/*.feature` avec le vrai analyseur Gherkin. Les tests shell `behat-generate-test.sh` et `make-targets-test.sh` couvrent la précédence de l'environnement hérité, la suite par défaut, les zéros de tête et l'appel unique à `gh`.

| Fichier | Rôle |
|---|---|
| `src/Formation/Module18Behat/Command/GenerateBehatScenariosCommand.php` | Commande `formation:behat:generate` |
| `src/Formation/Module18Behat/Ticket/AcceptanceCriteriaParser.php` | Extrait les critères de la section « Critères d'acceptation » |
| `src/Formation/Module18Behat/Ticket/TicketParsingException.php` | Erreurs de lecture du ticket |
| `src/Formation/Module18Behat/Feature/FeatureRenderer.php` | Produit le texte Gherkin (déterministe) |
| `src/Formation/Module18Behat/Feature/FeatureWriter.php` | Écrit le fichier (idempotence, `--force`, `--dry-run`, garde sur le dossier de sortie) |
| `src/Formation/Module18Behat/Feature/WriteResult.php`, `WriteStatus.php`, `FeatureWriteException.php` | Résultat et erreurs d'écriture |
| `scripts/formation/behat-generate.sh` | Lit le ticket avec `gh` et appelle la commande dans le conteneur |
| `Makefile` | Cibles `test-db`, `behat`, `behat-generate`, variables `BEHAT_ENV` et `BEHAT_SUITES` (défaut : `formation formation_api`) |
| `behat.dist.php` | Suites `formation` (filtre `~@api`) et `formation_api` (filtre `@api`), filtre global `~@todo&&~@cli`, option `bootstrap` (`tests/bootstrap.php`) |
| `tests/bootstrap.php` | Charge l'environnement puis appelle la garde centrale avant tout démarrage du noyau |
| `tests/Formation/Behat/Guard/TestDatabaseGuard.php` | Garde centrale : refuse Behat hors `test` et hors `sylius_test` |
| `tests/Formation/Behat/Guard/TestDatabaseGuardTest.php`, `BootstrapGuardTest.php` | Tests de la garde |
| `config/services_test.yaml` | Services publics `ProductOriginContext`, `SupplierContext` et `MultisiteDatasetContext` |
| `tests/Formation/Behat/Context/ProductOriginContext.php` | Étapes du ticket S1-2 |
| `tests/Formation/Behat/Context/SupplierContext.php` | Étapes du ticket S1-3 (10 étapes) |
| `tests/Formation/Behat/Context/MultisiteDatasetContext.php`, `tests/Formation/Behat/MultisiteDatasetReader.php` | Étapes du ticket S1-6 (2 étapes) et lecteur du YAML des fixtures |
| `features/Formation/ticket-11.feature` | Scénarios du ticket S1-2 |
| `features/Formation/ticket-12.feature` | Scénarios du ticket S1-3 (3 scénarios) |
| `features/Formation/ticket-15.feature` | Scénarios du ticket S1-6 (3 scénarios, étiquetés `@api`) |
| `tests/Formation/Module18Behat/` | Tests PHPUnit du générateur (parseur, rendu, écriture, commande, fidélité au vrai analyseur Gherkin, `VersionedFeaturesTest` sur les `.feature` versionnés) |
| `tests/Formation/Scripts/behat-generate-test.sh` | Test du script avec de fausses commandes `gh` et `docker compose` |
| `tests/Formation/Scripts/make-targets-test.sh` | Vérifie les réglages de `make behat` et `make test-db`, dont l'absence de `sylius_dev` |
| `.github/ISSUE_TEMPLATE/ticket.yml`, `.github/PULL_REQUEST_TEMPLATE.md` | Case « Scénarios Behat » du ticket, ligne de la pull request |
