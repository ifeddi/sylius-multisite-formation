# Étapes suivies : ticket #25, synchronisation Salesforce via RabbitMQ

Ce document décrit, étape par étape, comment le ticket [#25](https://github.com/ifeddi/sylius-multisite-formation/issues/25) (code B-1) a été traité avec le [process agentique](process-agentique.md) du projet. Il sert d'exemple réel de la boucle décrite dans le guide [Simuler un ticket](simuler-un-ticket.md), avec ses détours : ce que chaque garde-fou a trouvé, et ce qui reste non vérifié. Le résultat technique est décrit dans [salesforce.md](salesforce.md).

Date de réalisation : 22 novembre 2026. Branche : `feat/b-1-salesforce-rabbitmq`.

## 1. La demande

Deux constats et une demande de l'équipe :

- aucun serveur RabbitMQ ne traite les messages ;
- les sites doivent être liés à Salesforce ;
- le travail doit passer par un ticket, puis par le process agentique, et finir par un fichier qui décrit les étapes suivies (ce document).

## 2. Vue d'ensemble

| # | Étape | Qui | Livrable | Garde humaine |
|---|---|---|---|---|
| 1 | Vérifier l'existant | orchestrateur | faits vérifiés dans le code et dans le conteneur | |
| 2 | Écrire le ticket | orchestrateur | issue #25, ajoutée au tableau (Backlog, taille L) | |
| 3 | Explorer | `explorer` (lecture seule) | rapport de 10 questions avec fichier et ligne | |
| 4 | Planifier | orchestrateur | plan en 8 incréments, avec les décisions à trancher | **plan validé** |
| 5 | Implémenter le code (incréments 1 à 5) | `backend-dev` | messages, client HTTP, handlers, éditeur, écouteurs, configuration | |
| 6 | Écrire les tests | `test-writer` | tests du module, sans réseau ni base de données | |
| 7 | Changer les fichiers protégés (incréments 6 et 7) | orchestrateur | Dockerfile, `compose`, `composer.json`, CI | **liste des fichiers validée** |
| 8 | Essai de bout en bout avec un vrai RabbitMQ | orchestrateur | un défaut trouvé et corrigé | |
| 9 | Contrôler | `qa` | tableau de résultats : tout vert | |
| 10 | Relire | `reviewer` | 1 bloquant, 8 importants, des suggestions | |
| 11 | Corriger | `backend-dev`, `test-writer` | corrections et tests associés | |
| 12 | Documenter | `docs-writer` | `salesforce.md`, README, architecture Docker, roadmap | |
| 13 | Seconde relecture et contrôles finaux | `reviewer`, orchestrateur | aucun bloquant ni point important restant | |
| 14 | Livrer | orchestrateur | pull request liée au ticket | **fusion à valider** |

## 3. Le détail des étapes

### 1. Vérifier l'existant
Avant d'écrire le ticket, l'existant a été lu dans le code et dans le conteneur : `config/packages/messenger.yaml` ne définit que le transport `sync` ; les transports de Sylius sont en `doctrine://default` et aucun conteneur ne les consomme ; il n'y a ni service RabbitMQ, ni extension PHP `amqp`, ni paquet `symfony/amqp-messenger` ; `symfony/http-client` est déjà installé. Le constat de l'équipe était donc exact.

### 2. Écrire le ticket
Le ticket suit le format des autres tickets (contexte, objectif, critères d'acceptation testables, pistes vérifiées ou marquées « non vérifié », dépendances et risques). Périmètre proposé : sens unique Sylius vers Salesforce, clients (Contact) et commandes payées (Opportunity), envoi asynchrone, désactivable. Il est classé en Backlog (le Sprint 1 est déjà chargé), taille L, fichiers protégés, avec le risque de données personnelles et le recoupement avec le ticket #18 (worker Messenger).

### 3. Explorer
L'agent `explorer` n'a que Read, Grep et Glob. Ses constats les plus utiles :

- les événements de ressource de Sylius ne couvrent pas tous les cas : l'API et le checkout invité n'en émettent pas ; un écouteur Doctrine couvre tout sans doublon ;
- un client n'a aucun channel : le site d'origine est une information dérivée, pas une donnée stockée ;
- « paiement complété » ne veut pas dire « commande payée » : l'événement `workflow.sylius_order_payment.completed.pay` convient mieux ;
- le transport AMQP de Symfony demande une extension PHP absente de l'image publiée, et le dépôt n'avait aucun Dockerfile.

### 4. Planifier et valider
Le plan a été soumis avant tout code, avec les décisions à prendre :

- extension `amqp` par un Dockerfile (les alternatives : installation au démarrage, transport Doctrine en attendant, pont AMQP tiers) ;
- identifiant externe = id Sylius, pas l'e-mail ;
- site d'origine envoyé seulement à la création ;
- données minimales (prénom, nom, e-mail, téléphone) ;
- le `worker` créé ici, le ticket #18 se réduisant aux transports Doctrine.

Les incréments qui touchent des fichiers protégés (Docker, `composer.json`, CI) ont été annoncés comme soumis à une confirmation distincte.

### 5. Implémenter le code
`backend-dev` a travaillé par incréments, avec PHPStan, ECS et les tests existants après chacun : messages et client Salesforce, client HTTP et jeton OAuth2, handlers, éditeur de messages et écouteurs, configuration du module. La documentation officielle de Salesforce a été consultée avant de concevoir le client (flux « client credentials », upsert par identifiant externe). Le code est dans `src/Formation/Module17Salesforce/` (19 fichiers PHP).

Premier défaut de conception, trouvé par l'agent lui-même : avec un transport AMQP, le worker peut lire avant le commit de la transaction englobante. Un client introuvable ne doit donc pas être abandonné en silence (voir la section 4).

### 6. Écrire les tests
`test-writer` écrit uniquement dans `tests/` et ne corrige jamais le code de production : il signale les défauts. Il a trouvé deux défauts de production (montant parfois entier, erreur 4xx à corps non JSON classée « temporaire »), corrigés ensuite. Les tests n'utilisent ni réseau ni base de données ; les classes `final` du module sont remplacées par des doublures écrites à la main (`tests/Formation/Module17Salesforce/Support/`).

### 7. Changer les fichiers protégés
Avant de toucher au dépôt, l'extension `amqp` a été construite dans un dossier temporaire (57 secondes), et un Dockerfile en fins de ligne CRLF a été testé (il se construit). La liste exacte des fichiers a ensuite été soumise et validée : `docker/php/Dockerfile` (nouveau), `compose.yml`, `compose.override.dist.yml` (et le `compose.override.yml` local, non versionné), `composer.json`, `.github/workflows/formation-qa.yaml`. `.claude/` n'est pas modifié.

Incidents rencontrés et réglés :

- RabbitMQ ne démarrait pas (erreur `eacces` sur son fichier de cookie) : le volume neuf a réglé le problème, la cause exacte n'est pas établie ;
- le `composer.lock` local, non versionné, était en retard sur la dépendance `behat/behat ^4` déjà fusionnée : la famille Behat a été mise à jour avec les nouvelles dépendances ;
- Composer resserre automatiquement des contraintes (`bump-after-update`) : les changements sans rapport avec le ticket ont été annulés, `composer.json` ne contient que les deux dépendances voulues ;
- Composer avait réécrit `assets/controllers.json` (fins de ligne seulement) : restauré.

### 8. Essai de bout en bout
Avec RabbitMQ et le `worker` démarrés, un client de test a été créé avec la synchronisation activée pour ce seul processus, puis supprimé. La chaîne complète fonctionne (écouteur, éditeur, RabbitMQ, worker, handler). L'essai a révélé un défaut que les tests unitaires ne pouvaient pas voir : une exception « recoverable » est réessayée à l'infini par Symfony, qui ignore alors `max_retries`. Elle a été remplacée par une exception ordinaire, et un test garde désormais cette règle. Le nouvel essai a confirmé les deux chemins : client existant rejeté immédiatement (Salesforce non configuré), client supprimé réessayé un nombre borné de fois puis envoyé au transport d'échec. Les données d'essai (clients, files) ont été supprimées.

### 9 et 10. Contrôler puis relire
`qa` : tout vert (ECS limité au code de formation ; l'ancien CRLF Windows est connu). `reviewer` a relevé :

- **bloquant** : la documentation du module n'existait pas ;
- **importants** : des données personnelles dans les traces d'exception stockées dans le transport d'échec ; l'URL de connexion non contrôlée en `https` ; les redirections suivies pendant l'envoi du secret ; une Opportunity « gagnée » possible avant le commit du paiement ; la devise absente ; le caractère « désactivable » qui ne vaut que pour la publication ; `docker/php/Dockerfile` hors de CODEOWNERS ; le `worker` sans `build` ;
- des suggestions : stratégie de reprise trop courte, `DUPLICATE_VALUE` classée permanente, etc.

### 11. Corriger
Tout a été corrigé sauf deux points laissés à la décision du propriétaire (voir la section 5). Le correctif des traces est allé plus loin que demandé : `#[\SensitiveParameter]` ne suffit pas, parce que l'exception d'origine du client HTTP, chaînée en `previous`, contient le corps de la requête. Un script jetable a montré la fuite, puis son absence après avoir coupé ce chaînage.

### 12. Documenter
`docs-writer` n'a pas de Bash : l'orchestrateur lui a fourni les commandes vérifiées (par exemple `messenger:failed:show` ne fonctionne pas avec un transport AMQP). Le document marque comme « non vérifié » tout ce qui touche Salesforce.

### 13. Seconde relecture et contrôles finaux
Comme les corrections touchent à la sécurité, `reviewer` a relu une seconde fois le code corrigé : chaque correction est réelle et sans régression, **aucun bloquant, aucun point important restant**. Ses dernières suggestions ont été appliquées : un test qui verrouille la stratégie de reprise dans `formation_m17_salesforce.yaml` (sans lui, supprimer la stratégie ramènerait à 3 essais d'une seconde sans qu'aucun test n'échoue), deux commentaires inexacts reformulés, et une précision de la documentation sur `DUPLICATE_VALUE`. L'ajout de `/docker/` à CODEOWNERS reste à la décision du propriétaire.

Contrôles finaux, lancés par l'orchestrateur dans le conteneur : `composer validate --strict`, lint YAML, `lint:container`, tests des scripts, ECS (code de formation), PHPStan niveau 9, PHPUnit, validation de la configuration compose. Tout est vert.

## 4. Les défauts découverts, et par quel garde-fou

| Défaut | Découvert par | Corrigé |
|---|---|---|
| Transport AMQP impossible sans extension, aucun Dockerfile | `explorer` | Dockerfile + compose |
| Événements de ressource insuffisants pour les clients | `explorer` | écouteur Doctrine |
| Perte silencieuse d'un message si le worker lit avant le commit | `backend-dev` (en rapportant) | exception réessayée |
| Réessai infini avec une exception « recoverable » | essai de bout en bout | exception ordinaire + test de garde |
| Montant parfois entier ; erreur 4xx non JSON réessayée | `test-writer` | corrections de production |
| Données personnelles dans les traces et le courtier | `reviewer`, confirmé par un script | masquage + exception non chaînée |
| URL de connexion en `http`, redirections | `reviewer` | https obligatoire, `max_redirects` à 0 |
| Opportunité gagnée avant le commit du paiement | `reviewer` | refus des commandes non payées |
| Devise manquante | `reviewer` | champ `Sylius_Currency__c` |
| `worker` sans `build` | `reviewer` | même `build` que `php` |
| Documentation absente | `reviewer` | `salesforce.md` |

## 5. Décisions laissées au propriétaire

- Ajouter `/docker/` à `.github/CODEOWNERS` : le Dockerfile s'exécute chez quiconque clone le dépôt, avec `USER root` et `pecl install`. Fichier protégé : non modifié sans accord.
- RGPD : base légale, consentement, région de l'instance Salesforce, effacement (non propagé).
- Création des champs personnalisés dans l'organisation Salesforce (`Sylius_Id__c`, `Sylius_Origin_Site__c`, `Sylius_Site__c`, `Sylius_Currency__c`).
- Désactivation : `SALESFORCE_ENABLED=0` n'arrête que la publication ; pour tout arrêter, `docker compose stop worker`.

## 6. Ce qui n'est pas vérifié

- **Aucun appel réel à Salesforce** : aucun compte de test n'était disponible, tout repose sur la documentation officielle et sur un client HTTP simulé. Le comportement de l'upsert, les champs et le flux OAuth restent à valider sur une organisation Developer Edition ou un sandbox.
- Le câblage du conteneur Symfony n'est pas couvert par un test automatisé : il est contrôlé par `debug:messenger`, `lint:container` et l'essai manuel.
- Les inscriptions et paiements réels (boutique, API, administration, checkout invité) n'ont pas été rejoués : seul un client créé en ligne de commande a servi à l'essai.
- Les gains de temps ne sont pas mesurés.
- La cause du premier échec de RabbitMQ (`eacces`) n'est pas expliquée.

## 7. Ce que cet exemple enseigne sur le process

- L'**exploration en lecture seule** a changé le plan (extension AMQP, événements de clients) avant la première ligne de code.
- Les **tests unitaires ne suffisent pas** : seul l'essai avec un vrai RabbitMQ a trouvé le réessai infini.
- La **relecture** a trouvé ce que ni les tests ni le contrôle ne cherchaient : fuites de données personnelles, redirections, ordre des événements.
- Un agent sans Bash (`explorer`, `reviewer`, `docs-writer`) ne vérifie que par lecture : l'orchestrateur doit exécuter ce qui demande Docker.
- Les **fichiers protégés** restent derrière une validation humaine, et les points qui engagent le propriétaire (CODEOWNERS, RGPD) sont signalés, pas décidés par un agent.
