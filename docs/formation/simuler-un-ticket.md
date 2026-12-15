# Simuler l'implémentation d'un ticket

Ce guide permet de **simuler un ticket de bout en bout sur une machine de développement**, avec le [process agentique](process-agentique.md) du projet. Les tickets sont ceux de la [roadmap](roadmap.md).

> **Statut** : ce guide n'a été écrit et éprouvé que depuis un seul poste (Windows). La boucle complète, de l'exploration à la pull request, a été suivie sur trois tickets : S1-1 (`make qa`), B-1 (synchronisation Salesforce) et S1-2 (origine du produit sur la boutique). Un quatrième ticket, B-2 (scénarios Behat), ajoute l'étape « Scénarios » décrite à la section 5 : cette étape n'a été éprouvée que sur ce ticket, sur S1-2 (scénarios écrits après coup) et sur S1-3 (fournisseur d'un produit, scénarios écrits avant l'implémentation ; section 10). Il doit encore être validé sur une machine vierge (ticket S1-5) : signalez tout écart avec le modèle de ticket « Bug ».

## 1. Prérequis

| Élément | Remarque |
|---|---|
| Docker (Compose v2) | Prévoir environ 2,5 à 3 Go de disque (images et volumes) |
| Git | Pour cloner et créer une branche |
| bash | Git Bash ou WSL sous Windows ; natif sous macOS et Linux |
| `make` | Absent de Git Bash par défaut : sans lui, utiliser les équivalents `bash scripts/formation/...` indiqués plus bas |
| GitHub CLI `gh` (facultatif) | Pour lire un ticket (`gh issue view N`), ouvrir une pull request et lancer `make behat-generate` (sans `gh`, enregistrer le texte du ticket dans un fichier et passer `--file`, voir [scénarios Behat](behat.md#4-générer-les-squelettes)) |
| Un assistant IA capable de lire `.claude/agents/` | Les agents du projet sont dans `.claude/agents/` |
| Ports 80 et 3306 libres | Un serveur local (XAMPP, MySQL, IIS) qui les occupe empêche le démarrage de nginx et de MySQL |

Le PHP du poste n'est **pas** utilisé : toutes les commandes PHP passent par le conteneur (PHP 8.3).

## 2. Mettre en place le poste

```bash
git clone https://github.com/ifeddi/sylius-multisite-formation.git
cd sylius-multisite-formation
bash scripts/formation/init-local.sh                          # démarre Docker, installe ce qui manque, charge le jeu de données
bash scripts/formation/console.sh formation:sites:list        # doit afficher les quatre sites
```

Avec `make`, la deuxième commande s'écrit `make console ARGS='formation:sites:list'`.

La première exécution est longue : installation des dépendances puis chargement des fixtures (**plusieurs minutes**, de l'ordre de 3 à 4 minutes pour les fixtures seules).

Les sites répondent sur `http://localhost` (HQ), `http://fr.sylius.localhost`, `http://de.sylius.localhost` et `http://us.sylius.localhost`. Les comptes de test sont dans le [README de la formation](README.md).

**Code de Sylius pour l'agent `explorer`.** Il ne dispose que de `Read`, `Grep` et `Glob` : il lit `vendor/sylius/` sur le poste, il ne peut pas interroger le conteneur.
- Si le projet est monté dans le conteneur (modèle `compose.override.dist.yml`), le `vendor/` du poste est rempli par `init-local.sh`.
- Si `vendor/` est dans un volume Docker (réglage local de l'auteur), le dossier du poste est vide : copiez-le avec `docker compose cp php:/srv/sylius/vendor/sylius ./vendor/sylius` (lecture seule pour l'agent, ne rien y modifier ni le committer).

## 3. Choisir un ticket

- Les tickets sont les issues des jalons **Sprint 1** et **Sprint 2**.
- Prenez un ticket « prêt » (contexte, objectif, critères d'acceptation, pistes).
- Le label `stretch` indique un ticket optionnel ; `fichiers-protégés` indique que chaque modification demande une validation humaine (voir plus bas).
- **Premier essai complet** : prenez un ticket **non protégé** et pas encore réalisé, par exemple S1-6 ([#15](https://github.com/ifeddi/sylius-multisite-formation/issues/15), stretch) ou S2-1 ([#16](https://github.com/ifeddi/sylius-multisite-formation/issues/16)). Les tickets guidés S1-2 (section 9) et S1-3 (section 10) sont déjà réalisés : leur code est dans le dépôt, ils se lisent et se vérifient, mais ne se refont pas.
## 4. Créer une branche

```bash
git switch -c feat/s1-3-fournisseur-produit
```

(Exemple de nom : S1-3 est réalisé, adaptez le nom au ticket choisi.) Une branche par ticket, nommée avec le code du ticket. Ne travaillez pas directement sur `main` : selon la configuration du dépôt (ruleset de `main`), les pushes directs sont refusés.

## 5. La boucle agentique

Pour chaque étape, voici une demande type à adapter. Les réponses de l'assistant varient : jugez-les sur leur contenu (fichiers et lignes cités), pas sur leur forme.

**Étape préalable pour un ticket étiqueté `behat` : les scénarios** (orchestrateur, puis validation humaine). Elle vient après la fourniture du ticket et **avant** l'exploration et le plan. Détails et commandes : [scénarios Behat (M18)](behat.md).

- Préparer la base de test une fois : `make test-db`.
- Générer les squelettes : `make behat-generate ISSUE=N` (un scénario `@todo` par critère d'acceptation, dans `features/Formation/ticket-N.feature`). `ARGS='--dry-run'` affiche sans écrire.
- « Rédige ces scénarios en Gherkin lisible (Étant donné, Quand, Alors), en réutilisant les étapes existantes de Sylius quand c'est possible. »
- **Faites valider les scénarios par un humain.** Ils sont ensuite figés : toute modification repasse par un humain.
- Le plan liste ensuite les contextes et les étapes à écrire. Qui écrit quoi : les fichiers `.feature` par l'orchestrateur ou le propriétaire ; les contextes (`tests/Formation/Behat/`) par `test-writer` ; l'**enregistrement** d'un contexte (`behat.dist.php`, `config/services_test.yaml`) n'est dans le périmètre d'aucun agent d'écriture et revient à l'orchestrateur ou au propriétaire, après validation.
- À la fin, `make behat` (sans `ARGS` : suites `formation` puis `formation_api` ; avec `ARGS`, toujours `--suite=...`, et `--suite=formation_api` pour les scénarios `@api`) doit être vert (lancé par vous : les agents n'ont pas le droit de le lancer), puis on retire `@todo`. Un critère impossible à automatiser reste `@todo` et la pull request le justifie.

Les étapes suivantes s'appliquent à tous les tickets.

1. **Explorer** (agent `explorer`, lecture seule)
   Donnez-lui le texte du ticket : copiez-le dans la conversation, ou lancez `gh issue view N` (l'agent `explorer` n'a ni accès web ni Bash ; le shell est lancé par l'agent principal, avec confirmation).
   « Utilise l'agent `explorer` pour analyser ce ticket : fichiers impactés, points d'extension Sylius, risques, approche recommandée. Ne modifie rien. »
2. **Planifier** (agent principal, en mode plan si votre outil en propose un)
   « À partir du rapport, propose un plan : fichiers à créer ou modifier, approche (règle d'extension de `CLAUDE.md`), tests à écrire. J'attends ma validation. »
   **Ne passez pas à l'étape suivante sans avoir validé le plan.**
3. **Implémenter** (agents `backend-dev` puis `test-writer`)
   « Le plan est validé. Délègue l'implémentation à `backend-dev` par petits incréments, puis les tests à `test-writer`. »
4. **Contrôler** (agent `qa`)
   « Lance `qa` et donne-moi le tableau de résultats. » Tout doit être vert : ECS, PHPStan niveau 9, PHPUnit. À la main : `make qa` (ou `make test` pour PHPUnit seul), qui lance les contrôles dans le conteneur.
5. **Relire** (agent `reviewer`)
   Les fichiers non suivis n'apparaissent pas dans `git diff` : lancez d'abord `git add -N .` (ajout « intent-to-add »), puis donnez la sortie de `git diff` à `reviewer`. Corrigez les points bloquants et importants.
6. **Documenter** (agent `docs-writer`)
   « Mets à jour la documentation concernée par le ticket. »
7. **Livrer**

   ```bash
   git add -A && git commit -m "Titre du changement (#N)"
   git push -u origin feat/s1-3-fournisseur-produit
   gh pr create --fill       # ou depuis l'interface GitHub, avec le modèle de pull request
   ```

   La description de la pull request contient `Closes #N`.

Règles à garder en tête :
- les commandes PHP se lancent dans le conteneur (`bash scripts/formation/console.sh ...`, `docker compose exec -T -e XDEBUG_MODE=off php vendor/bin/...`) ;
- aucun secret dans le code ni dans les messages ;
- un agent « vérifie, ne croit pas » : demandez le fichier et la ligne pour chaque affirmation.

## 6. Les tickets « protégés »

Un ticket `fichiers-protégés` touche `.github/`, `scripts/`, le `Makefile`, `compose*.yml`, `.claude/` ou `CLAUDE.md`. Le périmètre de l'agent `backend-dev` (défini dans son prompt) exclut ces fichiers, et les règles `ask` de `.claude/settings.json` demandent une confirmation pour plusieurs d'entre eux : validez chaque modification une par une, ou arrêtez la simulation au plan. Côté dépôt, CODEOWNERS désigne le propriétaire comme relecteur de ces chemins.

Certains tickets ne peuvent pas être simulés pour de bon : un devcontainer (S1-4) ou un workflow de CI (S2-5) ne se vérifient que sur la plateforme concernée. Dans ce cas, arrêtez-vous au plan.

## 7. Simuler sans publier

Vous pouvez faire tout le travail en local, sans `git push`. Pour proposer le résultat, poussez la branche sur **votre fork** et ouvrez la PR depuis celui-ci ; sur le dépôt d'origine, selon la configuration de `main`, la revue du propriétaire peut être exigée.

Pour supprimer la branche après un essai :

```bash
git switch main
git branch -D feat/s1-3-fournisseur-produit
```

Cela ne remet pas la base de données à zéro : les migrations appliquées pendant l'essai y restent. Pour repartir d'une base propre :

```bash
bash scripts/formation/init-local.sh --reset
```

(la base est supprimée et recréée, puis le jeu de données est rechargé).

## 8. Dépannage

| Symptôme | Cause et solution |
|---|---|
| « Le conteneur php ne tourne pas » | Lancer `make up` (ou `docker compose up -d`) |
| « docker compose est indisponible » | Docker n'est pas installé ou pas démarré |
| `make : command not found` | Utiliser les équivalents `bash scripts/formation/...` |
| « Composer detected issues in your platform … PHP >= 8.3.0 » | La commande a été lancée avec le PHP du poste : passer par `scripts/formation/console.sh` |
| `502 Bad Gateway` après un redémarrage de php | `docker compose restart nginx` |
| nginx ou MySQL ne démarre pas | Port 80 ou 3306 déjà utilisé sur le poste |
| ECS signale des fins de ligne sur des fichiers existants (Windows), et `make qa` s'arrête sur ECS (PHPStan et PHPUnit ne sont alors pas lancés ; `make test` reste possible) | Les fichiers sont en CRLF dans la copie de travail (`core.autocrlf`), alors qu'ils sont en LF dans Git : la CI (Linux) fait foi. Pour contrôler seulement le code de la formation : `docker compose exec -T -e XDEBUG_MODE=off php vendor/bin/ecs check src/Formation tests/Formation` |
| Page de la boutique : « Fatal error: Maximum execution time of 30 seconds exceeded in …/vendor/symfony/filesystem/Filesystem.php » | En développement (`debug=true`), le cache est reconstruit pendant la requête web après un changement de configuration, de template ou de traduction, ou après un changement de branche. Sur le poste Windows de l'auteur, ce préchauffage dure environ 34 secondes même avec `XDEBUG_MODE=off`, au-delà des 30 secondes d'une requête web. Préchauffer en ligne de commande (pas de limite de temps) avec `make cr` (équivalent : `docker compose exec -T -e XDEBUG_MODE=off php php bin/console cache:warmup`), puis recharger la page. À refaire après chaque changement de branche ou de configuration. La configuration de la limite de temps n'a pas été étudiée (non vérifié) |
| Pages de la boutique lentes en développement (environ 5 secondes, cache chaud) | Mesure faite sur le poste Windows de l'auteur (montage de dossier). La variable `XDEBUG_MODE: debug` figure dans l'environnement du conteneur ; son effet sur cette durée n'a pas été mesuré séparément |
| Sur une fiche produit, l'appel Ajax `/fr_FR/adyen/express-checkout/product-configuration` répond 500 (« Expected an instance of Sylius\Component\Core\Model\PaymentMethodInterface. Got: NULL ») | Bruit connu, sans conséquence sur l'affichage de la page : les fixtures ne créent aucune méthode de paiement Adyen. L'erreur n'est **pas corrigée** ; elle est antérieure au ticket S1-2 (présente dans le journal depuis le 9 novembre) |
| Behat : « Garde de test : Behat vide toute la base avant chaque scénario ... » (code 1) | La garde de `tests/bootstrap.php` a refusé un lancement hors de l'environnement `test` ou hors de la base `sylius_test`. Utiliser `make behat` : la cible impose les deux (le hook de Sylius vide la base avant chaque scénario) |
| Behat : « Please make sure the kernel is using "test" environment » | Message de `friends-of-behat/symfony-extension`, qui n'est pas une protection de la base. Behat a été lancé hors de `make behat` : utiliser `make behat` |
| Behat : `Unknown database 'sylius_test'` | Lancer `make test-db` (crée la base et le schéma, sans fixtures) |
| Behat : « Cannot find code for "fr_FR" locale name » | Les étapes de Sylius désignent une langue par son nom : `"French (France)"` |
| Behat : « An error occurred during rendering the "top_bar" hook » (`TemplateMap`) | Cache `test` non préchauffé : lancer `make behat` sans `NO_CLEAR=1` |
| Behat : `make behat ARGS='--tags=...'` lance toutes les suites de Sylius (très long) | `ARGS` remplace les suites par défaut : écrire `ARGS='--suite=formation --tags=...'` ; les scénarios `@api` exigent `--suite=formation_api`. Autres pièges (conflit d'étapes, hôte de `base_url`, `--no-interaction`, `make test-db` après un changement de mapping) : [retour d'expérience S1-3](behat.md#retour-dexpérience-du-ticket-s1-3) |
| `make behat-generate` : « La CLI GitHub (gh) est absente » | Installer `gh`, ou enregistrer le texte du ticket dans un fichier et lancer `make console ARGS='formation:behat:generate N --file=ticket.md'` |

Autres cas : [Dépannage du README de la formation](README.md) et [dépannage Behat](behat.md#10-dépannage). Pour signaler un défaut de ce guide : modèle de ticket « Bug ».

## 9. Ticket guidé, afficher l'origine du produit (S1-2)

Ticket : [#11](https://github.com/ifeddi/sylius-multisite-formation/issues/11), taille M, **protégé**. Objectif : afficher « Origine : *pays* » sur la fiche produit de la boutique, avec un Twig Hook.

**Ce ticket est réalisé** : son code, ses tests et sa configuration sont dans le dépôt, il n'y a donc rien à refaire. Il reste « protégé » parce qu'il a élargi le périmètre de l'agent `backend-dev` (fichiers de `.claude/` et [process agentique](process-agentique.md)). Cette section sert à lire un ticket terminé : ce que l'exploration devait trouver, les décisions prises et la vérification manuelle. Un autre ticket terminé, non protégé, est décrit à la section 10 (S1-3).

### Ce que l'exploration devait trouver

- **Le hook et son piège d'ordre.** Le hook de la fiche produit est `sylius_shop.product.show.content.info.summary` (Sylius 2.3.1, `vendor/sylius/sylius/src/Sylius/Bundle/ShopBundle/Resources/config/app/twig_hooks/product/show.yaml`, lignes 35 à 56). Sylius affiche la priorité **la plus haute en premier**. Ordre réel observé avec `bash scripts/formation/console.sh sylius:debug:twig-hooks sylius_shop.product.show.content.info.summary` : `header` 500, `average_rating` 400, Mollie 350, `prices` 300, `catalog_promotions` 200, `origin` 150, `add_to_cart` 100, PayPal 50, `short_description` 0. Le ticket proposait « entre `short_description` (0) et `add_to_cart` (100) », soit une priorité 50 : la ligne aurait alors été affichée **après** le bouton d'ajout au panier.
- **Le modèle de configuration.** `config/packages/formation_m04_twig_hooks.yaml` déclare déjà deux hooks du back-office ; le hook de la boutique s'y ajoute, sans copier de template du cœur de Sylius.
- **Le champ `origin`.** Il existe déjà sur `Product` (module M2) et se lit dans le template par `hookable_metadata.context.product.origin`. C'est une chaîne libre, saisie à la main : elle peut être vide ou contenir du HTML, donc le template la nettoie (`|trim`) et l'échappe (échappement automatique de Twig).
- **Les traductions et le repli.** Le domaine `messages` existe en français et en anglais ; il n'existait pas en allemand. Le repli (`config/packages/translation.yaml`) passe par la locale par défaut puis par `en`.
- **Le risque de périmètre.** Avant ce ticket, `backend-dev` n'écrivait pas dans `templates/shop/`. Il fallait donc élargir son périmètre, ce qui touche `.claude/` (fichiers protégés).
- **Les fixtures.** Elles ne contiennent ni cas d'origine vide ni origine avec du HTML : ces cas sont couverts par les tests et par la vérification manuelle ci-dessous.

### Décisions prises

| Décision | Choix | Raison |
|---|---|---|
| Priorité du hook | 150 | Place l'origine après les prix et les promotions (200), avant le formulaire d'ajout au panier (100). Écart assumé avec la piste du ticket (priorité 50). Validée par le propriétaire |
| Libellé | Clé à paramètre `app.ui.product_origin` (« Origine : %origin% », « Origin: %origin% », « Herkunft: %origin% ») | Un seul message par langue, sans concaténer de texte dans le template |
| Allemand | `translations/messages.de.yaml` créé, **volontairement partiel** (2 clés : `app.ui.origin` et `app.ui.product_origin`) | Le reste retombe sur l'anglais par repli |
| Périmètre de `backend-dev` | Élargi à `templates/shop/`, pour les Twig Hooks uniquement | Le ticket l'exige ; revue du propriétaire sur les fichiers de `.claude/` |

### Fichiers du ticket

- `templates/shop/product/show/content/info/summary/origin.html.twig` : le paragraphe `<p class="mb-3">`, absent si l'origine est vide.
- `config/packages/formation_m04_twig_hooks.yaml` : le hookable `origin`, priorité 150.
- `translations/messages.fr.yaml`, `messages.en.yaml`, `messages.de.yaml` : libellés `app.ui.origin` et `app.ui.product_origin`.
- `tests/Formation/Module04Admin/` : `ShopProductOriginTemplateTest.php` (17 tests), `OriginTranslationsTest.php` (8 tests), `ShopOriginHookConfigurationTest.php` (4 tests), soit 29 tests, à lancer avec `make test`.

### Scénarios Behat (ajoutés après coup par le ticket B-2)

S1-2 a été réalisé avant l'étape « Scénarios » : ses scénarios Behat ont été écrits ensuite, à partir de ses critères d'acceptation, pour éprouver cette étape sur un cas réel. Ils ne remplacent pas les tests PHPUnit ci-dessus ni la vérification manuelle ci-dessous.

- `features/Formation/ticket-11.feature` : trois scénarios (« Origine : Italie » affichée sur le site français ; sans origine, la page s'affiche et aucune ligne d'origine n'apparaît ; origine contenant du HTML échappée).
- `tests/Formation/Behat/Context/ProductOriginContext.php` : les quatre étapes propres au ticket ; suite `formation` dans `behat.dist.php` ; service public dans `config/services_test.yaml`.
- Lancer : `make test-db` une fois, puis `make behat` (suites `formation` puis `formation_api` par défaut ; seule `formation` contient ces scénarios). Résultat relevé le 23 novembre 2026 : 3 scénarios et 16 étapes verts (non relancé par l'auteur de ce guide), sur la session `symfony` (sans navigateur).
- Un `|raw` ajouté au template fait échouer le scénario sur l'échappement du HTML ; un template vide fait échouer deux scénarios (vérifié par mutation, template ensuite restauré).

Détails : [scénarios Behat (M18)](behat.md#9-exemple-réel-le-ticket-s1-2).

### Vérification manuelle (faite sur l'instance locale le 22 et 23 novembre 2026, Sylius 2.3.1)

Produit `OLIVE_OIL` (origine `Italie` dans les fixtures).

1. **Cas nominal.**
   - Site français, `http://fr.sylius.localhost/fr_FR/products/huile-d-olive-vierge-extra-750-ml` : un paragraphe `Origine : Italie` s'affiche sous le prix et avant la quantité et le bouton d'ajout au panier.
   - Site allemand, `http://de.sylius.localhost/de_DE/products/natives-olivenoel-extra-750-ml` : « Herkunft: Italie ».
   - Site anglais : **non contrôlé à la main**, couvert par les tests seulement.
2. **Origine absente.** La commande `formation:products:set-origin` ne peut pas remettre une origine à `NULL` (son argument est une chaîne obligatoire). Pour le test, mise à `NULL` en SQL : `docker compose exec -T mysql mysql -uroot sylius_dev -e "update sylius_product set origin=NULL where code='OLIVE_OIL'"`. Résultat : plus aucun paragraphe d'origine dédié. Il reste « Origine : Italie. » **dans la description courte** : c'est une donnée des fixtures (`src/Formation/Module07Catalog/Fixture/ProductEnrichmentFixture.php`), hors du hook.
3. **Origine avec du HTML.** Simulation d'abord, puis écriture :
   ```bash
   bash scripts/formation/console.sh formation:products:set-origin '<b>gras</b>' --code=OLIVE_OIL --dry-run   # annonce 1 produit
   bash scripts/formation/console.sh formation:products:set-origin '<b>gras</b>' --code=OLIVE_OIL
   ```
   La page affiche le texte « Origine : <b>gras</b> ». Le HTML de la page contient `Origine : &lt;b&gt;gras&lt;/b&gt;` et aucune balise `<b>` n'est créée.
4. **Rétablissement.** `bash scripts/formation/console.sh formation:products:set-origin 'Italie' --code=OLIVE_OIL`, puis contrôle SQL : `select code, origin from sylius_product where code='OLIVE_OIL'` et aucun produit sans origine. Ne jamais recharger les fixtures pour cela : cela efface toutes les données.

### Limites connues

- « Italie » est une chaîne libre, non traduite et saisie en français : elle s'affiche aussi sur les sites anglais et allemand (« Origin: Italie », « Herkunft: Italie »). Seul le libellé est traduit.
- `|trim` ne retire pas une espace insécable : une origine faite d'une seule espace insécable afficherait « Origine : » sans valeur.
- Le test de rendu s'appuie sur un Twig nu : il ne prouve pas que le hook est enregistré dans le noyau. Ce sont `sylius:debug:twig-hooks` et le contrôle manuel qui le prouvent.
- Deux autres hooks occupent le même bloc : Mollie (350) et PayPal (50).
- Sur fixtures, la fiche d'`OLIVE_OIL` affiche l'origine deux fois (paragraphe du hook et description courte). Le doublon est connu et n'est pas corrigé.
- En cas de page lente ou d'erreur après un changement de branche : voir le dépannage (section 8, « Maximum execution time »).

## 10. Ticket réalisé, lier un fournisseur à un produit (S1-3)

Ticket : [#12](https://github.com/ifeddi/sylius-multisite-formation/issues/12), taille M, non protégé, avec scénarios Behat. Objectif : rattacher un produit à un fournisseur, avec un champ dans le formulaire produit de l'administration, et une colonne et un filtre « Fournisseur » dans la grille des produits.

**Ce ticket est réalisé** : son code, ses tests et ses scénarios Behat sont dans le dépôt (branche `feature/s1-3-fournisseur-produit`). Contrairement à S1-2, c'est un ticket `behat` suivi avec l'étape « Scénarios » **avant** l'exploration (section 5). Cette section sert à lire un ticket terminé.

### Décisions prises

| Décision | Choix | Raison |
|---|---|---|
| Relation | `Product.supplier`, `ManyToOne` vers `Supplier`, nullable, `onDelete: SET NULL` (`src/Entity/Product/Product.php`) | Supprimer un fournisseur ne doit pas supprimer ni bloquer ses produits : le lien est simplement effacé |
| Migration | `migrations/Version20261123183310.php` : colonne `sylius_product.supplier_id`, clé étrangère `ON DELETE SET NULL`, index | Relue et **réduite** à ce changement : `doctrine:migrations:diff` avait aussi généré des modifications sans rapport (plugins Mollie et Refund, table `messenger_messages`) |
| Liste du champ du formulaire | Tous les fournisseurs, **y compris les désactivés** (`ProductSupplierTypeExtension`) | Sinon, enregistrer un produit lié à un fournisseur désactivé effacerait son lien. Choix « Aucun fournisseur » possible (champ non obligatoire) |
| Emplacement du champ | Hook Twig sur l'onglet « Général » de la création et de la modification, priorité 40 (l'origine a 50, donc le fournisseur vient après elle), template `templates/admin/product/form/sections/general/supplier.html.twig` | Même modèle que le champ `origin` (module M4), sans copier de template du cœur |
| Grille des produits | Mutateur `ProductSupplierGridMutator` (`#[AsGridMutator(grid: 'sylius_admin_product')]`) : colonne et filtre ; template `templates/admin/product/grid/field/supplier.html.twig` qui affiche « Aucun fournisseur » si vide | Complète la grille du cœur sans la copier |
| Colonne **non triable** | Pas de tri sur la colonne | Un tri sur `supplier.name` ferait une jointure interne et masquerait les produits sans fournisseur (explication du code du mutateur) |
| Traductions | `app.ui.no_supplier` en fr, en et de ; `app.ui.supplier` ajoutée en de | Le fichier allemand reste partiel (repli sur l'anglais pour le reste) |
| Fixtures | `catalog_suppliers` placée **avant** `catalog_enrichment` ; 19 produits liés ; `DARK_CHOCOLATE` volontairement sans fournisseur (option `supplier` de `ProductEnrichmentFixture`) | La fixture d'enrichissement cherche le fournisseur par son code et échoue s'il n'existe pas encore. Garder un produit sans fournisseur permet de voir « Aucun fournisseur » |
| API | Le fournisseur n'est **pas exposé** dans l'API | Aucune configuration de sérialisation ajoutée (contrairement à `origin`, module M8) |

### Fichiers du ticket

- `src/Entity/Product/Product.php` : propriété `supplier`, `getSupplier()`, `setSupplier()`.
- `migrations/Version20261123183310.php`.
- `src/Formation/Module04Admin/Form/Extension/ProductSupplierTypeExtension.php`, `src/Formation/Module04Admin/Grid/ProductSupplierGridMutator.php`.
- `config/packages/formation_m04_twig_hooks.yaml` (hooks `supplier`), `templates/admin/product/` (deux templates).
- `translations/messages.fr.yaml`, `messages.en.yaml`, `messages.de.yaml`.
- `config/packages/formation_m14_multisite_fixtures.yaml` et `src/Formation/Module07Catalog/Fixture/ProductEnrichmentFixture.php`.
- Tests PHPUnit : `tests/Formation/Module03Supplier/` (`ProductSupplierTest.php`, `ProductSupplierMigrationTest.php`), `tests/Formation/Module04Admin/` (`ProductSupplierTypeExtensionTest.php`, `ProductSupplierGridMutatorTest.php`, `ProductGridSupplierFieldTemplateTest.php`, `SupplierHookConfigurationTest.php`, `SupplierTranslationsTest.php`) et `tests/Formation/Module07Catalog/` (`ProductEnrichmentFixtureTest.php`, `SupplierFixturesConfigurationTest.php`). À lancer avec `make test`. Le nombre de tests n'est pas relevé ici.

### Scénarios Behat

- `features/Formation/ticket-12.feature` : trois scénarios (colonne « Fournisseur » visible, avec « Aucun fournisseur » pour un produit sans fournisseur ; filtre par fournisseur ; suppression d'un fournisseur qui laisse ses produits en place).
- `tests/Formation/Behat/Context/SupplierContext.php` : dix étapes, enregistré dans `config/services_test.yaml` et `behat.dist.php` (avec le contexte Sylius `setup.admin_security`).
- Lancer : `make test-db` (à relancer après un changement de mapping), puis `make behat`. Résultat communiqué par l'orchestrateur : 6 scénarios et 49 étapes verts pour la suite `formation` (avec `ticket-11`) ; non relancé par l'auteur de ce guide.
- Deux mutations ont fait échouer les scénarios attendus (vérifiées par l'orchestrateur) : retirer le filtre, et remplacer `SET NULL` par une clé étrangère `RESTRICT` dans la base de test.
- Pièges (conflit d'étapes avec `ui.shop.product`, locale de l'administrateur, hôte de `base_url`, `ARGS`, `--no-interaction`) : [scénarios Behat, retour d'expérience](behat.md#retour-dexpérience-du-ticket-s1-3).

### Limites connues

- Non couvert par les scénarios : la soumission réelle du formulaire produit avec un fournisseur désactivé (`ProductSupplierTypeExtensionTest` vérifie seulement la configuration du champ : pas de `query_builder` qui filtrerait les fournisseurs désactivés).
- Le chargement complet des fixtures `formation_multisite` n'a **pas été relancé** (il vide la base) : l'ordre `catalog_suppliers` avant `catalog_enrichment` est couvert par des tests de configuration, pas par une exécution.
- La colonne n'est pas triable (voir les décisions).
- Vérification manuelle dans le navigateur : non communiquée, à vérifier avant de la déclarer faite.
- La CI ne lance pas Behat.

## 11. Ticket réalisé, livraison offerte au-dessus d'un seuil (S1-6)

Ticket : [#15](https://github.com/ifeddi/sylius-multisite-formation/issues/15), taille M, stretch, avec scénarios Behat. Objectif : la livraison est offerte au-dessus d'un seuil propre à chaque channel (HQ 75 EUR, France 60 EUR, Allemagne 80 EUR ; les États-Unis gardent 75 USD). Promotions `free_shipping_hq`, `free_shipping_fr`, `free_shipping_de` et `free_shipping_us` dans `config/packages/formation_m14_multisite_fixtures.yaml`. Le statut de fusion de la pull request est à vérifier.

### Décisions et écarts rencontrés

- **`exclusive: false` explicite** sur les 7 promotions de panier : sans cette option, la fabrique de Sylius tire la valeur au hasard (`vendor/sylius/sylius/src/Sylius/Bundle/CoreBundle/Fixture/Factory/PromotionExampleFactory.php`, ligne 128).
- **Seuil après remises, seuil inclus.** La règle `item_total` compare le total des articles **après** remises, avec `>=`. Avec `spring_france` (-10 % dès 50 EUR), un panier français de 65 EUR tombe à 58,50 EUR et n'a pas la livraison offerte.
- **Scénarios amendés deux fois, avec validation humaine** (le 14 décembre 2026, voir l'en-tête de `features/Formation/ticket-15.feature`) : une étape qui reproduit le site du jeu de données (le channel par défaut de Sylius est en USD et sans zone de livraison), puis le total « €0.00 » à la place de « my cart shipping should be for free » (qui attend « $0.00 » en dur). Le gel des scénarios a donc été levé par un humain, pas par un agent.
- **Suite API.** Les scénarios sont `@api` et tournent dans la suite `formation_api` (`make behat ARGS='--suite=formation_api'`) : détails et raisons dans [scénarios Behat, section 6](behat.md#la-suite-formation_api-scénarios-api).
- **Mutation du seuil.** Une mutation du seuil a été faite pour vérifier que les scénarios détectent une régression ; sa nature exacte et son résultat sont à vérifier auprès de l'orchestrateur.

### Fichiers du ticket

- `config/packages/formation_m14_multisite_fixtures.yaml` : promotions et `exclusive: false`.
- `features/Formation/ticket-15.feature` : trois scénarios (France sous le seuil, France au-dessus, Allemagne au-dessus du seuil français mais sous le sien).
- `tests/Formation/Behat/Context/MultisiteDatasetContext.php` et `tests/Formation/Behat/MultisiteDatasetReader.php` ; service dans `config/services_test.yaml` ; suite `formation_api` dans `behat.dist.php` ; `Makefile` (`BEHAT_SUITES`).
- Résultat de `make behat` : non communiqué ici.

## 12. Ce qui n'existe pas encore

- Devcontainer : ticket S1-4.
- Validation de ce guide sur une machine vierge : ticket S1-5. La boucle complète a été suivie sur trois tickets depuis un seul poste ; elle reste à éprouver sur une autre machine.
- Job Behat en CI : il n'existe pas (il demanderait MySQL, le build des assets et les variables Messenger). Les scénarios se lancent à la main avec `make behat`.
