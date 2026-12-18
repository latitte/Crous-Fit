<?php
// GET /api/facilities/sports : liste des sports, sans doublon (pour le filtre)

$requete = $bdd->query('SELECT DISTINCT sport FROM facilities ORDER BY sport');

$sports = [];
while($ligne = $requete->fetch()){
    $sports[] = $ligne['sport'];
}

reponse(200, $sports);
