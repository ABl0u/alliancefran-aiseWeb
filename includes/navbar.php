<?php
/**
 * NAVBAR & SIDEBAR - Alliance Française Madagascar
 * Design moderne avec couleurs officielles AF
 * Navbar fixe en haut + Sidebar fixe à gauche
 */

// Sécurité - Vérifier que l'utilisateur est connecté
if (!defined('APP_ACCESS')) {
    define('APP_ACCESS', true);
}

require_once __DIR__ . '/../config/session.php';
$base_path = '/alliance-francaise';  // ✅ Votre dossier racine

// Redirection si l'utilisateur n'est pas connecté
if (!SessionManager::isLoggedIn()) {
    header('Location: /auth/login.php');
    exit();
}

// Récupérer l'utilisateur connecté
$current_user = SessionManager::getUser();
$user_role = $current_user['role'] ?? null;
$etablissement_name = SessionManager::getEtablissementName() ?? '';
$etablissement_id = SessionManager::getEtablissementId() ?? '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="<?= ASSETS_URL ?>/images/logos/logo.png" type="image/png">
<style>
/* ===================================================================
   VARIABLES CSS - COULEURS ALLIANCE FRANÇAISE
   =================================================================== */
:root {
    --navbar-height: 70px;
    --sidebar-width: 260px;
    /* Couleurs officielles Alliance Française */
    --primary: #003DA5;              /* Bleu France */
    --primary-dark: #002D7A;
    --primary-light: #1A5BC4;
    --secondary: #ED2939;            /* Rouge français */
    --secondary-dark: #C61E2E;
    --white: #FFFFFF;
    --black: #1a1a1a;
    --gray: #6B7280;
    --gray-light: #E5E7EB;
    --gray-dark: #374151;
    --success: #10b981;
    --danger: #EF4444;
    --warning: #F59E0B;
    --info: #3B82F6;
    --text-primary: #1a1a1a;
    --text-secondary: #6B7280;
    --bg-light: #F9FAFB;
    --bg-blue-light: #EFF6FF;
    --border: #E5E7EB;
    --shadow: 0 4px 12px rgba(0, 61, 165, 0.08);
    --transition: all 0.3s ease;
}

/* ===================================================================
   NAVBAR TOP - FIXE EN HAUT
   =================================================================== */
.navbar-top {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    height: var(--navbar-height);
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    box-shadow: 0 4px 12px rgba(0, 61, 165, 0.2);
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 2rem;
    gap: 2rem;
}

/* Brand (Logo + Nom) */
.navbar-brand {
    display: flex;
    align-items: center;
    gap: 1rem;
    color: white;
    text-decoration: none;
    font-weight: 700;
    flex-shrink: 0;
    transition: var(--transition);
}

.navbar-brand:hover {
    transform: translateX(3px);
    color: white;
}

