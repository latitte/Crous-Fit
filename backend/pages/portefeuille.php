<?php
// GET /api/wallet : le portefeuille de l'étudiant connecté

verifier_role(['student']);

reponse(200, portefeuille($utilisateur['id']));
