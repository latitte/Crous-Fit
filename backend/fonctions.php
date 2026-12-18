<?php
// ------------------------------------------------------------
// Petites fonctions utilisées par toutes les pages de l'API
// ------------------------------------------------------------

date_default_timezone_set('UTC');

// Requête SQL qui récupère une réservation avec le nom de l'étudiant et de la salle
$sql_reservation = "SELECT r.id, r.user_id, u.name AS user_name, u.email AS user_email,
                           r.facility_id, f.name AS facility_name,
                           r.start_at, r.end_at, r.status, r.cancelled_at
                    FROM reservations r
                    JOIN users u ON u.id = r.user_id
                    JOIN facilities f ON f.id = r.facility_id";


/* ========== RÉPONSES JSON ========== */

// Envoie une réponse JSON au navigateur puis arrête le script
function reponse($code_http, $donnees){
    http_response_code($code_http);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Envoie une erreur. Exemple : erreur(404, "Cette installation n'existe pas.");
function erreur($code_http, $message, $code_metier = null){
    global $bdd;
    // Si une transaction est en cours, on annule tout ce qu'elle a fait
    if(isset($bdd) && $bdd->inTransaction()){
        $bdd->rollBack();
    }
    $resultat = ['statusCode' => $code_http, 'message' => $message];
    if($code_metier != null){
        $resultat['code'] = $code_metier;   // ex : FACILITY_CONFLICT, lu par le front
    }
    reponse($code_http, $resultat);
}


/* ========== DATES ==========
   Dans le code, une date = un "timestamp" (nombre de secondes depuis 1970).
   Dans la base : texte UTC "2026-12-17 14:30:00".
   Vers le front : texte heure de Paris "2026-12-17T15:30:00.000+01:00".
*/

// "2026-12-17 14:30:00" (UTC, venant de la base) -> timestamp
function sql_vers_timestamp($date_sql){
    return strtotime($date_sql . ' UTC');
}

// timestamp -> "2026-12-17 14:30:00" (pour l'enregistrer dans la base)
function timestamp_vers_sql($timestamp){
    return gmdate('Y-m-d H:i:s', $timestamp);
}

// timestamp -> date ISO à l'heure de Paris (pour le front)
function timestamp_vers_iso($timestamp){
    $date = new DateTime('@' . $timestamp);
    $date->setTimezone(new DateTimeZone('Europe/Paris'));
    return $date->format('Y-m-d\TH:i:s.vP');
}

// Date de la base -> date ISO en UTC, finie par Z (historique, abonnements)
function sql_vers_iso_utc($date_sql){
    return str_replace(' ', 'T', $date_sql) . '.000Z';
}

// Lit une date envoyée par le front ("2026-12-17T15:30:00+01:00"). Renvoie un timestamp, ou null si invalide.
function lire_date($texte){
    if(!is_string($texte) || !jour_valide(substr($texte, 0, 10))){
        return null;
    }
    $timestamp = strtotime($texte);
    if($timestamp === false){
        return null;
    }
    return $timestamp;
}

// Vérifie qu'un jour est au format AAAA-MM-JJ et qu'il existe vraiment (pas de 31 février)
function jour_valide($jour){
    if(!is_string($jour) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour)){
        return false;
    }
    $morceaux = explode('-', $jour);
    return checkdate((int)$morceaux[1], (int)$morceaux[2], (int)$morceaux[0]);
}

// Jour + heure à Paris -> timestamp. Exemple : heure_paris('2026-12-17', '08:00')
function heure_paris($jour, $heure){
    $date = new DateTime($jour . ' ' . substr($heure, 0, 5), new DateTimeZone('Europe/Paris'));
    return $date->getTimestamp();
}

// timestamp -> objet DateTime à l'heure de Paris (pour lire le jour, l'heure...)
function date_paris($timestamp){
    $date = new DateTime('@' . $timestamp);
    $date->setTimezone(new DateTimeZone('Europe/Paris'));
    return $date;
}

// Est-ce que deux créneaux se chevauchent ? (10h-11h et 11h-12h ne se chevauchent pas)
function se_chevauchent($debut1, $fin1, $debut2, $fin2){
    return $debut1 < $fin2 && $debut2 < $fin1;
}


/* ========== CONNEXION (JETON JWT) ==========
   Après la connexion, le front reçoit un "jeton" et le renvoie à chaque requête
   dans l'en-tête : Authorization: Bearer <jeton>
   Le jeton contient l'utilisateur + une signature faite avec JWT_SECRET :
   personne ne peut le modifier sans connaître le secret.
*/

