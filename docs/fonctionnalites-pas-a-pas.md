## Comment app.js sait sur quelle page on est

- Cette explication suit les fichiers réels du projet, et non une architecture supposée. Les 24 fichiers `frontend/*.html` ont exactement le même contenu : ils ne contiennent pas leurs formulaires en dur.
- Chaque HTML fournit `#navigation`, `#content`, `#mobile-navigation` et `#dialogs`. Au départ, `#content` affiche « Chargement… ». Le JavaScript remplace ensuite ce contenu.
- Dans leur `<head>`, tous chargent le même module :

```html
<script type="module" src="/app.js"></script>
```

1. Le navigateur ouvre par exemple `/installation.html?id=3`. Il télécharge le HTML, puis `frontend/app.js` et les modules importés. `type="module"` permet les `import` et diffère l'exécution jusqu'à l'analyse du document.
1. Au début de `app.js`, `$` signifie `querySelector`, `$$` transforme `querySelectorAll` en tableau et `content` désigne `#content`.
1. Le code lit réellement `location.pathname`, pas un attribut `data-page`, pas un identifiant du `body`, pas un routeur Vue. Il garde le dernier segment, retire `.html`, puis utilise `index` si ce segment est vide.

```js
const params = new URLSearchParams(location.search);
const pathname = location.pathname.split('/').pop().replace(/\.html$/, '') || 'index';
const page = aliases[pathname] || pathname;
```

1. `params` lit séparément les paramètres après `?` : `id`, `date`, `view` ou `redirect`. Ainsi `?id=3` choisit une installation, pas la fonction principale de la page.
1. L'objet réel `aliases` traduit `connexion` en `login`, `inscription` en `signup`, `personnel` en `gestion` et `index` en `installations`.
1. Il traduit aussi `facilities` en `installations`, `facility` en `installation`, `reservations` en `mes-reservations`, `wallet`, `recharge` et `abonnement` en `portefeuille`.
1. Enfin, `dashboard` et `stats` deviennent `tableau-de-bord` ; `staff`, `schedules` et `closures` deviennent `gestion`. Les autres noms sont conservés.
1. Tout en bas, `start()` est appelée. Elle traite d'abord les pages `login` et `signup` avec `login()`, puis vérifie la session et le rôle pour les autres pages.
1. Après ces vérifications, une table de fonctions, écrite directement dans `start()`, choisit la vue. Voici l'expression réelle de sélection, extraite de l'appel :

```js
({installations:facilities,installation:detail,planning,
  'mes-reservations':reservations,portefeuille:wallet,gestion:staff,
  'tableau-de-bord':dashboard}[page]||facilities)()
```

1. `installations` lance donc `facilities()`, `installation` lance `detail()`, `planning` lance `planning()`, `mes-reservations` lance `reservations()`, `portefeuille` lance `wallet()`, `gestion` lance `staff()` et `tableau-de-bord` lance `dashboard()`.
1. Une clé inconnue dans cette table retombe sur `facilities()`. Cela ne rend pas les URL inexistantes accessibles : Nginx doit d'abord trouver le fichier HTML demandé.
1. `layout(title, subtitle)` prépare `#messages` et `#view` dans `#content`. Les fonctions de vue construisent leur HTML avec `innerHTML`, puis `bind()` attache les événements aux éléments créés.
1. Les liens ordinaires changent de fichier HTML et rechargent le document. Ce n'est pas une application avec navigation interceptée et changement de vue par un framework.

> Pour comprendre une page, chercher son nom dans `aliases`, puis sa fonction dans la table de `start()`.

## Les mots utiles pour suivre les parcours

- Le frontend est le code du navigateur. Le backend est le PHP exécuté par Apache. L'API est l'ensemble des URL que le frontend appelle pour lire ou modifier les données.
- `GET` lit, `POST` crée ou déclenche une action, `PATCH` modifie et `DELETE` annule ou supprime selon la route.
- Une requête préparée PDO sépare le SQL et ses valeurs. Un `SELECT` lit, un `INSERT` ajoute, un `UPDATE` modifie et un `DELETE` retire une ligne.
- `beginTransaction()` commence un ensemble de modifications à valider ensemble. `commit()` les confirme. `rollBack()` les annule.
- `FOR UPDATE` verrouille les lignes lues dans une transaction : une opération concurrente incompatible doit attendre la libération du verrou.
- Dans les explications, `/facilities` passé à `api()` signifie réellement une requête vers `/api/facilities`.
- Les dates SQL sont en UTC. Les réservations et fermetures sont renvoyées à l'heure de Paris avec un décalage ISO. Les dates d'abonnement et d'historique sont renvoyées en UTC avec `Z`.

## api.js : fetch, jeton et erreurs

1. `frontend/app.js` importe `api`, `getStoredToken` et `storeToken` depuis `frontend/api.js`. `BASE_URL` vaut `/api` et `TOKEN_KEY` vaut `crousfit.token`.
1. `getStoredToken()` lit `localStorage.getItem(TOKEN_KEY)`. Si le stockage est bloqué ou lève une exception, la fonction renvoie `null`.
1. `storeToken(token)` écrit le jeton avec `localStorage.setItem` si la valeur est vraie ; sinon elle appelle `localStorage.removeItem`. Les exceptions de stockage sont absorbées.
1. Contrairement au commentaire dans `storeToken()`, il n'y a pas de copie du jeton en mémoire pour conserver une session dans l'onglet si `localStorage` échoue. La prochaine lecture renverra `null`.
1. `api(path, { method = 'GET', body } = {})` prépare `Accept: application/json`, ajoute `Authorization: Bearer …` si un jeton existe, et `Content-Type: application/json` seulement si `body` est fourni.

```js
response = await fetch(`${BASE_URL}${path}`, {
  method,
  headers,
  body: body !== undefined ? JSON.stringify(body) : undefined,
});
```

1. Un échec pendant le bloc `fetch` donne `new ApiError('Impossible de joindre le serveur. Vérifiez votre connexion.', 0)`. Comme `JSON.stringify(body)` est dans ce bloc, une erreur de sérialisation y est également transformée en cette erreur.
1. Une réponse HTTP `204` devient `null`. Sinon `response.json()` lit le JSON ; si ce décodage échoue, `data` devient `null`.
1. Si `response.ok` est faux, `api()` utilise `data.message` ; si c'est un tableau, elle joint les messages avec un espace. Elle lève `ApiError(message, response.status, data?.code)`.
1. `ApiError` étend `Error` et possède `name`, `status`, `code` et le `message` hérité. Une erreur HTTP sans message JSON reçoit « Une erreur est survenue. Réessayez plus tard. ».
1. En cas de succès, `api()` renvoie les données directement, pas l'objet `Response`. Un succès avec JSON invalide renvoie donc aussi `null`.
1. `action(button, fn)` dans `app.js` empêche une deuxième action tant que `busy` est vrai, désactive le bouton, exécute `fn`, intercepte l'erreur avec `fail()`, puis réactive le bouton encore présent.
1. `fail()` appelle `message()` ; le texte est échappé par `escape()`, puis affiché dans `#modal-message` pour une modale ou `#messages` dans la page. Les lectures initiales sont protégées par les `try/catch` des vues ou de `start()`.
1. `api.js` ne renouvelle pas automatiquement les jetons et ne redirige pas systématiquement sur `401`. C'est `start()` qui traite spécialement le `401` de `/auth/me`.

## Du navigateur à PHP : Nginx, Apache et index.php

1. Nginx sert les fichiers sous `/usr/share/nginx/html`. `location / { try_files $uri $uri/ =404; }` cherche un fichier ou un dossier ; il n'y a pas de repli général vers un routeur frontend.
1. Pour `/api/…`, `docker/nginx.conf` utilise le bloc suivant. L'absence de chemin final dans `proxy_pass` conserve `/api/…` dans l'URI transmise au backend.

```nginx
location /api/ {
    proxy_pass http://backend:80;
    proxy_set_header Host $host;
    proxy_set_header Authorization $http_authorization;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
}
```

1. Le bloc exact `location = /metrics` transmet aussi `/metrics` au backend. Le chemin `/api` sans slash final ne correspond pas au bloc `/api/`.
1. Apache reçoit cette requête. `docker/apache.conf` définit `FallbackResource /index.php` et transmet `Authorization` à PHP via `HTTP_AUTHORIZATION`.
1. `backend/Dockerfile` ne rend public qu'un petit `/var/www/html/index.php`. Il fait `chdir('/app/backend')` puis `require 'index.php'`. Les fichiers métier restent dans `/app/backend`, hors racine publique.
1. Le vrai `backend/index.php` charge `fonctions.php` et `compteur.php`, lit la méthode HTTP et retire le préfixe `/api` du chemin, sans conserver la query string dans `$chemin`.

```php
$methode = $_SERVER['REQUEST_METHOD'];
$adresse = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$chemin  = preg_replace('#^/api#', '', $adresse);
compter_requete($methode, $adresse);
```