.navbar-brand-icon {
    width: 108px;
    height: 48px;
    background: linear-gradient(135deg, var(--white) 0%, rgba(255, 255, 255, 0.9) 100%);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    color: var(--primary);
    font-weight: 900;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

.navbar-brand-text {
    display: flex;
    flex-direction: column;
    line-height: 1.2;
}

.navbar-brand-title {
    font-size: 1.2rem;
    font-weight: 700;
    letter-spacing: -0.02em;
}

.navbar-brand-subtitle {
    font-size: 0.75rem;
    opacity: 0.9;
    font-weight: 500;
}

/* Section Centrale - Titre Page */
.navbar-center {
    flex: 1;
    display: flex;
    justify-content: center;
    align-items: center;
}

.navbar-page-title {
    color: white;
    font-size: 1.125rem;
    font-weight: 600;
    text-align: center;
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.navbar-page-title i {
    font-size: 1.25rem;
    opacity: 0.9;
}

/* Section Droite - User + Logout */
.navbar-right {
    display: flex;
    align-items: center;
    gap: 1.5rem;
    flex-shrink: 0;
}

.navbar-user {
    display: flex;
    align-items: center;
    gap: 0.875rem;
    color: white;
    cursor: pointer;
    padding: 0.5rem 1rem;
    border-radius: 12px;
    transition: var(--transition);
    background: rgba(255, 255, 255, 0.1);
}

.navbar-user:hover {
    background: rgba(255, 255, 255, 0.2);
}

.navbar-user-info {
    text-align: right;
    display: flex;
    flex-direction: column;
}

.navbar-user-name {
    font-weight: 600;
    font-size: 0.875rem;
    line-height: 1.2;
}

.navbar-user-role {
    font-size: 0.75rem;
    opacity: 0.85;
    background: var(--secondary);
    padding: 0.125rem 0.5rem;
    border-radius: 4px;
    display: inline-block;
    margin-top: 0.25rem;
}

.navbar-avatar {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-dark) 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 1rem;
    border: 3px solid rgba(255, 255, 255, 0.3);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
}

.btn-logout {
    background: rgba(237, 41, 57, 0.2);
    color: white;
    padding: 0.625rem 1.25rem;
    border-radius: 10px;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    transition: var(--transition);
    border: 2px solid rgba(237, 41, 57, 0.3);
    cursor: pointer;
    font-weight: 600;
    font-size: 0.875rem;
}

.btn-logout:hover {
    background: var(--secondary);
    border-color: var(--secondary);
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(237, 41, 57, 0.4);
    color: white;
}

/* Bouton Menu Mobile */
.mobile-menu-toggle {
    display: none;
    background: rgba(255, 255, 255, 0.15);
    border: none;
    color: white;
    width: 42px;
    height: 42px;
    border-radius: 10px;
    cursor: pointer;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    transition: var(--transition);
}

.mobile-menu-toggle:hover {
    background: rgba(255, 255, 255, 0.25);
}

/* ===================================================================
   SIDEBAR LEFT - FIXE À GAUCHE
   =================================================================== */
.sidebar-left {
    position: fixed;
    top: var(--navbar-height);
    left: 0;
    width: var(--sidebar-width);
    height: calc(100vh - var(--navbar-height));
    background: white;
    box-shadow: 4px 0 12px rgba(0, 61, 165, 0.08);
    overflow-y: auto;
    overflow-x: hidden;
    z-index: 999;
    transition: transform 0.3s ease;
    display: flex;
    flex-direction: column;
}

/* En-tête Sidebar */
.sidebar-header {
    padding: 1.5rem;
    border-bottom: 2px solid var(--border);
    background: linear-gradient(135deg, var(--bg-blue-light) 0%, var(--white) 100%);
}

.sidebar-alliance-info {
    display: flex;
    align-items: center;
    gap: 0.875rem;
}

.sidebar-alliance-logo {
    width: 50px;
    height: 50px;
    /*background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);*/
    background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-dark) 100%);
    border-radius: 50px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.5rem;
    flex-shrink: 0;
    font-weight: 900;
    box-shadow: 0 4px 12px rgba(0, 61, 165, 0.2);
}

.sidebar-alliance-name {
    font-weight: 700;
    color: var(--black);
    font-size: 0.9375rem;
    line-height: 1.3;
}

.sidebar-alliance-location {
    font-size: 0.75rem;
    color: var(--gray);
    margin-top: 0.125rem;
}

/* Corps Sidebar */
.sidebar-body {
    flex: 1;
    padding: 1rem 0;
}

/* Sections Menu */
.sidebar-section {
    margin-bottom: 1.5rem;
}

.sidebar-section-title {
    padding: 0 1.5rem;
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.075em;
    color: var(--gray);
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.sidebar-menu {
    list-style: none;
    padding: 0;
    margin: 0;
}

.sidebar-menu-item {
    margin-bottom: 0.25rem;
}

.sidebar-menu-item a {
    display: flex;
    align-items: center;
    gap: 0.875rem;
    padding: 0.875rem 1.5rem;
    color: var(--gray-dark);
    text-decoration: none;
    transition: var(--transition);
    font-weight: 500;
    font-size: 0.9375rem;
    position: relative;
}

.sidebar-menu-item a:hover {
    background: linear-gradient(90deg, rgba(0, 61, 165, 0.08) 0%, transparent 100%);
    color: var(--primary);
    padding-left: 2rem;
}

.sidebar-menu-item a.active {
    background: linear-gradient(90deg, rgba(0, 61, 165, 0.12) 0%, rgba(0, 61, 165, 0.03) 100%);
    color: var(--primary);
    font-weight: 700;
    border-left: 4px solid var(--primary);
    padding-left: calc(1.5rem - 4px);
}

.sidebar-menu-item a.active::after {
    content: '';
    position: absolute;
    right: 1.5rem;
    width: 8px;
    height: 8px;
    background: var(--primary);
    border-radius: 50%;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.7; transform: scale(1.3); }
}

.sidebar-menu-item a i {
    width: 20px;
    text-align: center;
    font-size: 1.125rem;
    flex-shrink: 0;
}

