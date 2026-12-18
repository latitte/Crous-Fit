<?php
// GET /api/reservations : toutes les réservations (personnel)
//   ?date=2026-12-17              -> celles d'un jour
//   ?from=2026-12-01&to=2026-12-31 -> celles d'une période (62 jours max)
//   rien                          -> les 500 prochaines

verifier_role(['staff', 'admin']);

$date = isset($_GET['date']) ? $_GET['date'] : null;
$du   = isset($_GET['from']) ? $_GET['from'] : null;
$au   = isset($_GET['to']) ? $_GET['to'] : null;

foreach([$date, $du, $au] as $jour){
    if($jour !== null && !jour_valide($jour)){
        erreur(400, 'La date doit être au format AAAA-MM-JJ.');
    }
}

if($date || ($du && $au)){
    // Un jour précis, ou une période
    $debut = heure_paris($date ? $date : $du, '00:00');
    $fin   = date_paris(heure_paris($date ? $date : $au, '00:00'))->modify('+1 day')->getTimestamp();

    if($fin <= $debut){
        erreur(400, 'La date de fin doit suivre la date de début.');
    }
    if($fin - $debut > 62 * 86400){
        erreur(400, 'La plage est limitée à 62 jours.');
    }
    $requete = $bdd->prepare($sql_reservation . ' WHERE r.start_at < ? AND r.end_at > ? ORDER BY r.start_at');
    $requete->execute([timestamp_vers_sql($fin), timestamp_vers_sql($debut)]);
}else{
    // Les prochaines réservations confirmées
    $requete = $bdd->prepare($sql_reservation . " WHERE r.status = 'confirmed' AND r.end_at > ? ORDER BY r.start_at LIMIT 500");
    $requete->execute([timestamp_vers_sql(time())]);
}

$liste = [];
while($ligne = $requete->fetch()){
    $liste[] = reservation_en_tableau($ligne);
}

reponse(200, $liste);
