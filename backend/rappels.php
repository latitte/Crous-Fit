<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/migrate.php';

function reponse_smtp($socket, $codes){
  $reply = '';
  do {
    $line = fgets($socket, 4096);
    if ($line === false) { throw new RuntimeException('SMTP connection closed'); }
    $reply .= $line;
  } while (strlen($line) >= 4 && $line[3] === '-');
  if (!in_array((int)substr($line, 0, 3), $codes, true)) { throw new RuntimeException('SMTP command rejected'); }
  return $reply;
}
function commande_smtp($socket, $command, $codes){
  $data = $command . "\r\n";
  while ($data !== '') {
    $written = fwrite($socket, $data);
    if ($written === false || $written === 0) { throw new RuntimeException('SMTP write failed'); }
    $data = substr($data, $written);
  }
  return reponse_smtp($socket, $codes);
}
function envoyer_rappel($row){
  $recipient = (string)$row['email'];
  $from = getenv('MAIL_FROM') ?: 'Crous-Fit <no-reply@crous-fit.local>';
  if (preg_match('/[\r\n]/', $from . $recipient) || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    throw new RuntimeException('Invalid mail address');
  }
  preg_match('/<([^>]+)>/', $from, $match);
  $sender = $match[1] ?? $from;
  if (!filter_var($sender, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Invalid sender'); }
  $start = (new DateTimeImmutable($row['start_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Paris'));
  // Même contenu que v2 : message français et noms de jours du calendrier PHP.
  $when = $start->format('l j F') . ' à ' . $start->format('H:i');
  $subject = '=?UTF-8?B?' . base64_encode('Dans 1 h : ' . $row['facility']) . '?=';
  $body = "Bonjour {$row['name']},\n\nRappel : votre réservation « {$row['facility']} » commence dans une heure, {$when}.\nLieu : {$row['location']}.\n\nÀ tout de suite,\nCrous-Fit";
  $headers = ['From: ' . $from, 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: base64'];
  if ((getenv('MAIL_TRANSPORT') ?: 'smtp') === 'mail') {
    if (!mail($recipient, $subject, chunk_split(base64_encode($body)), implode("\r\n", $headers))) {
      throw new RuntimeException('mail() failed');
    }
    return;
  }
  $host = getenv('SMTP_HOST') ?: '';
  $port = (int)(getenv('SMTP_PORT') ?: '587');
  if ($host === '' || !preg_match('/^[a-zA-Z0-9.:-]+$/', $host)) { throw new RuntimeException('Invalid SMTP host'); }
  $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
  $socket = stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 30, STREAM_CLIENT_CONNECT, $context);
  if ($socket === false) { throw new RuntimeException('SMTP connection failed'); }
  stream_set_timeout($socket, 30);
  try {
    reponse_smtp($socket, [220]);
    $hello = commande_smtp($socket, 'EHLO crous-fit.local', [250]);
    if ($port !== 465 && stripos($hello, 'STARTTLS') !== false) {
      commande_smtp($socket, 'STARTTLS', [220]);
      if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) { throw new RuntimeException('TLS failed'); }
      commande_smtp($socket, 'EHLO crous-fit.local', [250]);
    } elseif ($port !== 465 && getenv('SMTP_ALLOW_INSECURE') !== 'true') {
      throw new RuntimeException('SMTP requires TLS');
    }
    if (getenv('SMTP_USER')) {
      commande_smtp($socket, 'AUTH LOGIN', [334]);
      commande_smtp($socket, base64_encode(getenv('SMTP_USER')), [334]);
      commande_smtp($socket, base64_encode(getenv('SMTP_PASSWORD') ?: ''), [235]);
    }
    commande_smtp($socket, 'MAIL FROM:<' . $sender . '>', [250]);
    commande_smtp($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
    commande_smtp($socket, 'DATA', [354]);
    $message = implode("\r\n", array_merge(['To: ' . $recipient, 'Subject: ' . $subject, 'Date: ' . date(DATE_RFC2822)], $headers))
      . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
    commande_smtp($socket, $message . '.', [250]);
    // Le serveur a accepté le message : ne pas le renvoyer si QUIT échoue.
    @fwrite($socket, "QUIT\r\n");
  } finally { fclose($socket); }
}
function verifier_rappels(){
  $bdd = connexion_worker();
  $lock = verrou_worker($bdd, 'reminders');
  if ($lock === null) { return; }
  try {
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $requete = $bdd->prepare("SELECT r.id,u.name,u.email,f.name facility,f.location,r.start_at
      FROM reservations r JOIN users u ON u.id=r.user_id JOIN facilities f ON f.id=r.facility_id
      LEFT JOIN notification_log n ON n.reservation_id=r.id AND n.kind='one-hour-reminder'
      WHERE r.status='confirmed' AND r.start_at>=? AND r.start_at<? AND n.id IS NULL");
    $requete->execute([$now->modify('+59 minutes')->format('Y-m-d H:i:s'), $now->modify('+61 minutes')->format('Y-m-d H:i:s')]);
    $rows = $requete->fetchAll();
    foreach ($rows as $row) {
      if ($GLOBALS['reminders_stop']) { break; }
      try {
        envoyer_rappel($row);
        // Comme en v2, un arrêt entre envoi et journalisation peut doubler le rappel.
        $insert = $bdd->prepare("INSERT IGNORE INTO notification_log(reservation_id,kind) VALUES (?, 'one-hour-reminder')");
        $insert->execute([$row['id']]);
      } catch (Throwable $error) {
        fwrite(STDERR, '[rappels] réservation ' . (int)$row['id'] . ' : ' . erreur_worker($error) . PHP_EOL);
      }
    }
  } finally { liberer_verrou_worker($bdd, $lock); }
}
$GLOBALS['reminders_stop'] = false;
if (function_exists('pcntl_async_signals')) {
  pcntl_async_signals(true);
  foreach ([SIGTERM, SIGINT] as $signal) { pcntl_signal($signal, function (){ $GLOBALS['reminders_stop'] = true; }); }
}
$once = in_array('--once', $argv, true);
$enabled = (getenv('MAIL_TRANSPORT') ?: 'smtp') === 'mail' || (bool)getenv('SMTP_HOST');
if (!$enabled) { fwrite(STDERR, "[rappels] désactivés : configurer SMTP_HOST ou MAIL_TRANSPORT=mail.\n"); }
do {
  if ($enabled) {
    try { verifier_rappels(); } catch (Throwable $error) {
      fwrite(STDERR, '[rappels] échec : ' . erreur_worker($error) . PHP_EOL);
      if ($once) { exit(1); }
    }
  }
  if ($once) { break; }
  for ($i = 0; $i < 60 && !$GLOBALS['reminders_stop']; $i++) { sleep(1); }
} while (!$GLOBALS['reminders_stop']);