function base64url_encode($texte){
    return rtrim(strtr(base64_encode($texte), '+/', '-_'), '=');
}

function base64url_decode($texte){
    return base64_decode(strtr($texte, '-_', '+/'));
}

// Durée de validité du jeton, en secondes (JWT_EXPIRES_IN = "8h", "30m", "2d"...)
function duree_jeton(){
    $duree = getenv('JWT_EXPIRES_IN') ?: '8h';
    $nombre = (int)$duree;
    $unite = substr($duree, -1);
    if($unite == 'd'){ return $nombre * 86400; }
    if($unite == 'h'){ return $nombre * 3600; }
    if($unite == 'm'){ return $nombre * 60; }
    return $nombre;
}

// Fabrique un jeton pour un utilisateur
function creer_jeton($utilisateur){
    $entete  = base64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $contenu = $utilisateur;
    $contenu['iat'] = time();                   // date de création
    $contenu['exp'] = time() + duree_jeton();   // date d'expiration
    $contenu = base64url_encode(json_encode($contenu));
    $signature = base64url_encode(hash_hmac('sha256', "$entete.$contenu", getenv('JWT_SECRET'), true));
    return "$entete.$contenu.$signature";
}

// Lit le jeton envoyé par le front et renvoie l'utilisateur connecté (sinon erreur 401)
function utilisateur_connecte(){
    $en_tete = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
    if(substr($en_tete, 0, 7) != 'Bearer ' || strlen($en_tete) <= 7){
        erreur(401, 'Vous devez être connecté pour accéder à cette page.');
    }

    $morceaux = explode('.', substr($en_tete, 7));
    if(count($morceaux) != 3){
        erreur(401, 'Votre session a expiré. Veuillez vous reconnecter.');
    }
    list($entete, $contenu, $signature) = $morceaux;

    // On recalcule la signature : si elle est différente, le jeton a été trafiqué
    $bonne_signature = base64url_encode(hash_hmac('sha256', "$entete.$contenu", getenv('JWT_SECRET'), true));
    $infos = json_decode(base64url_decode($contenu), true);

    if(!hash_equals($bonne_signature, $signature) || !$infos || $infos['exp'] <= time()){
        erreur(401, 'Votre session a expiré. Veuillez vous reconnecter.');
    }

    return [
        'id'    => (int)$infos['id'],
        'name'  => $infos['name'],
        'email' => $infos['email'],
        'role'  => $infos['role'],
    ];
}

// Bloque la page si l'utilisateur n'a pas le bon rôle. Exemple : verifier_role(['staff', 'admin']);
function verifier_role($roles_autorises){
    global $utilisateur;
    if(!in_array($utilisateur['role'], $roles_autorises)){
        if($roles_autorises == ['student']){
            erreur(403, 'Cette action est réservée aux étudiants.');
        }
        erreur(403, 'Cette action est réservée au personnel.');
    }
}


/* ========== RÉSERVATIONS ========== */

// Transforme une ligne SQL de réservation en tableau pour le front
function reservation_en_tableau($ligne){
    return [
        'id'           => (int)$ligne['id'],
        'userId'       => (int)$ligne['user_id'],
        'userName'     => $ligne['user_name'],
        'userEmail'    => $ligne['user_email'],
        'facilityId'   => (int)$ligne['facility_id'],
        'facilityName' => $ligne['facility_name'],
        'start'        => timestamp_vers_iso(sql_vers_timestamp($ligne['start_at'])),
        'end'          => timestamp_vers_iso(sql_vers_timestamp($ligne['end_at'])),
        'status'       => $ligne['status'],
        'cancelledAt'  => $ligne['cancelled_at'] ? sql_vers_iso_utc($ligne['cancelled_at']) : null,
    ];
}

// Récupère une réservation par son id (erreur 404 si elle n'existe pas)
function une_reservation($id){
    global $bdd, $sql_reservation;
    $requete = $bdd->prepare($sql_reservation . ' WHERE r.id = ?');
    $requete->execute([$id]);
    $ligne = $requete->fetch();
    if(!$ligne){
        erreur(404, "Cette réservation n'existe pas.");
    }
    return reservation_en_tableau($ligne);
}