1. `/metrics` est traité avant le `try` et avant la connexion SQL ; `/health` est traité au début du `try`. Ces deux tests portent uniquement sur le chemin, pas sur la méthode HTTP.
1. Le routeur charge ensuite `config_bdd.php` : PDO MySQL, exceptions activées, lignes associatives, vraies requêtes préparées et fuseau SQL `+00:00`.
1. Il décode le corps avec `json_decode(file_get_contents('php://input'), true)`. Un corps absent, mal formé ou non-tableau devient `[]` ; il n'y a pas de rejet JSON global avant les validations métier.
1. Les routes `POST /auth/login` et `POST /auth/register` sont traitées avant l'authentification obligatoire. Toutes les autres routes métier passent par `utilisateur_connecte()`.
1. Les conditions suivantes comparent la méthode et le chemin. Les URL avec identifiants utilisent `preg_match` et `\d+`, puis remplissent `$id_installation`, `$id_reservation`, `$id_horaire` ou `$id_fermeture` avant le `require`.

```php
if($methode == 'POST' && $chemin == '/reservations'){
    require './pages/reservation_ajouter.php';
}
```

1. Chaque page appelle `reponse()` ou `erreur()` qui termine le script avec `exit` : les conditions suivantes ne sont donc pas parcourues après une réponse.
1. Une route non reconnue atteint `erreur(404, "Cannot $methode $adresse")`. Sans jeton valide, une route métier inconnue peut d'abord renvoyer `401`, puisque l'authentification précède ce `404`.
1. `reponse($code_http, $donnees)` fixe le statut, le type JSON UTF-8 et encode les données sans échapper les accents ni les slashs.
1. `erreur()` annule toute transaction PDO en cours et renvoie `{"statusCode":400,"message":"…"}` par exemple, avec `code` si un code métier existe. `message` peut aussi être un tableau.
1. Le `catch(Throwable $e)` global journalise l'erreur côté serveur et renvoie `500` avec `Internal server error`, en passant aussi par `erreur()` et son rollback.

## Inscription : créer un compte étudiant

1. L'utilisateur ouvre `/inscription.html`, alias `signup`, puis saisit son nom, son e-mail et son mot de passe dans le formulaire dynamique `#auth`. Le bouton est `button[type=submit]`, également marqué `data-cy="login-submit"`.
1. `start()` appelle `login()` ; `const creating = page === 'signup'` active les champs de création. Le HTML impose nom de 2 à 150 caractères, e-mail valide et mot de passe d'au moins 8 caractères.
1. L'événement `submit` de `#auth` fait `preventDefault()`, puis `action()`. `formData(e.target)` transforme les champs du formulaire en objet.
1. L'appel est `api('/auth/register', {method:'POST', body:{name,email,password}})` ; les valeurs viennent réellement de `formData()`, pas d'une variable codée en dur.
1. Nginx transmet `/api/auth/register` à Apache ; `backend/index.php` inclut `backend/pages/inscription.php` sans exiger de jeton.
1. PHP applique `trim()` au nom, `strtolower(trim())` à l'e-mail, puis vérifie le nom entre 2 et 150 caractères, l'e-mail avec `FILTER_VALIDATE_EMAIL` et le mot de passe chaîne entre 8 et 200 caractères. Les erreurs sont regroupées dans un tableau et renvoyées avec `400`.
1. PHP exécute `SELECT id FROM users WHERE email = ?`. Si une ligne existe, il répond `409` : « Un compte existe déjà avec cette adresse e-mail. ».
1. PHP commence une transaction et insère dans `users` le nom, l'e-mail, le résultat de `password_hash($mot_de_passe, PASSWORD_BCRYPT)` et le rôle fixé à `student`. Un hachage n'est pas un mot de passe récupérable par déchiffrement.
1. Il récupère l'identifiant avec `lastInsertId()`, insère `wallets(user_id, credits)` avec 10 crédits, puis une opération `credit_transactions` de type `topup` et libellé « Crédits de bienvenue ».
1. Il insère `loyalty_accounts(user_id, points)` avec 0 point, puis appelle `commit()`. Pas de verrou `FOR UPDATE` explicite dans ce parcours.
1. Réponse `201` : `{"accessToken":"…","user":{"id":…,"name":"…","email":"…","role":"student"}}`. `creer_jeton()` signe le compte ; une exception inattendue donne `500` et annule une transaction encore ouverte.
1. Le JS appelle `storeToken(result.accessToken)`, puis change `location.href`. Il accepte `redirect` seulement s'il commence par `/` mais pas `//`, sinon ouvre `/installations.html`. Cette nouvelle page repasse par `/auth/me`.

## Connexion : obtenir un jeton

1. Sur `/connexion.html`, alias `login`, l'utilisateur complète les champs `name="email"` et `name="password"` du même `#auth`, puis clique le bouton de connexion.
1. `login()` utilise `creating === false` ; son gestionnaire de `submit` passe par `action()` et envoie `api('/auth/login', {method:'POST', body:{email,password}})` avec `formData()`.
1. Nginx transmet `/api/auth/login` ; `index.php` inclut `pages/connexion.php` avant l'appel à `utilisateur_connecte()`.
1. PHP normalise l'e-mail, vérifie son format puis vérifie que le mot de passe n'est pas vide. Le premier contrôle en échec donne `400` avec un tableau de message.
1. Il lit `users` avec `SELECT id, name, email, role, password_hash FROM users WHERE email = ?`. Il n'ouvre pas de transaction et ne verrouille pas de ligne.
1. Si aucun compte n'existe ou si `password_verify()` échoue, réponse `401` : « Identifiants incorrects. Vérifiez votre e-mail et votre mot de passe. ».
1. Sinon PHP retire `password_hash` du tableau, convertit `id` en entier, puis répond `200` avec `accessToken` et `user`.
1. `creer_jeton()` fabrique un JWT à trois parties : en-tête `HS256`, données utilisateur avec `iat` et `exp`, signature HMAC SHA-256 avec `JWT_SECRET`. `duree_jeton()` lit `JWT_EXPIRES_IN`, par défaut `8h`, et reconnaît `d`, `h`, `m` ou des secondes.
1. Le JS stocke le jeton puis applique la même redirection interne que lors de l'inscription. En cas d'erreur, `action()` affiche le message dans `#messages` et rend le bouton à nouveau utilisable.

## Déconnexion : supprimer le jeton local

1. `navigation()` insère le bouton `#logout` dans la barre du haut, ainsi que les liens adaptés au rôle et la navigation mobile.
1. Son gestionnaire `click` exécute exactement `storeToken(null); location.href='/connexion.html';`.
1. Il n'y a ni appel `api()`, ni route de déconnexion dans `index.php`, ni page PHP de déconnexion, ni modification SQL, ni réponse JSON.
1. Le navigateur revient au formulaire. Une page protégée ne trouve plus de jeton et redirige vers la connexion.
1. Le serveur ne révoque pas le JWT déjà émis : une copie de ce jeton resterait valable jusqu'à son expiration. Ce comportement décrit le code, pas une déconnexion avec liste de révocation.

## /auth/me et garde de rôle

1. L'utilisateur ouvre une page autre que `login` ou `signup`. `start()` cherche le jeton avec `getStoredToken()`.
1. Sans jeton, elle fait `location.replace('/connexion.html?redirect='+encodeURIComponent(location.pathname+location.search))` et arrête le démarrage de la vue.
1. Avec un jeton, elle appelle `api('/auth/me')`, donc `GET /api/auth/me` avec l'en-tête Bearer et sans corps.
1. Nginx transmet la requête ; `index.php` ouvre la connexion PDO puis appelle `utilisateur_connecte()` dans `fonctions.php`. Il n'inclut pas de page `pages/me.php` : cette route répond directement dans `index.php`.
1. `utilisateur_connecte()` exige le préfixe exact `Bearer ` et un contenu non vide. Sinon `401` : « Vous devez être connecté pour accéder à cette page. ».
1. Il exige trois morceaux séparés par des points, recalcule la signature avec `JWT_SECRET`, décode le contenu, compare avec `hash_equals()` et exige `exp > time()`. Un échec donne `401` avec le message de session expirée.
1. Il renvoie `id`, `name`, `email`, `role` pris dans le jeton, sans relire `users`. `/auth/me` répond `200` avec ces quatre champs. La connexion SQL est créée, mais aucune requête utilisateur n'est exécutée pour ce contrôle.
1. Un `401` dans `start()` supprime le jeton et redirige vers `/connexion.html`, cette fois sans conserver `redirect`. Une autre erreur affiche « Connexion au serveur » et le message, sans lancer la vue.
1. `navigation()` s'appuie sur `isStaff()`, vrai seulement pour `staff` et `admin`. Les étudiants voient installations, réservations, crédits ; le personnel voit installations, tableau de bord, disponibilités.
1. `start()` renvoie un étudiant qui demande `gestion` ou `tableau-de-bord` vers les installations. Elle renvoie aussi le personnel qui demande `portefeuille` ou `mes-reservations` vers les installations.
1. Côté PHP, `verifier_role(['student'])` ou `verifier_role(['staff','admin'])` constitue un contrôle distinct. Un rôle refusé donne `403` avec « Cette action est réservée aux étudiants. » ou « Cette action est réservée au personnel. ».
1. Les routes de modification et d'annulation n'appellent pas `verifier_role()` : elles limitent explicitement les étudiants à leurs propres réservations. Le rôle signé dans le jeton reste donc déterminant.

