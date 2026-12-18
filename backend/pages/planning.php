<?php
// GET /api/facilities/{id}/planning?date=2026-12-17
// Découpe la journée en créneaux de 30 minutes et donne l'état de chacun :
// "past" (passé), "closed" (fermé), "reserved" (déjà pris) ou "free" (libre)

$jour = isset($_GET['date']) ? $_GET['date'] : '';
if(!jour_valide($jour)){
    erreur(400, 'La date doit être au format AAAA-MM-JJ.');
}

// La salle existe-t-elle ?
$requete = $bdd->prepare('SELECT id FROM facilities WHERE id = ?');
$requete->execute([$id_installation]);
if(!$requete->fetch()){
    erreur(404, "Cette installation n'existe pas.");
}

// Début et fin de la journée (minuit -> minuit, heure de Paris)
$debut_jour = heure_paris($jour, '00:00');
$fin_jour   = date_paris($debut_jour)->modify('+1 day')->getTimestamp();

// Horaires d'ouverture de ce jour
$ouvertures = ouvertures_du_jour($id_installation, $jour);

// Fermetures exceptionnelles qui touchent cette journée
$requete = $bdd->prepare('SELECT start_at, end_at, reason FROM closures WHERE facility_id = ? AND start_at < ? AND end_at > ? ORDER BY start_at');
$requete->execute([$id_installation, timestamp_vers_sql($fin_jour), timestamp_vers_sql($debut_jour)]);
$fermetures = $requete->fetchAll();

// Réservations confirmées de cette journée
$requete = $bdd->prepare("SELECT start_at, end_at FROM reservations WHERE facility_id = ? AND status = 'confirmed' AND start_at < ? AND end_at > ?");
$requete->execute([$id_installation, timestamp_vers_sql($fin_jour), timestamp_vers_sql($debut_jour)]);
$reservations = $requete->fetchAll();

// On fabrique les créneaux de 30 minutes (1800 secondes)
$creneaux = [];
for($debut = $debut_jour; $debut < $fin_jour; $debut += 1800){
    $fin = $debut + 1800;

    // Par défaut le créneau est fermé, sauf s'il est dans un horaire d'ouverture
    $etat = 'closed';
    foreach($ouvertures as $ouverture){
        if($debut >= $ouverture[0] && $fin <= $ouverture[1]){
            $etat = 'free';
        }
    }
    // Fermeture exceptionnelle ?
    foreach($fermetures as $fermeture){
        if(se_chevauchent($debut, $fin, sql_vers_timestamp($fermeture['start_at']), sql_vers_timestamp($fermeture['end_at']))){
            $etat = 'closed';
        }
    }
    // Déjà réservé ?
    if($etat == 'free'){
        foreach($reservations as $reservation){
            if(se_chevauchent($debut, $fin, sql_vers_timestamp($reservation['start_at']), sql_vers_timestamp($reservation['end_at']))){
                $etat = 'reserved';
            }
        }
    }
    // Déjà passé ? (c'est prioritaire sur le reste)
    if($debut < time()){
        $etat = 'past';
    }

    $creneaux[] = ['start' => timestamp_vers_iso($debut), 'end' => timestamp_vers_iso($fin), 'status' => $etat];
}

// Liste des fermetures, pour les afficher en clair
$liste_fermetures = [];
foreach($fermetures as $fermeture){
    $liste_fermetures[] = [
        'start'  => timestamp_vers_iso(sql_vers_timestamp($fermeture['start_at'])),
        'end'    => timestamp_vers_iso(sql_vers_timestamp($fermeture['end_at'])),
        'reason' => $fermeture['reason'],
    ];
}

reponse(200, [
    'facilityId' => $id_installation,
    'date'       => $jour,
    'timezone'   => 'Europe/Paris',
    'slots'      => $creneaux,
    'closures'   => $liste_fermetures,
]);
