<?php
/**
 * config.php - Configuration générale de l'application
 * Alliance Française Madagascar
 * 
 * Ce fichier contient toutes les configurations générales du système
 * À inclure via init.php pour éviter les problèmes de headers
 */

// Empêcher l'accès direct
if (!defined('APP_ACCESS')) {
    die('Accès direct non autorisé');
}

// ========================================================================
// CONFIGURATION SERVEUR ET ENVIRONNEMENT
// ========================================================================

// Fuseau horaire de Madagascar
date_default_timezone_set('Indian/Antananarivo');

// Mode debug (DÉSACTIVER EN PRODUCTION)
define('DEBUG_MODE', true);

if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    ini_set('log_errors', 1);
    ini_set('error_log', __DIR__ . '/../logs/php_errors.log');
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', __DIR__ . '/../logs/php_errors.log');
}

// ========================================================================
// INFORMATIONS DE L'APPLICATION
// ========================================================================

define('APP_NAME', 'Alliance Française Madagascar');
define('APP_SHORT_NAME', 'AF Madagascar');
define('APP_VERSION', '1.0.0');
define('APP_AUTHOR', 'Alliance Française');
define('APP_DESCRIPTION', 'Système de gestion pour Alliance Française Madagascar');

// ========================================================================
// CHEMINS ET URLS
// ========================================================================

// Chemin racine du projet
define('ROOT_PATH', dirname(__DIR__));

// Chemins des dossiers
define('CONFIG_PATH', ROOT_PATH . '/config');
define('INCLUDES_PATH', ROOT_PATH . '/includes');
define('ASSETS_PATH', ROOT_PATH . '/assets');
define('UPLOADS_PATH', ROOT_PATH . '/uploads');
define('LOGS_PATH', ROOT_PATH . '/logs');
define('TEMP_PATH', ROOT_PATH . '/temp');

// Sous-dossiers uploads
define('LOGO_UPLOAD_PATH', UPLOADS_PATH . '/logos');
define('PHOTO_UPLOAD_PATH', UPLOADS_PATH . '/photos');
define('DOC_UPLOAD_PATH', UPLOADS_PATH . '/documents');
define('CONTRAT_UPLOAD_PATH', UPLOADS_PATH . '/contrats');
define('FACTURE_UPLOAD_PATH', UPLOADS_PATH . '/factures');

// URL de base (à adapter selon votre environnement)
// Pour localhost
//define('APP_URL', 'http://localhost/alliance-francaise');
define('APP_URL', 'http://localhost/alliance-francaise');

// Pour production (décommenter et adapter)
// define('APP_URL', 'https://www.alliancefrancaise.mg');

// URLs des ressources
define('ASSETS_URL', APP_URL . '/assets');
define('UPLOADS_URL', APP_URL . '/uploads');
define('CSS_URL', ASSETS_URL . '/css');
define('JS_URL', ASSETS_URL . '/js');
define('IMG_URL', ASSETS_URL . '/images');
define('LIBS_URL', ASSETS_URL . '/libs');

// ========================================================================
// COULEURS ALLIANCE FRANÇAISE (Charte graphique)
// ========================================================================

define('COLOR_BLUE', '#003DA5');      // Bleu France
define('COLOR_WHITE', '#FFFFFF');     // Blanc
define('COLOR_RED', '#ED2939');       // Rouge français
define('COLOR_GRAY', '#6C757D');      // Gris secondaire
define('COLOR_LIGHT', '#F8F9FA');     // Gris clair
define('COLOR_DARK', '#212529');      // Noir

// Couleurs complémentaires pour l'interface
define('COLOR_SUCCESS', '#28A745');   // Vert succès
define('COLOR_WARNING', '#FFC107');   // Jaune avertissement
define('COLOR_DANGER', '#DC3545');    // Rouge erreur
define('COLOR_INFO', '#17A2B8');      // Bleu info

// ========================================================================
// RÔLES UTILISATEURS
// ========================================================================

define('ROLE_DIRECTION', 'Direction');
define('ROLE_COORDINATEUR', 'Coordinateur');
define('ROLE_ACCUEIL', 'Accueil');

