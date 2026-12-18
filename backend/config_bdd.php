<?php
// ------------------------------------------------------------
// Connexion à la base de données MySQL
// Les identifiants viennent du fichier .env (via docker-compose)
// ------------------------------------------------------------
$servname = getenv('DB_HOST');
$port     = getenv('DB_PORT') ?: 3306;
$dbname   = getenv('DB_NAME');
$user     = getenv('DB_USER');
$pass     = getenv('DB_PASSWORD');

$bdd = new PDO("mysql:host=$servname;port=$port;dbname=$dbname;charset=utf8mb4", $user, $pass);

// En cas d'erreur SQL, PDO lance une exception (attrapée dans index.php)
$bdd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
// fetch() renvoie un tableau avec le nom des colonnes : $ligne['name']
$bdd->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
// Les vraies requêtes préparées de MySQL (les nombres restent des nombres)
$bdd->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

// Toutes les dates sont enregistrées en heure UTC dans la base
$bdd->exec("SET time_zone = '+00:00'");
