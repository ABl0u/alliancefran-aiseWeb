<?php
/**
 * config/session.php
 * Gestion des sessions utilisateur
 * Alliance Française Madagascar
 */

// Empêcher l'accès direct
if (!defined('APP_ACCESS')) {
    die('Accès direct non autorisé');
}

// La session est déjà démarrée dans init.php, ne pas la redémarrer

/**
 * Régénérer l'ID de session pour la sécurité
 */
function regenerate_session() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/**
 * Vérifier si l'utilisateur est connecté
 * @return bool
 */
function is_logged_in() {
    return isset($_SESSION['user_id']) && 
           isset($_SESSION['user_role']) && 
           isset($_SESSION['etablissement_id']);
}

/**
 * Vérifier le timeout de la session (8 heures)
 * @return bool
 */
function check_session_timeout() {
    $timeout_duration = 28800; // 8 heures
    
    if (isset($_SESSION['last_activity'])) {
        $elapsed_time = time() - $_SESSION['last_activity'];
        
        if ($elapsed_time > $timeout_duration) {
            destroy_session();
            if (!headers_sent()) {
                header('Location: ' . APP_URL . '/auth/login.php?timeout=1');
                exit();
            }
            return false;
        }
    }
    
    $_SESSION['last_activity'] = time();
    return true;
}

/**
 * Initialiser les variables de session après connexion
 * @param array $user_data Données de l'utilisateur
 */
function init_session($user_data) {
    regenerate_session();
    
    $_SESSION['user_id'] = $user_data['id_user'];
    $_SESSION['user_nom'] = $user_data['nom'];
    $_SESSION['user_prenom'] = $user_data['prenom'] ?? '';
    $_SESSION['user_role'] = $user_data['role'];
    $_SESSION['user_photo'] = $user_data['photo'] ?? '';
    $_SESSION['user_email'] = $user_data['email'] ?? '';
    $_SESSION['etablissement_id'] = $user_data['id_etablissement'];
    $_SESSION['etablissement_nom'] = $user_data['nom_etablissement'] ?? '';
    $_SESSION['etablissement_logo'] = $user_data['logo'] ?? '';
    $_SESSION['last_activity'] = time();
    $_SESSION['login_time'] = time();
    $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'] ?? '';
    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
}

/**
 * Vérifier si l'utilisateur a un rôle spécifique
 * @param string|array $roles Rôle(s) autorisé(s)
 * @return bool
 */
function has_role($roles) {
    if (!is_logged_in()) {
        return false;
    }
    
    // Direction a accès à tout
    if ($_SESSION['user_role'] === 'Direction') {
        return true;
    }
    
    if (is_array($roles)) {
        return in_array($_SESSION['user_role'], $roles);
    }
    
    return $_SESSION['user_role'] === $roles;
}

/**
 * Vérifier les permissions d'accès par rôle
 * @param string $required_role Rôle requis
 * @param string $redirect_url URL de redirection si accès refusé
 * @return bool
 */
function check_access($required_role, $redirect_url = null) {
    if ($redirect_url === null) {
        $redirect_url = defined('APP_URL') ? APP_URL . '/auth/login.php' : '/auth/login.php';
    }
    
    if (!is_logged_in()) {
        if (!headers_sent()) {
            header("Location: $redirect_url?access=denied");
            exit();
        }
        return false;
    }
    
    // Direction a accès à tout
    if ($_SESSION['user_role'] === 'Direction') {
        return true;
    }
    
    if ($_SESSION['user_role'] !== $required_role) {
        if (!headers_sent()) {
            $index_url = defined('APP_URL') ? APP_URL . '/index.php' : '/index.php';
            header("Location: $index_url?error=unauthorized");
            exit();
        }
        return false;
    }
    
    return true;
}

/**
 * Vérifier l'accès à plusieurs rôles
 * @param array $allowed_roles Rôles autorisés
 * @param string $redirect_url URL de redirection
 * @return bool
 */
function check_multi_access($allowed_roles, $redirect_url = null) {
    if ($redirect_url === null) {
        $redirect_url = defined('APP_URL') ? APP_URL . '/auth/login.php' : '/auth/login.php';
    }
    
    if (!is_logged_in()) {
        if (!headers_sent()) {
            header("Location: $redirect_url?access=denied");
            exit();
        }
        return false;
    }
    
    // Direction a accès à tout
    if ($_SESSION['user_role'] === 'Direction') {
        return true;
    }
    
    if (!in_array($_SESSION['user_role'], $allowed_roles)) {
        if (!headers_sent()) {
            $index_url = defined('APP_URL') ? APP_URL . '/index.php' : '/index.php';
            header("Location: $index_url?error=unauthorized");
            exit();
        }
        return false;
    }
    
    return true;
}