.sidebar-menu-item a .badge {
    margin-left: auto;
    padding: 0.125rem 0.5rem;
    font-size: 0.7rem;
    border-radius: 4px;
}

.badge-primary { background: var(--primary); color: white; }
.badge-secondary { background: var(--secondary); color: white; }
.badge-success { background: var(--success); color: white; }
.badge-warning { background: var(--warning); color: white; }
.badge-info { background: var(--info); color: white; }

/* Pied de Sidebar */
.sidebar-footer {
    padding: 1rem 1.5rem;
    background: linear-gradient(180deg, transparent 0%, rgba(239, 246, 255, 0.8) 100%);
    border-top: 1px solid var(--border);
}

.sidebar-footer-item {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.75rem;
    color: var(--gray);
    text-decoration: none;
    font-size: 0.875rem;
    border-radius: 8px;
    transition: var(--transition);
}

.sidebar-footer-item:hover {
    background: var(--bg-blue-light);
    color: var(--primary);
}

.sidebar-footer-item i {
    width: 20px;
    text-align: center;
}

/* Scrollbar Sidebar */
.sidebar-left::-webkit-scrollbar {
    width: 6px;
}

.sidebar-left::-webkit-scrollbar-track {
    background: #f1f5f9;
}

.sidebar-left::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 3px;
}

.sidebar-left::-webkit-scrollbar-thumb:hover {
    background: var(--primary);
}

/* ===================================================================
   RESPONSIVE
   =================================================================== */
@media (max-width: 768px) {
    .navbar-top {
        padding: 0 1rem;
    }

    .navbar-brand-subtitle,
    .navbar-center,
    .navbar-user-info {
        display: none;
    }

    .mobile-menu-toggle {
        display: flex;
    }

    .btn-logout span {
        display: none;
    }

    .btn-logout {
        padding: 0.625rem;
        width: 42px;
        height: 42px;
        justify-content: center;
    }

    .sidebar-left {
        transform: translateX(-100%);
    }

    .sidebar-left.mobile-open {
        transform: translateX(0);
        box-shadow: 0 0 40px rgba(0, 0, 0, 0.3);
    }
}

@media (max-width: 576px) {
    .navbar-brand-text {
        display: none;
    }

    .navbar-user {
        gap: 0.5rem;
        padding: 0.25rem;
    }

    .navbar-avatar {
        width: 38px;
        height: 38px;
        font-size: 0.875rem;
    }
}

/* Overlay Mobile */
.sidebar-overlay {
    display: none;
    position: fixed;
    top: var(--navbar-height);
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 998;
    backdrop-filter: blur(2px);
}

.sidebar-overlay.show {
    display: block;
}
</style>
</head>
<body>

<!-- ═══════════════════════════════════════════════════════════════
     NAVBAR TOP
     ═══════════════════════════════════════════════════════════════ -->
<nav class="navbar-top">
    <!-- Brand -->
    <a href="#" class="navbar-brand">
        <div class="navbar-brand-icon">
            <img 
                src="<?= ASSETS_URL ?>/images/logos/gasi.png"
                alt="Logo <?= APP_NAME ?>"
                height="100"
            >
        </div>
    </a>

    <!-- Mobile Menu Toggle -->
    <button class="mobile-menu-toggle" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

    

    <!-- Right Section -->
    <div class="navbar-right">
        <!-- User Info -->
        <div class="navbar-user">
            <div class="navbar-user-info">
                <div class="navbar-user-name"><?php echo htmlspecialchars($current_user['nom_complet']); ?></div>
                <div class="navbar-user-role"><?php echo htmlspecialchars($current_user['role']); ?></div>
            </div>
            <div class="navbar-avatar">
                <?php echo strtoupper(substr($current_user['nom'], 0, 1)); ?>
            </div>
        </div>

        <!-- Logout -->
        <a href="<?php echo $base_path; ?>/auth/logout.php" class="btn-logout" onclick="return confirm('Voulez-vous vraiment vous déconnecter ?')">
            <i class="fas fa-sign-out-alt"></i>
            <span>Déconnexion</span>
        </a>
    </div>
</nav>

<!-- ═══════════════════════════════════════════════════════════════
     SIDEBAR LEFT
     ═══════════════════════════════════════════════════════════════ -->