## Catalogue des installations et filtres

1. L'utilisateur clique le lien de navigation vers `/installations.html`, ou ouvre `/` ou `/index.html`. `start()` choisit `facilities()`.
1. `facilities()` charge en parallèle `allFacilities()` et `api('/facilities/sports')`. `allFacilities()` mémorise le résultat de `api('/facilities')` dans `facilitiesCache` pour le document courant.
1. Les appels sont `GET /api/facilities` et `GET /api/facilities/sports`, sans corps. Nginx puis `index.php` les envoient respectivement à `pages/installations.php` et `pages/sports.php`, après authentification.
1. `installations.php` lit `facilities`, trie par `name` et renvoie les champs `id`, `name`, `description`, `imageUrl`, `location`, `amenities`, `sport`, `capacity`, `creditCost`. Si l'API est appelée avec `?sport=…`, elle ajoute `WHERE sport = ?`.
1. `sports.php` exécute `SELECT DISTINCT sport FROM facilities ORDER BY sport` et construit un tableau de chaînes. Aucune transaction ni verrou explicite dans ces lectures.
1. Les deux réponses sont `200`, avec des tableaux éventuellement vides. Les erreurs communes sont `401` pour une session invalide et `500` pour un échec SQL.
1. Le JS crée `#sport`, `#search` et `#facilities-grid`. Sa fonction locale `render()` filtre les données déjà reçues : sport exact et recherche insensible à la casse dans nom, localisation et description.
1. Changer `#sport` déclenche `change`, taper dans `#search` déclenche `input`. Ces filtres n'envoient aucune nouvelle requête API, même si le serveur sait aussi filtrer par sport.
1. Le JS remplit la grille avec `.card[data-cy="facility-card"]`, sport, nom, localisation, capacité, tarif et liens « Détails » / « Planning ». Sans résultat, il affiche `.empty[data-cy="no-facility"]`.
1. `safeImage()` refuse les protocoles autres que HTTP/HTTPS et remplace huit photos Unsplash connues par des fichiers locaux sous `/assets/images/`. `escape()` protège les textes insérés dans le HTML.

## Détail d'une installation

1. Dans une carte du catalogue, le lien « Détails » est construit par `facilityLink(f.id)` et `href()` : `/installation.html?id=…`.
1. La table de `start()` appelle `detail()`, qui lit `params.get('id')` et lance `api('/facilities/'+encodeURIComponent(id))`, en `GET`, sans corps.
1. Nginx transmet `/api/facilities/3`, par exemple ; `index.php` reconnaît les chiffres dans l'URL, initialise `$id_installation`, puis inclut `pages/installation.php`.
1. PHP lit la ligne de `facilities` par identifiant. Sans résultat, réponse `404` : « Cette installation n'existe pas. ».
1. Il lit ensuite `opening_hours` avec `WHERE facility_id = ? ORDER BY weekday, start_time`. Il transforme chaque horaire en `id`, `weekday`, `startTime`, `endTime`, avec heures limitées à `HH:MM`.
1. Il ajoute `openingHours` à l'installation et répond `200`. Aucune transaction ni verrou ; `401` et `500` restent possibles. Un identifiant vide ou non numérique ne correspond pas à cette route et finit en `404` après authentification.
1. `detail()` remplit `#view` : nom, icône, éventuelle photo, description, sport, lieu, capacité, tarif, équipements, tableau produit par `hoursTable()` et lien `[data-cy="go-planning"]`.
1. `hoursTable()` parcourt les sept entrées de `WEEKDAY_LABELS`, réunit les ouvertures de chaque jour et écrit « Fermé » si aucune plage n'existe. Le lien de réservation ouvre `/planning.html?id=…`.

## Planning d'une installation

1. L'utilisateur clique « Planning » sur une carte ou `[data-cy="go-planning"]` dans le détail. `planning()` lit `id`, par défaut 1, puis charge d'abord `GET /facilities/{id}` pour connaître l'installation.
1. Elle initialise `day` avec `?date=` ou `todayInParis()`, et `weekly` avec `?view=week`. Elle construit `#date`, `#prev`, `#next`, `#today`, `#day-mode`, `#week-mode` et `#planning-content`.
1. La fonction locale `load()` appelle `api('/facilities/'+id+'/planning?date='+d)` pour le jour, ou pour les sept jours retournés par `weekDays(day)` en mode semaine. Ce sont des `GET` sans corps.
1. Nginx puis `index.php` dirigent chaque requête vers `pages/planning.php`, avec `$id_installation`. Le jeton est obligatoire, mais le personnel peut lire ce planning.
1. PHP vérifie d'abord `jour_valide($jour)` ; une date absente, mal formée ou inexistante donne `400`. Il lit ensuite `facilities` et répond `404` si l'installation manque.
1. `heure_paris()` calcule minuit à Paris, puis `date_paris(...)->modify('+1 day')` calcule le minuit suivant. Le nombre de demi-heures suit donc la durée réelle du jour, y compris au changement d'heure.
1. `ouvertures_du_jour()` lit `opening_hours` pour l'installation et le numéro de jour de semaine de Paris.
1. PHP lit les `closures` qui chevauchent la journée avec `start_at < fin_jour AND end_at > debut_jour`, puis les `reservations` confirmées sur la même intersection. Pas de transaction ni verrou dans cette consultation.
1. Pour chaque intervalle de 1 800 secondes, PHP part de `closed`, passe à `free` si l'intervalle tient dans une ouverture, remet `closed` en cas de fermeture, puis passe de `free` à `reserved` en cas de réservation. Enfin, un début passé impose `past`, prioritaire sur les autres états.
1. `se_chevauchent()` teste `debut1 < fin2 && debut2 < fin1`. Deux périodes qui se touchent seulement par leur extrémité ne sont donc pas en conflit.
1. Réponse `200` : `facilityId`, `date`, `timezone:'Europe/Paris'`, `slots:[{start,end,status}]` et `closures:[{start,end,reason}]`. Les dates viennent de `timestamp_vers_iso()`. Erreurs communes : `401`, `500`.
1. `load()` utilise un compteur `generation` / `seq` pour ignorer une réponse devenue ancienne après un autre changement de date.
1. En mode jour, seuls les créneaux `free` sont rendus ; les jours sans libre affichent un message. En mode semaine, tous les états sont visibles. Les fermetures ajoutent une bannière `[data-cy="closure-banner"]`.
1. Les boutons `.slot` portent `data-status`, `data-day-index` et `data-slot-index`. Ils sont désactivés si l'état n'est pas libre ou si `isStaff()` est vrai.
1. `#prev` et `#next` déplacent d'un jour ou sept jours, `#today` revient à aujourd'hui et `#date` choisit un jour. L'attribut `min` du champ date ne bloque pas le bouton précédent : le serveur peut afficher un jour passé avec des créneaux `past`.
1. Le clic sur un bouton libre appelle `bookingDialog(f, slots, index, load)`. La consultation n'est pas une garantie : les contrôles de réservation sont refaits côté PHP lors de la confirmation.

## Réserver et gagner des points de fidélité

1. L'étudiant clique une `.slot` libre. `bookingDialog()` ouvre une modale dans `#dialogs` avec le formulaire `#booking`, le menu `#duration` et le bouton `[data-cy="confirm-booking"]`.
1. `availableDurations(slots,index)` dans `utils/planning.js` propose 30, 60, 90 minutes, etc., jusqu'à 240 minutes, en s'arrêtant au premier créneau non libre. Le code parcourt les indices successifs ; il ne compare pas explicitement les heures entre deux entrées.
1. Le `submit` de `#booking` calcule `end` en ajoutant la durée choisie à `slot.start`, puis lance `api('/reservations',{method:'POST',body:{facilityId:Number(f.id),start:slot.start,end}})` dans `action()`.
1. Nginx transmet `/api/reservations` ; `index.php` authentifie et inclut `pages/reservation_ajouter.php`.
1. PHP exige `verifier_role(['student'])`, donc `403` pour le personnel. Il lit les dates avec `lire_date()`, exige `facilityId` entier strictement positif, puis des dates valides ; sinon `400`.
1. PHP ouvre une transaction et appelle `verifier_creneau($utilisateur['id'], $id_installation, $debut, $fin)` ; l'ordre exact des contrôles partagés est décrit juste après ce parcours.
1. Il lit `name, credit_cost` dans `facilities`. `$prix` vaut une seule fois `credit_cost` de l'installation : aucune multiplication par le nombre de demi-heures n'est effectuée.
1. Il lit `wallets.credits` avec `FOR UPDATE`. Sans portefeuille ou avec un solde inférieur au prix, il répond `404` « Crédits insuffisants… » et `erreur()` annule la transaction.
1. Il insère la réservation dans `reservations(user_id, facility_id, start_at, end_at)`, en UTC grâce à `timestamp_vers_sql()`, puis récupère son identifiant.
1. Il débite `wallets`, insère dans `credit_transactions` un montant négatif, `kind='booking'`, le libellé de réservation et `reservation_id`.
1. Il ajoute 5 à `loyalty_accounts.points` et insère `loyalty_events` avec 5 points, le libellé « Réservation effectuée » et le même identifiant de réservation.
1. Après `commit()`, il appelle `une_reservation($id_reservation)` : un `SELECT` sur `reservations` joint `users` et `facilities`, puis `reservation_en_tableau()` construit le résultat.
1. Réponse `201` avec `id`, `userId`, `userName`, `userEmail`, `facilityId`, `facilityName`, `start`, `end`, `status`, `cancelledAt`. Les erreurs de règles sont `400`, `404` ou `409`, celles d'authentification `401`, et une erreur inattendue `500`.
1. Le JS ignore le corps de succès, ferme la modale avec `closeModal()`, affiche « Réservation confirmée… », puis rappelle `load()` pour relire le planning. Les crédits et points seront relus à l'ouverture du portefeuille.

