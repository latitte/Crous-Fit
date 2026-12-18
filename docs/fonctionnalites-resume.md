## Le principe (valable partout)
- Toutes les pages HTML sont identiques : des zones vides + `<script type="module" src="/app.js">`.
- `app.js` lit l'adresse (`location.pathname`), garde le nom du fichier (`connexion.html` → `connexion`) et appelle la fonction d'affichage correspondante. C'est comme ça qu'il sait sur quelle page on est.
- Pour parler au serveur, il appelle `api()` dans `api.js` : `fetch('/api/...')` + le jeton dans `Authorization: Bearer`.
- nginx transmet `/api/...` au backend. `backend/index.php` regarde la méthode + l'URL et inclut le bon fichier de `backend/pages/`.
- Le fichier PHP vérifie, lit/écrit MySQL, puis répond en JSON. `app.js` met la page à jour.
## Inscription
- Chemin : `inscription.html` → `app.js` `login()` (mode inscription) → `POST /api/auth/register` → `pages/inscription.php` → tables `users`, `wallets`, `credit_transactions`, `loyalty_accounts`.
- Ce que ça fait : vérifie l'e-mail (format, pas déjà pris), hache le mot de passe, crée l'étudiant avec 10 crédits et 0 point, renvoie un jeton → l'étudiant est connecté.
## Connexion
- Chemin : `connexion.html` → `app.js` `login()` → `POST /api/auth/login` → `pages/connexion.php` → table `users`.
- Ce que ça fait : cherche l'e-mail, compare le mot de passe avec `password_verify()`, crée un jeton JWT valable 8 h (`creer_jeton()`). `api.js` le range dans `localStorage`, puis redirection vers l'accueil.
## Déconnexion
- Chemin : bouton `#logout` (menu construit par `navigation()`) → aucun appel PHP.
- Ce que ça fait : efface le jeton du navigateur et renvoie sur `connexion.html`.
## Vérifier qui est connecté (à chaque page)
- Chemin : `app.js` `start()` → `GET /api/auth/me` → `index.php` (`utilisateur_connecte()` dans `fonctions.php`).
- Ce que ça fait : vérifie la signature et l'expiration du jeton, renvoie nom/e-mail/rôle. Pas de jeton valide → retour à la connexion. Le menu s'adapte au rôle (étudiant ou staff). Côté PHP, `verifier_role()` renvoie 403 si le rôle ne convient pas.
## Catalogue des installations
- Chemin : `installations.html` → `app.js` `facilities()` → `GET /api/facilities` + `GET /api/facilities/sports` → `pages/installations.php`, `pages/sports.php` → table `facilities`.
- Ce que ça fait : récupère toutes les salles et la liste des sports ; la recherche et le filtre par sport sont faits en JavaScript, sans rappeler le serveur.
## Détail d'une installation
- Chemin : clic sur une carte → `installation.html?id=3` → `app.js` `detail()` → `GET /api/facilities/3` → `pages/installation.php` → tables `facilities`, `opening_hours`.
- Ce que ça fait : affiche la salle, ses équipements et ses horaires ; bouton vers le planning.
## Planning
- Chemin : `planning.html?id=3` → `app.js` `planning()` → `GET /api/facilities/3/planning?date=AAAA-MM-JJ` → `pages/planning.php` → tables `opening_hours`, `closures`, `reservations`.
- Ce que ça fait : PHP découpe la journée en créneaux de 30 min et donne à chacun un état : `free`, `reserved`, `closed` ou `past`. Le JS dessine la journée ou la semaine.
## Réserver
- Chemin : clic sur un créneau libre → `app.js` `bookingDialog()` → `POST /api/reservations` → `pages/reservation_ajouter.php` → tables `wallets`, `reservations`, `credit_transactions`, `loyalty_accounts`, `loyalty_events`.
- Ce que ça fait : seul un étudiant peut réserver. Vérifie le créneau (`verifier_creneau()` : durée, ouverture, fermetures, conflits), verrouille le portefeuille, vérifie le solde, débite le prix de la salle, crée la réservation et ajoute +5 points. Tout est dans une transaction : si une étape échoue, rien n'est gardé.
## Mes réservations
- Chemin : `mes-reservations.html` → `app.js` `reservations()` → `GET /api/reservations/me` → `pages/mes_reservations.php` → tables `reservations`, `facilities`.
- Ce que ça fait : renvoie les réservations à venir et passées ; le JS affiche le calendrier (`renderCalendar()`) et la liste.
## Modifier une réservation
- Chemin : bouton `[data-edit]` → `app.js` `editReservation()` (recharge le planning pour proposer les créneaux libres) → `PATCH /api/reservations/{id}` → `pages/reservation_modifier.php` → table `reservations`.
- Ce que ça fait : vérifie que la réservation appartient à l'étudiant (ou que c'est le staff) et n'est pas annulée, refait `verifier_creneau()` en ignorant l'ancienne place, puis déplace. Le prix n'est pas recalculé.
## Annuler et rembourser
- Chemin : bouton `[data-cancel]` → `app.js` `cancelReservation()` → `DELETE /api/reservations/{id}` → `pages/reservation_annuler.php` → tables `reservations`, `wallets`, `credit_transactions`.
- Ce que ça fait : vérifie le propriétaire, refuse si déjà annulée ou terminée, passe en `cancelled`, rembourse le prix de la salle (`kind='refund'`). Les points sont gardés.
## Portefeuille
- Chemin : `portefeuille.html` → `app.js` `wallet()` → `GET /api/wallet` → `pages/portefeuille.php` → fonction `portefeuille()` → tables `wallets`, `loyalty_accounts`, `subscriptions`, `credit_transactions`.
- Ce que ça fait : renvoie le solde, les points, le niveau de fidélité (Départ / Actif / Champion), l'abonnement en cours, les offres et l'historique.
## Recharger
- Chemin : bouton `[data-topup="10"]` → `app.js` `wallet()` → `POST /api/wallet/topup` → `pages/recharger.php` → tables `wallets`, `credit_transactions`.
- Ce que ça fait : accepte 5 à 100 crédits fictifs, les ajoute au solde (verrou + transaction) et note le mouvement.
## S'abonner
- Chemin : bouton `[data-subscribe="liberte"]` → confirmation → `POST /api/wallet/subscribe` → `pages/abonnement.php` → tables `wallets`, `subscriptions`, `credit_transactions`.
- Ce que ça fait : vérifie le solde, débite le prix, crée un abonnement de 30 jours et crédite les crédits inclus (Essentiel 12→8, Liberté 26→20, Illimité 45→40).
## Espace staff : gestion
- Chemin : `gestion.html` (ou `personnel.html`) → `app.js` `staff()` → `GET /api/facilities/{id}`, `/api/facilities/{id}/closures`, `/api/reservations`.
- Ce que ça fait : choisir une salle et voir ses horaires, ses fermetures et ses réservations. Réservé aux rôles `staff` / `admin` (`verifier_role()` → 403 sinon).
## Staff : toutes les réservations
- Chemin : `tableau-de-bord.html` → `app.js` `dashboard()` → `GET /api/reservations?from=…&to=…` → `pages/reservations.php`.
- Ce que ça fait : liste les réservations de tout le monde sur la période ; recherche et filtres en JS ; modifier/annuler comme un étudiant ; bouton d'export CSV fait en JS.
## Staff : statistiques
- Chemin : `tableau-de-bord.html` → `app.js` `loadStats()` → `GET /api/reservations/stats?days=30` → `pages/statistiques.php`.
- Ce que ça fait : calcule avec des `GROUP BY` les totaux, l'usage par salle, par heure, par jour, les meilleurs étudiants et le taux d'annulation ; le JS dessine les graphiques (`barChart()`).
## Staff : ajouter / supprimer un horaire
- Chemin : formulaire `#opening-form` ou bouton `[data-remove-hour]` → `app.js` `staff()` → `POST` ou `DELETE /api/facilities/{id}/opening-hours` → `pages/horaire_ajouter.php` / `horaire_supprimer.php` → table `opening_hours`.
- Ce que ça fait : verrouille la salle, refuse un horaire qui chevauche un autre (409) ou qui laisserait des réservations futures hors horaires (409), puis enregistre.
## Staff : fermetures exceptionnelles
- Chemin : formulaire `#closure-form` ou bouton `[data-remove-closure]` → `app.js` `staff()` → `POST` ou `DELETE /api/facilities/{id}/closures` → `pages/fermeture_ajouter.php` / `fermeture_supprimer.php` → table `closures`.
- Ce que ça fait : à l'ajout, refuse (409) si une réservation tombe pendant la fermeture ; sinon crée la fermeture. Les créneaux concernés apparaissent `closed` dans le planning.
## Rappels e-mail
- Chemin : pas de page. Le service Docker `worker` lance `backend/rappels.php` en boucle → tables `reservations`, `users`, `facilities`, `notification_log`.
- Ce que ça fait : cherche les réservations qui commencent dans environ 1 h et qui n'ont pas encore de rappel, envoie l'e-mail, puis l'inscrit dans `notification_log` pour ne pas le renvoyer.
## Santé et métriques
- Chemin : `GET /api/health` → `pages/sante.php` ; `GET /api/metrics` → `pages/metrics.php` + `compteur.php`.
- Ce que ça fait : `health` teste MySQL (`SELECT 1`) et renvoie l'état. `compteur.php` compte chaque requête (méthode, route, statut, durée) et `metrics` les publie au format Prometheus ; Grafana les affiche.