// Tableau des rôles disponibles
$app_roles = [
    'Direction' => [
        'label' => 'Direction',
        'description' => 'Accès complet au système',
        'icon' => 'fa-user-tie',
        'color' => COLOR_BLUE
    ],
    'Coordinateur' => [
        'label' => 'Coordinateur',
        'description' => 'Gestion pédagogique et organisation',
        'icon' => 'fa-users-cog',
        'color' => COLOR_RED
    ],
    'Accueil' => [
        'label' => 'Accueil',
        'description' => 'Inscriptions et caisse',
        'icon' => 'fa-user-circle',
        'color' => COLOR_GRAY
    ]
];

// ========================================================================
// NIVEAUX DE FRANÇAIS (CECRL)
// ========================================================================

$niveaux_francais = [
    'A1' => 'A1 - Débutant',
    'A2' => 'A2 - Élémentaire',
    'B1' => 'B1 - Intermédiaire',
    'B2' => 'B2 - Intermédiaire Avancé',
    'C1' => 'C1 - Avancé',
    'C2' => 'C2 - Maîtrise'
];

define('NIVEAUX_FRANCAIS', $niveaux_francais);

// ========================================================================
// TYPES DE SESSIONS
// ========================================================================

$types_sessions = [
    'Delf Prim' => 'DELF Prim (6-12 ans)',
    'Delf Junior' => 'DELF Junior (12-17 ans)',
    'Delf & Dalf Tout Public' => 'DELF & DALF Tout Public (18+ ans)'
];

define('TYPES_SESSIONS', $types_sessions);

// ========================================================================
// STATUTS DE PAIEMENT
// ========================================================================

$statuts_paiement = [
    'Payé' => [
        'label' => 'Payé',
        'class' => 'success',
        'icon' => 'fa-check-circle'
    ],
    'Avancé' => [
        'label' => 'Avancé',
        'class' => 'warning',
        'icon' => 'fa-clock'
    ],
    'Boursier' => [
        'label' => 'Boursier',
        'class' => 'info',
        'icon' => 'fa-graduation-cap'
    ],
    'Impayé' => [
        'label' => 'Impayé',
        'class' => 'danger',
        'icon' => 'fa-times-circle'
    ],
    'Gratuit' => [
        'label' => 'Gratuit',
        'class' => 'secondary',
        'icon' => 'fa-gift'
    ]
];

define('STATUTS_PAIEMENT', $statuts_paiement);

// ========================================================================
// CATÉGORIES DE CLIENTS
// ========================================================================

$categories_clients = [
    'Adhérents' => 'Adhérents',
    'Non adhérents' => 'Non adhérents'
];

define('CATEGORIES_CLIENTS', $categories_clients);

// ========================================================================
// STATUTS GÉNÉRAUX
// ========================================================================

$statuts_generaux = [
    'Actif' => [
        'label' => 'Actif',
        'class' => 'success'
    ],
    'Inactif' => [
        'label' => 'Inactif',
        'class' => 'secondary'
    ],
    'Encours' => [
        'label' => 'En cours',
        'class' => 'primary'
    ],
    'Réalisé' => [
        'label' => 'Réalisé',
        'class' => 'success'
    ],
    'Annulé' => [
        'label' => 'Annulé',
        'class' => 'danger'
    ]
];

define('STATUTS_GENERAUX', $statuts_generaux);

// ========================================================================
// CONFIGURATION UPLOADS
// ========================================================================

// Taille maximale des fichiers (5 Mo)
define('MAX_FILE_SIZE', 5 * 1024 * 1024);
define('MAX_FILE_SIZE_MB', 5);

// Types de fichiers autorisés
define('ALLOWED_IMAGE_TYPES', [
    'image/jpeg',
    'image/jpg',
    'image/png',
    'image/gif'
]);

define('ALLOWED_IMAGE_EXT', ['jpg', 'jpeg', 'png', 'gif']);

define('ALLOWED_DOC_TYPES', [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
]);

define('ALLOWED_DOC_EXT', ['pdf', 'doc', 'docx', 'xls', 'xlsx']);

// Dimensions images
define('MAX_IMAGE_WIDTH', 1920);
define('MAX_IMAGE_HEIGHT', 1080);
define('THUMBNAIL_WIDTH', 150);
define('THUMBNAIL_HEIGHT', 150);

// ========================================================================
// PAGINATION
// ========================================================================

define('ITEMS_PER_PAGE', 20);
define('PAGINATION_LINKS', 5);

// ========================================================================
// FORMATS DE DATE ET HEURE
// ========================================================================

