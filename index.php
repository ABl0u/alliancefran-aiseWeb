<?php
/**
 * index.php - Page d'accueil / Redirection automatique
 * Alliance Française Madagascar
 * 
 * Redirige l'utilisateur vers son tableau de bord selon son rôle
 */

// Charger la configuration (qui démarre la session)
require_once __DIR__ . '/config/init.php';

// Vérifier si l'utilisateur est connecté
if (!is_logged_in()) {
    header('Location: auth/login.php');
    exit;
}

// Récupérer le rôle de l'utilisateur
$user = get_logged_user();
$role = $user['role'] ?? null;

// Redirection en fonction du rôle
switch ($role) {
    case 'Direction':
        header('Location: direction/index.php');
        exit;
        
    case 'Coordinateur':
        header('Location: coordinateur/index.php');
        exit;
        
    case 'Accueil':
        header('Location: accueil/index.php');
        exit;
        
    default:
        // Si le rôle est inconnu ou mal configuré
        // Détruire la session et renvoyer vers login
        destroy_session();
        header('Location: auth/login.php?error=role_invalide');
        exit;
}
?>