<aside class="sidebar-left" id="sidebar">
    <!-- En-tête Sidebar -->
    <div class="sidebar-header">
        <div class="sidebar-alliance-info">
            <div class="sidebar-alliance-logo">
                <img 
                src="<?= ASSETS_URL ?>/images/logos/logo.png"
                alt="Logo <?= APP_NAME ?>"
                height="40" style="border-radius: 20px;"
            >
            </div>
            <div>
                <div class="sidebar-alliance-name"><?php echo htmlspecialchars($current_user['etablissement_nom']); ?></div>
            </div>
        </div>
    </div>

    <!-- Corps Sidebar -->
    <div class="sidebar-body">
        <!-- Navigation Principale -->
        <div class="sidebar-section">
            <div class="sidebar-section-title">
                <i class="fas fa-home"></i> NAVIGATION
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/index.php" class="<?php echo ($active_page ?? '') === 'sessions' ? 'active' : ''; ?>">
                        <i class="fas fa-chart-line"></i>
                        <span>Tableau de bord</span>
                    </a>
                </li>
            </ul>
        </div>
        
        <?php if ($user_role === 'Coordinateur'): ?>
        <!-- Menu Coordinateur -->
        <div class="sidebar-section">
            <div class="sidebar-section-title">
                <i class="fas fa-graduation-cap"></i> PÉDAGOGIQUE
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/coordinateur/sessions/liste.php" class="<?php echo ($active_page ?? '') === 'sessions' ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Sessions</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/coordinateur/cours/liste.php" class="<?php echo ($active_page ?? '') === 'cours' ? 'active' : ''; ?>">
                        <i class="fas fa-chalkboard-teacher"></i>
                        <span>Cours</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/coordinateur/examens/liste.php" class="<?php echo ($active_page ?? '') === 'examens' ? 'active' : ''; ?>">
                        <i class="fas fa-file-alt"></i>
                        <span>Examens</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/coordinateur/professeurs/liste.php" class="<?php echo ($active_page ?? '') === 'professeurs' ? 'active' : ''; ?>">
                        <i class="fas fa-user-tie"></i>
                        <span>Professeurs</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/coordinateur/salles/liste.php" class="<?php echo ($active_page ?? '') === 'salles' ? 'active' : ''; ?>">
                        <i class="fas fa-door-open"></i>
                        <span>Salles</span>
                    </a>
                </li>
            </ul>
        </div>
        
        <div class="sidebar-section">
            <div class="sidebar-section-title">
                <i class="fas fa-chart-bar"></i> SUIVI & RAPPORTS
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/coordinateur/suivi/professeurs.php" class="<?php echo ($active_page ?? '') === 'suivi_prof' ? 'active' : ''; ?>">
                        <i class="fas fa-user-check"></i>
                        <span>Suivi Professeurs</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/coordinateur/rapports/general.php" class="<?php echo ($active_page ?? '') === 'rapports' ? 'active' : ''; ?>">
                        <i class="fas fa-file-invoice"></i>
                        <span>Rapports</span>
                    </a>
                </li>
            </ul>
        </div>
        <?php endif; ?>
        
        <?php if ($user_role === 'Accueil'): ?>
        <!-- Menu Accueil -->
        <div class="sidebar-section">
            <div class="sidebar-section-title">
                <i class="fas fa-user-plus"></i> INSCRIPTIONS
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/inscriptions/cours.php" class="<?php echo ($active_page ?? '') === 'inscr_cours' ? 'active' : ''; ?>">
                        <i class="fas fa-book"></i>
                        <span>Cours</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/inscriptions/examens.php" class="<?php echo ($active_page ?? '') === 'inscr_examens' ? 'active' : ''; ?>">
                        <i class="fas fa-pencil-alt"></i>
                        <span>Examens</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/inscriptions/formations.php" class="<?php echo ($active_page ?? '') === 'inscr_formations' ? 'active' : ''; ?>">
                        <i class="fas fa-certificate"></i>
                        <span>Formations</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/inscriptions/activites.php" class="<?php echo ($active_page ?? '') === 'inscr_activites' ? 'active' : ''; ?>">
                        <i class="fas fa-theater-masks"></i>
                        <span>Activités</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/inscriptions/liste.php" class="<?php echo ($active_page ?? '') === 'inscr_liste' ? 'active' : ''; ?>">
                        <i class="fas fa-list"></i>
                        <span>Toutes les inscriptions</span>
                    </a>
                </li>
            </ul>
        </div>
        
        <div class="sidebar-section">
            <div class="sidebar-section-title">
                <i class="fas fa-cash-register"></i> GESTION CAISSE
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/ventes/nouvelle.php" class="<?php echo ($active_page ?? '') === 'ventes' ? 'active' : ''; ?>">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Ventes</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/caisse/entrees.php" class="<?php echo ($active_page ?? '') === 'entrees' ? 'active' : ''; ?>">
                        <i class="fas fa-arrow-circle-down text-success"></i>
                        <span>Entrées</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/caisse/sorties.php" class="<?php echo ($active_page ?? '') === 'sorties' ? 'active' : ''; ?>">
                        <i class="fas fa-arrow-circle-up text-danger"></i>
                        <span>Sorties</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/caisse/journal.php" class="<?php echo ($active_page ?? '') === 'journal' ? 'active' : ''; ?>">
                        <i class="fas fa-book"></i>
                        <span>Journal de Caisse</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/accueil/locations/nouvelle.php" class="<?php echo ($active_page ?? '') === 'locations' ? 'active' : ''; ?>">
                        <i class="fas fa-handshake"></i>
                        <span>Locations</span>
                    </a>
                </li>
            </ul>
        </div>
        <?php endif; ?>
        
        <?php if ($user_role === 'Direction'): ?>
        <!-- Menu Direction -->
        <div class="sidebar-section">
            <div class="sidebar-section-title">
                <i class="fas fa-users"></i> RESSOURCES HUMAINES
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/personnel/liste.php" class="<?php echo ($active_page ?? '') === 'personnel' ? 'active' : ''; ?>">
                        <i class="fas fa-users-cog"></i>
                        <span>Personnel</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/depenses/salaires.php" class="<?php echo ($active_page ?? '') === 'salaires' ? 'active' : ''; ?>">
                        <i class="fas fa-money-check-alt"></i>
                        <span>Salaires</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/depenses/vacations.php" class="<?php echo ($active_page ?? '') === 'vacations' ? 'active' : ''; ?>">
                        <i class="fas fa-hand-holding-usd"></i>
                        <span>Vacations</span>
                    </a>
                </li>
            </ul>
        </div>
        
        <div class="sidebar-section">
            <div class="sidebar-section-title">
                <i class="fas fa-wallet"></i> FINANCES
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/caisse/validation.php" class="<?php echo ($active_page ?? '') === 'validation' ? 'active' : ''; ?>">
                        <i class="fas fa-check-circle"></i>
                        <span>Validation Transferts</span>
                        <span class="badge badge-warning">3</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/depenses/achats.php" class="<?php echo ($active_page ?? '') === 'achats' ? 'active' : ''; ?>">
                        <i class="fas fa-shopping-bag"></i>
                        <span>Achats</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/depenses/prestations.php" class="<?php echo ($active_page ?? '') === 'prestations' ? 'active' : ''; ?>">
                        <i class="fas fa-handshake"></i>
                        <span>Prestations</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/depenses/imprevus.php" class="<?php echo ($active_page ?? '') === 'imprevus' ? 'active' : ''; ?>">
                        <i class="fas fa-exclamation-circle"></i>
                        <span>Imprévus</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/caisse/journal.php" class="<?php echo ($active_page ?? '') === 'journal_dir' ? 'active' : ''; ?>">
                        <i class="fas fa-book"></i>
                        <span>Journal Direction</span>
                    </a>
                </li>
            </ul>
        </div>
        
        <div class="sidebar-section">
    <div class="sidebar-section-title">
        <i class="fas fa-boxes"></i> LOGISTIQUE
    </div>
    <ul class="sidebar-menu">
        <li class="sidebar-menu-item">
            <a href="<?php echo $base_path; ?>/direction/logistique/inventaire.php" class="<?php echo ($active_page ?? '') === 'inventaire' ? 'active' : ''; ?>">
                <i class="fas fa-clipboard-list"></i>
                <span>Inventaire</span>
            </a>
        </li>
        <li class="sidebar-menu-item">
            <a href="<?php echo $base_path; ?>/direction/logistique/materiel_ajouter.php" class="<?php echo ($active_page ?? '') === 'materiel_ajouter' ? 'active' : ''; ?>">
                <i class="fas fa-plus-circle"></i>
                <span>Ajouter Matériel</span>
            </a>
        </li>
        <li class="sidebar-menu-item">
            <a href="<?php echo $base_path; ?>/direction/logistique/gestion_employes.php" class="<?php echo ($active_page ?? '') === 'gestion_employes' ? 'active' : ''; ?>">
                <i class="fas fa-users-cog"></i>
                <span>Gestion Materiels</span>
            </a>
        </li>
        <li class="sidebar-menu-item">
            <a href="<?php echo $base_path; ?>/direction/logistique/location.php" class="<?php echo ($active_page ?? '') === 'location' ? 'active' : ''; ?>">
                <i class="fas fa-handshake"></i>
                <span>Locations Clients</span>
            </a>
        </li>
        <li class="sidebar-menu-item">
            <a href="<?php echo $base_path; ?>/direction/logistique/maintenance.php" class="<?php echo ($active_page ?? '') === 'maintenance' ? 'active' : ''; ?>">
                <i class="fas fa-tools"></i>
                <span>Maintenance</span>
            </a>
        </li>
        
        
        <li class="sidebar-menu-item">
            <a href="<?php echo $base_path; ?>/direction/logistique/fournisseurs.php" class="<?php echo ($active_page ?? '') === 'fournisseurs' ? 'active' : ''; ?>">
                <i class="fas fa-building"></i>
                <span>Fournisseurs</span>
            </a>
        </li>
    </ul>