define('DATE_FORMAT', 'd/m/Y');
define('DATE_FORMAT_SQL', 'Y-m-d');
define('DATETIME_FORMAT', 'd/m/Y H:i:s');
define('DATETIME_FORMAT_SQL', 'Y-m-d H:i:s');
define('TIME_FORMAT', 'H:i');
define('MONTH_YEAR_FORMAT', 'm/Y');

// Jours de la semaine en français
define('JOURS_SEMAINE', [
    1 => 'Lundi',
    2 => 'Mardi',
    3 => 'Mercredi',
    4 => 'Jeudi',
    5 => 'Vendredi',
    6 => 'Samedi',
    7 => 'Dimanche'
]);

// Mois en français
define('MOIS_ANNEE', [
    1 => 'Janvier',
    2 => 'Février',
    3 => 'Mars',
    4 => 'Avril',
    5 => 'Mai',
    6 => 'Juin',
    7 => 'Juillet',
    8 => 'Août',
    9 => 'Septembre',
    10 => 'Octobre',
    11 => 'Novembre',
    12 => 'Décembre'
]);

// ========================================================================
// CONFIGURATION EMAIL (Optionnel)
// ========================================================================

define('SMTP_ENABLED', false);
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls'); // tls ou ssl
define('SMTP_USER', 'votre-email@gmail.com');
define('SMTP_PASS', 'votre-mot-de-passe-app');
define('SMTP_FROM', 'noreply@alliancefrancaise.mg');
define('SMTP_FROM_NAME', APP_NAME);

// ========================================================================
// PRÉFIXES DE RÉFÉRENCES
// ========================================================================

define('PREFIX_SESSION', 'SES');
define('PREFIX_COURS', 'CRS');
define('PREFIX_EXAMEN', 'EXM');
define('PREFIX_INSCRIPTION_COURS', 'IC');
define('PREFIX_INSCRIPTION_EXAMEN', 'IE');
define('PREFIX_FORMATION', 'FRM');
define('PREFIX_ACTIVITE', 'ACT');
define('PREFIX_VENTE', 'VTE');
define('PREFIX_LOCATION', 'LOC');
define('PREFIX_PERSONNEL', 'PER');
define('PREFIX_ACHAT', 'ACH');
define('PREFIX_PRESTATION', 'PRE');
define('PREFIX_VACATION', 'VAC');
define('PREFIX_IMPREVU', 'IMP');
define('PREFIX_MATERIEL', 'MAT');

// ========================================================================
// MESSAGES SYSTÈME
// ========================================================================

define('MSG_SUCCESS_CREATE', 'Enregistrement créé avec succès');
define('MSG_SUCCESS_UPDATE', 'Modification effectuée avec succès');
define('MSG_SUCCESS_DELETE', 'Suppression effectuée avec succès');
define('MSG_ERROR_CREATE', 'Erreur lors de la création');
define('MSG_ERROR_UPDATE', 'Erreur lors de la modification');
define('MSG_ERROR_DELETE', 'Erreur lors de la suppression');
define('MSG_ERROR_REQUIRED', 'Veuillez remplir tous les champs obligatoires');
define('MSG_ERROR_DUPLICATE', 'Cette référence existe déjà');
define('MSG_ERROR_NOT_FOUND', 'Élément introuvable');
define('MSG_ERROR_PERMISSION', 'Vous n\'avez pas les permissions nécessaires');

// ========================================================================
// CONFIGURATION PDF
// ========================================================================

define('PDF_ORIENTATION', 'P'); // P=Portrait, L=Landscape
define('PDF_UNIT', 'mm');
define('PDF_FORMAT', 'A4');
define('PDF_MARGIN_LEFT', 15);
define('PDF_MARGIN_RIGHT', 15);
define('PDF_MARGIN_TOP', 20);
define('PDF_MARGIN_BOTTOM', 20);

// ========================================================================
// DEVISES ET MONTANTS
// ========================================================================

define('CURRENCY_SYMBOL', 'Ar');
define('CURRENCY_CODE', 'MGA');
define('CURRENCY_NAME', 'Ariary');
define('DECIMAL_SEPARATOR', ',');
define('THOUSANDS_SEPARATOR', ' ');
define('DECIMAL_PLACES', 2);

// ========================================================================
// CRÉATION DES DOSSIERS NÉCESSAIRES
// ========================================================================

$required_dirs = [
    UPLOADS_PATH,
    LOGO_UPLOAD_PATH,
    PHOTO_UPLOAD_PATH,
    DOC_UPLOAD_PATH,
    CONTRAT_UPLOAD_PATH,
    FACTURE_UPLOAD_PATH,
    LOGS_PATH,
    TEMP_PATH
];

