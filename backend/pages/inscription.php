<?php
// POST /api/auth/register : création d'un compte étudiant
// Reçoit : {"name": "...", "email": "...", "password": "..."}

$nom          = isset($donnees['name']) ? trim($donnees['name']) : '';
$email        = isset($donnees['email']) ? strtolower(trim($donnees['email'])) : '';
$mot_de_passe = isset($donnees['password']) ? $donnees['password'] : '';

// On vérifie les champs et on garde toutes les erreurs pour les afficher en une fois
$erreurs = [];
if(mb_strlen($nom) < 2 || mb_strlen($nom) > 150){
    $erreurs[] = 'Votre nom doit comporter au moins 2 caractères.';
}
if(!filter_var($email, FILTER_VALIDATE_EMAIL)){
    $erreurs[] = 'Veuillez saisir une adresse e-mail valide.';
}
if(!is_string($mot_de_passe) || mb_strlen($mot_de_passe) < 8 || mb_strlen($mot_de_passe) > 200){
    $erreurs[] = 'Le mot de passe doit comporter au moins 8 caractères.';
}
if(count($erreurs) > 0){
    erreur(400, $erreurs);
}

// L'e-mail est-il déjà utilisé ?
$requete = $bdd->prepare('SELECT id FROM users WHERE email = ?');
$requete->execute([$email]);
if($requete->fetch()){
    erreur(409, 'Un compte existe déjà avec cette adresse e-mail.');
}

// Transaction : soit TOUT est enregistré, soit RIEN (si une requête plante)
$bdd->beginTransaction();

// 1. Le compte (mot de passe chiffré avec password_hash)
$requete = $bdd->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'student')");
$requete->execute([$nom, $email, password_hash($mot_de_passe, PASSWORD_BCRYPT)]);
$id = (int)$bdd->lastInsertId();

// 2. Le portefeuille avec 10 crédits offerts
$requete = $bdd->prepare('INSERT INTO wallets (user_id, credits) VALUES (?, 10)');
$requete->execute([$id]);
$requete = $bdd->prepare("INSERT INTO credit_transactions (user_id, amount, kind, label) VALUES (?, 10, 'topup', 'Crédits de bienvenue')");
$requete->execute([$id]);

// 3. Le compte fidélité, à 0 point
$requete = $bdd->prepare('INSERT INTO loyalty_accounts (user_id, points) VALUES (?, 0)');
$requete->execute([$id]);

$bdd->commit();

$compte = ['id' => $id, 'name' => $nom, 'email' => $email, 'role' => 'student'];
reponse(201, ['accessToken' => creer_jeton($compte), 'user' => $compte]);
