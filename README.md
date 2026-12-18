# Crous-Fit v4 — réserver un équipement sportif

Application pédagogique en français : un étudiant consulte les installations, réserve un créneau, recharge un portefeuille fictif et suit ses points de fidélité. Le personnel gère les réservations, horaires et fermetures.

## 1. Technologies et prérequis

- **Frontend : HTML, CSS et JavaScript natifs**, sans React, framework ni compilation. Chaque page est un fichier HTML ; Nginx les sert sur son port interne **80**.
- **Backend : PHP procédural 8.3**, sans framework ni Composer. Apache reçoit les requêtes sur son port interne **80** ; PDO dialogue avec MySQL.
- **Base : MySQL 8.4**, migrations SQL et données de démonstration séparées.
- **Docker Compose** démarre l'ensemble. Installer Docker Engine ou Docker Desktop avec le plugin Compose v2.
- **Prometheus / Grafana** permettent de visualiser les métriques HTTP.
- PHP et Node ne sont pas nécessaires sur l'ordinateur pour démarrer l'application. Node est utile uniquement pour Cypress en local.

Les crédits, prix et abonnements sont fictifs : aucun paiement bancaire n'est effectué.

## 2. Installation pas à pas

Depuis la racine de ce projet :

```sh
cp .env.example .env
```

Ouvrir `.env` et choisir les mots de passe MySQL, Grafana et une valeur longue et aléatoire pour `JWT_SECRET`. Conserver `SEED_DEMO=true` pour la démonstration. Ne pas publier `.env`.

```sh
docker compose up --build -d --wait --wait-timeout 180
docker compose ps
```

Au premier démarrage, Docker télécharge les images puis construit PHP et Nginx. MySQL doit être prêt avant le service `migrate`. Celui-ci applique les migrations et les données de démonstration, puis termine normalement avec le code **0**. Apache et le worker peuvent alors démarrer.

| Adresse locale | Utilisation |
| --- | --- |
| http://localhost:8083 | Application et pages HTML |
| http://localhost:8083/api/health | Santé de PHP et de MySQL |
| http://localhost:8083/api/metrics | Métriques au format Prometheus |
| http://localhost:9093 | Interface Prometheus |
| http://localhost:3004 | Grafana, utilisateur `admin`, mot de passe de `.env` |

Les ports de l'hôte sont 8083, 9093 et 3004 ; ils ne changent pas les ports **internes** 80 de Nginx et Apache. MySQL et PHP ne sont pas directement publiés sur l'hôte.

```sh
docker compose logs -f backend
docker compose logs migrate
docker compose down
```

`down` conserve les données des volumes. **Ne pas ajouter `--volumes`** si l'on souhaite conserver les comptes, crédits et réservations. Pour reconstruire après une modification de code : `docker compose up --build -d`.

### Variables utiles

