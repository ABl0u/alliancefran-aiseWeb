
<?php
/**
 * logistique/rapports.php - Rapports Financiers Complets
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Direction') {
    header('Location: ' . APP_URL . '/auth/login.php'); 
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$active_page = 'rapports';

// ========== STATS GLOBAUX ==========
$total_materiels = $db->query("SELECT COUNT(*) FROM materiels WHERE id_etablissement = $id_etablissement")->fetchColumn();
$ca_locations = $db->query("SELECT COALESCE(SUM(montant_total), 0) FROM locations_materiels WHERE id_etablissement = $id_etablissement")->fetchColumn();
$locations_payees = $db->query("SELECT COUNT(*) FROM locations_materiels WHERE statut_paiement = 'Payé' AND id_etablissement = $id_etablissement")->fetchColumn();
$locations_impayees = $db->query("SELECT COUNT(*) FROM locations_materiels WHERE statut_paiement = 'Impayé' AND id_etablissement = $id_etablissement")->fetchColumn();
$materiels_hs = $db->query("SELECT COUNT(*) FROM materiels WHERE etat = 'HS' AND id_etablissement = $id_etablissement")->fetchColumn();
$total_maintenance = $db->query("SELECT COALESCE(SUM(cout), 0) FROM maintenance_materiels WHERE id_etablissement = $id_etablissement")->fetchColumn();

// ========== CA PAR MOIS (12 derniers mois) ==========
$ca_mensuel = $db->query("
    SELECT DATE_FORMAT(date_creation, '%Y-%m') as mois, 
           COALESCE(SUM(montant_total), 0) as ca
    FROM locations_materiels 
    WHERE id_etablissement = $id_etablissement 
    AND date_creation >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY mois 
    ORDER BY mois DESC
")->fetchAll(PDO::FETCH_ASSOC);

// ========== TOP CLIENTS ==========
$top_clients = $db->query("
    SELECT CONCAT(prenom_client, ' ', nom_client) as client, 
           COUNT(*) as nb_locations, 
           COALESCE(SUM(montant_total), 0) as ca_client
    FROM locations_materiels 
    WHERE id_etablissement = $id_etablissement 
    GROUP BY client 
    ORDER BY ca_client DESC 
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// ========== MATÉRIELS PLUS LOCATIFS ==========
$top_materiels = $db->query("
    SELECT m.nom, COUNT(lm.id_location) as nb_locations, 
           COALESCE(SUM(lm.montant_total), 0) as ca_materiel,
           m.montant_location as prix_jour
    FROM locations_materiels lm 
    JOIN materiels m ON lm.ref_materiel = m.ref_materiel
    WHERE lm.id_etablissement = $id_etablissement
    GROUP BY m.ref_materiel 
    ORDER BY ca_materiel DESC 
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// ========== Bénéfice Net ==========
$benefice_net = $ca_locations - $total_maintenance;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapports Financiers - <?= APP_NAME ?></title>
    <link href="<?= ASSETS_URL ?>/libs/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #4f46e5; --success: #10b981; --warning: #f59e0b; 
            --danger: #ef4444; --info: #06b6d4; --bg: #f8fafc; --surface: #ffffff;
            --border: #e2e8f0; --text: #0f172a; --text-muted: #64748b;
            --shadow: 0 1px 3px rgba(0,0,0,0.08);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: var(--bg); color: var(--text); }
        .main-content { margin-left: 260px; margin-top: 70px; padding: 1.25rem; }
        
        /* Header */
        .page-header { 
            background: linear-gradient(135deg, var(--primary), #4338ca); 
            color: white; padding: 1.5rem; border-radius: 12px; margin-bottom: 1.5rem; 
            box-shadow: 0 10px 25px rgba(79,70,229,0.3);
        }
        .page-title { font-size: 1.75rem; font-weight: 800; display: flex; align-items: center; gap: 1rem; margin-bottom: 0.5rem; }
        
        /* KPI Cards */
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 2rem; }
        .kpi-card { 
            background: var(--surface); border-radius: 12px; padding: 1.5rem; text-align: center; 
            box-shadow: var(--shadow); border: 1px solid var(--border); transition: all 0.3s;
            position: relative; overflow: hidden;
        }
        .kpi-card::before { content: ''; position: absolute; top: 0; left: 0; width: 4px; height: 100%; }
        .kpi-ca::before { background: var(--success); }
        .kpi-payees::before { background: var(--success); }
        .kpi-impayees::before { background: var(--danger); }
        .kpi-materiels::before { background: var(--primary); }
        .kpi-card:hover { transform: translateY(-5px); box-shadow: 0 20px 40px rgba(0,0,0,0.15); }
        .kpi-icon { font-size: 2.5rem; margin-bottom: 0.75rem; opacity: 0.9; }
        .kpi-value { font-size: 2.25rem; font-weight: 800; margin-bottom: 0.25rem; }
        .kpi-ca .kpi-value { color: var(--success); }
        .kpi-payees .kpi-value { color: var(--success); }
        .kpi-impayees .kpi-value { color: var(--danger); }
        .kpi-materiels .kpi-value { color: var(--primary); }
        .kpi-label { font-size: 0.875rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; font-weight: 700; }
        
        /* Charts */
        .chart-section { background: var(--surface); border-radius: 12px; padding: 1.5rem; box-shadow: var(--shadow); border: 1px solid var(--border); margin-bottom: 2rem; }
        .chart-title { font-size: 1.125rem; font-weight: 700; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.5rem; color: var(--text); }
        
        /* Tables */
        .table-section { background: var(--surface); border-radius: 12px; padding: 1.5rem; box-shadow: var(--shadow); border: 1px solid var(--border); margin-bottom: 2rem; }
        .table-title { font-size: 1.125rem; font-weight: 700; margin-bottom: 1.25rem; display: flex; align-items: center; gap: 0.5rem; color: var(--text); }
        .table { width: 100%; font-size: 0.875rem; }
        .table th { background: #f8fafc; font-weight: 700; text-transform: uppercase; font-size: 0.6875rem; letter-spacing: 0.05em; color: var(--text-muted); padding: 1rem 0.75rem; }
        .table td { padding: 0.875rem 0.75rem; border-bottom: 1px solid var(--border); }
        .table tbody tr:hover { background: #f8fafc; }
        
        /* Summary */
        .summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .summary-card { background: linear-gradient(135deg, #10b981, #059669); color: white; padding: 2rem; border-radius: 16px; text-align: center; box-shadow: 0 20px 40px rgba(16,185,129,0.3); }
        .summary-value { font-size: 3rem; font-weight: 800; margin-bottom: 0.5rem; }
        .summary-label { font-size: 1rem; opacity: 0.95; }
        
        /* Print */
        @media print { .main-content { margin: 0 !important; } .no-print { display: none !important; } }
        
        @media (max-width: 768px) {
            .main-content { margin-left: 0; margin-top: 60px; padding: 1rem; }
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
            .summary-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?>
<?php include INCLUDES_PATH . '/sidebar.php'; ?>

<div class="main-content">
    <div class="page-header">
        <div class="page-title">
            <i class="fas fa-chart-line fa-2x"></i>
            <div>
                <h1>Rapports Financiers</h1>
                <small>Tableau de bord complet - <?= date('d/m/Y') ?></small>
            </div>
        </div>
    </div>

    <!-- RÉSUMÉ GLOBAL -->
    <div class="summary-grid">
        <div class="summary-card">
            <div class="summary-value"><?= number_format($ca_locations, 0, ',', ' ') ?></div>
            <div class="summary-label">CA Total (Ar)</div>
        </div>
        <div class="summary-card" style="background: linear-gradient(135deg, #4f46e5, #4338ca);">
            <div class="summary-value"><?= number_format($benefice_net, 0, ',', ' ') ?></div>
            <div class="summary-label">Bénéfice Net (Ar)</div>
        </div>
        <div class="summary-card" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
            <div class="summary-value"><?= number_format($total_maintenance, 0, ',', ' ') ?></div>
            <div class="summary-label">Coût Maintenance (Ar)</div>
        </div>
    </div>

    <!-- KPI CARDS -->
    <div class="kpi-grid">
        <div class="kpi-card kpi-ca">
            <i class="fas fa-coins kpi-icon"></i>
            <div class="kpi-value"><?= number_format($ca_locations, 0, ',', ' ') ?> Ar</div>
            <div class="kpi-label">Chiffre d'Affaires Total</div>
        </div>
        <div class="kpi-card kpi-payees">
            <i class="fas fa-check-circle kpi-icon"></i>
            <div class="kpi-value"><?= $locations_payees ?></div>
            <div class="kpi-label">Locations Payées</div>
        </div>
        <div class="kpi-card kpi-impayees">
            <i class="fas fa-exclamation-triangle kpi-icon"></i>
            <div class="kpi-value"><?= $locations_impayees ?></div>
            <div class="kpi-label">Locations Impayées</div>
        </div>
        <div class="kpi-card kpi-materiels">
            <i class="fas fa-boxes kpi-icon"></i>
            <div class="kpi-value"><?= $total_materiels ?></div>
            <div class="kpi-label">Matériels en Stock</div>
        </div>
        <div class="kpi-card">
            <i class="fas fa-tools kpi-icon" style="color: #ef4444;"></i>
            <div class="kpi-value"><?= $materiels_hs ?></div>
            <div class="kpi-label">Matériels HS</div>
        </div>
    </div>

    <div class="row">
        <!-- GRAPHIQUE CA MENSUEL -->
        <div class="col-md-8">
            <div class="chart-section">
                <h3 class="chart-title"><i class="fas fa-chart-line"></i> Chiffre d'Affaires Mensuel</h3>
                <canvas id="caChart" height="120"></canvas>
            </div>
        </div>

        <!-- GRAPHIQUE RÉPARTITION PAIEMENT -->
        <div class="col-md-4">
            <div class="chart-section">
                <h3 class="chart-title"><i class="fas fa-chart-pie"></i> Répartition Paiements</h3>
                <canvas id="paiementChart" height="120"></canvas>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- TOP CLIENTS -->
        <div class="col-md-6">
            <div class="table-section">
                <h3 class="table-title"><i class="fas fa-users"></i> Top 10 Clients</h3>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr><th>Client</th><th>Locations</th><th>CA (Ar)</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach($top_clients as $client): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($client['client']) ?></strong></td>
                                <td><span class="badge bg-primary"><?= $client['nb_locations'] ?></span></td>
                                <td><strong><?= number_format($client['ca_client'], 0, ',', ' ') ?></strong></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($top_clients)): ?><tr><td colspan="3" class="text-center text-muted py-4">Aucun client</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TOP MATÉRIELS -->
        <div class="col-md-6">
            <div class="table-section">
                <h3 class="table-title"><i class="fas fa-boxes"></i> Matériels Plus Locatifs</h3>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr><th>Matériel</th><th>Locations</th><th>CA (Ar)</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach($top_materiels as $mat): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($mat['nom']) ?></strong></td>
                                <td><span class="badge bg-success"><?= $mat['nb_locations'] ?></span></td>
                                <td><strong><?= number_format($mat['ca_materiel'], 0, ',', ' ') ?></strong></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($top_materiels)): ?><tr><td colspan="3" class="text-center text-muted py-4">Aucune location</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ACTIONS -->
    <div style="display: flex; gap: 1rem; flex-wrap: wrap;" class="no-print">
        <button onclick="window.print()" class="btn btn-primary">
            <i class="fas fa-print"></i> Imprimer Rapport
        </button>
        <a href="location.php" class="btn btn-success">
            <i class="fas fa-handshake"></i> Nouvelle Location
        </a>
        <a href="inventaire.php" class="btn btn-outline-primary">
            <i class="fas fa-clipboard-list"></i> Inventaire
        </a>
    </div>
</div>

<script src="<?= ASSETS_URL ?>/libs/bootstrap.bundle.min.js"></script>
<script>
const ctx1 = document.getElementById('caChart')?.getContext('2d');
if (ctx1) {
    new Chart(ctx1, {
        type: 'line',
        data: {
            labels: <?= json_encode(array_column($ca_mensuel, 'mois')) ?>,
            datasets: [{
                label: 'CA Mensuel (Ar)',
                data: <?= json_encode(array_column($ca_mensuel, 'ca')) ?>,
                borderColor: '#10b981',
                backgroundColor: 'rgba(16,185,129,0.1)',
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true } }
        }
    });
}

const ctx2 = document.getElementById('paiementChart')?.getContext('2d');
if (ctx2) {
    new Chart(ctx2, {
        type: 'doughnut',
        data: {
            labels: ['Payé', 'Avancé', 'Impayé'],
            datasets: [{
                data: [<?= $locations_payees ?>, <?= $locations_impayees ?>, <?= $locations_impayees ?>],
                backgroundColor: ['#10b981', '#f59e0b', '#ef4444']
            }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
    });
}
</script>
</body>
</html>