/**
 * Détruire la session et déconnecter l'utilisateur
 */
function destroy_session() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = array();
        
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        
        session_destroy();
    }
}

/**
 * Obtenir les informations de l'utilisateur connecté
 * @return array|null
 */
function get_logged_user() {
    if (!is_logged_in()) {
        return null;
    }
    
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'nom' => $_SESSION['user_nom'] ?? '',
        'prenom' => $_SESSION['user_prenom'] ?? '',
        'nom_complet' => trim(($_SESSION['user_prenom'] ?? '') . ' ' . ($_SESSION['user_nom'] ?? '')),
        'role' => $_SESSION['user_role'] ?? '',
        'photo' => $_SESSION['user_photo'] ?? '',
        'email' => $_SESSION['user_email'] ?? '',
        'etablissement_id' => $_SESSION['etablissement_id'] ?? null,
        'etablissement_nom' => $_SESSION['etablissement_nom'] ?? '',
        'etablissement_logo' => $_SESSION['etablissement_logo'] ?? ''
    ];
}

/**
 * Vérifier la validité de la session (User Agent)
 * @return bool
 */
function validate_session() {
    if (!is_logged_in()) {
        return false;
    }
    
    // Vérifier le User Agent
    if (isset($_SESSION['user_agent']) && 
        isset($_SERVER['HTTP_USER_AGENT']) && 
        $_SESSION['user_agent'] !== $_SERVER['HTTP_USER_AGENT']) {
        destroy_session();
        if (!headers_sent()) {
            $login_url = defined('APP_URL') ? APP_URL . '/auth/login.php' : '/auth/login.php';
            header('Location: ' . $login_url . '?error=session_invalid');
            exit();
        }
        return false;
    }
    
    return true;
}

/**
 * Définir un message flash pour la prochaine page
 * @param string $type Type de message (success, error, warning, info)
 * @param string $message Message à afficher
 */
function set_flash_message($type, $message) {
    $_SESSION['flash_message'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Récupérer et supprimer le message flash
 * @return array|null
 */
function get_flash_message() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $message;
    }
    return null;
}

/**
 * Obtenir la durée de connexion
 * @return string
 */
function get_session_duration() {
    if (!isset($_SESSION['login_time'])) {
        return 'N/A';
    }
    
    $duration = time() - $_SESSION['login_time'];
    $hours = floor($duration / 3600);
    $minutes = floor(($duration % 3600) / 60);
    
    return sprintf('%dh %dm', $hours, $minutes);
}

/**
 * Classe SessionManager pour compatibilité
 */
class SessionManager {
    
    /**
     * Connecter un utilisateur
     */
    public static function login($user_data) {
        init_session($user_data);
    }
    
    /**
     * Vérifier si connecté
     */
    public static function isLoggedIn() {
        return is_logged_in();
    }
    
    /**
     * Obtenir l'utilisateur
     */
    public static function getUser() {
        return get_logged_user();
    }
    
    /**
     * Obtenir le rôle
     */
    public static function getUserRole() {
        return $_SESSION['user_role'] ?? null;
    }
    
    /**
     * Obtenir l'ID de l'utilisateur
     */
    public static function getUserId() {
        return $_SESSION['user_id'] ?? null;
    }
    
    /**
     * Obtenir le nom complet
     */
    public static function getUserFullName() {
        if (!is_logged_in()) {
            return '';
        }
        return trim(($_SESSION['user_prenom'] ?? '') . ' ' . ($_SESSION['user_nom'] ?? ''));
    }
    
    /**
     * Obtenir l'ID établissement
     */
    public static function getEtablissementId() {
        return $_SESSION['etablissement_id'] ?? null;
    }
    
    /**
     * Obtenir le nom établissement
     */
    public static function getEtablissementName() {
        return $_SESSION['etablissement_nom'] ?? '';
    }
    
    /**
     * Vérifier le rôle
     */
    public static function hasRole($role) {
        return has_role($role);
    }
    
    /**
     * Déconnexion
     */
    public static function logout() {
        destroy_session();
    }
    
    /**
     * Message flash
     */
    public static function setFlashMessage($type, $message) {
        set_flash_message($type, $message);
    }
    
    /**
     * Récupérer message flash
     */
    public static function getFlashMessage() {
        return get_flash_message();
    }
}

// Vérifier automatiquement le timeout à chaque requête
if (is_logged_in()) {
    check_session_timeout();
    validate_session();
}
?>