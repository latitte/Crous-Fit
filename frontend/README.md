# Crous-Fit v4 — frontend statique

HTML, CSS et JavaScript natif, sans framework, bundler ou dépendance de production.

## Pages

- `connexion.html`, `inscription.html` (alias `login.html`, `signup.html`) : connexion, inscription étudiante.
- `installations.html`, `installation.html?id=1` : catalogue et fiche détaillée.
- `planning.html?id=1` : créneaux journaliers, sélection d’une durée, réservation ; bouton Semaine ou `&view=week` pour sept jours.
- `mes-reservations.html` : calendrier mois/semaine, agenda, historique, modification et annulation.
- `portefeuille.html` : solde, recharge fictive, fidélité, abonnements et opérations.
- `tableau-de-bord.html` : statistiques, graphiques, calendrier, filtres et export CSV personnel.
- `gestion.html` : horaires hebdomadaires, fermetures exceptionnelles et réservations du personnel.
- Des alias anglais et les entrées `recharge.html`, `abonnement.html`, `schedules.html`, `closures.html`, `stats.html` ouvrent les mêmes écrans.

## API et session

`api.js` utilise `/api`, JSON, le jeton JWT dans `localStorage['crousfit.token']` et `Authorization: Bearer …`, avec les mêmes routes et corps que v2. Le profil est chargé par `/auth/me` à chaque page. Les rôles protègent la navigation ; les autorisations sont toujours contrôlées par le serveur. Les saisies sont échappées avant insertion dans le DOM. Les dates affichées et saisies sont en Europe/Paris ; les mutations transmettent des dates ISO. Les modales gèrent Échap, le focus et sa restitution ; les soumissions sont désactivées pendant la requête.

## Identité v2

`style.css` et `styles.css` sont la feuille v2 copiée sans modification. Les pictogrammes SVG animés sont extraits du composant SportIcon v2, réimplémentés en fonctions natives dans `icons.js`. Les polices Jakarta et images v3 sont servies localement depuis `assets/`. `static.css` contient seulement les polices et adaptations au DOM statique/semaine supplémentaire.

## Docker

Depuis la racine `crous-fit-v4` :

```sh
docker build -f frontend/Dockerfile -t crous-fit-v4-frontend .
```

Le contexte doit être la racine du projet : le Dockerfile copie `frontend/` et `docker/nginx.conf` (configuration gérée par le parent). Nginx doit servir les fichiers statiques et proxifier `/api/` vers le backend.

## Vérification

```sh
node --input-type=module --check < frontend/app.js
node --input-type=module --check < frontend/api.js
node frontend/tests/browser.cjs
```

Le test navigateur utilise Chromium (`/usr/bin/chromium`) et Playwright, avec un serveur HTTP/API v2 simulée éphémère. `PLAYWRIGHT_MODULE` permet de choisir le chemin du module ; `CROUS_TEST_CDP=http://127.0.0.1:PORT` utilise un navigateur existant dans un contexte isolé et ferme seulement ce contexte et la connexion de test. Il couvre connexion/inscription, JWT, catalogue/fiche, réservation, semaine, modification/annulation, recharge/abonnement, gardes de rôle, horaires/fermetures, statistiques et mobile. Aucun accès à la base réelle.

Les tests API simulés ne prouvent pas l’intégration réelle avec Docker/MySQL ni une égalité pixel à pixel avec v2. Ces vérifications doivent être effectuées sur le déploiement complet.
