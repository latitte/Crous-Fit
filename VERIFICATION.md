# Vérification Crous-Fit v4 — 17 décembre 2026

## Déploiement isolé

- VM : `192.168.1.26`, dossier `~/crous-fit-v4`, projet Compose `crousfit-v4`.
- Application : http://192.168.1.26:8081/connexion.html
- Prometheus : http://192.168.1.26:9091 — cible `http://backend:80/metrics`, état **up**.
- Grafana : http://192.168.1.26:3002 — `/api/health` : base `ok`.
- Huit services : db, migrate (termine avec code 0), backend, frontend, worker, prometheus, grafana. Volumes propres à v4.
- Les secrets aléatoires sont uniquement dans `.env` sur la VM ; absents des sources et de l'archive.
- v1 :8080 et v3 :8082 répondent toujours ; v2 demeure arrêtée. Aucune commande de modification de ces versions ou de leurs volumes.

## Contrôles réussis

- Construction des images PHP 8.3/Apache et nginx puis `docker compose up --build -d --wait --wait-timeout 180`.
- Syntaxe de **30 fichiers PHP**, sans erreur, dans l'image déployée.
- **18 tests unitaires PHP** : dates, chevauchements, fuseau Paris hiver/été, JWT.
- **12 assertions JavaScript** sans navigateur : stockage JWT, en-tête Authorization, JSON, erreurs HTTP et réseau, 204, durées contiguës et plafond quatre heures.
- Syntaxe des modules JavaScript, des scénarios Cypress et de sa configuration ; YAML Compose et GitLab lisibles.
- `backend/tests/integration.php` exécuté contre nginx (`BASE_URL=http://frontend/api`) et MySQL 8.4 réels : connexions des deux comptes démo, refus de rôle, inscription, bienvenue, recharge, erreurs, réservation, +5 points, conflit et rollback, modification, annulation et remboursement, historique, abonnement, statistiques, horaires, fermetures et métriques. Parcours entièrement réussi ; horaires et fermetures de test retirés.
- **24 entrées HTML** renvoient HTTP 200 ; CSS, modules et trois polices Jakarta locales également.
- `/metrics` exposé et collecté par Prometheus ; Grafana sain.
- Migration rejouée : idempotence et conservation des soldes vérifiées.
- Rappel H-1 : SMTP local de test et protection anti-doublon vérifiés avec le worker PHP. Aucun envoi externe ; `SMTP_HOST` vide en configuration de démonstration, worker en attente.
- `db/` strictement identique aux fichiers v2.
- `frontend/style.css` et `styles.css` strictement identiques au CSS v2 : SHA256 `3e23ebc03b4504b7245e9fc2b76b1682130a59eb97f2ea55b29d36319d0988d3`.
- Le sous-agent frontend a exécuté ses tests navigateur sur API simulée : authentification, planning jour/semaine, réservation/modification/annulation, portefeuille, personnel, statistiques, mobile, sans erreur JavaScript. Cela ne remplace pas un test UI sur la stack réelle.

## Limites explicites

- Le navigateur OpenClaw existant refuse l'ouverture de l'adresse privée : **« browser navigation blocked by policy »**. Aucun nouveau Chromium headless lancé pour contourner ce blocage.
- Comparaison pixel à pixel et navigation UI contre le déploiement réel **non vérifiées**. Le CSS original, les polices et les images sont réutilisés ; le DOM est réimplémenté sans Vue.
- Les quatre scénarios Cypress sont livrés avec lockfile et job CI, mais Cypress n'a pas été exécuté ici. Le pipeline GitLab complet n'a pas été lancé ; Docker-in-Docker nécessite un runner privilégié.
- Les intégrations créent des comptes de test et un historique dans la base de démonstration, sans modifier les soldes des comptes démo.

## Rejouer

```sh
docker compose exec -T backend php tests/unit.php
docker compose exec -T -e BASE_URL=http://frontend/api backend php tests/integration.php
node frontend/tests/unit.cjs
cd tests
npm ci
CYPRESS_BASE_URL=http://192.168.1.26:8081 npm run e2e
```
