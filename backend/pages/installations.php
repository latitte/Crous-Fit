<?php
// GET /api/facilities : liste des salles (filtre possible : ?sport=Basket)

$sql = 'SELECT id, name, description, image_url AS imageUrl, location, amenities, sport, capacity, credit_cost AS creditCost
        FROM facilities';

if(!empty($_GET['sport'])){
    $requete = $bdd->prepare($sql . ' WHERE sport = ? ORDER BY name');
    $requete->execute([$_GET['sport']]);
}else{
    $requete = $bdd->query($sql . ' ORDER BY name');
}

reponse(200, $requete->fetchAll());
