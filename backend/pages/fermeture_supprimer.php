<?php
// DELETE /api/facilities/{id}/closures/{id_fermeture} : supprimer une fermeture (personnel)

verifier_role(['staff', 'admin']);

$requete = $bdd->prepare('DELETE FROM closures WHERE id = ? AND facility_id = ?');
$requete->execute([$id_fermeture, $id_installation]);

// rowCount() = nombre de lignes supprimées. 0 -> la fermeture n'existait pas
if($requete->rowCount() == 0){
    erreur(404, "Cette fermeture n'existe pas.");
}

reponse(200, ['deleted' => true]);
