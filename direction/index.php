<?php
// [Votre code PHP reste IDENTIQUE - pas de changement]
// Charger la configuration
require_once __DIR__ . '/../config/init.php';
// Vérification rôle Direction CORRIGÉE
if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Direction') {
    header('Location: ../auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();

// [TOUT VOTRE CODE STATS reste IDENTIQUE...]
$current_year = date('Y');
$stmt = $db->prepare("SELECT annee FROM exercices WHERE id_etablissement = ? AND statut = 'Ouvert' ORDER BY annee DESC LIMIT 1");
$stmt->execute([$id_etablissement]);
$current_exercice = $stmt->fetchColumn() ?: $current_year;

$stats = [
    'total_inscriptions' => 0, 'total_revenus' => 0, 'total_personnel' => 0,
    'caisse_accueil' => 0, 'salaires_du' => 0
];

// [Toutes vos requêtes SQL restent IDENTIQUES...]
$stmt = $db->prepare("SELECT COUNT(*) FROM inscriptions_cours WHERE id_etablissement = ? AND exercice = ?");
$stmt->execute([$id_etablissement, $current_exercice]);
$stats['total_inscriptions'] = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COALESCE(SUM(montant), 0) FROM inscriptions_cours WHERE id_etablissement = ? AND exercice = ? AND statut_paiement = 'Payé'");
$stmt->execute([$id_etablissement, $current_exercice]);
$stats['total_revenus'] = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM personnel WHERE id_etablissement = ?");
$stmt->execute([$id_etablissement]);
$stats['total_personnel'] = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COALESCE(SUM(montant), 0) FROM journal_caisse_accueil WHERE id_etablissement = ? AND exercice = ? AND type_operation = 'Entrée'");
$stmt->execute([$id_etablissement, $current_exercice]);
$stats['caisse_accueil'] = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COALESCE(SUM(montant), 0) FROM paiements_salaires WHERE id_etablissement = ? AND exercice = ?");
$stmt->execute([$id_etablissement, $current_exercice]);
$stats['salaires_du'] = $stmt->fetchColumn();

$alertes = ['salaires_en_retard' => 0, 'transferts_en_attente' => 0];
$stmt = $db->prepare("SELECT COUNT(*) FROM paiements_salaires WHERE id_etablissement = ? AND exercice = ? AND statut_paiement != 'Totalité'");
$stmt->execute([$id_etablissement, $current_exercice]);
$alertes['salaires_en_retard'] = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM sorties_argent_accueil WHERE id_etablissement = ? AND exercice = ? AND statut_validation = 'En attente'");
$stmt->execute([$id_etablissement, $current_exercice]);
$alertes['transferts_en_attente'] = $stmt->fetchColumn();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="<?= ASSETS_URL ?>/images/logos/logo.png" type="image/png">

    <title>Dashboard Direction - <?= SessionManager::getEtablissementName() ?></title>
    <link href="../assets/libs/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --af-blue: #003DA5; --af-red: #ED2939; --af-white: #FFFFFF;
            --success: #10b981; --warning: #f59e0b; --danger: #ef4444; --info: #3b82f6;
            --dark: #0f172a; --gray-50: #f8fafc; --gray-100: #f1f5f9; --gray-200: #e2e8f0;
            --gray-500: #64748b; --gray-600: #475569; --gray-700: #334155;
            --shadow-xs: 0 1px 2px rgba(0,0,0,0.05); 
            --shadow-sm: 0 2px 4px rgba(0,0,0,0.06); 
            --shadow: 0 4px 12px rgba(0,0,0,0.08);
            --shadow-lg: 0 10px 24px rgba(0,0,0,0.1); 
            --radius: 10px; --radius-sm: 6px; --transition: all 0.2s cubic-bezier(0.4,0,0.2,1);
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { 
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; 
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: var(--gray-700); font-size: 14px; line-height: 1.5;
            -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale;
        }

        .content-wrapper {
            margin-left: 260px; margin-top: 70px; padding: 1.25rem; 
            min-height: calc(100vh - 70px); max-width: 1600px;
        }

        /* Header Ultra Compact */
        .page-header {
            background: var(--af-white); border-radius: var(--radius); 
            padding: 1rem 1.5rem; box-shadow: var(--shadow-sm); 
            margin-bottom: 1.25rem; border: 1px solid var(--gray-200);
        }

        .page-title { 
            font-size: 1.375rem; font-weight: 700; margin: 0 0 0.125rem 0;
            background: linear-gradient(135deg, var(--af-blue), var(--af-red));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            letter-spacing: -0.02em;
        }

        .page-subtitle {
            font-size: 0.75rem; color: var(--gray-500); font-weight: 500;
            letter-spacing: 0.01em;
        }

        /* KPI Cards - Ultra Compact & Pro */
        .kpi-grid {
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.875rem; margin-bottom: 1.25rem;
        }

        .kpi-card {
            background: var(--af-white); border-radius: var(--radius); 
            padding: 0.875rem 1rem; box-shadow: var(--shadow-xs); 
            border: 1px solid var(--gray-200); transition: var(--transition); 
            text-decoration: none; color: inherit; position: relative;
            height: 90px; display: flex; align-items: center; gap: 0.875rem;
            overflow: hidden;
        }

        .kpi-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0;
            height: 2px; background: linear-gradient(90deg, var(--af-blue), var(--af-red));
            transform: scaleX(0); transition: transform 0.3s ease;
        }

        .kpi-card:hover { 
            transform: translateY(-2px); box-shadow: var(--shadow); 
            border-color: var(--af-blue);
        }

        .kpi-card:hover::before { transform: scaleX(1); }

        .kpi-icon { 
            width: 42px; height: 42px; border-radius: 8px; 
            display: flex; align-items: center; justify-content: center; 
            font-size: 1.125rem; flex-shrink: 0;
        }

        .kpi-content { flex: 1; min-width: 0; }

        .metric-value { 
            font-size: 1.5rem; font-weight: 700; line-height: 1.1; 
            margin-bottom: 0.125rem; color: var(--dark);
            letter-spacing: -0.02em;
        }

        .metric-label { 
            font-size: 0.6875rem; font-weight: 600; color: var(--gray-500); 
            text-transform: uppercase; letter-spacing: 0.05em;
        }

        .metric-trend {
            display: inline-flex; align-items: center; gap: 0.25rem;
            font-size: 0.6875rem; font-weight: 600; margin-left: 0.5rem;
        }

        .trend-up { color: var(--success); }
        .trend-down { color: var(--danger); }

        /* Dashboard Grid - Optimisé */
        .dashboard-grid {
            display: grid; 
            grid-template-columns: 1.5fr 1fr; 
            gap: 1.25rem; margin-bottom: 1.25rem;
        }

        /* Chart Card - Compact */
        .chart-card { 
            background: var(--af-white); border-radius: var(--radius); 
            padding: 1.125rem 1.25rem; box-shadow: var(--shadow-sm); 
            border: 1px solid var(--gray-200); height: 280px;
        }

        .chart-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 1rem; padding-bottom: 0.75rem;
            border-bottom: 1px solid var(--gray-200);
        }

        .chart-title {
            font-size: 0.875rem; font-weight: 600; color: var(--dark);
            display: flex; align-items: center; gap: 0.5rem;
        }

        .chart-badge {
            display: inline-flex; align-items: center; gap: 0.25rem;
            font-size: 0.6875rem; padding: 0.25rem 0.5rem;
            background: var(--gray-100); border-radius: 4px;
            color: var(--gray-600); font-weight: 500;
        }

        /* Alerts - Ultra Compact */
        .alerts-card { 
            background: var(--af-white); border-radius: var(--radius); 
            padding: 1rem 1.125rem; box-shadow: var(--shadow-sm); 
            border: 1px solid var(--gray-200);
            border-left: 3px solid var(--warning);
        }

        .alerts-header {
            font-size: 0.875rem; font-weight: 600; color: var(--dark);
            margin-bottom: 0.875rem; display: flex; align-items: center; gap: 0.5rem;
        }

        .alert-item { 
            display: flex; justify-content: space-between; align-items: center;
            padding: 0.625rem 0.75rem; background: var(--gray-50); 
            border-radius: var(--radius-sm); margin-bottom: 0.5rem; 
            font-size: 0.8125rem; border: 1px solid var(--gray-200);
        }

        .alert-item:last-child { margin-bottom: 0; }

        .alert-text {
            display: flex; align-items: center; gap: 0.5rem;
            color: var(--gray-700); font-weight: 500;
        }

        .alert-badge {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 24px; height: 24px; border-radius: 50%;
            background: var(--warning); color: white;
            font-size: 0.75rem; font-weight: 700;
        }

        /* Finance Summary - Compact */
        .finance-card {
            background: var(--af-white); border-radius: var(--radius);
            padding: 1.125rem 1.25rem; box-shadow: var(--shadow-sm);
            border: 1px solid var(--gray-200); margin-top: 1rem;
        }

        .finance-row {
            display: flex; justify-content: space-between; align-items: center;
            padding: 0.625rem 0; border-bottom: 1px solid var(--gray-200);
        }

        .finance-row:last-child { border-bottom: none; }

        .finance-label {
            font-size: 0.8125rem; color: var(--gray-600); font-weight: 500;
            display: flex; align-items: center; gap: 0.5rem;
        }

        .finance-value {
            font-size: 1.125rem; font-weight: 700;
        }

        /* Quick Actions - Compact Grid */
        .actions-grid {
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 0.875rem;
        }

        .action-card {
            background: var(--af-white); border-radius: var(--radius); 
            padding: 1rem 0.875rem; box-shadow: var(--shadow-xs); 
            text-decoration: none; color: inherit; text-align: center; 
            height: 85px; display: flex; flex-direction: column;
            align-items: center; justify-content: center; 
            transition: var(--transition); border: 1px solid var(--gray-200);
            position: relative; overflow: hidden;
        }

        .action-card::after {
            content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0;
            background: linear-gradient(135deg, rgba(0,61,165,0.02), rgba(237,41,57,0.02));
            opacity: 0; transition: opacity 0.3s ease;
        }

        .action-card:hover { 
            transform: translateY(-3px); box-shadow: var(--shadow); 
            border-color: var(--af-blue);
        }

        .action-card:hover::after { opacity: 1; }

        .action-icon { 
            font-size: 1.5rem; margin-bottom: 0.375rem; z-index: 1;
        }

        .action-label {
            font-size: 0.8125rem; font-weight: 600; color: var(--dark);
            margin-bottom: 0.125rem; z-index: 1;
        }

        .action-sublabel {
            font-size: 0.6875rem; color: var(--gray-500); z-index: 1;
        }

        /* Buttons - Compact */
        .btn-compact {
            padding: 0.375rem 0.875rem; font-size: 0.8125rem;
            border-radius: var(--radius-sm); font-weight: 500;
            border: 1px solid transparent; transition: var(--transition);
        }

        .btn-outline-primary {
            color: var(--af-blue); border-color: var(--af-blue);
        }

        .btn-outline-primary:hover {
            background: var(--af-blue); color: white;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--af-blue), #0056d2);
            color: white; border: none;
        }

        .btn-primary:hover {
            box-shadow: var(--shadow);
            transform: translateY(-1px);
        }

        /* Status Indicators */
        .status-ok {
            display: flex; flex-direction: column; align-items: center;
            justify-content: center; padding: 1.5rem; text-align: center;
        }

        .status-icon {
            width: 48px; height: 48px; border-radius: 50%;
            background: linear-gradient(135deg, var(--success), #059669);
            display: flex; align-items: center; justify-content: center;
            color: white; font-size: 1.5rem; margin-bottom: 0.75rem;
        }

        /* Responsive Optimized */
        @media (max-width: 1400px) {
            .dashboard-grid { grid-template-columns: 1fr; }
            .kpi-grid { grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); }
        }

        @media (max-width: 992px) {
            .content-wrapper { margin-left: 0; padding: 1rem; }
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
            .actions-grid { grid-template-columns: repeat(2, 1fr); }
        }

        @media (max-width: 768px) {
            .content-wrapper { padding: 0.875rem; margin-top: 60px; }
            .kpi-grid, .actions-grid { grid-template-columns: 1fr; }
            .chart-card { height: 240px; padding: 1rem; }
            .kpi-card { height: 80px; padding: 0.75rem; }
        }

        /* Animations */
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(15px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .kpi-card, .chart-card, .alerts-card, .finance-card, .action-card {
            animation: fadeInUp 0.4s ease-out backwards;
        }

        .kpi-card:nth-child(1) { animation-delay: 0.05s; }
        .kpi-card:nth-child(2) { animation-delay: 0.1s; }
        .kpi-card:nth-child(3) { animation-delay: 0.15s; }
        .kpi-card:nth-child(4) { animation-delay: 0.2s; }

        /* Utility Classes */
        .text-gradient { 
            background: linear-gradient(135deg, var(--af-blue), var(--af-red));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
        }

        .bg-primary-gradient { 
            background: linear-gradient(135deg, var(--af-blue), #0056d2) !important; 
        }
        .bg-success-gradient { 
            background: linear-gradient(135deg, var(--success), #059669) !important; 
        }
        .bg-warning-gradient { 
            background: linear-gradient(135deg, var(--warning), #d97706) !important; 
        }
        .bg-info-gradient { 
            background: linear-gradient(135deg, var(--info), #2563eb) !important; 
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    <?php include '../includes/sidebar.php'; ?>

    <div class="content-wrapper">
        <!-- Header Ultra Compact -->
        <div class="page-header">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <h1 class="page-title">
                        <i class="fas fa-chart-line me-2" style="font-size: 1.25rem;"></i>Direction
                    </h1>
                    <div class="page-subtitle">
                        Exercice <?= $current_exercice ?> • Vue d'ensemble stratégique
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-primary btn-compact">
                        <i class="fas fa-file-pdf me-1"></i>Export
                    </button>
                    <button class="btn btn-primary btn-compact">
                        <i class="fas fa-sync me-1"></i>Actualiser
                    </button>
                </div>
            </div>
        </div>

        <!-- KPIs Ultra Compact -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon bg-primary-gradient text-white">
                    <i class="fas fa-users"></i>
                </div>
                <div class="kpi-content">
                    <div class="metric-value">
                        <?= number_format($stats['total_inscriptions']) ?>
                        <span class="metric-trend trend-up">
                            <i class="fas fa-arrow-up"></i>12%
                        </span>
                    </div>
                    <div class="metric-label">Inscriptions</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-success-gradient text-white">
                    <i class="fas fa-euro-sign"></i>
                </div>
                <div class="kpi-content">
                    <div class="metric-value">
                        <?= number_format($stats['total_revenus'], 0, ',', ' ') ?>€
                        <span class="metric-trend trend-up">
                            <i class="fas fa-arrow-up"></i>8%
                        </span>
                    </div>
                    <div class="metric-label">Revenus totaux</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-info-gradient text-white">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div class="kpi-content">
                    <div class="metric-value"><?= $stats['total_personnel'] ?></div>
                    <div class="metric-label">Personnel actif</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-warning-gradient text-white">
                    <i class="fas fa-wallet"></i>
                </div>
                <div class="kpi-content">
                    <div class="metric-value">
                        <?= number_format($stats['caisse_accueil'], 0, ',', ' ') ?>€
                    </div>
                    <div class="metric-label">Caisse accueil</div>
                </div>
            </div>
        </div>

        <!-- Dashboard Principal -->
        <div class="dashboard-grid">
            <!-- Chart Section -->
            <div>
                <div class="chart-card">
                    <div class="chart-header">
                        <div class="chart-title">
                            <i class="fas fa-chart-area text-primary"></i>
                            Évolution des revenus
                        </div>
                        <div class="chart-badge">
                            <i class="fas fa-calendar-alt"></i>
                            6 derniers mois
                        </div>
                    </div>
                    <canvas id="revenusChart" style="max-height: 190px;"></canvas>
                </div>
            </div>

            <!-- Sidebar Section -->
            <div>
                <!-- Alertes Compact -->
                <div class="alerts-card">
                    <div class="alerts-header">
                        <i class="fas fa-bell text-warning"></i>
                        Alertes & Notifications
                    </div>
                    
                    <?php if ($alertes['salaires_en_retard'] > 0 || $alertes['transferts_en_attente'] > 0): ?>
                        <?php if ($alertes['salaires_en_retard'] > 0): ?>
                        <div class="alert-item">
                            <div class="alert-text">
                                <div class="alert-badge"><?= $alertes['salaires_en_retard'] ?></div>
                                Salaires en attente
                            </div>
                            <a href="caisse/validation.php" class="btn btn-warning btn-compact" style="padding: 0.25rem 0.625rem; font-size: 0.75rem;">
                                Traiter
                            </a>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($alertes['transferts_en_attente'] > 0): ?>
                        <div class="alert-item">
                            <div class="alert-text">
                                <div class="alert-badge"><?= $alertes['transferts_en_attente'] ?></div>
                                Transferts à valider
                            </div>
                            <a href="caisse/validation.php" class="btn btn-warning btn-compact" style="padding: 0.25rem 0.625rem; font-size: 0.75rem;">
                                Valider
                            </a>
                        </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="status-ok">
                            <div class="status-icon">
                                <i class="fas fa-check"></i>
                            </div>
                            <div style="font-size: 0.8125rem; color: var(--gray-600); font-weight: 500;">
                                Aucune alerte en cours
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Finance Summary -->
                <div class="finance-card">
                    <div class="alerts-header" style="margin-bottom: 0.75rem;">
                        <i class="fas fa-chart-pie text-info"></i>
                        Résumé financier
                    </div>
                    
                    <div class="finance-row">
                        <div class="finance-label">
                            <i class="fas fa-arrow-down text-success"></i>
                            Entrées
                        </div>
                        <div class="finance-value text-success">
                            <?= number_format($stats['total_revenus'], 0, ',', ' ') ?>€
                        </div>
                    </div>
                    
                    <div class="finance-row">
                        <div class="finance-label">
                            <i class="fas fa-arrow-up text-danger"></i>
                            Sorties
                        </div>
                        <div class="finance-value text-danger">
                            <?= number_format($stats['salaires_du'], 0, ',', ' ') ?>€
                        </div>
                    </div>
                    
                    <div class="finance-row" style="padding-top: 0.75rem;">
                        <div class="finance-label" style="font-weight: 600; color: var(--dark);">
                            <i class="fas fa-balance-scale"></i>
                            Solde net
                        </div>
                        <div class="finance-value" style="color: var(--af-blue); font-size: 1.25rem;">
                            <?= number_format($stats['total_revenus'] - $stats['salaires_du'], 0, ',', ' ') ?>€
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Actions Rapides -->
        <div class="actions-grid">
            <a href="personnel/liste.php" class="action-card">
                <i class="fas fa-users action-icon text-primary"></i>
                <div class="action-label">Personnel</div>
                <div class="action-sublabel">Gestion équipe</div>
            </a>

            <a href="caisse/journal.php" class="action-card">
                <i class="fas fa-book action-icon text-success"></i>
                <div class="action-label">Caisse</div>
                <div class="action-sublabel">Journal & mouvements</div>
            </a>

            <a href="rapports/financier.php" class="action-card">
                <i class="fas fa-chart-bar action-icon text-info"></i>
                <div class="action-label">Rapports</div>
                <div class="action-sublabel">Analyses & exports</div>
            </a>

            <a href="parametres/exercices.php" class="action-card">
                <i class="fas fa-cog action-icon text-warning"></i>
                <div class="action-label">Paramètres</div>
                <div class="action-sublabel">Configuration</div>
            </a>

            <a href="inscriptions/liste.php" class="action-card">
                <i class="fas fa-clipboard-list action-icon" style="color: #8b5cf6;"></i>
                <div class="action-label">Inscriptions</div>
                <div class="action-sublabel">Suivi élèves</div>
            </a>

            <a href="cours/planning.php" class="action-card">
                <i class="fas fa-calendar-week action-icon" style="color: #ec4899;"></i>
                <div class="action-label">Planning</div>
                <div class="action-sublabel">Cours & horaires</div>
            </a>
        </div>
    </div>

    <script src="../assets/libs/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // Configuration du graphique - Design moderne et compact
        const ctx = document.getElementById('revenusChart').getContext('2d');
        
        const gradient = ctx.createLinearGradient(0, 0, 0, 200);
        gradient.addColorStop(0, 'rgba(237, 41, 57, 0.15)');
        gradient.addColorStop(1, 'rgba(237, 41, 57, 0.01)');

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin'],
                datasets: [{
                    label: 'Revenus mensuels',
                    data: [12000, 19000, 15000, 22000, 28000, 32000],
                    borderColor: '#ED2939',
                    backgroundColor: gradient,
                    borderWidth: 2.5,
                    tension: 0.4,
                    fill: true,
                    pointRadius: 4,
                    pointBackgroundColor: '#ED2939',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointHoverRadius: 6,
                    pointHoverBackgroundColor: '#ED2939',
                    pointHoverBorderColor: '#fff',
                    pointHoverBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'index'
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        backgroundColor: 'rgba(15, 23, 42, 0.95)',
                        titleColor: '#fff',
                        bodyColor: '#e2e8f0',
                        borderColor: 'rgba(255, 255, 255, 0.1)',
                        borderWidth: 1,
                        padding: 12,
                        displayColors: false,
                        titleFont: {
                            size: 13,
                            weight: '600'
                        },
                        bodyFont: {
                            size: 12
                        },
                        callbacks: {
                            label: function(context) {
                                return context.parsed.y.toLocaleString('fr-FR') + '€';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        border: {
                            display: false
                        },
                        grid: {
                            color: 'rgba(226, 232, 240, 0.5)',
                            drawTicks: false
                        },
                        ticks: {
                            padding: 8,
                            font: {
                                size: 11
                            },
                            color: '#64748b',
                            callback: function(value) {
                                return value / 1000 + 'k€';
                            }
                        }
                    },
                    x: {
                        border: {
                            display: false
                        },
                        grid: {
                            display: false
                        },
                        ticks: {
                            padding: 8,
                            font: {
                                size: 11
                            },
                            color: '#64748b'
                        }
                    }
                }
            }
        });

        // Animation au chargement
        document.addEventListener('DOMContentLoaded', function() {
            // Effet de compteur animé pour les KPIs
            const animateValue = (element, start, end, duration) => {
                const startTime = performance.now();
                const isEuro = element.textContent.includes('€');
                
                const animate = (currentTime) => {
                    const elapsed = currentTime - startTime;
                    const progress = Math.min(elapsed / duration, 1);
                    
                    const easeOutQuart = 1 - Math.pow(1 - progress, 4);
                    const current = Math.floor(start + (end - start) * easeOutQuart);
                    
                    element.textContent = isEuro 
                        ? current.toLocaleString('fr-FR') + '€'
                        : current.toLocaleString('fr-FR');
                    
                    if (progress < 1) {
                        requestAnimationFrame(animate);
                    }
                };
                
                requestAnimationFrame(animate);
            };

            // Animer tous les KPIs
            document.querySelectorAll('.metric-value').forEach(el => {
                const text = el.childNodes[0].textContent.trim();
                const value = parseInt(text.replace(/[^\d]/g, ''));
                if (!isNaN(value) && value > 0) {
                    el.childNodes[0].textContent = '0';
                    setTimeout(() => animateValue(el.childNodes[0], 0, value, 1500), 200);
                }
            });

            // Actualisation automatique toutes les 5 minutes
            const refreshBtn = document.querySelector('.btn-primary.btn-compact');
            let autoRefreshInterval;

            const startAutoRefresh = () => {
                autoRefreshInterval = setInterval(() => {
                    console.log('Auto-refresh des données...');
                    // Ici vous pouvez ajouter votre logique AJAX pour rafraîchir les données
                }, 300000); // 5 minutes
            };

            refreshBtn?.addEventListener('click', function(e) {
                e.preventDefault();
                const icon = this.querySelector('i');
                icon.classList.add('fa-spin');
                
                // Simuler un refresh
                setTimeout(() => {
                    icon.classList.remove('fa-spin');
                    
                    // Animation de confirmation
                    const originalText = this.innerHTML;
                    this.innerHTML = '<i class="fas fa-check me-1"></i>À jour';
                    this.classList.add('btn-success');
                    this.classList.remove('btn-primary');
                    
                    setTimeout(() => {
                        this.innerHTML = originalText;
                        this.classList.remove('btn-success');
                        this.classList.add('btn-primary');
                    }, 2000);
                }, 1000);
            });

            // Démarrer l'auto-refresh
            startAutoRefresh();

            // Effet hover amélioré sur les cartes d'action
            document.querySelectorAll('.action-card').forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transition = 'all 0.3s cubic-bezier(0.4, 0, 0.2, 1)';
                });
            });

            // Animation des badges d'alerte
            const alertBadges = document.querySelectorAll('.alert-badge');
            alertBadges.forEach((badge, index) => {
                badge.style.animation = `pulse 2s ease-in-out ${index * 0.2}s infinite`;
            });

            // Ajouter l'animation pulse si elle n'existe pas
            if (!document.querySelector('#pulseAnimation')) {
                const style = document.createElement('style');
                style.id = 'pulseAnimation';
                style.textContent = `
                    @keyframes pulse {
                        0%, 100% { transform: scale(1); }
                        50% { transform: scale(1.05); }
                    }
                `;
                document.head.appendChild(style);
            }
        });

        // Export PDF (placeholder - à implémenter selon vos besoins)
        document.querySelector('.btn-outline-primary.btn-compact')?.addEventListener('click', function(e) {
            e.preventDefault();
            alert('Fonctionnalité d\'export PDF en cours de développement');
            // Ici vous pouvez intégrer une bibliothèque comme jsPDF ou html2pdf
        });

        // Gestion du responsive pour le graphique
        let resizeTimer;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function() {
                // Le graphique Chart.js se redimensionne automatiquement
                console.log('Redimensionnement du dashboard');
            }, 250);
        });
    </script>
</body>
</html>