// Horaires d'ouverture d'une salle pour un jour donné -> liste de [début, fin] en timestamps
function ouvertures_du_jour($id_installation, $jour){
    global $bdd;
    $numero_jour = date_paris(heure_paris($jour, '12:00'))->format('N');   // 1 = lundi ... 7 = dimanche
    $requete = $bdd->prepare('SELECT start_time, end_time FROM opening_hours WHERE facility_id = ? AND weekday = ?');
    $requete->execute([$id_installation, $numero_jour]);

    $ouvertures = [];
    while($ligne = $requete->fetch()){
        $ouvertures[] = [heure_paris($jour, $ligne['start_time']), heure_paris($jour, $ligne['end_time'])];
    }
    return $ouvertures;
}

// Vérifie toutes les règles avant de réserver. Si une règle n'est pas respectée -> erreur.
// $id_a_ignorer : lors d'une modification, on ne compare pas la réservation avec elle-même.
function verifier_creneau($id_etudiant, $id_installation, $debut, $fin, $id_a_ignorer = 0){
    global $bdd;

    // On "verrouille" l'étudiant et la salle : si deux personnes réservent en même temps,
    // la deuxième attend que la première ait fini.
    $requete = $bdd->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
    $requete->execute([$id_etudiant]);
    $requete = $bdd->prepare('SELECT id FROM facilities WHERE id = ? FOR UPDATE');
    $requete->execute([$id_installation]);
    if(!$requete->fetch()){
        erreur(404, "Cette installation n'existe pas.");
    }

    // 1. La fin doit être après le début
    if($fin <= $debut){
        erreur(400, "L'heure de fin doit être postérieure à l'heure de début.", 'INVALID_RANGE');
    }
    // 2. Heures pleines ou demi-heures seulement (1800 secondes = 30 minutes)
    if($debut % 1800 != 0 || $fin % 1800 != 0){
        erreur(400, 'Les réservations doivent commencer et se terminer à une heure ou une demi-heure pleine.', 'NOT_ALIGNED');
    }
    // 3. Entre 30 minutes et 4 heures
    $minutes = ($fin - $debut) / 60;
    if($minutes < 30 || $minutes > 240){
        erreur(400, "La durée d'une réservation doit être comprise entre 30 minutes et 4 heures.", 'INVALID_DURATION');
    }
    // 4. Pas dans le passé
    if($debut < time()){
        erreur(400, 'Une réservation ne peut pas commencer dans le passé.', 'PAST');
    }
    // 5. Pendant les horaires d'ouverture
    $ouvert = false;
    foreach(ouvertures_du_jour($id_installation, date_paris($debut)->format('Y-m-d')) as $ouverture){
        if($debut >= $ouverture[0] && $fin <= $ouverture[1]){
            $ouvert = true;
        }
    }
    if(!$ouvert){
        erreur(400, "Le créneau demandé est en dehors des horaires d'ouverture de l'installation.", 'OUTSIDE_OPENING');
    }
    // 6. Pas pendant une fermeture exceptionnelle
    $requete = $bdd->prepare('SELECT id FROM closures WHERE facility_id = ? AND start_at < ? AND end_at > ?');
    $requete->execute([$id_installation, timestamp_vers_sql($fin), timestamp_vers_sql($debut)]);
    if($requete->fetch()){
        erreur(409, "L'installation est fermée sur ce créneau.", 'CLOSED');
    }
    // 7. La salle n'est pas déjà réservée
    $requete = $bdd->prepare("SELECT id FROM reservations WHERE facility_id = ? AND status = 'confirmed' AND start_at < ? AND end_at > ? AND id != ?");
    $requete->execute([$id_installation, timestamp_vers_sql($fin), timestamp_vers_sql($debut), $id_a_ignorer]);
    if($requete->fetch()){
        erreur(409, 'Ce créneau est déjà réservé.', 'FACILITY_CONFLICT');
    }
    // 8. L'étudiant n'a pas déjà une autre réservation au même moment
    $requete = $bdd->prepare("SELECT id FROM reservations WHERE user_id = ? AND status = 'confirmed' AND start_at < ? AND end_at > ? AND id != ?");
    $requete->execute([$id_etudiant, timestamp_vers_sql($fin), timestamp_vers_sql($debut), $id_a_ignorer]);
    if($requete->fetch()){
        erreur(409, 'Vous avez déjà une réservation qui chevauche ce créneau.', 'USER_CONFLICT');
    }
}


/* ========== HORAIRES (personnel) ========== */

