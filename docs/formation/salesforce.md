# Synchronisation vers Salesforce via RabbitMQ (module 17)

Ticket : [#25](https://github.com/ifeddi/sylius-multisite-formation/issues/25) (B-1). Module complémentaire, hors du programme des 3 jours (voir [la carte des modules](README.md#carte-des-modules)).

Les commandes `php bin/console` de ce document se lancent dans le conteneur PHP (`make php-shell`), ou depuis l'hôte avec `make console ARGS='...'`.

Versions : Sylius 2.3.1, PHP 8.3, `symfony/amqp-messenger` `^7.4` (voir `composer.json`), extension PHP `amqp` 2.1.2 (voir `docker/php/Dockerfile`), RabbitMQ 4 (image `rabbitmq:4-management-alpine`).

> **Statut : jamais exécuté contre Salesforce.** Le développement s'est fait contre un client HTTP simulé : aucun compte Salesforce de test n'était disponible. Tout ce qui concerne l'organisation Salesforce (section « Configuration côté Salesforce ») est **non vérifié**.
>
> **La fonction est désactivée par défaut** (`SALESFORCE_ENABLED=0`). Les données personnelles de clients des sites FR, DE et US partent vers un service tiers : base légale, consentement, minimisation, région de l'instance Salesforce et effacement sont **à valider par le propriétaire avant toute mise en production**.

## 1. Objet et périmètre

Sens unique : **Sylius vers Salesforce**, de façon asynchrone. Un événement Sylius publie un message dans RabbitMQ ; un service `worker` le lit et appelle l'API REST de Salesforce.

| Donnée Sylius | Objet Salesforce | Quand |
|---|---|---|
| Client (`Customer`) | `Contact` | Création, ou modification d'un champ envoyé |
| Commande entièrement payée | `Opportunity` à l'étape `Closed Won` | Transition `pay` du workflow de paiement |

Hors périmètre :

- la suppression ou l'anonymisation d'un client n'est **pas** propagée à Salesforce ;
- le sens inverse (Salesforce vers Sylius) n'existe pas ;
- les adresses ne sont pas mises à jour ;
- les clients et commandes qui existaient avant l'activation ne sont pas repris : aucune commande de rattrapage n'existe dans le module (le dossier `src/Formation/Module17Salesforce/` ne contient pas de commande console).

Un paiement partiel (`partially_pay`) ne déclenche rien.

## 2. Flux

```mermaid
flowchart LR
    subgraph PHP["Conteneur php (requête web ou console)"]
        E1["Doctrine : postPersist, postUpdate"] --> L1["CustomerChangeListener"]
        E2["workflow.sylius_order_payment.completed.pay"] --> L2["OrderPaidListener"]
        L1 --> P["SalesforcePublisher"]
        L2 --> P
    end
    P -->|"dispatch sur formation.salesforce.bus"| Q[("RabbitMQ : transport salesforce")]
    subgraph WK["Conteneur worker"]
        W["messenger:consume salesforce"] --> H["Handlers : rechargent l'entité par id"]
        H --> C["HttpSalesforceClient et SalesforceTokenProvider"]
    end
    Q --> W
    C -->|"PATCH upsert, HTTPS"| SF["Salesforce"]
    W -.->|"échec final"| F[("RabbitMQ : transport salesforce_failed")]
```

Étapes :

1. **`CustomerChangeListener`** (écouteur Doctrine) mémorise l'id du client à `postPersist` et à `postUpdate`, puis publie au `postFlush`. À la mise à jour, il ne publie que si l'un des champs envoyés a changé (`firstName`, `lastName`, `email`, `phoneNumber`). Il écoute Doctrine plutôt que les événements de ressource Sylius, car ces derniers ne sont pas déclenchés par l'API ni par la création du client invité au checkout.
2. **`OrderPaidListener`** écoute `workflow.sylius_order_payment.completed.pay` avec la priorité 0, donc après les écouteurs de Sylius (priorité 200 pour le stock, 100 pour l'état de la commande).
3. **`SalesforcePublisher`** est le point d'entrée unique. Si `SALESFORCE_ENABLED` est faux, il ne fait rien. Aucune exception ne remonte : une panne de RabbitMQ ne doit jamais bloquer une inscription ni un paiement. L'échec est journalisé (type, id, classe de l'exception, sans donnée personnelle) et la synchronisation est perdue pour cet événement.
4. **Bus dédié `formation.salesforce.bus`** : il n'a pas le middleware `doctrine_transaction` du bus de Sylius (celui-ci fait un `flush`). Le routage des messages est global : publier sur un autre bus renverrait le message au worker, qui n'a pas de handler sur ce bus.
5. **Transport `salesforce`** (RabbitMQ en AMQP) avec son transport d'échec `salesforce_failed`.
6. **Service `worker`** : `messenger:consume salesforce`.
7. **Handlers** : rechargent le client ou la commande par id, construisent le payload, appellent le client HTTP.
8. **Client HTTP** : obtient un jeton OAuth 2.0, puis fait un upsert par identifiant externe.

### Fichiers

| Fichier | Rôle |
|---|---|
| `src/Formation/Module17Salesforce/EventListener/CustomerChangeListener.php` | Détecte création et modification des clients |
| `src/Formation/Module17Salesforce/EventListener/OrderPaidListener.php` | Détecte le paiement complet d'une commande |
| `src/Formation/Module17Salesforce/Publisher/SalesforcePublisher.php` | Interrupteur `SALESFORCE_ENABLED`, publication sur le bus dédié, aucune exception ne remonte |
| `src/Formation/Module17Salesforce/Message/SyncCustomerToSalesforce.php`, `SyncOrderToSalesforce.php` | Messages (identifiants seulement) |
| `src/Formation/Module17Salesforce/MessageHandler/SyncCustomerToSalesforceHandler.php`, `SyncOrderToSalesforceHandler.php` | Rechargent l'entité, appellent le client, classent les erreurs |
| `src/Formation/Module17Salesforce/Payload/ContactPayloadFactory.php`, `OpportunityPayloadFactory.php` | Champs envoyés |
| `src/Formation/Module17Salesforce/Payload/SalesforceFields.php` | Noms des objets et des champs Salesforce, centralisés |
| `src/Formation/Module17Salesforce/Client/SalesforceClientInterface.php` | Contrat du client (`upsert`) |
| `src/Formation/Module17Salesforce/Client/HttpSalesforceClient.php` | Upsert HTTP, classement des erreurs |
| `src/Formation/Module17Salesforce/Client/SalesforceTokenProvider.php`, `SalesforceToken.php` | Jeton OAuth 2.0 et son cache |
| `src/Formation/Module17Salesforce/Client/Exception/` | `SalesforceException`, `SalesforceTemporaryException`, `SalesforcePermanentException` |
| `src/Formation/Module17Salesforce/Exception/` | `EntityNotFoundException`, `OrderNotPaidException` |
| `config/packages/formation_m17_salesforce.yaml` | Transports, retry, routage, bus dédié, pool de cache du jeton |
| `docker/php/Dockerfile` | Image PHP du projet : image de Sylius plus l'extension `amqp` |
| `compose.yml`, `compose.override.dist.yml` | Services `rabbitmq` (dans `compose.yml`) et `worker` (dans `compose.override.dist.yml` seulement) |
| `.env`, `.env.test` | Variables `SALESFORCE_*` |

## 3. Données envoyées

Les messages sont **minces** : seuls des identifiants circulent dans le courtier (`customerId` et `originSite` pour un client, `orderId` pour une commande). Aucune donnée personnelle n'y transite : les handlers rechargent l'entité au moment du traitement.

### Contact

| Champ Salesforce | Source |
|---|---|
| `FirstName` | Prénom (omis si vide) |
| `LastName` | Nom ; sinon partie locale de l'e-mail (avant `@`) ; sinon `Inconnu` (champ obligatoire côté Salesforce) |
| `Email` | E-mail |
| `Phone` | Téléphone (omis si vide) |
| `Sylius_Origin_Site__c` | Code du channel d'origine (voir plus bas) |

### Opportunity

| Champ Salesforce | Source |
|---|---|
| `Name` | `Commande {numéro}` (l'id si le numéro est absent) |
| `Amount` | Total en centimes divisé par 100, arrondi à 2 décimales : **valable pour les devises à deux décimales seulement** |
| `CloseDate` | Date de fin du checkout, sinon la date du jour |
| `StageName` | `Closed Won` |
| `Sylius_Site__c` | Code du channel de la commande |
| `Sylius_Currency__c` | Code ISO de la devise de la commande |

### Ce qui n'est PAS envoyé

Date de naissance, genre, adresses, mot de passe, données de paiement.

### Identifiant externe

L'identifiant externe est l'**id Sylius** (numérique), dans le champ `Sylius_Id__c`. Ce n'est pas l'e-mail : l'e-mail est modifiable. Rejouer un message met à jour le même enregistrement et ne crée pas de doublon.

### Site d'origine du Contact

Le site d'origine est envoyé **seulement à la création** et n'est jamais écrasé ensuite (une mise à jour omet le champ).

- Un client créé sur une boutique reçoit le code du channel résolu par l'hôte (`SITE_FR`, par exemple).
- Un client créé dans l'administration reçoit le channel résolu par l'hôte de l'administration, donc probablement `HQ` (à vérifier).
- Un client créé hors requête (fixtures, console) n'a **pas de site**.
- Un client modifié alors qu'il n'a jamais été synchronisé (créé fonction désactivée) est envoyé sans site.

## 4. Erreurs et reprises

Le transport `salesforce` réessaie jusqu'à **5 fois** (soit 6 tentatives au plus), avec 5 s, 15 s, 45 s, 135 s puis 405 s d'attente (à 10 % près, plafond de 10 minutes). Tout échec final va au transport `salesforce_failed`.

| Situation | Classement | Effet |
|---|---|---|
| Erreur réseau (délai dépassé, DNS, connexion) | Temporaire | Réessayée |
| HTTP 5xx | Temporaire | Réessayée |
| HTTP 429 | Temporaire | Réessayée (l'en-tête `Retry-After` est ignoré) |
| Code d'erreur `DUPLICATE_VALUE` | Temporaire | Réessayée : deux upserts simultanés se disputent la création, le rejeu devient une mise à jour. Un vrai conflit (règle de doublon, e-mail unique côté Salesforce) est aussi réessayé 5 fois, soit environ 10 minutes, avant le transport d'échec |
| HTTP 401 | Jeton invalidé | Un nouveau jeton est demandé et **une seule** nouvelle tentative est faite ; un second 401 est permanent |
| Autres 4xx, et 3xx (aucune redirection n'est suivie) | Permanent | Non réessayée, directement au transport d'échec |
| Configuration incomplète, `SALESFORCE_LOGIN_URL` non HTTPS, réponse de jeton inexploitable | Permanent | Non réessayée |
| Client ou commande introuvable | Exception ordinaire | Réessayée selon la stratégie : la publication peut précéder le commit de la transaction |
| Commande dont l'état de paiement n'est pas `paid` | Exception ordinaire | Réessayée selon la stratégie, pour la même raison : une opportunité `Closed Won` ne doit jamais partir avant le commit du paiement |

Les exceptions permanentes sont converties en `UnrecoverableMessageHandlingException` dans les handlers.

**Pourquoi `RecoverableMessageHandlingException` n'est pas utilisée** : Symfony réessaie une exception « recoverable » **sans limite**, sans tenir compte de `max_retries` (voir `vendor/symfony/messenger/EventListener/SendFailedMessageForRetryListener.php`, méthode `shouldRetry`). Une commande introuvable bouclerait à l'infini. Les exceptions du module ne sont donc volontairement pas « recoverable » (test `ExceptionPolicyTest`).

## 5. Sécurité et données personnelles

- `#[\SensitiveParameter]` est posé sur les paramètres qui portent des données personnelles ou le secret (champs envoyés, secret client, jeton) : leur valeur est masquée dans les traces.
- L'exception d'origine du client HTTP n'est **pas** chaînée en `previous`. Raison : `FlattenException`, qui prépare la trace stockée par le transport d'échec, copie les arguments des frames de `symfony/http-client`, dont le corps de la requête (nom, e-mail, téléphone, ou secret client). Seule la classe de l'exception d'origine est conservée dans le message.
- Des messages d'erreur de Salesforce, seul le code d'erreur est gardé : le message peut citer des valeurs de champs.
- `SALESFORCE_LOGIN_URL` et l'`instance_url` renvoyée par Salesforce doivent être en `https://`.
- `max_redirects` vaut 0 : le jeton et les données ne partent que vers l'URL prévue.
- Jamais de jeton ni de secret dans les journaux : seuls le type d'objet, l'identifiant externe, le code HTTP et le code d'erreur sont journalisés.
- Le jeton est mis en cache **25 minutes** dans le pool `cache.salesforce_token`, **en clair**, comme tout cache applicatif. Le champ `expires_in` de la réponse n'est pas utilisé ; une réponse 401 invalide le jeton.
- Aucune valeur réelle dans Git : les vraies valeurs vont dans `.env.local` (ignoré par Git, voir `.gitignore`) ou dans l'environnement.
- RGPD : base légale, consentement, minimisation, région de l'instance Salesforce et effacement sont **à valider par le propriétaire avant toute mise en production**. Rien n'est propagé à la suppression d'un client (voir section 1).

## 6. Configuration côté Salesforce

> **Non vérifié contre une vraie organisation.** À faire dans l'organisation Salesforce.

1. Créer une application connectée (ou une *external client app*) avec le flux OAuth 2.0 **client credentials** activé et un utilisateur d'exécution. Le point d'entrée du jeton est `{SALESFORCE_LOGIN_URL}/services/oauth2/token`.
2. Créer les champs personnalisés suivants.

| Objet | Champ | Type | Remarque |
|---|---|---|---|
| Contact | `Sylius_Id__c` | Texte | Identifiant externe, unique (requis pour l'upsert) |
| Contact | `Sylius_Origin_Site__c` | Texte | Code du channel d'origine |
| Opportunity | `Sylius_Id__c` | Texte | Identifiant externe, unique (requis pour l'upsert) |
| Opportunity | `Sylius_Site__c` | Texte | Code du channel |
| Opportunity | `Sylius_Currency__c` | Texte | Code ISO de la devise |

Ces noms sont centralisés dans `src/Formation/Module17Salesforce/Payload/SalesforceFields.php` : pour suivre une autre convention de nommage, c'est le seul fichier à modifier.

L'upsert est un `PATCH` sur `{instance_url}/services/data/{SALESFORCE_API_VERSION}/sobjects/{objet}/{champ externe}/{id}`. La version d'API minimale est **46.0** pour obtenir la réponse 200 avec l'indicateur `created` ; la valeur par défaut du projet est `v62.0`.

Sources officielles :

- [Upsert Records Using sObject Rows by External ID](https://developer.salesforce.com/docs/atlas.en-us.api_rest.meta/api_rest/dome_upsert.htm)
- [Using the client credentials flow for easier API authentication](https://developer.salesforce.com/blogs/2023/03/using-the-client-credentials-flow-for-easier-api-authentication)

## 7. Variables

Valeurs par défaut dans `.env` (développement). `.env.test` fixe des valeurs factices : la synchronisation y est désactivée, les transports sont `in-memory://` et aucun test n'ouvre de connexion réseau.

| Variable | Défaut | Où la définir | Effet |
|---|---|---|---|
| `SALESFORCE_ENABLED` | `0` | `.env.local` ou environnement | `1` active la **publication** des messages. Ne coupe pas le `worker` (voir section 8) |
| `SALESFORCE_LOGIN_URL` | vide | `.env.local` ou environnement | URL de connexion OAuth, en `https://` obligatoire (par exemple celle de l'organisation) |
| `SALESFORCE_CLIENT_ID` | vide | `.env.local` ou environnement | Identifiant de l'application connectée |
| `SALESFORCE_CLIENT_SECRET` | vide | `.env.local` ou environnement | Secret de l'application connectée. **Jamais dans Git** |
| `SALESFORCE_API_VERSION` | `v62.0` | `.env` ou `.env.local` | Version de l'API REST dans l'URL de l'upsert |
| `SALESFORCE_MESSENGER_DSN` | `doctrine://default?queue_name=salesforce` dans `.env` ; AMQP dans `compose.override.dist.yml` | `.env` (repli), override Docker (RabbitMQ) | DSN du transport `salesforce` |
| `SALESFORCE_MESSENGER_FAILED_DSN` | `doctrine://default?queue_name=salesforce_failed` dans `.env` ; AMQP dans `compose.override.dist.yml` | idem | DSN du transport d'échec |
| `RABBITMQ_USER` | `sylius` | Environnement du shell (lu par Docker Compose ; `.env.local` n'est pas lu par Compose : à vérifier sur votre version) | Compte créé dans RabbitMQ et utilisé dans les DSN AMQP |
| `RABBITMQ_PASSWORD` | `sylius` | idem | Mot de passe du compte, même remarque |

Points à retenir :

- **Sans RabbitMQ, le projet fonctionne.** `.env` garde un transport Doctrine (`doctrine://default?queue_name=salesforce`) ; la fonction est de toute façon désactivée par défaut.
- Le fichier `compose.override.dist.yml` fixe les DSN AMQP pour les services `php` et `worker`. Les identifiants par défaut (`sylius` / `sylius`) sont des identifiants de **développement local**.
- Le DSN AMQP est construit sans encodage des valeurs : un `@` ou un `/` dans `RABBITMQ_PASSWORD` le casserait.
- Les variables définies par Docker Compose (dont les DSN) prennent le pas sur `.env.local`, car Symfony donne la priorité aux variables d'environnement réelles.

## 8. Exploitation

### Activer

1. Dans `.env.local` : `SALESFORCE_ENABLED=1`, `SALESFORCE_LOGIN_URL`, `SALESFORCE_CLIENT_ID`, `SALESFORCE_CLIENT_SECRET` (valeurs réelles, jamais dans Git).
2. `docker compose restart worker`. Le conteneur `php` relit l'environnement au redémarrage (`docker compose restart php`).

### Désactiver

- `SALESFORCE_ENABLED=0` arrête **seulement la publication**. Le `worker` continue d'envoyer les messages déjà en file.
- Pour tout arrêter : `docker compose stop worker`. Les messages restent dans RabbitMQ.

### Surveiller

| Besoin | Commande ou accès |
|---|---|
| Interface de gestion RabbitMQ | http://127.0.0.1:15672 (publiée uniquement sur 127.0.0.1 ; compte de développement, voir section 7) |
| Compteurs par transport | `bash scripts/formation/console.sh messenger:stats` |
| Journal du worker | `docker compose logs worker --tail 50` |
| Rejouer les messages en échec | `docker compose exec -T -e XDEBUG_MODE=off php php bin/console messenger:failed:retry --transport=salesforce_failed --force` |
| Inspecter les messages en échec | Interface RabbitMQ, file `salesforce_failed`, action « Get messages » |

**`messenger:failed:show` ne fonctionne pas avec un transport AMQP** (vérifié : « does not support listing or showing specific messages »). Utiliser l'interface de gestion.

Le `worker` redémarre toutes les heures (`--time-limit=3600`, politique `restart: unless-stopped`) et s'arrête au-delà de 256 Mo (`--memory-limit=256M`).

**Ne pas lancer deux workers sur le même transport sans y réfléchir.** Le ticket [#18](https://github.com/ifeddi/sylius-multisite-formation/issues/18) (S2-3) prévoit aussi un worker : il n'en faut qu'un seul. Voir la [roadmap](roadmap.md#backlog).

### Mettre à jour un poste existant

1. `docker compose build php worker`, puis `docker compose up -d`.
2. Si vous avez un `compose.override.yml` local (non versionné), recopier depuis `compose.override.dist.yml` le service `worker`, la section `rabbitmq` et les deux DSN `SALESFORCE_MESSENGER_*`.
3. `docker compose exec php composer install` (le paquet `symfony/amqp-messenger` est nouveau).
4. Vérifier l'extension : `docker compose exec php php -m` doit lister `amqp`.

Si RabbitMQ ne démarre pas avec une erreur « eacces » sur `.erlang.cookie`, supprimer le volume puis relancer :

```bash
docker compose rm -sf rabbitmq
docker volume rm sylius_rabbitmq-data
docker compose up -d
```

(`sylius_rabbitmq-data` suppose que le projet Compose s'appelle `sylius` : à vérifier avec `docker volume ls`.) Cette commande supprime les messages en attente.

## 9. Tests et qualité

```bash
make test                                                                                      # tests de la formation, dans le conteneur
docker compose exec -T -e XDEBUG_MODE=off php vendor/bin/phpunit tests/Formation/Module17Salesforce
make qa                                                                                        # ECS, PHPStan, PHPUnit
```

Au moment de l'écriture : 186 tests et 416 assertions pour le module, 259 tests et 933 assertions pour `tests/Formation` (chiffres relevés par PHPUnit lors du dernier passage de la suite ; à recompter après toute modification).

| Fichier de test (`tests/Formation/Module17Salesforce/`) | Couvre |
|---|---|
| `ContactPayloadFactoryTest` | champs du Contact, repli du nom, champs vides, site omis, rien au-delà des champs minimaux |
| `OpportunityPayloadFactoryTest` | champs de l'Opportunity, conversion des centimes, date de repli, numéro absent, site et devise omis |
| `CustomerChangeListenerTest` | publication au `postFlush`, dédoublonnage, site à la création, champs synchronisés seulement, flush imbriqué, `onClear`, bus défaillant sans effet sur le flush |
| `OrderPaidListenerTest` | publication au paiement, commande sans id, sujet inattendu, fonction désactivée, bus défaillant |
| `SalesforcePublisherTest` | désactivé, messages publiés, panne du bus avalée et journalisée sans donnée personnelle |
| `SyncCustomerToSalesforceHandlerTest`, `SyncOrderToSalesforceHandlerTest` | upsert par identifiant externe, rejeu, entité introuvable, commande non payée, erreur permanente, erreur temporaire |
| `HttpSalesforceClientTest` | requête `PATCH`, URL et encodage, 401 puis nouvelle tentative, 429, 5xx, `DUPLICATE_VALUE`, redirections refusées, aucune fuite de jeton, de secret ou de donnée personnelle dans les journaux et les traces |
| `SalesforceTokenProviderTest` | flux `client_credentials`, cache de 25 minutes, invalidation, configuration incomplète, URL non HTTPS, erreurs réseau et réponses illisibles, aucune fuite du secret |
| `ExceptionPolicyTest` | aucune exception du module n'est « recoverable » pour Messenger |

Les dossiers `Support/` de ces tests contiennent les doublures (client HTTP scripté, bus, journal, client Salesforce enregistreur).

**Non couvert par les tests automatisés** : le câblage du conteneur (routage, handlers sur le bus), le vrai `UnitOfWork` de Doctrine, la vraie API Salesforce, un vrai RabbitMQ.

**Vérifié à la main**, avec le vrai RabbitMQ : un client créé fonction activée donne un message publié, consommé par le `worker`, puis rejeté vers `salesforce_failed` quand Salesforce n'est pas configuré. Un client supprimé aussitôt après sa création a fait 3 essais puis échoué avec l'ancienne stratégie de retry. Un défaut a été trouvé et corrigé : une exception « recoverable » était réessayée à l'infini (voir section 4).

La CI (`.github/workflows/formation-qa.yaml`) charge l'extension `amqp` dans `setup-php`.

## 10. Limites connues et points ouverts

- Jamais exécuté contre Salesforce (aucune organisation de test).
- L'en-tête `Retry-After` de Salesforce est ignoré : seule la stratégie de retry du transport s'applique.
- `Amount` est envoyé sans conversion de devises, et la division par 100 ne vaut que pour les devises à deux décimales.
- La liste mémorisée de `CustomerChangeListener` peut garder un identifiant si un flush échoue. Il est publié au flush suivant ; le client est alors introuvable (si la transaction a été annulée), le message est réessayé 5 fois, puis va à la file d'échec.
- Les clients créés hors requête (fixtures, console) sont synchronisés sans site.
- Le `worker` n'existe que dans `compose.override.dist.yml`, pas dans `compose.yml` : un poste qui a son propre `compose.override.yml` doit le recopier.
- Pas de reprise de l'existant : seuls les événements postérieurs à l'activation sont synchronisés.
- `docker/php/Dockerfile` n'est pas encore dans `.github/CODEOWNERS` (proposé au propriétaire).
- Le déploiement de RabbitMQ et du worker en production (Upsun) est hors périmètre.

## Comment étendre cette fonctionnalité

- **Un champ de plus sur le Contact** : l'ajouter à `ContactPayloadFactory` ; s'il vient d'un champ Sylius modifiable, l'ajouter aussi à `SYNCED_FIELDS` dans `CustomerChangeListener`, sinon sa modification ne déclenchera pas de synchronisation. Créer le champ côté Salesforce et ajouter un test à chaque classe.
- **Un autre objet** (par exemple les adresses) : un message, un handler (avec `#[AsMessageHandler(bus: 'formation.salesforce.bus')]`), une entrée de routage dans `config/packages/formation_m17_salesforce.yaml` et une méthode dans `SalesforcePublisher`.
- **Une autre devise que celles à deux décimales** : remplacer la division par 100 dans `OpportunityPayloadFactory` et la tester.

## Changelog

Format [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/).

### [Non publié]

#### Ajouté
- Synchronisation asynchrone des clients (Contact) et des commandes payées (Opportunity `Closed Won`) vers Salesforce, par upsert sur identifiant externe, via Messenger et RabbitMQ.
- Services Docker `rabbitmq` et `worker`, image PHP du projet avec l'extension `amqp` (`docker/php/Dockerfile`).
- Variables `SALESFORCE_*`, fonction désactivée par défaut.

## Sources

- Salesforce : les deux pages citées en section 6.
- Symfony Messenger (`vendor/symfony/messenger/EventListener/SendFailedMessageForRetryListener.php`) pour la règle de retry des exceptions « recoverable ».
- Sylius 2.3.1 : `vendor/sylius/sylius/src/Sylius/Bundle/CoreBundle/Resources/config/services/listeners/workflow/order_payment.php` (priorités 200 et 100) et `.../Resources/config/app/messenger.yaml` (bus par défaut `sylius.command_bus` et middleware `doctrine_transaction`).
- `CLAUDE.md` du projet (règle d'extension, interdits), [architecture Docker](architecture-docker.md).
