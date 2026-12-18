<?php
// ------------------------------------------------------------
// index.php : TOUTES les requêtes de l'API arrivent ici.
// Selon l'adresse demandée (ex : GET /api/facilities),
// on charge la bonne page du dossier pages/.
// ------------------------------------------------------------

require './fonctions.php';
require './compteur.php';

// Méthode HTTP : GET (lire), POST (créer), PATCH (modifier), DELETE (supprimer)
$methode = $_SERVER['REQUEST_METHOD'];

// Adresse demandée, sans le "/api" du début. Ex : "/api/facilities/3" -> "/facilities/3"
$adresse = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$chemin  = preg_replace('#^/api#', '', $adresse);

// On compte chaque requête pour Prometheus / Grafana (voir compteur.php)
compter_requete($methode, $adresse);

// Page des statistiques techniques (lue par Prometheus)
if($chemin == '/metrics'){
    require './pages/metrics.php';
}

try{
    // Page de santé : appelée par Docker pour savoir si l'API fonctionne
    if($chemin == '/health'){
        require './pages/sante.php';
    }

    require './config_bdd.php';

    // Données envoyées par le front (en JSON) lors d'un POST ou d'un PATCH
    $donnees = json_decode(file_get_contents('php://input'), true);
    if(!is_array($donnees)){
        $donnees = [];
    }

    // --- Pages accessibles sans être connecté ---
    if($methode == 'POST' && $chemin == '/auth/login'){
        require './pages/connexion.php';
    }
    if($methode == 'POST' && $chemin == '/auth/register'){
        require './pages/inscription.php';
    }

    // --- À partir d'ici, il faut être connecté ---
    $utilisateur = utilisateur_connecte();

    // Compte
    if($methode == 'GET' && $chemin == '/auth/me'){
        reponse(200, $utilisateur);
    }

    // Installations (salles de sport)
    if($methode == 'GET' && $chemin == '/facilities'){
        require './pages/installations.php';
    }
    if($methode == 'GET' && $chemin == '/facilities/sports'){
        require './pages/sports.php';
    }
    if($methode == 'GET' && preg_match('#^/facilities/(\d+)$#', $chemin, $morceaux)){
        $id_installation = (int)$morceaux[1];
        require './pages/installation.php';
    }
    if($methode == 'GET' && preg_match('#^/facilities/(\d+)/planning$#', $chemin, $morceaux)){
        $id_installation = (int)$morceaux[1];
        require './pages/planning.php';
    }

    // Horaires d'ouverture et fermetures (personnel)
    if($methode == 'POST' && preg_match('#^/facilities/(\d+)/opening-hours$#', $chemin, $morceaux)){
        $id_installation = (int)$morceaux[1];
        require './pages/horaire_ajouter.php';
    }
    if($methode == 'DELETE' && preg_match('#^/facilities/(\d+)/opening-hours/(\d+)$#', $chemin, $morceaux)){
        $id_installation = (int)$morceaux[1];
        $id_horaire = (int)$morceaux[2];
        require './pages/horaire_supprimer.php';
    }
    if($methode == 'GET' && preg_match('#^/facilities/(\d+)/closures$#', $chemin, $morceaux)){
        $id_installation = (int)$morceaux[1];
        require './pages/fermetures.php';
    }
    if($methode == 'POST' && preg_match('#^/facilities/(\d+)/closures$#', $chemin, $morceaux)){
        $id_installation = (int)$morceaux[1];
        require './pages/fermeture_ajouter.php';
    }
    if($methode == 'DELETE' && preg_match('#^/facilities/(\d+)/closures/(\d+)$#', $chemin, $morceaux)){
        $id_installation = (int)$morceaux[1];
        $id_fermeture = (int)$morceaux[2];
        require './pages/fermeture_supprimer.php';
    }

    // Réservations
    if($methode == 'GET' && $chemin == '/reservations/me'){
        require './pages/mes_reservations.php';
    }
    if($methode == 'GET' && $chemin == '/reservations/stats'){
        require './pages/statistiques.php';
    }
    if($methode == 'GET' && $chemin == '/reservations'){
        require './pages/reservations.php';
    }
    if($methode == 'POST' && $chemin == '/reservations'){
        require './pages/reservation_ajouter.php';
    }
    if($methode == 'PATCH' && preg_match('#^/reservations/(\d+)$#', $chemin, $morceaux)){
        $id_reservation = (int)$morceaux[1];
        require './pages/reservation_modifier.php';
    }
    if($methode == 'DELETE' && preg_match('#^/reservations/(\d+)$#', $chemin, $morceaux)){
        $id_reservation = (int)$morceaux[1];
        require './pages/reservation_annuler.php';
    }

    // Portefeuille de crédits (étudiants)
    if($methode == 'GET' && $chemin == '/wallet'){
        require './pages/portefeuille.php';
    }
    if($methode == 'POST' && $chemin == '/wallet/topup'){
        require './pages/recharger.php';
    }
    if($methode == 'POST' && $chemin == '/wallet/subscribe'){
        require './pages/abonnement.php';
    }

    // Aucune page ne correspond à l'adresse demandée
    erreur(404, "Cannot $methode $adresse");
}
catch(Throwable $e){
    // Erreur imprévue (base de données arrêtée, faute dans une requête SQL...)
    // Throwable attrape toutes les erreurs PHP, pas seulement les Exception
    error_log('Erreur : ' . $e->getMessage());
    erreur(500, 'Internal server error');
}
