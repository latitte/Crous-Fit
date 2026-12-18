<?php
// DELETE /api/reservations/{id} : annuler une réservation et rembourser les crédits

$bdd->beginTransaction();

// FOR UPDATE : si on clique 2 fois très vite, le remboursement ne sera fait qu'une fois
$requete = $bdd->prepare($sql_reservation . ' WHERE r.id = ? FOR UPDATE');
$requete->execute([$id_reservation]);
$reservation = $requete->fetch();

if(!$reservation){
    erreur(404, "Cette réservation n'existe pas.");
}
if($utilisateur['role'] == 'student' && $reservation['user_id'] != $utilisateur['id']){
    erreur(403, 'Vous ne pouvez annuler que vos propres réservations.');
}
if($reservation['status'] == 'cancelled'){
    erreur(409, 'Cette réservation est déjà annulée.');
}
if(sql_vers_timestamp($reservation['end_at']) <= time()){
    erreur(409, 'Seules les réservations à venir peuvent être annulées.');
}

// 1. La réservation passe en "annulée"
$requete = $bdd->prepare("UPDATE reservations SET status = 'cancelled', cancelled_at = UTC_TIMESTAMP() WHERE id = ?");
$requete->execute([$id_reservation]);

// 2. On rend les crédits à l'étudiant (les points de fidélité sont gardés)
$requete = $bdd->prepare('SELECT credit_cost FROM facilities WHERE id = ?');
$requete->execute([$reservation['facility_id']]);
$prix = (int)$requete->fetch()['credit_cost'];

$requete = $bdd->prepare('UPDATE wallets SET credits = credits + ? WHERE user_id = ?');
$requete->execute([$prix, $reservation['user_id']]);
$requete = $bdd->prepare("INSERT INTO credit_transactions (user_id, amount, kind, label, reservation_id) VALUES (?, ?, 'refund', ?, ?)");
$requete->execute([$reservation['user_id'], $prix, 'Annulation : ' . $reservation['facility_name'], $id_reservation]);

$bdd->commit();

reponse(200, une_reservation($id_reservation));