### Ordre réel de verifier_creneau dans fonctions.php

1. `SELECT id FROM users WHERE id = ? FOR UPDATE` verrouille l'étudiant propriétaire. Le code ne teste pas le résultat de cette première lecture.
1. `SELECT id FROM facilities WHERE id = ? FOR UPDATE` verrouille la salle et renvoie `404` si elle n'existe pas.
1. La fin doit dépasser le début : sinon `400`, code `INVALID_RANGE`.
1. Le début et la fin doivent être divisibles par 1 800 secondes : sinon `400`, code `NOT_ALIGNED`. Cela impose l'heure ou la demi-heure pleine dans les dates usuelles de Paris.
1. La durée doit être comprise entre 30 et 240 minutes : sinon `400`, code `INVALID_DURATION`.
1. Le début ne doit pas être antérieur à `time()` : sinon `400`, code `PAST`.
1. `ouvertures_du_jour()` lit `opening_hours` pour le jour parisien du début. La réservation entière doit tenir dans une seule plage ; sinon `400`, code `OUTSIDE_OPENING`. Deux ouvertures adjacentes ne sont pas fusionnées par cette fonction.
1. `SELECT id FROM closures WHERE facility_id = ? AND start_at < ? AND end_at > ?` recherche une fermeture en conflit ; sinon le parcours continue. Si une fermeture existe : `409`, code `CLOSED`.
1. Une lecture de `reservations` recherche une réservation confirmée de cette salle qui chevauche le créneau, avec `id != $id_a_ignorer`. Si elle existe : `409`, code `FACILITY_CONFLICT`.
1. Une seconde lecture de `reservations` recherche un chevauchement confirmé pour cet étudiant, toutes salles confondues, en ignorant le même identifiant. Si elle existe : `409`, code `USER_CONFLICT`.
1. Aucun changement métier n'est confirmé avant le `commit()` de l'appelant. Tout `erreur()` dans cette chaîne effectue un rollback avant la réponse JSON.

## Mes réservations : liste, historique et calendrier

1. L'étudiant clique « Mes réservations » vers `/mes-reservations.html`, ou ouvre l'alias `/reservations.html`. `start()` appelle `reservations()`.
1. Cette fonction crée `#reservation-kpis`, `#calendar`, `#past`, `#upcoming`, `#agenda-title` et le bouton `#show-all`. Sa fonction locale `load()` lance `api('/reservations/me')`, donc `GET`, sans corps.
1. Nginx puis `index.php` incluent `pages/mes_reservations.php`. La session est obligatoire ; cette page n'appelle pas explicitement `verifier_role(['student'])`, même si l'interface en interdit l'accès au personnel.
1. PHP utilise `$sql_reservation` : jointure de `reservations r`, `users u` et `facilities f`, limitée par `r.user_id = ?`, triée par `r.start_at`. Aucune transaction ni verrou.
1. Une réservation confirmée dont `end_at > time()` va dans `upcoming`, même si elle a déjà commencé. Les autres vont dans `past`, puis `array_reverse()` met l'historique du plus récent au plus ancien.
1. Réponse `200` : `{"upcoming":[…],"past":[…]}`, avec les objets de `reservation_en_tableau()`. Pas de données donne deux tableaux vides ; erreurs communes `401`, `500`.
1. `load()` réunit les deux listes dans `rows`, remplit `#past` via `reservationItems(data.past,false)`, et construit les indicateurs prochaine séance, nombre à venir et nombre historique.
1. `render()` transmet toutes les réservations confirmées à `renderCalendar()` et remplit l'agenda avec les confirmées dont `start >= maintenant`, éventuellement limitées au jour sélectionné.
1. Il existe donc une différence réelle : une réservation en cours compte encore dans le total `upcoming` reçu du serveur, mais n'apparaît plus dans l'agenda filtré sur son heure de début.
1. `reservationItems()` affiche installation, début, fin, durée et statut. Les boutons `[data-edit]` et `[data-cancel]` ne sont affichés que pour une réservation confirmée dont le début est futur.
1. `bindReservations(rows,load)` attache les clics à `editReservation()` et `cancelReservation()`. `#show-all` efface le filtre de jour ; `<summary>` ouvre l'historique sans API supplémentaire.

### Calendriers communs : utils/calendar.js et renderCalendar

1. `renderCalendar(target,rows,anchor,mode,handlers)` construit les boutons `[data-calendar-prev]`, `[data-calendar-next]`, `[data-calendar-today]` et `[data-calendar-mode]`.
1. En mode mois, `monthGrid(anchor)` produit toujours 42 cases, en partant du lundi qui précède ou correspond au premier du mois. `monthLabel()` fournit le titre français.
1. Chaque case `[data-calendar-day]` montre au plus trois événements et un compteur supplémentaire. Le clic, Entrée ou Espace appelle `handlers.select(day)`.
1. En mode semaine, `weekDays()` fournit lundi à dimanche et `weekLabel()` le titre. Les événements sont positionnés avec leur heure de Paris ; l'amplitude couvre au minimum 08:00 à 22:00 et s'étend si nécessaire.
1. `facilityColor(id)` associe une couleur stable parmi huit à l'installation. `utils/calendar.js` propose aussi `dayOf()`, `minutesOf()` et `hm()`, mais `app.js` ne les importe pas pour ses vues actuelles.
1. Pour l'étudiant, changer de mois ou de semaine redessine les données déjà chargées : aucune nouvelle lecture n'est nécessaire puisque `/reservations/me` a fourni tout son historique.
1. `utils/time.js` centralise `formatDateTime()`, `formatTime()`, `formatLongDate()` avec `Intl.DateTimeFormat` en `Europe/Paris`, `todayInParis()`, le décalage de jours `addDays()` et la conversion locale `parisToIso()`.
1. `parisToIso(day,hhmm)` part d'une date UTC approchée et retire le décalage calculé par `parisOffsetMinutes()`. Le code ne valide pas spécialement les heures inexistantes ou ambiguës du changement saisonnier.

## Modifier une réservation

1. Dans une liste, l'utilisateur clique `[data-edit="id"]`. `bindReservations()` retrouve l'objet dans `rows` et appelle `editReservation(r,reload)` ; ce parcours existe aussi dans les listes du personnel.
1. `editReservation()` charge `allFacilities()`, puis ouvre `#edit` avec `#edit-facility`, `#edit-day`, `#edit-slots`, `#edit-duration` et le bouton `#edit-save`, initialement désactivé.
1. Sa fonction locale `load()` lit `GET /facilities/{id}/planning?date={jour}`. Nginx, `index.php` et `pages/planning.php` suivent exactement le parcours planning déjà décrit.
1. Pour la salle d'origine, le JS traite comme `free` les cases `reserved` dont le début est dans la réservation en cours de modification. Cela permet de rechoisir ses propres demi-heures ; le serveur vérifiera ensuite la réalité.
1. Un clic sur `[data-edit-slot]` mémorise `picked`, ajoute la classe `picked`, remplit les durées avec `availableDurations()` et active `#edit-save`. Changer la salle ou le jour relance `load()` et efface la sélection.
1. Au `submit`, le JS calcule la nouvelle fin et lance `api('/reservations/'+r.id,{method:'PATCH',body:{facilityId:Number(...),start,end}})` via `action()`.
1. Nginx transmet ; `index.php` extrait `$id_reservation` et inclut `pages/reservation_modifier.php`. PHP valide d'abord les dates avec `lire_date()` ; sinon `400`.
1. PHP commence une transaction puis fait `SELECT * FROM reservations WHERE id = ? FOR UPDATE`. Absence : `404`. Étudiant qui n'est pas le propriétaire : `403`.
1. Statut `cancelled` : `409`. Début d'origine inférieur ou égal à maintenant : `409`, car seules les réservations non commencées sont modifiables.
1. `$id_installation` devient `facilityId` converti en entier si présent ; sinon PHP conserve la salle d'origine. Le frontend envoie toujours ce champ.
1. PHP appelle `verifier_creneau()` pour le propriétaire d'origine avec `$id_a_ignorer = $id_reservation` : mêmes verrous utilisateur/salle, durées, ouvertures et conflits, mais sans comparer la réservation à elle-même.
1. Il exécute seulement `UPDATE reservations SET facility_id = ?, start_at = ?, end_at = ? WHERE id = ?`, puis `commit()`.
1. Il ne recalcule pas de prix, ne débite ni ne rembourse le portefeuille, n'ajoute pas de points, ne réinitialise pas `notification_log`. Un changement de salle ne produit donc pas de régularisation financière.
1. Réponse `200` avec `une_reservation()` et ses champs habituels. Les contrôles partagés peuvent donner `400`, `404`, `409` ; s'ajoutent `401`, `403` et `500`.
1. Le JS ferme la modale, attend `reload()` pour recharger la liste, puis affiche « Réservation modifiée. ». `version` / `seq` évite qu'un ancien planning remplace une sélection plus récente.