// Avant de changer les horaires d'une salle, on vérifie qu'aucune réservation à venir
// ne se retrouverait en dehors des nouveaux horaires.
// $horaires = la liste des horaires APRÈS le changement (lignes avec weekday, start_time, end_time)
function verifier_reservations_dans_horaires($id_installation, $horaires){
    global $bdd;
    $requete = $bdd->prepare("SELECT start_at, end_at FROM reservations WHERE facility_id = ? AND status = 'confirmed' AND end_at > ?");
    $requete->execute([$id_installation, timestamp_vers_sql(time())]);

    while($reservation = $requete->fetch()){
        $debut = sql_vers_timestamp($reservation['start_at']);
        $fin   = sql_vers_timestamp($reservation['end_at']);
        $jour  = date_paris($debut)->format('Y-m-d');
        $numero_jour = date_paris($debut)->format('N');

        $dans_horaires = false;
        foreach($horaires as $horaire){
            if($horaire['weekday'] == $numero_jour
               && $debut >= heure_paris($jour, $horaire['start_time'])
               && $fin <= heure_paris($jour, $horaire['end_time'])){
                $dans_horaires = true;
            }
        }
        if(!$dans_horaires){
            erreur(409, 'Impossible : une réservation existante (' . date_paris($debut)->format('d/m/Y H:i') . ") se trouverait en dehors des horaires d'ouverture. Annulez-la d'abord.");
        }
    }
}

// Verrouille une salle pendant une transaction (erreur 404 si elle n'existe pas)
function verrouiller_installation($id_installation){
    global $bdd;
    $requete = $bdd->prepare('SELECT id FROM facilities WHERE id = ? FOR UPDATE');
    $requete->execute([$id_installation]);
    if(!$requete->fetch()){
        erreur(404, "Cette installation n'existe pas.");
    }
}

// Liste des horaires d'une salle
function horaires_installation($id_installation){
    global $bdd;
    $requete = $bdd->prepare('SELECT id, weekday, start_time, end_time FROM opening_hours WHERE facility_id = ? ORDER BY weekday, start_time');
    $requete->execute([$id_installation]);
    return $requete->fetchAll();
}


/* ========== PORTEFEUILLE ========== */

// Les 3 abonnements étudiants (prix et crédits sont fictifs)
$abonnements = [
    'essentiel' => ['code' => 'essentiel', 'name' => 'Essentiel', 'credits' => 8,  'price' => 12, 'description' => 'Pour bouger chaque semaine.'],
    'liberte'   => ['code' => 'liberte',   'name' => 'Liberté',   'credits' => 20, 'price' => 26, 'description' => 'Le meilleur équilibre sport / budget.'],
    'illimite'  => ['code' => 'illimite',  'name' => 'Illimité',  'credits' => 40, 'price' => 45, 'description' => 'Pour profiter de tous les terrains.'],
];

// Tout le portefeuille d'un étudiant : solde, points, abonnement, historique
function portefeuille($id_etudiant){
    global $bdd, $abonnements;

    $requete = $bdd->prepare('SELECT credits FROM wallets WHERE user_id = ?');
    $requete->execute([$id_etudiant]);
    $ligne = $requete->fetch();
    $credits = $ligne ? $ligne['credits'] : 0;

    $requete = $bdd->prepare('SELECT points FROM loyalty_accounts WHERE user_id = ?');
    $requete->execute([$id_etudiant]);
    $ligne = $requete->fetch();
    $points = $ligne ? $ligne['points'] : 0;

    // Niveau de fidélité selon les points
    if($points >= 100){
        $niveau = 'Champion';
    }elseif($points >= 40){
        $niveau = 'Actif';
    }else{
        $niveau = 'Départ';
    }

    // Abonnement en cours (s'il y en a un)
    $requete = $bdd->prepare('SELECT plan_code, ends_at FROM subscriptions WHERE user_id = ? AND ends_at > NOW() ORDER BY ends_at DESC LIMIT 1');
    $requete->execute([$id_etudiant]);
    $ligne = $requete->fetch();
    $abonnement_actif = $ligne ? ['plan' => $ligne['plan_code'], 'endsAt' => sql_vers_iso_utc($ligne['ends_at'])] : null;

    // Les 12 dernières opérations
    $requete = $bdd->prepare('SELECT amount, kind, label, created_at FROM credit_transactions WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 12');
    $requete->execute([$id_etudiant]);
    $historique = [];
    while($ligne = $requete->fetch()){
        $historique[] = ['amount' => $ligne['amount'], 'kind' => $ligne['kind'], 'label' => $ligne['label'], 'createdAt' => sql_vers_iso_utc($ligne['created_at'])];
    }

    return [
        'credits'            => $credits,
        'points'             => $points,
        'loyaltyLevel'       => $niveau,
        'activeSubscription' => $abonnement_actif,
        'plans'              => array_values($abonnements),
        'history'            => $historique,
    ];
}
