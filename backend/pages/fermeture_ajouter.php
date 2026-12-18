<?php
// POST /api/facilities/{id}/closures : fermer une salle sur une période (travaux, compétition...)
// Reçoit : {"start": "...", "end": "...", "reason": "Travaux"}

verifier_role(['staff', 'admin']);

$debut = lire_date(isset($donnees['start']) ? $donnees['start'] : null);
$fin   = lire_date(isset($donnees['end']) ? $donnees['end'] : null);
$motif = isset($donnees['reason']) && is_string($donnees['reason']) ? trim($donnees['reason']) : '';

if($debut === null || $fin === null){
    erreur(400, 'Les dates de début et de fin doivent être valides.');
}
if($motif == '' || mb_strlen($motif) > 255){
    erreur(400, ['Le motif est obligatoire.']);
}
if($fin <= $debut){
    erreur(400, "L'heure de fin doit être postérieure à l'heure de début.");
}
if($fin <= time()){
    erreur(400, 'Une fermeture doit se terminer dans le futur.');
}

$bdd->beginTransaction();
verrouiller_installation($id_installation);

// Impossible de fermer si des réservations à venir tombent pendant la fermeture
$requete = $bdd->prepare("SELECT start_at FROM reservations WHERE facility_id = ? AND status = 'confirmed' AND start_at < ? AND end_at > ? ORDER BY start_at");
$requete->execute([$id_installation, timestamp_vers_sql($fin), timestamp_vers_sql(max($debut, time()))]);
$en_conflit = $requete->fetchAll();

if(count($en_conflit) > 0){
    $exemple = date_paris(sql_vers_timestamp($en_conflit[0]['start_at']))->format('d/m/Y H:i');
    erreur(409, 'Impossible : ' . count($en_conflit) . " réservation(s) existante(s) chevauchent cette fermeture (ex. $exemple). Annulez-les d'abord.");
}

$requete = $bdd->prepare('INSERT INTO closures (facility_id, start_at, end_at, reason) VALUES (?, ?, ?, ?)');
$requete->execute([$id_installation, timestamp_vers_sql($debut), timestamp_vers_sql($fin), $motif]);
$id = (int)$bdd->lastInsertId();

$bdd->commit();

reponse(201, ['id' => $id, 'start' => timestamp_vers_iso($debut), 'end' => timestamp_vers_iso($fin), 'reason' => $motif]);
