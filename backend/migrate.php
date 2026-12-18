<?php
// CLI seulement : rappels.php réutilise la connexion sans lancer les migrations.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function connexion_worker(){
  $bdd = new PDO(
    'mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . (getenv('DB_NAME') ?: 'crousfit') . ';charset=utf8mb4',
    getenv('DB_USER') ?: 'crousfit', getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : 'crousfit',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_TIMEOUT => 10, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]
  );
  $bdd->exec("SET time_zone = '+00:00'");
  return $bdd;
}
function verrou_worker($bdd, $purpose, $timeout = 0){
  $name = 'crous-fit:' . $purpose . ':' . substr(hash('sha256', getenv('DB_NAME') ?: 'crousfit'), 0, 32);
  $requete = $bdd->prepare('SELECT GET_LOCK(?, ?)');
  $requete->execute([$name, $timeout]);
  $value = $requete->fetchColumn();
  if ($value === null) { throw new RuntimeException('Advisory lock unavailable'); }
  return (int)$value === 1 ? $name : null;
}
function liberer_verrou_worker($bdd, $name){
  $requete = $bdd->prepare('SELECT RELEASE_LOCK(?)');
  $requete->execute([$name]); $requete->closeCursor();
}
function erreur_worker($error){
  return get_class($error) . ' (code ' . (string)$error->getCode() . ')';
}
function migration_sql($bdd, $path){
  $sql = file_get_contents($path);
  if ($sql === false) { throw new RuntimeException('Cannot read SQL'); }
  $requete = $bdd->query($sql);
  if ($requete !== false) { while ($requete->nextRowset()) {} $requete->closeCursor(); }
}
function executer_migrations(){
  $bdd = connexion_worker();
  $lock = verrou_worker($bdd, 'migrations', 60);
  if ($lock === null) { throw new RuntimeException('Migration lock timeout'); }
  try {
    $bdd->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(255) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
    $applied = $bdd->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $directory = getenv('DB_MIGRATIONS_DIR') ?: dirname(__DIR__) . '/db/migrations';
    if (!is_dir($directory)) { throw new RuntimeException('Missing migrations directory'); }
    $files = glob($directory . '/*.sql');
    if ($files === false) { throw new RuntimeException('Cannot list migrations'); }
    sort($files, SORT_STRING);
    foreach ($files as $file) {
      if (in_array(basename($file), $applied, true)) { continue; }
      echo '[migrate] application de ' . basename($file) . PHP_EOL;
      // MySQL valide automatiquement les changements de structure : noter le fichier après sa réussite.
      migration_sql($bdd, $file);
      $requete = $bdd->prepare('INSERT INTO schema_migrations (name) VALUES (?)');
      $requete->execute([basename($file)]);
    }
    if (getenv('SEED_DEMO') === 'true') {
      $directory = getenv('DB_SEEDS_DIR') ?: dirname(__DIR__) . '/db/seeds';
      if (!is_dir($directory)) { throw new RuntimeException('Missing seeds directory'); }
      $files = glob($directory . '/*.sql');
      if ($files === false) { throw new RuntimeException('Cannot list seeds'); }
      sort($files, SORT_STRING);
      foreach ($files as $file) { echo '[seed] ' . basename($file) . PHP_EOL; migration_sql($bdd, $file); }
    }
    // Les comptes démo sont créés APRÈS les migrations : compléter leurs soldes manquants.
    // Ne jamais écraser un solde existant lors d'un redémarrage.
    $requete = $bdd->prepare('INSERT INTO wallets (user_id, credits) SELECT id, 20 FROM users ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)');
    $requete->execute();
    $requete = $bdd->prepare('INSERT INTO loyalty_accounts (user_id, points) SELECT id, 0 FROM users ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)');
    $requete->execute();
    echo "[migrate] terminé\n";
  } finally { liberer_verrou_worker($bdd, $lock); }
}
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  try { executer_migrations(); } catch (Throwable $error) {
    fwrite(STDERR, '[migrate] échec : ' . erreur_worker($error) . PHP_EOL); exit(1);
  }
}
