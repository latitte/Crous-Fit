<?php
// GET /api/facilities/{id} : une salle avec ses horaires d'ouverture

$requete = $bdd->prepare('SELECT id, name, description, image_url AS imageUrl, location, amenities, sport, capacity, credit_cost AS creditCost
                          FROM facilities WHERE id = ?');
$requete->execute([$id_installation]);
$installation = $requete->fetch();

if(!$installation){
    erreur(404, "Cette installation n'existe pas.");
}

// Les horaires de la semaine (weekday : 1 = lundi ... 7 = dimanche)
$requete = $bdd->prepare('SELECT id, weekday, start_time, end_time FROM opening_hours WHERE facility_id = ? ORDER BY weekday, start_time');
$requete->execute([$id_installation]);

$installation['openingHours'] = [];
while($ligne = $requete->fetch()){
    $installation['openingHours'][] = [
        'id'        => $ligne['id'],
        'weekday'   => $ligne['weekday'],
        'startTime' => substr($ligne['start_time'], 0, 5),   // "08:00:00" -> "08:00"
        'endTime'   => substr($ligne['end_time'], 0, 5),
    ];
}

reponse(200, $installation);