| Variable | Rôle |
| --- | --- |
| `DB_HOST`, `DB_PORT` | Serveur et port SQL ; Compose impose `db:3306` |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Base et identifiants de l'application |
| `MYSQL_ROOT_PASSWORD` | Mot de passe administrateur de MySQL |
| `JWT_SECRET`, `JWT_EXPIRES_IN` | Signature et durée de session, par exemple `8h` |
| `SEED_DEMO` | `true` autorise le chargement des comptes de démonstration |
| `GRAFANA_ADMIN_PASSWORD` | Mot de passe initial de Grafana |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASSWORD`, `MAIL_FROM` | Paramètres facultatifs du worker de rappels |

Sans `SMTP_HOST`, les rappels restent désactivés. Aucun compte de messagerie n'est nécessaire pour réserver.

## 3. Démonstration guidée

| Rôle | Adresse | Mot de passe |
| --- | --- | --- |
| Étudiant | `etudiant@demo.test` | `etudiant123` |
| Personnel | `personnel@demo.test` | `personnel123` |

Ces comptes sont exclusivement destinés à une base de démonstration.

### Parcours étudiant

1. Ouvrir `connexion.html` et se connecter avec le compte étudiant.
2. Consulter `installations.html`, puis la fiche `installation.html?id=1`.
3. Ouvrir le planning, choisir un jour futur et un créneau disponible. Une réservation dure entre 30 minutes et 4 heures, sur une heure ou demi-heure pleine.
4. Réserver : le coût de l'installation est débité et **5 points** sont ajoutés.
5. Dans `reservations.html`, déplacer la réservation, puis l'annuler : les crédits sont remboursés, les points restent acquis.
6. Dans `portefeuille.html`, recharger les crédits fictifs ou souscrire à un abonnement de 30 jours.
7. Tester également `inscription.html` avec une adresse inédite : un nouveau compte étudiant reçoit **10 crédits** de bienvenue.

Un créneau déjà pris ou fermé est refusé côté serveur, même si le navigateur affiche une ancienne disponibilité. Les créneaux sont affichés à l'heure de Paris ; les dates sont stockées en UTC.

### Parcours personnel

1. Se connecter avec le compte personnel.
2. Ouvrir `personnel.html` pour les horaires et fermetures, puis `tableau-de-bord.html` pour les réservations et statistiques.
3. Ajouter une fermeture exceptionnelle sur une date future, vérifier le planning, puis la supprimer.
4. Ajouter ou supprimer une plage d'ouverture. Une modification qui rendrait une réservation future impossible est refusée.
5. Vérifier la séparation des rôles : le personnel ne possède pas de portefeuille étudiant et un étudiant ne peut pas gérer les réservations de tous les utilisateurs.

### Parcours supervision

Dans Prometheus, exécuter `http_requests_total`. Dans Grafana, sélectionner le tableau de bord Crous-Fit provisionné depuis les fichiers du projet. Après quelques connexions et réservations, observer le volume de requêtes et les durées HTTP.

## 4. Architecture

```mermaid
flowchart LR
    U["Navigateur : HTML / CSS / JS"] -->|"localhost:8083"| N["frontend : Nginx :80"]
    N -->|"/api/*"| A["backend : Apache / PHP :80"]
    A -->|"PDO :3306"| D[("MySQL")]
    M["migrate : PHP CLI"] -->|"migrations puis seed facultatif"| D
    W["worker : rappels.php"] --> D
    W -. "SMTP facultatif" .-> E["Serveur de courriel"]
    P["Prometheus :9093 sur l'hôte"] -->|"/api/metrics"| A
    G["Grafana :3004 sur l'hôte"] --> P
```

### Exemple : une réservation

```mermaid
sequenceDiagram
    participant B as Navigateur
    participant P as PHP
    participant D as MySQL
    B->>P: POST /api/reservations + jeton + dates
    P->>P: Vérifier session et données
    P->>D: BEGIN et verrouiller étudiant / installation
    P->>D: Vérifier horaires, fermetures et conflits
    P->>D: Débiter crédits, créer réservation et +5 points
    P->>D: COMMIT
    P-->>B: 201 JSON de la réservation
