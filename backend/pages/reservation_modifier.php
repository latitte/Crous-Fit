<?php
// PATCH /api/reservations/{id} : déplacer une réservation (autre jour, autre heure, autre salle)
// Reçoit : {"start": "...", "end": "...", "facilityId": 3 (facultatif)}

$debut = lire_date(isset($donnees['start']) ? $donnees['start'] : null);
$fin   = lire_date(isset($donnees['end']) ? $donnees['end'] : null);
if($debut === null || $fin === null){
    erreur(400, 'Les dates de début et de fin doivent être valides.');
}

$bdd->beginTransaction();

// On récupère la réservation (FOR UPDATE : bloquée pour les autres le temps de la modifier)
$requete = $bdd->prepare('SELECT * FROM reservations WHERE id = ? FOR UPDATE');
$requete->execute([$id_reservation]);
$reservation = $requete->fetch();

if(!$reservation){
    erreur(404, "Cette réservation n'existe pas.");
}
// Un étudiant ne peut modifier que SES réservations (le personnel peut tout modifier)
if($utilisateur['role'] == 'student' && $reservation['user_id'] != $utilisateur['id']){
    erreur(403, 'Vous ne pouvez modifier que vos propres réservations.');
}
if($reservation['status'] == 'cancelled'){
    erreur(409, 'Une réservation annulée ne peut pas être modifiée.');
}
if(sql_vers_timestamp($reservation['start_at']) <= time()){
    erreur(409, "Seules les réservations qui n'ont pas commencé peuvent être modifiées.");
}

// Nouvelle salle si elle est donnée, sinon on garde la même
$id_installation = isset($donnees['facilityId']) ? (int)$donnees['facilityId'] : (int)$reservation['facility_id'];

// On vérifie le nouveau créneau, en ignorant la réservation elle-même
verifier_creneau($reservation['user_id'], $id_installation, $debut, $fin, $id_reservation);

$requete = $bdd->prepare('UPDATE reservations SET facility_id = ?, start_at = ?, end_at = ? WHERE id = ?');
$requete->execute([$id_installation, timestamp_vers_sql($debut), timestamp_vers_sql($fin), $id_reservation]);

$bdd->commit();

reponse(200, une_reservation($id_reservation));