</div>

        
        <div class="sidebar-section">
            <div class="sidebar-section-title">
                <i class="fas fa-chart-bar"></i> RAPPORTS & ADMIN
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/rapports/financier.php" class="<?php echo ($active_page ?? '') === 'rapport_financier' ? 'active' : ''; ?>">
                        <i class="fas fa-chart-pie"></i>
                        <span>Rapport Financier</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/rapports/inscriptions.php" class="<?php echo ($active_page ?? '') === 'rapport_inscr' ? 'active' : ''; ?>">
                        <i class="fas fa-user-graduate"></i>
                        <span>Rapport Inscriptions</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/parametres/exercices.php" class="<?php echo ($active_page ?? '') === 'exercices' ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-check"></i>
                        <span>Exercices</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/parametres/utilisateurs.php" class="<?php echo ($active_page ?? '') === 'utilisateurs' ? 'active' : ''; ?>">
                        <i class="fas fa-users-cog"></i>
                        <span>Utilisateurs</span>
                    </a>
                </li>
                <li class="sidebar-menu-item">
                    <a href="<?php echo $base_path; ?>/direction/parametres/etablissement.php" class="<?php echo ($active_page ?? '') === 'etablissement' ? 'active' : ''; ?>">
                        <i class="fas fa-cog"></i>
                        <span>Paramètres</span>
                    </a>
                </li>
            </ul>
        </div>
        <?php endif; ?>
    </div>

    <!-- Pied de Sidebar -->
    <div class="sidebar-footer">
        <a href="#" class="sidebar-footer-item" onclick="alert('Aide en cours de développement'); return false;">
            <i class="fas fa-question-circle"></i>
            <span>Aide & Support</span>
        </a>
        <a href="#" class="sidebar-footer-item" onclick="alert('Version 1.0.0 - Alliance Française Madagascar'); return false;">
            <i class="fas fa-info-circle"></i>
            <span>Version 1.0.0</span>
        </a>
    </div>
