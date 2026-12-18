<?php
// POST /api/facilities/{id}/opening-hours : ajouter un horaire d'ouverture (personnel)
// Reçoit : {"weekday": 1, "startTime": "08:00", "endTime": "12:00"}   (weekday : 1 = lundi ... 7 = dimanche)

verifier_role(['staff', 'admin']);

$jour_semaine = isset($donnees['weekday']) ? $donnees['weekday'] : 0;
$heure_debut  = isset($donnees['startTime']) ? $donnees['startTime'] : '';
$heure_fin    = isset($donnees['endTime']) ? $donnees['endTime'] : '';

if(!is_int($jour_semaine) || $jour_semaine < 1 || $jour_semaine > 7){
    erreur(400, ['Le jour doit être compris entre 1 (lundi) et 7 (dimanche).']);
}
// Format HH:MM, de 00:00 à 23:59
if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure_debut) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure_fin)){
    erreur(400, 'Les heures doivent être au format HH:MM.');
}
// On peut comparer "08:00" < "12:00" comme du texte car le format est toujours le même
if($heure_fin <= $heure_debut){
    erreur(400, "L'heure de fin doit être postérieure à l'heure de début.");
}

$bdd->beginTransaction();
verrouiller_installation($id_installation);

// Le nouvel horaire ne doit pas chevaucher un horaire existant du même jour
$horaires = horaires_installation($id_installation);
foreach($horaires as $horaire){
    if($horaire['weekday'] == $jour_semaine
       && $heure_debut < substr($horaire['end_time'], 0, 5)
       && substr($horaire['start_time'], 0, 5) < $heure_fin){
        erreur(409, "Cette plage chevauche un horaire d'ouverture déjà défini ce jour-là.");
    }
}

// Les réservations à venir doivent rester dans les horaires
$horaires[] = ['weekday' => $jour_semaine, 'start_time' => $heure_debut, 'end_time' => $heure_fin];
verifier_reservations_dans_horaires($id_installation, $horaires);

$requete = $bdd->prepare('INSERT INTO opening_hours (facility_id, weekday, start_time, end_time) VALUES (?, ?, ?, ?)');
$requete->execute([$id_installation, $jour_semaine, $heure_debut, $heure_fin]);
$id = (int)$bdd->lastInsertId();

$bdd->commit();

reponse(201, ['id' => $id, 'weekday' => $jour_semaine, 'startTime' => $heure_debut, 'endTime' => $heure_fin]);
