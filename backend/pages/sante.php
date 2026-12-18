<?php
// GET /api/health : est-ce que l'API et la base de données fonctionnent ?

$compteur = lire_compteur();
try{
    require './config_bdd.php';
    $bdd->query('SELECT 1');
    $base_ok = true;
}
catch(Exception $e){
    $base_ok = false;
}

reponse(200, [
    'status'   => $base_ok ? 'ok' : 'degraded',
    'database' => $base_ok ? 'up' : 'down',
    'uptime'   => time() - $compteur['demarrage'],
]);
