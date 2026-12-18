<?php
// Client HTTP réel. À lancer sur une base de démonstration isolée : crée un compte.
$base = rtrim(getenv('BASE_URL') ?: 'http://127.0.0.1:8081/api', '/');
function requete($chemin, $methode = 'GET', $corps = null, $jeton = null) {
    global $base;
    $entetes = "Content-Type: application/json\r\n";
    if ($jeton) { $entetes .= "Authorization: Bearer $jeton\r\n"; }
    $options = ['method'=>$methode, 'header'=>$entetes, 'ignore_errors'=>true, 'timeout'=>20];
    if ($corps !== null) { $options['content'] = json_encode($corps); }
    $texte = file_get_contents($base . $chemin, false, stream_context_create(['http'=>$options]));
    if ($texte === false) { throw new RuntimeException("Serveur inaccessible : $chemin"); }
    preg_match('/\s(\d{3})\s/', $http_response_header[0], $match);
    return [(int)$match[1], $texte];
}
function verifier($nom, $condition) {
    if (!$condition) { throw new RuntimeException("ÉCHEC : $nom"); }
    echo "OK $nom\n";
}
function appel($chemin, $methode = 'GET', $corps = null, $jeton = null, $attendu = 200) {
    [$statut, $texte] = requete($chemin, $methode, $corps, $jeton);
    verifier("$methode $chemin : $statut attendu $attendu", $statut === $attendu);
    return json_decode($texte, true, 512, JSON_THROW_ON_ERROR);
}
function connexion($email, $motdepasse) {
    return appel('/auth/login', 'POST', ['email'=>$email, 'password'=>$motdepasse])['accessToken'];
}
verifier('santé SQL', appel('/health')['database'] === 'up');
appel('/facilities', 'GET', null, null, 401);
$etudiant = connexion('etudiant@demo.test', 'etudiant123');
$personnel = connexion('personnel@demo.test', 'personnel123');
verifier('compte étudiant', appel('/auth/me', 'GET', null, $etudiant)['role'] === 'student');
verifier('compte personnel', appel('/auth/me', 'GET', null, $personnel)['role'] === 'staff');
appel('/wallet', 'GET', null, $personnel, 403);
appel('/reservations', 'GET', null, $etudiant, 403);
$compte = appel('/auth/register', 'POST', ['name'=>'Test intégration', 'email'=>'integration-'.bin2hex(random_bytes(8)).'@example.test', 'password'=>'TestPass123!'], null, 201);
$jeton = $compte['accessToken'];
verifier('10 crédits de bienvenue', appel('/wallet', 'GET', null, $jeton)['credits'] == 10);
verifier('recharge 30', appel('/wallet/topup', 'POST', ['credits'=>30], $jeton, 201)['credits'] == 40);
appel('/wallet/topup', 'POST', ['credits'=>4], $jeton, 400);
$installations = appel('/facilities', 'GET', null, $jeton);
verifier('installations disponibles', count($installations) > 0);
$salle = appel('/facilities/'.$installations[0]['id'], 'GET', null, $jeton);
$id = $salle['id']; $libres = [];
for ($decalage = 3; $decalage <= 16 && count($libres) < 2; $decalage++) {
    $jour = (new DateTimeImmutable('now', new DateTimeZone('Europe/Paris')))->modify("+$decalage days")->format('Y-m-d');
    $planning = appel("/facilities/$id/planning?date=$jour", 'GET', null, $jeton);
    $libres = array_values(array_filter($planning['slots'], fn($s)=>$s['status'] === 'free'));
}
verifier('deux créneaux libres pour réserver et modifier', count($libres) >= 2);
$corps = ['facilityId'=>$id, 'start'=>$libres[0]['start'], 'end'=>$libres[0]['end']];
$reservation = appel('/reservations', 'POST', $corps, $jeton, 201);
$portefeuille = appel('/wallet', 'GET', null, $jeton);
verifier('débit et +5 points', $portefeuille['credits'] == 40-$salle['creditCost'] && $portefeuille['points'] == 5);
$conflit = appel('/reservations', 'POST', $corps, $jeton, 409);
verifier('conflit métier', $conflit['code'] === 'FACILITY_CONFLICT');
verifier('rollback des points', appel('/wallet', 'GET', null, $jeton)['points'] == 5);
$corps['start'] = $libres[1]['start']; $corps['end'] = $libres[1]['end'];
$rid = $reservation['id'];
$modifiee = appel("/reservations/$rid", 'PATCH', $corps, $jeton);
verifier('réservation modifiée', $modifiee['start'] === $corps['start']);
verifier('annulation', appel("/reservations/$rid", 'DELETE', null, $jeton)['status'] === 'cancelled');
$portefeuille = appel('/wallet', 'GET', null, $jeton);
verifier('remboursement et points conservés', $portefeuille['credits'] == 40 && $portefeuille['points'] == 5);
appel("/reservations/$rid", 'DELETE', null, $jeton, 409);
$historique = appel('/reservations/me', 'GET', null, $jeton);
verifier('historique annulation', in_array($rid, array_column($historique['past'], 'id')));
$abonnement = appel('/wallet/subscribe', 'POST', ['planCode'=>'essentiel'], $jeton, 201);
verifier('abonnement et solde net', $abonnement['credits'] == 36 && $abonnement['activeSubscription']['plan'] === 'essentiel');
verifier('abonnement 30 jours', abs(strtotime($abonnement['activeSubscription']['endsAt'])-time()-30*86400) < 30);
appel('/reservations', 'GET', null, $personnel);
appel('/reservations/stats?days=30', 'GET', null, $personnel);
$fermeture = null; $horaire = null;
try {
    appel("/facilities/$id/closures", 'POST', ['start'=>$jour.'T00:00:00+01:00', 'end'=>$jour.'T00:30:00+01:00', 'reason'=>'Test'], $jeton, 403);
    $fermeture = appel("/facilities/$id/closures", 'POST', ['start'=>$jour.'T00:00:00+01:00', 'end'=>$jour.'T00:30:00+01:00', 'reason'=>'Test intégration'], $personnel, 201);
    verifier('fermeture listée', in_array($fermeture['id'], array_column(appel("/facilities/$id/closures", 'GET', null, $personnel), 'id')));
    $horaire = appel("/facilities/$id/opening-hours", 'POST', ['weekday'=>1, 'startTime'=>'00:00', 'endTime'=>'00:30'], $personnel, 201);
} finally {
    if ($horaire) { appel("/facilities/$id/opening-hours/".$horaire['id'], 'DELETE', null, $personnel); }
    if ($fermeture) { appel("/facilities/$id/closures/".$fermeture['id'], 'DELETE', null, $personnel); }
}
[$statut, $metrics] = requete('/metrics');
verifier('métriques Prometheus', $statut === 200 && str_contains($metrics, 'http_requests_total') && str_contains($metrics, 'http_request_duration_seconds_bucket') && str_contains($metrics, '/api/wallet/topup'));
echo "Tous les scénarios API ont réussi.\n";
