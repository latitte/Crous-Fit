<?php
// GET /api/facilities/{id}/closures : fermetures à venir d'une salle (personnel)

verifier_role(['staff', 'admin']);

$requete = $bdd->prepare('SELECT id, start_at, end_at, reason FROM closures WHERE facility_id = ? AND end_at > ? ORDER BY start_at');
$requete->execute([$id_installation, timestamp_vers_sql(time())]);

$liste = [];
while($ligne = $requete->fetch()){
    $liste[] = [
        'id'     => (int)$ligne['id'],
        'start'  => timestamp_vers_iso(sql_vers_timestamp($ligne['start_at'])),
        'end'    => timestamp_vers_iso(sql_vers_timestamp($ligne['end_at'])),
        'reason' => $ligne['reason'],
    ];
}

reponse(200, $liste);