foreach ($required_dirs as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0755, true);
        
        // Créer un fichier .htaccess pour sécuriser les uploads
        if (strpos($dir, 'uploads') !== false) {
            $htaccess = $dir . '/.htaccess';
            if (!file_exists($htaccess)) {
                file_put_contents($htaccess, "Options -Indexes\n");
            }
        }
    }
}

// Créer le fichier index.php dans uploads pour éviter le listing
$index_file = UPLOADS_PATH . '/index.php';
if (!file_exists($index_file)) {
    file_put_contents($index_file, "<?php\nheader('Location: ../index.php');\nexit;\n?>");
}

// ========================================================================
// FONCTIONS UTILITAIRES
// ========================================================================

/**
 * Formater un montant en Ariary
 * @param float $montant
 * @return string
 */
function format_montant($montant) {
    return number_format($montant, DECIMAL_PLACES, DECIMAL_SEPARATOR, THOUSANDS_SEPARATOR) . ' ' . CURRENCY_SYMBOL;
}

/**
 * Formater une date MySQL en format français
 * @param string $date Date au format SQL
 * @param string $format Format souhaité
 * @return string
 */
function format_date($date, $format = DATE_FORMAT) {
    if (empty($date) || $date == '0000-00-00' || $date == '0000-00-00 00:00:00') {
        return '-';
    }
    $timestamp = strtotime($date);
    return date($format, $timestamp);
}

/**
 * Convertir une date française en format SQL
 * @param string $date Date au format français (dd/mm/yyyy)
 * @return string Date au format SQL (yyyy-mm-dd)
 */
function date_to_sql($date) {
    if (empty($date)) {
        return null;
    }
    $parts = explode('/', $date);
    if (count($parts) == 3) {
        return $parts[2] . '-' . $parts[1] . '-' . $parts[0];
    }
    return $date;
}

/**
 * Nettoyer une chaîne de caractères
 * @param string $string
 * @return string
 */
function clean_string($string) {
    return htmlspecialchars(trim($string), ENT_QUOTES, 'UTF-8');
}

/**
 * Générer une référence unique
 * @param string $prefix Préfixe
 * @param int $id ID optionnel
 * @return string
 */
function generate_reference($prefix, $id = null) {
    $year = date('Y');
    if ($id !== null) {
        return $prefix . '-' . $year . '-' . str_pad($id, 6, '0', STR_PAD_LEFT);
    }
    return $prefix . '-' . $year . '-' . uniqid();
}

/**
 * Obtenir l'année d'exercice en cours
 * @return int
 */
function get_current_exercice() {
    return date('Y');
}

/**
 * Valider un email
 * @param string $email
 * @return bool
 */
function validate_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Valider un numéro de téléphone
 * @param string $phone
 * @return bool
 */
function validate_phone($phone) {
    // Format malgache : 032 XX XXX XX ou 033 XX XXX XX ou 034 XX XXX XX
    return preg_match('/^0(3[2-4]|2[0-9])\s?\d{2}\s?\d{3}\s?\d{2}$/', $phone);
}

/**
 * Obtenir la liste des années pour les selecteurs
 * @param int $start Année de début
 * @param int $end Année de fin
 * @return array
 */
function get_years($start = null, $end = null) {
    $current_year = date('Y');
    $start = $start ?? ($current_year - 5);
    $end = $end ?? ($current_year + 2);
    
    $years = [];
    for ($i = $end; $i >= $start; $i--) {
        $years[$i] = $i;
    }
    return $years;
}

/**
 * Rediriger avec un message flash
 * @param string $url URL de destination
 * @param string $type Type de message
 * @param string $message Message
 */
function redirect_with_message($url, $type, $message) {
    set_flash_message($type, $message);
    if (!headers_sent()) {
        header("Location: $url");
        exit();
    }
}

/**
 * Debug - Afficher une variable (uniquement en mode debug)
 * @param mixed $var Variable à afficher
 * @param bool $die Arrêter l'exécution
 */
function debug($var, $die = false) {
    if (DEBUG_MODE) {
        echo '<pre style="background:#f4f4f4;border:1px solid #ddd;padding:10px;margin:10px;">';
        print_r($var);
        echo '</pre>';
        if ($die) {
            die();
        }
    }
}

// ========================================================================
// FIN DE LA CONFIGURATION
// ========================================================================
?>
