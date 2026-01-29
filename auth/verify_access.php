<?php 
	
// ========================================================================
// auth/verify_access.php - Vérification des droits d'accès
// ========================================================================
require_once '../config/config.php';
require_once '../config/session.php';

/**
 * Vérifier si l'utilisateur est connecté
 * Rediriger vers login si non connecté
 */
function requireLogin() {
    if (!SessionManager::isLoggedIn()) {
        header('Location: ' . APP_URL . '/auth/login.php');
        exit;
    }
}

/**
 * Vérifier le rôle de l'utilisateur
 * Rediriger vers page d'accès refusé si non autorisé
 */
function requireRole($required_role) {
    requireLogin();
    
    if (!SessionManager::hasRole($required_role)) {
        SessionManager::setFlashMessage('error', 'Vous n\'avez pas les permissions nécessaires pour accéder à cette page.');
        header('Location: ' . APP_URL . '/index.php');
        exit;
    }
}

/**
 * Vérifier que l'utilisateur est coordinateur
 */
function requireCoordinateur() {
    requireRole([ROLE_COORDINATEUR, ROLE_DIRECTION]);
}

/**
 * Vérifier que l'utilisateur est accueil
 */
function requireAccueil() {
    requireRole([ROLE_ACCUEIL, ROLE_DIRECTION]);
}

/**
 * Vérifier que l'utilisateur est direction
 */
function requireDirection() {
    requireRole(ROLE_DIRECTION);
}
 ?>
