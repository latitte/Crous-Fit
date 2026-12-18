<?php
// POST /api/wallet/subscribe : acheter un abonnement de 30 jours avec ses crédits
// Reçoit : {"planCode": "essentiel"}   (ou "liberte", "illimite")

verifier_role(['student']);

$code = isset($donnees['planCode']) ? $donnees['planCode'] : '';
if(!isset($abonnements[$code])){
    erreur(400, ['planCode must be one of the following values: essentiel, liberte, illimite']);
}
$abonnement = $abonnements[$code];

$bdd->beginTransaction();

// Assez de crédits pour payer l'abonnement ?
$requete = $bdd->prepare('SELECT credits FROM wallets WHERE user_id = ? FOR UPDATE');
$requete->execute([$utilisateur['id']]);
$portefeuille = $requete->fetch();
if(!$portefeuille || $portefeuille['credits'] < $abonnement['price']){
    erreur(404, 'Crédits insuffisants : il faut ' . $abonnement['price'] . ' crédits fictifs.');
}

// 1. On paie l'abonnement
$requete = $bdd->prepare('UPDATE wallets SET credits = credits - ? WHERE user_id = ?');
$requete->execute([$abonnement['price'], $utilisateur['id']]);
$requete = $bdd->prepare("INSERT INTO credit_transactions (user_id, amount, kind, label) VALUES (?, ?, 'subscription', ?)");
$requete->execute([$utilisateur['id'], -$abonnement['price'], 'Abonnement ' . $abonnement['name'] . ' (30 jours)']);

// 2. On enregistre l'abonnement pour 30 jours
$requete = $bdd->prepare('INSERT INTO subscriptions (user_id, plan_code, ends_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))');
$requete->execute([$utilisateur['id'], $code]);

// 3. On ajoute les crédits inclus dans l'abonnement
$requete = $bdd->prepare('UPDATE wallets SET credits = credits + ? WHERE user_id = ?');
$requete->execute([$abonnement['credits'], $utilisateur['id']]);
$requete = $bdd->prepare("INSERT INTO credit_transactions (user_id, amount, kind, label) VALUES (?, ?, 'topup', ?)");
$requete->execute([$utilisateur['id'], $abonnement['credits'], 'Crédits inclus — ' . $abonnement['name']]);

$bdd->commit();

reponse(201, portefeuille($utilisateur['id']));
