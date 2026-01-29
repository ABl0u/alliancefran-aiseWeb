<?php
// auth/logout.php

// Démarrer la session pour pouvoir la détruire
session_start();

// Vider toutes les variables de session
$_SESSION = [];

// Si un cookie de session existe, on le supprime
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Détruire la session
session_destroy();

// Rediriger vers la page de connexion
header('Location: login.php');
exit;
