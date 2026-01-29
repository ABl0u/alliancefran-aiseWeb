<?php
// ========================================================================
// config/database.php - Configuration de la connexion à la base de données
// ========================================================================
// Empêcher l'accès direct
if (!defined('APP_ACCESS')) {
    die('Accès direct non autorisé');
}
define('DB_HOST', 'localhost');
define('DB_USER', 'alliance');
define('DB_PASS', 'alliance123');
define('DB_NAME', 'alliance_francaise');
define('DB_CHARSET', 'utf8mb4');

class Database {
    private static $instance = null;
    private $conn;
    
    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
            ];
            
            $this->conn = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch(PDOException $e) {
            die("Erreur de connexion à la base de données : " . $e->getMessage());
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->conn;
    }
    
    // Empêcher le clonage de l'instance
    private function __clone() {}
    
    // Empêcher la désérialisation
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
}

// ========================================================================
// Configuration générale de l'application (extraité de config.php)
// ========================================================================

// Fuseau horaire
date_default_timezone_set('Indian/Antananarivo');

// Configuration de l'application
define('APP_NAME', 'Alliance Française Madagascar');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://localhost/alliance-francaise');

// Chemins
define('ROOT_PATH', dirname(__DIR__));
define('INCLUDES_PATH', ROOT_PATH . '/includes');
define('ASSETS_PATH', ROOT_PATH . '/assets');
define('UPLOADS_PATH', ROOT_PATH . '/uploads');

// URLs
define('ASSETS_URL', APP_URL . '/assets');
define('UPLOADS_URL', APP_URL . '/uploads');

// Couleurs Alliance Française
define('COLOR_BLUE', '#003DA5');
define('COLOR_WHITE', '#FFFFFF');
define('COLOR_RED', '#ED2939');

// Rôles utilisateurs
define('ROLE_DIRECTION', 'Direction');
define('ROLE_ACCUEIL', 'Accueil');
define('ROLE_COORDINATEUR', 'Coordinateur');

// Mode debug
define('DEBUG_MODE', true);

if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}
?>