```

En cas d'erreur, `erreur()` annule la transaction en cours avant de renvoyer du JSON. Les données liées sont donc validées ensemble. Le jeton de session est signé par PHP ; le frontend le conserve dans `localStorage` et l'ajoute dans `Authorization: Bearer …`.

## 5. Lire le projet, fichier par fichier

### Racine

| Fichier | Explication |
| --- | --- |
| `docker-compose.yml` | Décrit les huit services, leurs dépendances, réseaux, ports et volumes persistants |
| `.env.example` | Liste commentée des variables à copier dans `.env` |
| `.env` (local, ignoré) | Valeurs réelles de la configuration |
| `.gitignore` | Empêche de versionner secrets, dépendances et résultats temporaires |
| `.dockerignore` | Évite d'envoyer les fichiers inutiles au contexte de construction |
| `.gitlab-ci.yml` | Pipeline lint, tests PHP, construction des images et tests navigateur |
| `README.md` | Installation, fonctionnement, démonstration et vérification |

### Frontend statique

| Fichier | Explication |
| --- | --- |
| `frontend/index.html` | Accueil et navigation de l'application |
| `frontend/connexion.html` | Formulaire de connexion et redirection après authentification |
| `frontend/inscription.html` | Création d'un compte étudiant |
| `frontend/installations.html` | Catalogue des équipements et filtres |
| `frontend/installation.html` | Détail d'une installation sélectionnée par son identifiant |
| `frontend/planning.html` | Grille hebdomadaire et choix d'un créneau |
| `frontend/reservations.html` | Liste personnelle, modification et annulation |
| `frontend/portefeuille.html` | Solde, points, historique, recharge et abonnements |
| `frontend/personnel.html` | Gestion des réservations, statistiques, horaires et fermetures |
| `frontend/api.js` | Point commun des appels `fetch`, du jeton et des erreurs JSON |
| `frontend/app.js` | Code JavaScript partagé : construit les vues, gère formulaires, navigation et interactions |
| `frontend/static.css` | Mise en page complémentaire des pages statiques et animations |
| `frontend/style.css` | Feuille v2 inchangée : couleurs, typographie, composants et responsive |
| `frontend/styles.css` | Copie originale conservée pour comparaison avec v2 |
| `frontend/icons.js` | Icônes partagées lorsqu'elles sont utilisées par les pages |
| `frontend/utils/time.js` | Formatage et conversions de dates |
| `frontend/utils/planning.js` | Aides de représentation des disponibilités |
| `frontend/utils/calendar.js` | Aides d'affichage du calendrier |
| `frontend/assets/fonts/*.woff2` | Polices locales : aucun téléchargement requis à l'affichage |
| `frontend/assets/fonts/LICENSE` | Licence de la police |
| `frontend/assets/images/*.jpg` | Photographies locales utilisées par les cartes d'installation |
| `frontend/Dockerfile` | Copie les fichiers statiques et la configuration dans Nginx |

Les anciens noms de pages éventuellement conservés (`login.html`, `signup.html`, `facilities.html`, `facility.html`, `wallet.html`, `staff.html`, etc.) servent de liens de compatibilité. Les noms français ci-dessus sont les points d'entrée à utiliser. Les fichiers HTML chargent des modules JavaScript communs. `app.js` choisit la vue selon le nom du fichier demandé, puis utilise `api.js` pour les échanges avec PHP ; aucun serveur Node ni étape de compilation n'est nécessaire.

### Backend procédural

Un fichier PHP n'est pas une classe de contrôleur : le routeur prépare les variables puis inclut une page qui lit les données, exécute ses requêtes et renvoie la réponse.

| Fichier | Explication |
| --- | --- |
| `backend/index.php` | Routeur : sélectionne une page selon la méthode HTTP et l'URL |
| `backend/config_bdd.php` | Connexion PDO MySQL, erreurs par exceptions, fuseau UTC |
| `backend/fonctions.php` | Réponses JSON, validation des dates, JWT, règles des créneaux, portefeuille |
| `backend/compteur.php` | Compte les requêtes et mesure leur durée pour Prometheus |
| `backend/migrate.php` | Script CLI : verrouille l'exécution, applique les SQL manquants et le seed facultatif |
| `backend/rappels.php` | Worker CLI : surveille les réservations et envoie les rappels SMTP lorsqu'il est configuré |
| `backend/Dockerfile` | Image PHP/Apache, extensions MySQL, racine publique limitée au point d'entrée et healthcheck |
| `backend/tests/unit.php` | Petit runner sans dépendance : fonctions pures de dates, créneaux et jetons |
| `backend/tests/integration.php` | Client HTTP PHP : parcours métier complet sur une vraie base |

### Pages de l'API

Toutes les URL de ce tableau commencent par `/api`.

| Fichier dans `backend/pages/` | Route et responsabilité |
| --- | --- |
| `sante.php` | `GET /health` : état de PHP et de SQL |
| `metrics.php` | `GET /metrics` : texte Prometheus, pas du JSON |
| `connexion.php` | `POST /auth/login` : vérifier le mot de passe, créer le jeton |
| `inscription.php` | `POST /auth/register` : créer l'étudiant et son portefeuille |
| `installations.php` | `GET /facilities` : lister les équipements |
| `installation.php` | `GET /facilities/{id}` : détail d'un équipement |
| `sports.php` | `GET /facilities/sports` : sports disponibles |
| `planning.php` | `GET /facilities/{id}/planning?date=AAAA-MM-JJ` : créneaux libres, pris, fermés ou passés |
| `mes_reservations.php` | `GET /reservations/me` : historique de l'étudiant |
| `reservations.php` | `GET /reservations` : liste globale réservée au personnel |
| `statistiques.php` | `GET /reservations/stats` : indicateurs d'occupation |
| `reservation_ajouter.php` | `POST /reservations` : validation, débit, réservation et fidélité |
| `reservation_modifier.php` | `PATCH /reservations/{id}` : déplacer une réservation autorisée |
| `reservation_annuler.php` | `DELETE /reservations/{id}` : annuler et rembourser |
| `horaire_ajouter.php` | `POST /facilities/{id}/opening-hours` : ajouter une ouverture |
| `horaire_supprimer.php` | `DELETE /facilities/{id}/opening-hours/{id}` : retirer une ouverture |
| `fermetures.php` | `GET /facilities/{id}/closures` : lister les fermetures |
| `fermeture_ajouter.php` | `POST /facilities/{id}/closures` : créer une fermeture exceptionnelle |
| `fermeture_supprimer.php` | `DELETE /facilities/{id}/closures/{id}` : retirer une fermeture |
| `portefeuille.php` | `GET /wallet` : crédits, points, niveau, historique et abonnement |
| `recharger.php` | `POST /wallet/topup` : ajouter des crédits fictifs |
| `abonnement.php` | `POST /wallet/subscribe` : payer le plan et ajouter ses crédits inclus |

`GET /api/auth/me` est traité directement dans `index.php`.

### Base de données

| Fichier | Explication |
| --- | --- |
| `db/migrations/001_init.sql` | Tables des utilisateurs, installations, horaires, fermetures et réservations |
| `db/migrations/002_experience_wallet_reminders.sql` | Portefeuilles, journal de crédits, rappels et données associées |
| `db/migrations/003_loyalty_subscriptions.sql` | Comptes de fidélité et abonnements |
| `db/seeds/001_demo.sql` | Comptes de démonstration, quatre installations et horaires initiaux |
| `db/*/.gitkeep` | Marqueurs permettant de conserver les dossiers dans Git |

La table `schema_migrations` mémorise les fichiers déjà appliqués. Pour faire évoluer le schéma, ajouter un fichier SQL numéroté ; ne pas modifier une migration déjà exécutée. Le seed est rejouable et ne réinitialise pas les soldes existants.

### Configuration et tests navigateur

| Fichier | Explication |
| --- | --- |
| `docker/apache.conf` | Route les requêtes vers le point d'entrée public et transmet l'en-tête Authorization |
| `docker/nginx.conf` | Sert les HTML et transmet `/api/` vers `backend:80` |
| `docker/prometheus/prometheus.yml` | Définit la cible de collecte des métriques |
| `docker/grafana/provisioning/datasources/prometheus.yml` | Déclare Prometheus comme source de Grafana |
| `docker/grafana/provisioning/dashboards/crousfit.yml` | Charge automatiquement le dossier de tableaux de bord |
| `docker/grafana/dashboards/crousfit-backend.json` | Définition du tableau de bord de l'API |
| `tests/package.json` | Dépendance et commande Cypress, utilisées seulement pour tester |
| `tests/package-lock.json` | Versions exactes installées par `npm ci` |
| `tests/cypress.config.cjs` | URL du site et emplacement des scénarios |
| `tests/e2e/parcours.cy.js` | Tests UI : protection des pages, étudiant, inscription et personnel |

## 6. Vérifier le projet

### Vérification syntaxique PHP

```sh
docker compose exec -T backend sh -c 'find . -name "*.php" -exec php -l {} \;'
```

### Tests unitaires PHP

```sh
docker compose exec -T backend php tests/unit.php
```

Ils n'utilisent ni serveur ni base de données : dates valides et invalides, heure de Paris en hiver et en été, chevauchements, encodage et signature JWT.

### Tests d'intégration API

Sur la stack locale démarrée :

```sh
docker compose exec -T -e BASE_URL=http://frontend/api backend php tests/integration.php
```

Ou avec PHP installé sur l'hôte :

```sh
php backend/tests/integration.php
```

Le défaut de `BASE_URL` est `http://127.0.0.1:8083/api`. On peut cibler une autre stack avec cette variable.

