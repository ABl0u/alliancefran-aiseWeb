<?php
/**
 * init.php - Fichier d'initialisation principal
 * À inclure en PREMIER dans toutes les pages
 * Alliance Française Madagascar
 */

// Empêcher tout output avant
ob_start();

// Démarrer la session EN PREMIER (avant toute vérification)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Définir la constante d'accès
if (!defined('APP_ACCESS')) {
    define('APP_ACCESS', true);
}

// Charger les fichiers dans l'ordre
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/session.php';

// Nettoyer le buffer
if (ob_get_length()) {
    ob_end_clean();
}
?>