</aside>

<!-- Overlay Mobile -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<!-- ═══════════════════════════════════════════════════════════════
     JAVASCRIPT
     ═══════════════════════════════════════════════════════════════ -->
<script>
// Toggle sidebar mobile
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    sidebar.classList.toggle('mobile-open');
    overlay.classList.toggle('show');
}

// Fermer sidebar en cliquant sur un lien (mobile)
document.addEventListener('DOMContentLoaded', function() {
    if (window.innerWidth <= 768) {
        const sidebarLinks = document.querySelectorAll('.sidebar-menu-item a');
        sidebarLinks.forEach(link => {
            link.addEventListener('click', function() {
                setTimeout(() => toggleSidebar(), 200);
            });
        });
    }
    
    // Ajouter une animation de chargement
    document.body.style.opacity = '0';
    setTimeout(() => {
        document.body.style.transition = 'opacity 0.3s ease';
        document.body.style.opacity = '1';
    }, 100);
});

// Gérer le resize de la fenêtre
window.addEventListener('resize', function() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    if (window.innerWidth > 768) {
        sidebar.classList.remove('mobile-open');
        overlay.classList.remove('show');
    }
});

// Indicateur de chargement pour les liens
document.querySelectorAll('.sidebar-menu-item a, .navbar-brand').forEach(link => {
    link.addEventListener('click', function(e) {
        if (this.getAttribute('href') && !this.getAttribute('href').startsWith('#')) {
            const icon = this.querySelector('i');
            if (icon && !icon.classList.contains('fa-spin')) {
                icon.classList.add('fa-spin');
            }
        }
    });
});
</script>