Le scénario teste la santé, les deux connexions démo, les refus de rôle, l'inscription, les 10 crédits initiaux, la recharge, les erreurs, la réservation, les +5 points, le conflit et son rollback, la modification, l'annulation, le remboursement, l'historique, l'abonnement de 30 jours, les statistiques, l'ajout/suppression d'une fermeture et d'une ouverture, puis les métriques. Les ressources temporaires du personnel sont supprimées dans un bloc `finally`. Le compte de test et l'historique restent en base : utiliser une **base de démonstration ou de CI**, pas une base réelle.

### Tests JavaScript sans navigateur

```sh
node frontend/tests/unit.cjs
```

Vérifie JWT, requêtes fetch, erreurs HTTP/réseau et durées contiguës du planning.

### Tests navigateur Cypress

La stack doit déjà être accessible sur le port 8083 :

```sh
cd tests
npm ci
npm run e2e
```

Une autre adresse peut être définie avec `CYPRESS_BASE_URL`. Cypress ouvre un vrai navigateur, remplit les formulaires et utilise l'API réelle. Les captures d'échec se trouvent dans `tests/cypress/screenshots/`.

### Pipeline GitLab

1. **lint** : syntaxe de tous les PHP et JavaScript.
2. **test** : runner unitaire puis intégration avec le service `mysql:8.4`, `DB_HOST=mysql`, migrations PHP et Apache sur le port 80.
3. **build** : validation Compose et construction des images backend/frontend.
4. **e2e** : stack Compose isolée, parcours API puis Cypress contre Nginx sur le réseau Docker.

