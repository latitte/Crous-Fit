<?php
// POST /api/reservations : un étudiant réserve une salle
// Reçoit : {"facilityId": 3, "start": "2026-12-18T10:00:00+01:00", "end": "2026-12-18T11:00:00+01:00"}

verifier_role(['student']);

$id_installation = isset($donnees['facilityId']) ? $donnees['facilityId'] : 0;
$debut = lire_date(isset($donnees['start']) ? $donnees['start'] : null);
$fin   = lire_date(isset($donnees['end']) ? $donnees['end'] : null);

if(!is_int($id_installation) || $id_installation <= 0){
    erreur(400, ["L'installation est obligatoire."]);
}
if($debut === null || $fin === null){
    erreur(400, 'Les dates de début et de fin doivent être valides.');
}

$bdd->beginTransaction();

// Toutes les règles (horaires, conflits...) sont vérifiées dans fonctions.php
verifier_creneau($utilisateur['id'], $id_installation, $debut, $fin);

// Prix de la salle en crédits
$requete = $bdd->prepare('SELECT name, credit_cost FROM facilities WHERE id = ?');
$requete->execute([$id_installation]);
$salle = $requete->fetch();
$prix  = (int)$salle['credit_cost'];

// L'étudiant a-t-il assez de crédits ? (FOR UPDATE : personne d'autre ne touche au solde pendant ce temps)
$requete = $bdd->prepare('SELECT credits FROM wallets WHERE user_id = ? FOR UPDATE');
$requete->execute([$utilisateur['id']]);
$portefeuille = $requete->fetch();
if(!$portefeuille || $portefeuille['credits'] < $prix){
    erreur(404, "Crédits insuffisants : il faut $prix crédits pour cette réservation.");
}

// 1. On enregistre la réservation
$requete = $bdd->prepare('INSERT INTO reservations (user_id, facility_id, start_at, end_at) VALUES (?, ?, ?, ?)');
$requete->execute([$utilisateur['id'], $id_installation, timestamp_vers_sql($debut), timestamp_vers_sql($fin)]);
$id_reservation = (int)$bdd->lastInsertId();

// 2. On retire les crédits et on le note dans l'historique
$requete = $bdd->prepare('UPDATE wallets SET credits = credits - ? WHERE user_id = ?');
$requete->execute([$prix, $utilisateur['id']]);
$requete = $bdd->prepare("INSERT INTO credit_transactions (user_id, amount, kind, label, reservation_id) VALUES (?, ?, 'booking', ?, ?)");
$requete->execute([$utilisateur['id'], -$prix, 'Réservation : ' . $salle['name'], $id_reservation]);

// 3. +5 points de fidélité
$requete = $bdd->prepare('UPDATE loyalty_accounts SET points = points + 5 WHERE user_id = ?');
$requete->execute([$utilisateur['id']]);
$requete = $bdd->prepare("INSERT INTO loyalty_events (user_id, points, label, reservation_id) VALUES (?, 5, 'Réservation effectuée', ?)");
$requete->execute([$utilisateur['id'], $id_reservation]);

$bdd->commit();

reponse(201, une_reservation($id_reservation));
