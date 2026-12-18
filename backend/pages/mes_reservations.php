<?php
// GET /api/reservations/me : les réservations de l'étudiant connecté,
// séparées en "à venir" et "passées / annulées"

$requete = $bdd->prepare($sql_reservation . ' WHERE r.user_id = ? ORDER BY r.start_at');
$requete->execute([$utilisateur['id']]);

$a_venir = [];
$passees = [];
while($ligne = $requete->fetch()){
    if($ligne['status'] == 'confirmed' && sql_vers_timestamp($ligne['end_at']) > time()){
        $a_venir[] = reservation_en_tableau($ligne);
    }else{
        $passees[] = reservation_en_tableau($ligne);
    }
}

// Les passées : de la plus récente à la plus ancienne
$passees = array_reverse($passees);

reponse(200, ['upcoming' => $a_venir, 'past' => $passees]);