## Annuler une réservation et rembourser

1. L'utilisateur clique `[data-cancel="id"]` ; `cancelReservation(r,reload)` ouvre une confirmation avec `#confirm-cancel` et un bouton `.close-modal` pour conserver la réservation.
1. Confirmer déclenche `api('/reservations/'+r.id,{method:'DELETE'})`, sans corps, dans `action()`.
1. Nginx puis `index.php` extraient l'identifiant et chargent `pages/reservation_annuler.php` après authentification.
1. PHP ouvre une transaction et lit `$sql_reservation . ' WHERE r.id = ? FOR UPDATE'` : réservation avec jointures `users` et `facilities`, protégée contre deux remboursements simultanés.
1. Réservation absente : `404`. Étudiant non propriétaire : `403`. Déjà annulée : `409`. `end_at <= maintenant` : `409`.
1. Le serveur teste la fin, pas le début. Il accepte donc l'annulation d'une réservation en cours, alors que le frontend n'affiche plus le bouton après le début.
1. PHP fait `UPDATE reservations SET status = 'cancelled', cancelled_at = UTC_TIMESTAMP() WHERE id = ?`. Il ne supprime pas la ligne de réservation.
1. Il lit `facilities.credit_cost` pour l'installation actuellement associée à la réservation. Il rembourse ce prix courant, sans rechercher le montant de l'opération `booking` initiale.
1. Il exécute `UPDATE wallets SET credits = credits + ? WHERE user_id = ?`, puis insère `credit_transactions` avec `kind='refund'`, le montant positif, le libellé « Annulation : … » et `reservation_id`.
1. Aucun point de fidélité n'est retiré. Après `commit()`, réponse `200` avec `une_reservation()` : `status='cancelled'` et `cancelledAt` renseigné. Une erreur inattendue renvoie `500` et annule la transaction encore ouverte.
1. Le JS ferme la confirmation, appelle `reload()` pour mettre à jour la liste, puis affiche « Réservation annulée. ». Le planning devient libre à la prochaine lecture puisque seules les réservations confirmées le bloquent.

## Portefeuille : solde, fidélité et historique

1. L'étudiant clique « Crédits » vers `/portefeuille.html`. Les alias `/wallet.html`, `/recharge.html` et `/abonnement.html` ouvrent la même vue, pas trois écrans spécialisés.
1. `wallet()` prépare la page, puis sa fonction `load()` appelle `api('/wallet')`, en `GET`, sans corps.
1. Nginx et `index.php` transmettent à `pages/portefeuille.php`, qui exige `verifier_role(['student'])` puis appelle `portefeuille($utilisateur['id'])` dans `fonctions.php`.
1. `portefeuille()` lit les crédits dans `wallets`, ou utilise 0 si aucune ligne n'existe, puis lit les points dans `loyalty_accounts`, ou utilise 0.
1. Le niveau est `Départ` avant 40 points, `Actif` entre 40 et 99, `Champion` à partir de 100. Aucun avantage tarifaire n'est appliqué par cette fonction.
1. PHP lit `subscriptions` pour l'utilisateur avec `ends_at > NOW()`, trie par expiration décroissante et garde une seule ligne. `activeSubscription` contient `plan` et `endsAt`, ou `null`.
1. Il lit les 12 dernières `credit_transactions`, triées par `created_at DESC, id DESC`, et transforme chaque ligne en `amount`, `kind`, `label`, `createdAt`.
1. Réponse `200` avec `credits`, `points`, `loyaltyLevel`, `activeSubscription`, `plans`, `history`. Pas de transaction ni de verrou explicite. Erreurs `401`, `403` ou `500`.
1. La fonction locale `render(w)` affiche le solde, les boutons `[data-topup]`, les points, le niveau, l'abonnement en cours, les plans et les opérations positives/négatives.
1. Tout est fictif : aucune carte bancaire, passerelle de paiement ni appel externe n'intervient dans le portefeuille.

## Recharger des crédits fictifs

1. Dans `wallet()`, l'utilisateur clique un bouton `[data-topup="5"]`, `[data-topup="10"]` ou `[data-topup="20"]`.
1. Le gestionnaire de clic passe par `action()` et lance `api('/wallet/topup',{method:'POST',body:{credits:Number(b.dataset.topup)}})`.
1. Nginx, puis `index.php`, chargent `pages/recharger.php`. PHP exige le rôle étudiant, puis exige un entier JSON entre 5 et 100 inclus.
1. Une valeur incorrecte donne `400`, avec les deux messages anglais `credits must not be less than 5` et `credits must not be greater than 100`, même si un seul côté de l'intervalle est en cause.
1. PHP ouvre une transaction, exécute `UPDATE wallets SET credits = credits + ? WHERE user_id = ?`, puis insère `credit_transactions` avec `kind='topup'` et « Recharge fictive ».
1. Il n'y a pas de `SELECT ... FOR UPDATE` explicite ici ; l'addition est faite directement dans l'`UPDATE`. Le code ne crée pas un portefeuille manquant et ne vérifie pas le nombre de lignes mises à jour.
1. Après `commit()`, PHP répond `201` avec `portefeuille()` complet et actualisé. Erreurs communes : `401`, `403`, `500`.
1. Le JS transmet directement la réponse à `render()`, ce qui reconstruit le solde, l'historique et leurs gestionnaires de clic, puis affiche le nombre de crédits ajoutés dans `#messages`.

## Souscrire un abonnement de 30 jours

1. Dans les cartes de `wallet()`, l'étudiant clique `[data-subscribe="essentiel"]`, `liberte` ou `illimite`. Le JS retrouve le plan dans `w.plans`.
1. Une modale affiche prix et description. Le clic sur `#confirm-subscription` lance `api('/wallet/subscribe',{method:'POST',body:{planCode:p.code}})` via `action()`.
1. Nginx puis `index.php` incluent `pages/abonnement.php`. PHP exige le rôle étudiant, puis vérifie que le code existe dans `$abonnements` ; sinon `400`, avec un message anglais listant les trois codes.
1. Les valeurs réelles dans `fonctions.php` sont : Essentiel coûte 12 et inclut 8 crédits ; Liberté coûte 26 et inclut 20 ; Illimité coûte 45 et inclut 40. Le nom « Illimité » ne signifie pas réservations sans limite dans le code.
1. PHP ouvre une transaction puis lit `wallets.credits` avec `FOR UPDATE`. Sans portefeuille ou solde inférieur au prix brut du plan, il répond `404` « Crédits insuffisants… » et annule l'opération.
1. Il débite d'abord le prix dans `wallets`, puis insère une `credit_transactions` négative de type `subscription`, libellée avec le nom du plan et « (30 jours) ».
1. Il insère `subscriptions(user_id, plan_code, ends_at)` avec `DATE_ADD(NOW(), INTERVAL 30 DAY)`. Il ne vérifie pas s'il existe déjà un abonnement et ne prolonge pas l'ancien.
1. Il ajoute ensuite les crédits inclus à `wallets` et journalise une deuxième opération positive, `kind='topup'`, libellée « Crédits inclus — … ».
1. Après `commit()`, réponse `201` avec le portefeuille actualisé. Le solde net baisse de 4, 6 ou 5 crédits selon le plan, mais il fallait disposer du prix entier au moment de la vérification.
1. Le JS ferme la modale, appelle `render(updated)` puis affiche « Abonnement activé pour 30 jours. ». Les erreurs `401`, `403`, `400`, `404` ou `500` sont affichées dans la modale par `action()`.
1. L'abonnement actif est affiché dans le portefeuille ; la création d'une réservation ne consulte pas `subscriptions` et ne change pas ses contrôles ou son prix en fonction du plan.

## Espace personnel : accéder aux outils du personnel

