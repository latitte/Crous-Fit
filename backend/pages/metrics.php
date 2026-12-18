<?php
// GET /metrics : les compteurs au format texte lu par Prometheus

$compteur = lire_compteur();
header('Content-Type: text/plain; version=0.0.4');

echo "# TYPE http_requests_total counter\n";
echo "# TYPE http_request_duration_seconds histogram\n";

foreach($compteur['requetes'] as $cle => $infos){
    list($methode, $route, $statut) = explode('|', $cle);
    $etiquettes = 'method="' . $methode . '",route="' . $route . '",status="' . $statut . '"';

    echo "http_requests_total{" . $etiquettes . "} " . $infos['nombre'] . "\n";
    foreach($limites_duree as $i => $limite){
        echo "http_request_duration_seconds_bucket{" . $etiquettes . ",le=\"$limite\"} " . $infos['paliers'][$i] . "\n";
    }
    echo "http_request_duration_seconds_bucket{" . $etiquettes . ",le=\"+Inf\"} " . $infos['nombre'] . "\n";
    echo "http_request_duration_seconds_count{" . $etiquettes . "} " . $infos['nombre'] . "\n";
    echo "http_request_duration_seconds_sum{" . $etiquettes . "} " . $infos['total'] . "\n";
}
echo "process_start_time_seconds " . $compteur['demarrage'] . "\n";
exit;
