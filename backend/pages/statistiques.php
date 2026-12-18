<?php
// GET /api/reservations/stats?days=30 : chiffres du tableau de bord (personnel)
// On regarde les réservations de X jours avant à X jours après aujourd'hui.

verifier_role(['staff', 'admin']);

$jours = isset($_GET['days']) ? $_GET['days'] : 30;
if(!ctype_digit((string)$jours) || $jours < 1 || $jours > 180){
    erreur(400, ['days must not be less than 1', 'days must not be greater than 180']);
}
$jours = (int)$jours;

$requete = $bdd->prepare($sql_reservation . ' WHERE r.start_at < ? AND r.end_at > ? ORDER BY r.start_at');
$requete->execute([timestamp_vers_sql(time() + $jours * 86400), timestamp_vers_sql(time() - $jours * 86400)]);

// Les compteurs qu'on va remplir
$nb_total     = 0;    // toutes les réservations (confirmées + annulées)
$nb_confirmes = 0;
$nb_annules   = 0;
$heures       = 0;    // total des heures réservées
$a_venir      = 0;
$par_salle    = [];   // une case par salle
$etudiants    = [];   // une case par étudiant
$par_heure    = [];   // de 0h à 23h
$par_jour     = [];   // de lundi (1) à dimanche (7)

for($h = 0; $h < 24; $h++){
    $par_heure[$h] = ['hour' => $h, 'count' => 0];
}
for($j = 1; $j <= 7; $j++){
    $par_jour[$j] = ['weekday' => $j, 'count' => 0];
}

while($ligne = $requete->fetch()){
    $nb_total++;
    $id_salle = (int)$ligne['facility_id'];

    if(!isset($par_salle[$id_salle])){
        $par_salle[$id_salle] = ['facilityId' => $id_salle, 'facilityName' => $ligne['facility_name'], 'reservations' => 0, 'cancelled' => 0, 'hours' => 0];
    }

    // Réservation annulée : on la compte, et on passe à la suivante
    if($ligne['status'] != 'confirmed'){
        $nb_annules++;
        $par_salle[$id_salle]['cancelled']++;
        continue;
    }

    $debut = sql_vers_timestamp($ligne['start_at']);
    $fin   = sql_vers_timestamp($ligne['end_at']);
    $duree = ($fin - $debut) / 3600;   // en heures

    $nb_confirmes++;
    $heures += $duree;
    $par_salle[$id_salle]['reservations']++;
    $par_salle[$id_salle]['hours'] += $duree;

    $id_etudiant = (int)$ligne['user_id'];
    if(!isset($etudiants[$id_etudiant])){
        $etudiants[$id_etudiant] = ['userId' => $id_etudiant, 'userName' => $ligne['user_name'], 'reservations' => 0, 'hours' => 0];
    }
    $etudiants[$id_etudiant]['reservations']++;
    $etudiants[$id_etudiant]['hours'] += $duree;

    $date = date_paris($debut);
    $par_heure[(int)$date->format('G')]['count']++;   // G = heure de 0 à 23
    $par_jour[(int)$date->format('N')]['count']++;    // N = jour de 1 à 7

    if($fin > time()){
        $a_venir++;
    }
}

// Tri : les salles et les étudiants avec le plus d'heures en premier
$par_salle = array_values($par_salle);
$etudiants = array_values($etudiants);
usort($par_salle, function($a, $b){ return $b['hours'] <=> $a['hours']; });
usort($etudiants, function($a, $b){ return $b['hours'] <=> $a['hours']; });

// Pour le graphique des heures : on garde 7h-22h, plus les heures où il y a eu des réservations
$heures_affichees = [];
foreach($par_heure as $h){
    if($h['count'] > 0 || ($h['hour'] >= 7 && $h['hour'] <= 22)){
        $heures_affichees[] = $h;
    }
}

reponse(200, [
    'periodDays' => $jours,
    'totals' => [
        'reservations'     => $nb_confirmes,
        'cancelled'        => $nb_annules,
        'cancellationRate' => $nb_total > 0 ? $nb_annules / $nb_total : 0,
        'hours'            => $heures,
        'upcoming'         => $a_venir,
        'activeStudents'   => count($etudiants),
        'averageMinutes'   => $nb_confirmes > 0 ? $heures * 60 / $nb_confirmes : 0,
    ],
    'byFacility'  => $par_salle,
    'topStudents' => array_slice($etudiants, 0, 8),   // les 8 premiers
    'byHour'      => $heures_affichees,
    'byWeekday'   => array_values($par_jour),
]);