1. Un compte `staff` ou `admin` voit les liens « Tableau de bord » et « Disponibilités ». Le lien `/personnel.html` est un alias de `gestion`, pas le tableau de bord statistique.
1. `/gestion.html` appelle `staff()` ; `/tableau-de-bord.html` appelle `dashboard()`. Les anciens noms `/staff.html`, `/schedules.html`, `/closures.html` ouvrent tous `staff()` ; `/dashboard.html` et `/stats.html` ouvrent `dashboard()`.
1. `staff()` charge `allFacilities()`, choisit `?id=` ou la première salle, puis construit `#staff-facility` et `#staff-details`. Sans salle, elle affiche « Aucune installation. ».
1. Sa fonction `load()` lit en parallèle `GET /facilities/{id}`, `GET /facilities/{id}/closures` et `GET /reservations`. Les pages PHP correspondantes sont `installation.php`, `fermetures.php` et `reservations.php` via Nginx et `index.php`.
1. Le JS ignore une réponse obsolète grâce à `loadVersion`, filtre les réservations par `facilityId` et affiche horaires, fermetures et réservations à venir. `bindReservations()` permet au personnel de modifier ou annuler les réservations affichées.
1. Changer `#staff-facility` relance ces lectures. Les contrôles de rôle serveur restent nécessaires : masquer ou rediriger la page ne suffit pas à autoriser une opération API.

## Personnel : liste globale des réservations

1. Ouvrir les disponibilités appelle `staff().load()` ; ouvrir le tableau de bord appelle `dashboard().loadRows()`. Les deux utilisent la route `GET /reservations` mais avec des paramètres différents.
1. Dans `staff()`, l'appel est `api('/reservations')`. Dans `dashboard()`, il est `api('/reservations?from='+premierJour+'&to='+dernierJour)` ; le mois couvre les 42 cases de `monthGrid()`, la semaine couvre `weekDays()`.
1. Nginx transmet et `index.php` charge `pages/reservations.php`. Première instruction métier : `verifier_role(['staff','admin'])`, donc `403` pour un étudiant.
1. PHP lit les paramètres facultatifs `date`, `from`, `to`, puis valide chaque date non nulle avec `jour_valide()`. Une date incorrecte donne `400`.
1. Si `date` existe, elle prime. Sinon une période n'est utilisée que si `from` et `to` sont tous deux présents. PHP calcule le début à minuit Paris et la fin au lendemain du dernier jour, donc le dernier jour demandé est inclus.
1. Une fin non postérieure au début donne `400`. Une durée de plus de `62 * 86400` secondes donne `400`. Avec seulement l'une des deux bornes, le code utilise le parcours sans période après validation de cette borne.
1. Pour un jour ou une période, PHP lit `$sql_reservation` avec `r.start_at < fin AND r.end_at > debut ORDER BY r.start_at`, sans filtrer le statut : confirmées et annulées sont renvoyées.
1. Sans période, il filtre `r.status='confirmed' AND r.end_at > maintenant`, trie par début et limite à 500. Il ne s'agit pas de toutes les réservations historiques.
1. Réponse `200` : tableau de `reservation_en_tableau()`, avec noms et e-mails des étudiants. Pas de transaction ni verrou. Erreurs communes `401`, `403`, `500`, plus les `400` de dates.
1. `staff()` filtre ensuite la salle dans le navigateur. `dashboard()` applique les champs `#reservation-search`, `#facility-filter`, `#status-filter` dans sa fonction locale `filtered()`, sans nouvelle API.
1. `dashboard().render()` remplit le calendrier et `#dashboard-reservations`, avec éventuellement un filtre sur le jour sélectionné ; `#all-days` revient à tous les jours chargés.
1. Les réservations futures confirmées montrent `[data-edit]` et `[data-cancel]`. Leurs appels PATCH/DELETE et leurs contrôles sont ceux des sections de modification et d'annulation.

### Export CSV du personnel

1. Dans `dashboard()`, le personnel clique `#export`. Le gestionnaire prend `filtered()` et applique aussi le jour sélectionné s'il existe.
1. Aucun `api()` supplémentaire, aucune route PHP ni requête SQL : l'export porte seulement sur les réservations déjà chargées pour le mois ou la semaine affichés.
1. Le JS produit les colonnes `id`, `etudiant`, `email`, `installation`, `debut`, `fin`, `statut`, séparées par `;`, entoure les valeurs de guillemets et double les guillemets internes.
1. Il préfixe d'une apostrophe les cellules commençant par `=`, `+`, `@` ou `-`, puis ajoute un BOM UTF-8. Il crée un `Blob`, une URL temporaire et un lien de téléchargement `crous-fit-reservations.csv`, puis révoque l'URL.
1. Il n'y a donc pas de statut HTTP ou de réponse JSON propre à l'export : c'est un téléchargement fabriqué localement dans le navigateur.

## Personnel : statistiques du tableau de bord

1. Ouvrir `/tableau-de-bord.html` appelle `dashboard()`. Le menu `#stats-period` propose 7, 30 ou 90 jours, avec 30 sélectionné au départ.
1. `loadStats()` appelle `api('/reservations/stats?days='+period)`, en `GET`, sans corps. Changer la période rappelle seulement cette fonction.
1. Nginx puis `index.php` chargent `pages/statistiques.php`. PHP commence par `verifier_role(['staff','admin'])`, puis accepte `days` composé de chiffres, de 1 à 180 inclus ; sinon `400` avec deux messages anglais.
1. PHP utilise `$sql_reservation` pour lire les réservations qui chevauchent l'intervalle allant de maintenant moins `days * 86400` à maintenant plus cette durée. « 30 jours » désigne donc une fenêtre d'environ 60 jours autour de maintenant, pas seulement les 30 jours passés.
1. Il initialise les compteurs totaux, les groupes par salle et étudiant, les 24 heures et les 7 jours. Aucune transaction ni verrou, aucune agrégation SQL `GROUP BY` : les calculs se font en PHP après la lecture.
1. Chaque ligne augmente le total brut et crée si nécessaire son groupe salle. Une ligne non confirmée augmente les annulations globales et de sa salle, puis est ignorée pour les autres indicateurs.
1. Chaque confirmée ajoute sa durée entière en heures, une réservation à sa salle et à son étudiant, puis une unité à l'heure et au jour de début, calculés à Paris. La durée n'est pas découpée aux limites de la fenêtre.
1. Si la fin dépasse maintenant, elle augmente `upcoming`, y compris si elle est en cours. `activeStudents` compte les étudiants ayant au moins une confirmée dans la fenêtre.
1. PHP trie salles et étudiants par nombre d'heures décroissant ; il conserve huit étudiants. Le graphique des heures inclut toujours 07:00 à 22:00 et ajoute les autres heures ayant des débuts de réservation.
1. Réponse `200` : `periodDays`, `totals`, `byFacility`, `topStudents`, `byHour`, `byWeekday`. `totals` contient `reservations` confirmées, `cancelled`, `cancellationRate` sur toutes les lignes, `hours`, `upcoming`, `activeStudents`, `averageMinutes`.
1. Le JS remplit `#stats` avec six indicateurs et les graphiques de `barChart()` / `verticalChart()`. Le taux est arrondi en pourcentage ; la durée moyenne est arrondie en minutes.
1. Le graphique « Étudiants les plus actifs » affiche le nombre de réservations, mais la sélection et l'ordre du top huit viennent du tri serveur par heures. Les filtres de la liste des réservations ne filtrent pas ces statistiques.
1. Erreurs possibles : `400` sur `days`, `401`, `403`, `500`. Les lectures initiales remontent à `start()` ; un changement de période utilise `.catch(fail)`.

## Personnel : ajouter un horaire hebdomadaire

1. Dans `staff()`, choisir une salle avec `#staff-facility`, puis remplir `#opening-form` : `weekday`, `startTime`, `endTime`, et cliquer « Ajouter l'horaire ».
1. Le gestionnaire `submit` appelle `formData()`, compare les heures et affiche une erreur locale si `endTime <= startTime`, sans appel réseau.
1. Sinon `action()` lance `api('/facilities/'+id+'/opening-hours',{method:'POST',body:{...d,weekday:Number(d.weekday)}})`. Le corps contient par exemple `{"weekday":1,"startTime":"08:00","endTime":"12:00"}`.
1. Nginx puis `index.php` extraient `$id_installation` et incluent `pages/horaire_ajouter.php`. PHP exige staff/admin, puis un entier `weekday` de 1 à 7, des heures au format strict `HH:MM` entre 00:00 et 23:59, et une fin après le début. Sinon `400`.
1. PHP ouvre une transaction puis appelle `verrouiller_installation()` : `SELECT id FROM facilities WHERE id = ? FOR UPDATE`. Sans salle : `404`.
1. `horaires_installation()` lit `opening_hours` trié par jour et début. Une nouvelle plage qui chevauche une plage du même jour donne `409`. Deux plages jointives sont autorisées.
1. PHP ajoute la plage à la liste en mémoire et appelle `verifier_reservations_dans_horaires()`. Celle-ci lit les réservations confirmées de la salle dont la fin est future ; chaque réservation entière doit tenir dans une seule plage du jour correspondant, sinon `409` avec un exemple de date.
1. Il insère ensuite `opening_hours(facility_id,weekday,start_time,end_time)`, récupère l'identifiant puis valide la transaction.
1. Réponse `201` : `{"id":…,"weekday":1,"startTime":"08:00","endTime":"12:00"}`. Erreurs communes `401`, `403`, `500` ; tout refus en transaction est annulé par `erreur()`.
1. Le JS ignore l'objet de succès, attend `staff().load()` pour relire détail, fermetures et réservations, puis affiche « Horaire ajouté. ». Le planning utilisera ce nouvel horaire lors de sa prochaine lecture.

