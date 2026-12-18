<?php
// ------------------------------------------------------------
// Compteur de requêtes pour Prometheus et Grafana.
// Les chiffres sont gardés dans un petit fichier JSON.
// ------------------------------------------------------------

$fichier_compteur = '/tmp/crousfit-compteur.json';
$limites_duree = [0.02, 0.05, 0.1, 0.25, 0.5, 1, 2.5, 5];   // en secondes

// Lit le fichier du compteur (ou crée un compteur vide)
function lire_compteur(){
    global $fichier_compteur;
    if(file_exists($fichier_compteur)){
        // Verrou partagé : ne pas lire pendant une écriture Apache.
        $fichier = fopen($fichier_compteur, 'r');
        flock($fichier, LOCK_SH);
        $compteur = json_decode(stream_get_contents($fichier), true);
        flock($fichier, LOCK_UN);
        fclose($fichier);
        if(is_array($compteur)){ return $compteur; }
    }
    return ['demarrage' => time(), 'requetes' => []];
}

// Appelée au début de chaque requête : on note l'heure de départ,
// et on enregistre le résultat quand le script se termine.
function compter_requete($methode, $adresse){
    $debut = microtime(true);
    // "/api/facilities/3" devient "/api/facilities/:id" pour regrouper les requêtes
    $route = preg_replace('#/\d+#', '/:id', $adresse);
    $route = preg_replace('/[^a-zA-Z0-9_\/:.\-]/', '_', $route);
    $methode = preg_replace('/[^A-Z]/', '', $methode);

    register_shutdown_function(function() use ($methode, $route, $debut){
        global $fichier_compteur, $limites_duree;
        $duree = microtime(true) - $debut;
        $cle = $methode . '|' . $route . '|' . http_response_code();

        // Verrou exclusif sur toute la lecture-modification-écriture.
        $fichier = fopen($fichier_compteur, 'c+');
        if(!$fichier){ return; }
        flock($fichier, LOCK_EX);
        $compteur = json_decode(stream_get_contents($fichier), true);
        if(!is_array($compteur)){ $compteur = ['demarrage' => time(), 'requetes' => []]; }
        if(!isset($compteur['requetes'][$cle])){
            $compteur['requetes'][$cle] = ['nombre' => 0, 'total' => 0, 'paliers' => [0, 0, 0, 0, 0, 0, 0, 0]];
        }
        $compteur['requetes'][$cle]['nombre']++;
        $compteur['requetes'][$cle]['total'] += $duree;
        foreach($limites_duree as $i => $limite){
            if($duree <= $limite){
                $compteur['requetes'][$cle]['paliers'][$i]++;
            }
        }
        rewind($fichier);
        ftruncate($fichier, 0);
        fwrite($fichier, json_encode($compteur));
        fflush($fichier);
        flock($fichier, LOCK_UN);
        fclose($fichier);
    });
}
