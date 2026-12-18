<?php
// Tests purs : aucune base, aucun serveur, aucune bibliothèque à installer.
require __DIR__ . '/../fonctions.php';
$nombre = 0;
function verifier($nom, $condition) {
    global $nombre;
    if (!$condition) { throw new RuntimeException("ÉCHEC : $nom"); }
    $nombre++; echo "OK $nom\n";
}
verifier('année bissextile', jour_valide('2028-02-29'));
verifier('jour impossible', !jour_valide('2026-02-29'));
verifier('format strict', !jour_valide('2026-2-01'));
verifier('entrée non textuelle', !jour_valide(null));
verifier('date invalide', lire_date('invalide') === null);
verifier('chevauchement', se_chevauchent(10, 20, 15, 25));
verifier('créneaux adjacents', !se_chevauchent(10, 20, 20, 30));
verifier('créneaux séparés', !se_chevauchent(10, 20, 30, 40));
verifier('aller-retour SQL UTC', timestamp_vers_sql(sql_vers_timestamp('2026-12-17 14:30:00')) === '2026-12-17 14:30:00');
verifier('Paris hiver', timestamp_vers_iso(sql_vers_timestamp('2026-12-17 14:30:00')) === '2026-12-17T15:30:00.000+01:00');
verifier('Paris été', timestamp_vers_iso(sql_vers_timestamp('2026-07-17 14:30:00')) === '2026-07-17T16:30:00.000+02:00');
verifier('heure locale Paris', heure_paris('2026-12-17', '15:30') === sql_vers_timestamp('2026-12-17 14:30:00'));
verifier('encodage binaire URL', base64url_decode(base64url_encode("\x00\xff?texte")) === "\x00\xff?texte");
putenv('JWT_EXPIRES_IN=30m'); verifier('durée minutes', duree_jeton() === 1800);
putenv('JWT_EXPIRES_IN=2d'); verifier('durée jours', duree_jeton() === 172800);
putenv('JWT_SECRET=secret-reserve-aux-tests');
$utilisateur = ['id'=>42, 'name'=>'Test', 'email'=>'test@example.test', 'role'=>'student'];
$jeton = creer_jeton($utilisateur);
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $jeton;
verifier('jeton signé relu', utilisateur_connecte() === $utilisateur);
[$entete, $contenu, $signature] = explode('.', $jeton);
verifier('signature HMAC', hash_equals(base64url_encode(hash_hmac('sha256', "$entete.$contenu", 'secret-reserve-aux-tests', true)), $signature));
verifier('expiration future', json_decode(base64url_decode($contenu), true)['exp'] > time());
echo "$nombre tests unitaires réussis.\n";
