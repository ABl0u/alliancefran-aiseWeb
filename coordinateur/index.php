<?php
// [Votre code PHP reste IDENTIQUE - pas de changement]
// Charger la configuration
require_once __DIR__ . '/../config/init.php';
// Vérification rôle Direction CORRIGÉE
if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Coordinateur') {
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
    <title>Dashboard Direction - <?= SessionManager::getEtablissementName() ?></title>
    <link href="../assets/libs/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --af-blue: #003DA5; --af-red: #ED2939; --af-white: #FFFFFF;
            --success: #10b981; --warning: #f59e0b; --danger: #ef4444; --info: #3b82f6;
            --dark: #1e293b; --gray-50: #f9fafb; --gray-500: #6b7280; --gray-600: #4b5563;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.1); --shadow: 0 4px 20px rgba(0,0,0,0.08);
            --shadow-lg: 0 8px 32px rgba(0,0,0,0.12); --radius: 12px; --transition: all 0.25s ease;
        }

        * { box-sizing: border-box; }
        body { 
            font-family: 'Inter', sans-serif; 
            background: linear-gradient(145deg, #f8fafc 0%, #e2e8f0 100%);
            color: var(--gray-600); margin: 0; padding: 0;
        }

        .content-wrapper {
            margin-left: 260px; margin-top: 70px; padding: 1.5rem; min-height: calc(100vh - 70px);
        }

        /* Header Compact */
        .page-header {
            background: var(--af-white); border-radius: var(--radius); padding: 1.5rem 2rem;
            box-shadow: var(--shadow); margin-bottom: 1.5rem; border: 1px solid rgba(255,255,255,0.8);
        }

        .page-title { 
            font-size: 1.75rem; font-weight: 700; 
            background: linear-gradient(135deg, var(--af-blue), var(--af-red));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent; margin: 0 0 0.25rem 0;
        }

        /* KPI Cards COMPACTES */
        .kpi-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem; margin-bottom: 1.5rem;
        }

        .kpi-card {
            background: var(--af-white); border-radius: var(--radius); padding: 1.25rem;
            box-shadow: var(--shadow); border: 1px solid rgba(255,255,255,0.9);
            transition: var(--transition); text-decoration: none; color: inherit; position: relative;
            height: 120px; display: flex; flex-direction: column; justify-content: center;
        }

        .kpi-card:hover { 
            transform: translateY(-4px); box-shadow: var(--shadow-lg); 
            border-color: var(--af-blue);
        }

        .kpi-icon { 
            width: 48px; height: 48px; border-radius: 10px; display: flex; align-items: center;
            justify-content: center; font-size: 1.25rem; margin-bottom: 0.5rem;
        }

        .metric-value { 
            font-size: 1.75rem; font-weight: 700; line-height: 1.2; margin-bottom: 0.25rem;
            background: linear-gradient(135deg, var(--af-blue), var(--af-red));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
        }

        .metric-label { 
            font-size: 0.75rem; font-weight: 600; color: var(--gray-500); 
            text-transform: uppercase; letter-spacing: 0.05em; margin: 0;
        }

        /* Main Dashboard Grid */
        .dashboard-grid {
            display: grid; grid-template-columns: 2fr 1fr; gap: 1.5rem; margin-bottom: 1.5rem;
        }

        /* Chart Compact */
        .chart-card { 
            background: var(--af-white); border-radius: var(--radius); padding: 1.5rem;
            box-shadow: var(--shadow); height: 320px;
        }

        /* Alerts Compact */
        .alerts-card { 
            background: var(--af-white); border-radius: var(--radius); padding: 1.25rem;
            box-shadow: var(--shadow); border-left: 4px solid var(--warning);
        }

        .alert-item { 
            display: flex; justify-content: space-between; align-items: center;
            padding: 0.75rem; background: rgba(245,158,11,0.08); border-radius: 8px;
            margin-bottom: 0.5rem; font-size: 0.875rem;
        }

        /* Quick Actions Compact */
        .actions-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 1rem;
        }

        .action-card {
            background: var(--af-white); border-radius: var(--radius); padding: 1.25rem 1rem;
            box-shadow: var(--shadow); text-decoration: none; color: inherit;
            text-align: center; height: 100px; display: flex; flex-direction: column;
            align-items: center; justify-content: center; transition: var(--transition);
        }

        .action-card:hover { 
            transform: translateY(-6px); box-shadow: var(--shadow-lg); 
            background: linear-gradient(145deg, var(--af-white), #fafbfc);
        }

        .action-icon { font-size: 1.75rem; margin-bottom: 0.5rem; }

        /* Responsive PRO */
        @media (max-width: 1200px) {
            .dashboard-grid { grid-template-columns: 1fr; }
            .kpi-grid { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
        }

        @media (max-width: 992px) {
            .content-wrapper { margin-left: 0; padding: 1rem; }
            .kpi-grid { grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); }
        }

        @media (max-width: 768px) {
            .content-wrapper { padding: 0.75rem; }
            .kpi-grid, .actions-grid { grid-template-columns: 1fr; }
            .chart-card { height: 280px; padding: 1rem; }
        }

        /* Animations subtiles */
        .kpi-card, .chart-card, .alerts-card { animation: slideUp 0.4s ease-out; }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Utilitaires */
        .text-gradient { 
            background: linear-gradient(135deg, var(--af-blue), var(--af-red));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
        }
        .bg-primary { background: linear-gradient(135deg, var(--af-blue), #0056d2) !important; }
        .bg-success { background: linear-gradient(135deg, var(--success), #059669) !important; }
        .bg-warning { background: linear-gradient(135deg, var(--warning), #d97706) !important; }
        .bg-info { background: linear-gradient(135deg, var(--info), #2563eb) !important; }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>
    <?php include '../includes/sidebar.php'; ?>

    <div class="content-wrapper">
        <!-- Header Compact -->
        <div class="page-header">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <h1 class="page-title"><i class="fas fa-tachometer-alt me-2"></i>Direction</h1>
                    <small class="text-muted">Exercice <?= $current_exercice ?> • Vue stratégique</small>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-primary btn-sm px-3 py-1">
                        <i class="fas fa-file-pdf me-1"></i>PDF
                    </button>
                    <button class="btn btn-primary btn-sm px-3 py-1">
                        <i class="fas fa-sync me-1"></i>Refresh
                    </button>
                </div>
            </div>
        </div>

        <!-- KPIs Compact -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon bg-primary text-white"><i class="fas fa-users"></i></div>
                <div class="metric-value"><?= number_format($stats['total_inscriptions']) ?></div>
                <div class="metric-label">Inscriptions</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-icon bg-success text-white"><i class="fas fa-euro-sign"></i></div>
                <div class="metric-value"><?= number_format($stats['total_revenus'],0,',',' ') ?>€</div>
                <div class="metric-label">Revenus</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-icon bg-info text-white"><i class="fas fa-user-tie"></i></div>
                <div class="metric-value"><?= $stats['total_personnel'] ?></div>
                <div class="metric-label">Personnel</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-icon bg-warning text-white"><i class="fas fa-wallet"></i></div>
                <div class="metric-value"><?= number_format($stats['caisse_accueil'],0,',',' ') ?>€</div>
                <div class="metric-label">Caisse</div>
            </div>
        </div>

        <!-- Dashboard Principal Compact -->
        <div class="dashboard-grid">
            <div>
                <div class="chart-card">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="mb-0 fw-semibold text-gradient"><i class="fas fa-chart-line me-2"></i>Revenus</h6>
                        <small class="text-muted">Mois en cours</small>
                    </div>
                    <canvas id="revenusChart" height="250"></canvas>
                </div>
            </div>
            <div>
                <!-- Alertes Compact -->
                <div class="alerts-card mb-3">
                    <h6 class="mb-3 fw-semibold"><i class="fas fa-bell me-2 text-warning"></i>Alertes</h6>
                    <?php if ($alertes['salaires_en_retard'] > 0): ?>
                    <div class="alert-item">
                        <span><i class="fas fa-clock me-1"></i><?= $alertes['salaires_en_retard'] ?> salaires</span>
                        <a href="caisse/validation.php" class="btn btn-sm btn-warning px-2">OK</a>
                    </div>
                    <?php endif; ?>
                    <?php if ($alertes['transferts_en_attente'] > 0): ?>
                    <div class="alert-item">
                        <span><i class="fas fa-money-bill me-1"></i><?= $alertes['transferts_en_attente'] ?> transferts</span>
                        <a href="caisse/validation.php" class="btn btn-sm btn-warning px-2">OK</a>
                    </div>
                    <?php endif; ?>
                    <?php if (empty($alertes['salaires_en_retard']) && empty($alertes['transferts_en_attente'])): ?>
                    <div class="text-center py-3 text-success">
                        <i class="fas fa-check-circle fa-2x mb-2"></i><br><small>Tout est OK</small>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Résumé Financier Compact -->
                <div class="chart-card">
                    <h6 class="mb-3 fw-semibold text-gradient"><i class="fas fa-wallet me-2"></i>Finances</h6>
                    <div class="row text-center g-0">
                        <div class="col-6 border-end py-2">
                            <div class="fs-5 fw-bold text-success"><?= number_format($stats['total_revenus'],0,',',' ') ?>€</div>
                            <small class="text-muted">Entrées</small>
                        </div>
                        <div class="col-6 py-2">
                            <div class="fs-5 fw-bold text-danger"><?= number_format($stats['salaires_du'],0,',',' ') ?>€</div>
                            <small class="text-muted">Sorties</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Actions Rapides Compact -->
        <div class="actions-grid">
            <a href="personnel/liste.php" class="action-card">
                <i class="fas fa-users action-icon text-primary"></i>
                <div class="fw-semibold">Personnel</div>
                <small class="text-muted">Gestion</small>
            </a>
            <a href="caisse/journal.php" class="action-card">
                <i class="fas fa-book action-icon text-success"></i>
                <div class="fw-semibold">Caisse</div>
                <small class="text-muted">Journal</small>
            </a>
            <a href="rapports/financier.php" class="action-card">
                <i class="fas fa-chart-bar action-icon text-info"></i>
                <div class="fw-semibold">Rapports</div>
                <small class="text-muted">Exports</small>
            </a>
            <a href="parametres/exercices.php" class="action-card">
                <i class="fas fa-cog action-icon text-warning"></i>
                <div class="fw-semibold">Params</div>
                <small class="text-muted">Config</small>
            </a>
        </div>
    </div>

    <script src="../assets/libs/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        new Chart(document.getElementById('revenusChart').getContext('2d'), {
            type: 'line', data: {
                labels: ['Jan','Fév','Mar','Avr','Mai','Juin'],
                datasets: [{ label: 'Revenus', data: [12e3,19e3,15e3,22e3,28e3,32e3],
                    borderColor: '#ED2939', backgroundColor: 'rgba(237,41,57,0.08)',
                    borderWidth: 3, tension: 0.4, fill: true, pointRadius: 5 }]
            }, options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true }, x: { grid: { display: false } } }
            }
        });
    </script>
</body>
</html>


