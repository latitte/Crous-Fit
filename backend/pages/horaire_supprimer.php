<?php
// DELETE /api/facilities/{id}/opening-hours/{id_horaire} : supprimer un horaire (personnel)

verifier_role(['staff', 'admin']);

$bdd->beginTransaction();
verrouiller_installation($id_installation);

// On garde tous les horaires SAUF celui à supprimer
$horaires_restants = [];
$trouve = false;
foreach(horaires_installation($id_installation) as $horaire){
    if($horaire['id'] == $id_horaire){
        $trouve = true;
    }else{
        $horaires_restants[] = $horaire;
    }
}
if(!$trouve){
    erreur(404, "Cet horaire d'ouverture n'existe pas.");
}

// Sans cet horaire, les réservations à venir sont-elles toujours possibles ?
verifier_reservations_dans_horaires($id_installation, $horaires_restants);

$requete = $bdd->prepare('DELETE FROM opening_hours WHERE id = ? AND facility_id = ?');
$requete->execute([$id_horaire, $id_installation]);

$bdd->commit();

reponse(200, ['deleted' => true]);
