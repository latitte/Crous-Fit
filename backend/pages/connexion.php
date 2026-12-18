<?php
// POST /api/auth/login : connexion avec e-mail + mot de passe
// Reçoit : {"email": "...", "password": "..."}

$email        = isset($donnees['email']) ? strtolower(trim($donnees['email'])) : '';
$mot_de_passe = isset($donnees['password']) ? $donnees['password'] : '';

if(!filter_var($email, FILTER_VALIDATE_EMAIL)){
    erreur(400, ['Veuillez saisir une adresse e-mail valide.']);
}
if($mot_de_passe == ''){
    erreur(400, ['Le mot de passe est obligatoire.']);
}

// On cherche l'utilisateur dans la base
$requete = $bdd->prepare('SELECT id, name, email, role, password_hash FROM users WHERE email = ?');
$requete->execute([$email]);
$compte = $requete->fetch();

// password_verify compare le mot de passe tapé avec le mot de passe chiffré de la base
if(!$compte || !password_verify($mot_de_passe, $compte['password_hash'])){
    erreur(401, 'Identifiants incorrects. Vérifiez votre e-mail et votre mot de passe.');
}

// On ne renvoie jamais le mot de passe chiffré au front
unset($compte['password_hash']);
$compte['id'] = (int)$compte['id'];

reponse(200, ['accessToken' => creer_jeton($compte), 'user' => $compte]);
