<?php
// POST /api/wallet/topup : ajouter des crédits (fictifs, aucun paiement)
// Reçoit : {"credits": 10}   (entre 5 et 100)

verifier_role(['student']);

$credits = isset($donnees['credits']) ? $donnees['credits'] : 0;
if(!is_int($credits) || $credits < 5 || $credits > 100){
    erreur(400, ['credits must not be less than 5', 'credits must not be greater than 100']);
}

$bdd->beginTransaction();

$requete = $bdd->prepare('UPDATE wallets SET credits = credits + ? WHERE user_id = ?');
$requete->execute([$credits, $utilisateur['id']]);

$requete = $bdd->prepare("INSERT INTO credit_transactions (user_id, amount, kind, label) VALUES (?, ?, 'topup', 'Recharge fictive')");
$requete->execute([$utilisateur['id'], $credits]);

$bdd->commit();

reponse(201, portefeuille($utilisateur['id']));