## Personnel : supprimer un horaire

1. Dans la liste des horaires de `staff()`, cliquer `[data-remove-hour="id"]`. Il n'y a pas de modale de confirmation pour ce bouton.
1. Son gestionnaire utilise `action()` et `api('/facilities/'+id+'/opening-hours/'+b.dataset.removeHour,{method:'DELETE'})`, sans corps.
1. Nginx puis `index.php` fournissent `$id_installation` et `$id_horaire` à `pages/horaire_supprimer.php`. PHP exige staff/admin.
1. PHP commence une transaction, verrouille l'installation avec `verrouiller_installation()` (`404` si absente), puis lit ses horaires avec `horaires_installation()`.
1. Il construit `$horaires_restants` en retirant l'horaire ciblé. S'il ne trouve pas cet horaire dans cette salle : `404`.
1. `verifier_reservations_dans_horaires()` vérifie les réservations confirmées dont la fin est future contre les horaires restants. Si l'une devient impossible : `409`, sans suppression.
1. PHP exécute `DELETE FROM opening_hours WHERE id = ? AND facility_id = ?`, puis `commit()` et répond `200` avec `{"deleted":true}`. Erreurs communes `401`, `403`, `500`.
1. Le JS recharge `staff().load()` puis affiche « Horaire supprimé. ». Il n'existe pas de route de modification d'horaire : l'interface propose ajout et suppression seulement.

## Personnel : consulter les fermetures exceptionnelles

1. Ouvrir ou changer de salle dans `staff()` appelle `api('/facilities/'+id+'/closures')`, un `GET` sans corps, en parallèle du détail et des réservations.
1. Nginx puis `index.php` chargent `pages/fermetures.php`. PHP exige staff/admin.
1. Il exécute `SELECT id, start_at, end_at, reason FROM closures WHERE facility_id = ? AND end_at > ? ORDER BY start_at` avec maintenant en UTC. Aucune transaction ni verrou.
1. Réponse `200` : tableau de `id`, `start`, `end`, `reason`, dates converties à Paris. Cette route ne vérifie pas séparément que la salle existe : sans fermeture correspondante, elle peut renvoyer `[]` même pour une salle absente.
1. `staff().load()` affiche la liste dans `#staff-details`, les motifs et boutons `[data-remove-closure]`, ou « Aucune fermeture à venir. ». Erreurs communes `401`, `403`, `500`.
1. L'étudiant ne lit pas cette route réservée au personnel : il reçoit les fermetures du jour directement dans la réponse du planning.

## Personnel : créer une fermeture exceptionnelle

1. Dans `#closure-form`, le personnel remplit `startDay`, `startTime`, `endDay`, `endTime`, `reason`, puis clique « Enregistrer la fermeture ».
1. Le gestionnaire de `staff()` appelle `parisToIso()` pour convertir les deux saisies de Paris en instants UTC. Une fin non postérieure au début donne une erreur locale et aucun appel API.
1. Il appelle ensuite `api('/facilities/'+id+'/closures',{method:'POST',body:{start,end,reason:d.reason}})` dans `action()`.
1. Nginx puis `index.php` extraient l'installation et chargent `pages/fermeture_ajouter.php`. PHP exige staff/admin, lit les dates avec `lire_date()` et retire les espaces du motif s'il s'agit d'une chaîne.
1. PHP vérifie, dans cet ordre : dates valides, motif non vide de 255 caractères maximum, fin après début, fin future. Chaque échec donne `400` ; un début passé est autorisé si la fin est future.
1. PHP ouvre une transaction puis `verrouiller_installation()` verrouille la salle ou répond `404`.
1. Il lit les `reservations` confirmées de cette salle avec `start_at < fin` et `end_at > max(debut, maintenant)`, triées par début. Une ou plusieurs lignes donnent `409` avec le nombre de réservations et un exemple de date ; elles ne sont pas annulées automatiquement.
1. Sans conflit, PHP insère `closures(facility_id,start_at,end_at,reason)` en UTC, récupère l'identifiant et fait `commit()`. Le code ne recherche pas de chevauchement avec d'autres fermetures : plusieurs fermetures peuvent se superposer.
1. Réponse `201` avec `id`, `start`, `end`, `reason`, dates à Paris. Erreurs communes `401`, `403`, `500` et rollback sur tout refus en transaction.
1. Le JS recharge `staff().load()` puis affiche « Fermeture enregistrée. ». Le prochain planning fera passer les demi-heures concernées à `closed`, sauf les instants déjà passés qui restent `past`.

## Personnel : supprimer une fermeture

1. Cliquer `[data-remove-closure="id"]` ouvre une modale via le gestionnaire de `staff()`. Le bouton final est `#confirm-remove-closure`.
1. Confirmer appelle `api('/facilities/'+id+'/closures/'+b.dataset.removeClosure,{method:'DELETE'})` dans `action()`, sans corps.
1. Nginx puis `index.php` transmettent `$id_installation` et `$id_fermeture` à `pages/fermeture_supprimer.php`. PHP exige staff/admin.
1. Il fait `DELETE FROM closures WHERE id = ? AND facility_id = ?` ; pas de transaction explicite, pas de verrou explicite ni de contrôle de réservation à cette étape.
1. Si `rowCount()` vaut 0, réponse `404` « Cette fermeture n'existe pas. ». Sinon réponse `200` `{"deleted":true}`. Erreurs communes `401`, `403`, `500`.
1. Le JS ferme la modale, recharge les données de `staff()` et affiche « Fermeture supprimée. ». La période redevient réservable selon les horaires habituels et les réservations déjà présentes.

## Rappels e-mail : un worker, pas un bouton

1. L'utilisateur n'active pas de contrôle HTML et aucune fonction de `app.js` n'envoie le rappel. `backend/rappels.php` est un programme PHP CLI séparé ; il répond `404` si exécuté hors CLI.
1. Il n'y a ni `api()`, ni route `index.php`, ni page `pages/*.php` pour lancer un rappel. Le worker accède directement à SQL et au serveur SMTP ; Nginx n'intervient pas.
1. Le worker charge `migrate.php` avec `require_once` pour réutiliser ses fonctions de connexion et de verrou, sans lancer les migrations car `migrate.php` vérifie s'il est le script directement exécuté.
1. Les rappels sont activés si `MAIL_TRANSPORT=mail` ou si `SMTP_HOST` est non vide. Sinon un message indique qu'ils sont désactivés. Le mode `--once` effectue un seul passage ; sinon la boucle repasse environ toutes les 60 secondes.
1. `verifier_rappels()` ouvre une connexion via `connexion_worker()` puis demande `verrou_worker($bdd,'reminders')`. Cette fonction fait `SELECT GET_LOCK(?,0)` avec un nom lié à la base. Si un autre worker détient le verrou, ce passage ne fait rien.
1. Le verrou est un verrou nommé MySQL, pas un `FOR UPDATE` sur réservation et pas une transaction qui englobe l'envoi du message.
1. Le `SELECT` joint `reservations`, `users`, `facilities`, puis fait un `LEFT JOIN notification_log` limité au type `one-hour-reminder`. Il garde les réservations confirmées dont le début est supérieur ou égal à maintenant +59 minutes et strictement inférieur à maintenant +61 minutes, sans notification déjà journalisée.
1. Pour chaque résultat, `envoyer_rappel($row)` vérifie l'e-mail destinataire, l'expéditeur `MAIL_FROM` et l'absence de retours à la ligne dans les adresses. L'expéditeur par défaut est `Crous-Fit <no-reply@crous-fit.local>`.
1. Il convertit `start_at` UTC vers Paris, construit l'objet « Dans 1 h : installation », le corps avec nom, salle, date et lieu, et encode le texte en base64 UTF-8.
1. Le texte est principalement français, mais `format('l j F')` produit les noms anglais de jour et de mois. Le commentaire de source ne change pas ce résultat.
1. Avec `MAIL_TRANSPORT=mail`, PHP appelle `mail()`. Sinon il valide `SMTP_HOST`, ouvre un socket SMTP avec délai de 30 secondes et vérification des certificats ; le port 465 utilise TLS dès la connexion.
1. Sur les autres ports, il demande `EHLO`, active `STARTTLS` si annoncé puis refait `EHLO`. Sans TLS, il refuse l'envoi sauf si `SMTP_ALLOW_INSECURE=true`.
1. Si `SMTP_USER` existe, il envoie `AUTH LOGIN`, l'utilisateur et `SMTP_PASSWORD` en base64. `commande_smtp()` écrit chaque commande et `reponse_smtp()` vérifie les codes du serveur, y compris les réponses multilignes.
1. Il envoie `MAIL FROM`, `RCPT TO`, `DATA`, le message, puis attend le code d'acceptation `250`. Un échec de `QUIT` après acceptation ne déclenche pas de renvoi.
1. Après succès, `verifier_rappels()` écrit `INSERT IGNORE INTO notification_log(reservation_id,kind) VALUES (?, 'one-hour-reminder')`. Il ne journalise pas un envoi refusé, ce qui permet une nouvelle tentative tant que la réservation reste dans la fenêtre.
1. Chaque exception d'envoi est journalisée sur STDERR avec l'identifiant de réservation et un diagnostic réduit par `erreur_worker()`. Le verrou est libéré dans `finally` avec `SELECT RELEASE_LOCK(?)`.
1. Une interruption entre l'acceptation du mail et l'`INSERT` peut produire un doublon au passage suivant. Une réservation modifiée après un rappel reste associée à son ancienne ligne de notification et n'obtient pas automatiquement un nouveau rappel.
1. Aucun JSON ni statut HTTP n'est renvoyé au navigateur ; aucune page n'est mise à jour. Le destinataire reçoit le message si le transport réussit. Les signaux SIGTERM/SIGINT demandent un arrêt propre de la boucle lorsque `pcntl` est disponible.