Les jobs Docker nécessitent un runner GitLab autorisant Docker-in-Docker (**mode privilégié**). Les identifiants `ci-…` du pipeline appartiennent exclusivement à la base jetable du job ; ils ne sont pas des secrets de déploiement. Le job E2E conserve les logs Compose et captures en artefacts, puis supprime ses volumes temporaires.

## 7. Dépannage

| Symptôme | Vérification |
| --- | --- |
| Port 8083 déjà utilisé | Libérer le port ou changer uniquement le port hôte dans Compose et les URL de test |
| `migrate` termine avec un code non nul | Lire `docker compose logs migrate`, vérifier les paramètres SQL et la disponibilité de MySQL |
| Erreur 401 | Se reconnecter ; vérifier que le navigateur conserve le jeton |
| Erreur 403 | Vérifier le rôle utilisé : étudiant et personnel ont des droits différents |
| Erreur 409 sur une réservation | Relire le planning : conflit de réservation ou fermeture |
| Solde insuffisant | Utiliser une recharge fictive dans le portefeuille |
| Aucun compte démo | Vérifier `SEED_DEMO=true`, puis `docker compose run --rm migrate` |
| API inaccessible après un changement | Reconstruire l'image PHP et consulter ses logs |
| Aucun rappel envoyé | Sans SMTP configuré, le worker attend volontairement |
| Grafana ne montre pas de données | Vérifier la cible Prometheus et générer quelques requêtes API |

Ce projet illustre une architecture volontairement simple et lisible. Pour une exploitation publique, adapter la configuration, les secrets, les sauvegardes et le transport HTTPS à l'environnement d'hébergement.