## Santé de l'API : /api/health

1. Un outil de supervision, Docker ou une personne demande `GET /api/health`. Il n'existe ni bouton dans `app.js` ni appel automatique `api('/health')` dans les vues.
1. Nginx transmet la requête à Apache ; `index.php` appelle d'abord `compter_requete()` puis inclut `pages/sante.php` avant les routes d'authentification. Aucun jeton n'est nécessaire.
1. `sante.php` lit `lire_compteur()`, puis essaie de charger `config_bdd.php` et d'exécuter `SELECT 1`. Pas de transaction ni verrou SQL.
1. Si la requête SQL fonctionne, `$base_ok=true` ; une `Exception` donne `$base_ok=false`.
1. Réponse HTTP toujours `200` dans ce parcours : `{"status":"ok","database":"up","uptime":…}` ou `{"status":"degraded","database":"down","uptime":…}`. `uptime` est le temps depuis `demarrage` du compteur, pas une lecture directe de l'heure de démarrage d'Apache.
1. Le healthcheck de `backend/Dockerfile` lit cette réponse et retourne un code de processus non nul si `database` n'est pas `up`. C'est cette vérification du corps, et non un HTTP `503`, qui signale la dégradation à Docker.
1. Aucune mise à jour d'interface par `app.js`. Si le fichier compteur n'existe pas encore, `lire_compteur()` initialise `demarrage` à l'instant courant, et le premier `uptime` peut être proche de zéro.

## Métriques HTTP : /api/metrics et /metrics

1. Prometheus ou une personne demande `GET /api/metrics` ; l'URL frontend `/metrics` est aussi transmise par la règle Nginx dédiée. Pas de contrôle HTML et pas de fonction JS de métriques.
1. Nginx → Apache → `backend/index.php` → `pages/metrics.php`. Le test de chemin est avant le `try`, la connexion PDO et `utilisateur_connecte()` ; aucun jeton ni base disponible n'est nécessaire pour lire le compteur fichier.
1. `compter_requete($methode,$adresse)` dans `compteur.php` note `microtime(true)`, remplace les segments numériques par `/:id`, nettoie route et méthode, puis enregistre une fonction de fin de script avec `register_shutdown_function()`.
1. À la fin de chaque requête, cette fonction calcule la durée, récupère le statut HTTP et ouvre `/tmp/crousfit-compteur.json` en `c+`. `flock(LOCK_EX)` protège l'ensemble lecture, incrément et réécriture du JSON.
1. La clé interne est `methode|route|statut`. Le code incrémente `nombre`, additionne la durée dans `total` et incrémente tous les paliers supérieurs ou égaux à cette durée : 0,02 ; 0,05 ; 0,1 ; 0,25 ; 0,5 ; 1 ; 2,5 ; 5 secondes.
1. `lire_compteur()` prend un verrou partagé `LOCK_SH` pendant la lecture. Si le fichier manque ou n'a pas un JSON tableau lisible, elle renvoie un compteur neuf avec `demarrage=time()` et aucune requête.
1. `metrics.php` produit du texte avec `Content-Type: text/plain; version=0.0.4`, pas du JSON. Le succès normal est HTTP `200` et le script termine avec `exit`.
1. Le texte contient `http_requests_total`, les séries `http_request_duration_seconds_bucket` avec borne `le`, `+Inf`, `http_request_duration_seconds_count`, `http_request_duration_seconds_sum`, puis `process_start_time_seconds`.
1. Les séries portent les étiquettes `method`, `route`, `status`. Les durées des paliers sont cumulatives. Les paramètres de requête ne sont pas dans la route comptée, car `index.php` n'a conservé que le chemin.
1. La requête de lecture des métriques est elle-même comptée à sa fin ; elle n'apparaît donc dans le texte qu'à une collecte ultérieure. Les chemins `/api/metrics` et `/metrics` restent deux routes de compteur différentes.
1. Aucun SQL, aucune transaction SQL et aucune mise à jour de la page JS. Les erreurs de cette page, incluse avant le `try`, ne bénéficient pas toutes du traitement JSON global de `index.php`.
1. Le stockage est un fichier temporaire local : la perte de `/tmp/crousfit-compteur.json` réinitialise l'historique et son `demarrage`. Les métriques ne sont pas persistées dans les tables métier.

## Écarts et détails importants constatés dans les sources

- Le README décrit `planning.html` comme une grille hebdomadaire : le code ouvre une vue jour par défaut ; `?view=week` ou `#week-mode` active la semaine.
- Le README associe largement `personnel.html` aux réservations, statistiques, horaires et fermetures. Le code fait de `personnel` un alias de `gestion` : horaires, fermetures et liste de la salle ; les statistiques et l'export sont dans `tableau-de-bord.html`.
- Le README dit que les rappels sont désactivés sans `SMTP_HOST`. Le code prévoit une exception : ils sont aussi activés par `MAIL_TRANSPORT=mail`, même sans serveur SMTP explicite.
- Le formulaire de réservation annonce un tarif par créneau de 30 minutes. `reservation_ajouter.php` débite pourtant une seule fois `credit_cost` pour toute la réservation, qu'elle dure 30 minutes ou 4 heures.
- Modifier une réservation ne régularise pas le prix, même en changeant d'installation. Annuler rembourse le prix courant de l'installation actuelle, pas nécessairement le débit d'origine.
- Le bouton d'annulation disparaît dès le début, mais le backend autorise l'annulation jusqu'à la fin. Les listes serveur et agenda frontend ne classent pas exactement de la même façon les séances en cours.
- Les périodes statistiques sont symétriques autour de maintenant ; le choix « 30 jours » n'est pas une période de 30 jours passés. Les graphiques ne sont pas filtrés par les filtres locaux de la liste.
- Le plan « Illimité » attribue 40 crédits ; aucune exemption tarifaire ou réservation illimitée n'est appliquée. Les souscriptions répétées créent des lignes distinctes et ne prolongent pas la précédente.
- `/auth/me` valide et relit le JWT, pas le compte en base. La déconnexion supprime uniquement le jeton local. Un `401` sur une action en cours n'est pas automatiquement transformé en redirection par `api.js`.
- Le commentaire de `storeToken()` promet une validité dans l'onglet si le stockage échoue, mais aucun stockage mémoire de secours n'existe. Le commentaire de `api()` annonce une propagation de sérialisation, alors que son bloc `try` la transforme aussi en erreur de réseau.
- `utils/calendar.js` évoque encore Vue dans son commentaire d'en-tête ; les vues actuelles utilisent le DOM natif dans `app.js`, sans Vue.
- Les rappels ont un corps français mais des noms de jour et de mois anglais via `format('l j F')`. Leur journal empêche le renvoi habituel, pas le doublon possible entre envoi et journalisation.
- `/health` peut répondre `200` tout en annonçant `database='down'`. Les métriques sont du texte public et leur compteur est dans `/tmp`, pas dans MySQL.

## Périmètre de cette documentation

- Sources lues : les 24 fichiers `frontend/*.html`, `frontend/app.js`, `frontend/api.js`, `frontend/utils/planning.js`, `frontend/utils/calendar.js`, `frontend/utils/time.js`, `backend/index.php`, `backend/fonctions.php`, toutes les pages de `backend/pages/`, `backend/rappels.php`, `backend/compteur.php` et `docker/nginx.conf`.
- Compléments vérifiés pour suivre réellement les inclusions : `docker/apache.conf`, `backend/Dockerfile`, `backend/config_bdd.php`, `backend/migrate.php` et `README.md`.
- Cette documentation est issue d'une lecture statique du code. Elle ne prétend pas qu'une stack Docker, un paiement ou un envoi e-mail ont été exécutés pour cette rédaction. Aucun fichier de code n'a été modifié.
