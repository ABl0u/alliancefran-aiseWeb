<?php
/**
 * direction/rapports/inscriptions.php - Rapport Inscriptions COMPLET
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || !in_array(SessionManager::getUserRole(), [ROLE_DIRECTION, ROLE_COORDINATEUR])) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

function show_flash_messages() {
    if (empty($_SESSION['flash'])) return;
    foreach ($_SESSION['flash'] as $type => $messages) {
        foreach ((array)$messages as $msg) {
            $cls = $type === 'success' ? 'alert-success' : 'alert-danger';
            echo "<div class=\"alert $cls alert-dismissible fade show\" role=\"alert\">"
               . htmlspecialchars($msg)
               . "<button type=\"button\" class=\"btn-close\" data-bs-dismiss=\"alert\"></button>"
               . "</div>";
        }
    }
    unset($_SESSION['flash']);
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$annee_exercice = date('Y');
$role = SessionManager::getUserRole();

$filtre_mois = $_GET['mois'] ?? '';
$filtre_type = $_GET['type'] ?? '';
$filtre_session = $_GET['session'] ?? '';
$filtre_niveau = $_GET['niveau'] ?? '';

$stats = ['total_cours' => 0, 'total_examens' => 0, 'total_formations' => 0, 'total_paye' => 0, 'total_impaye' => 0, 'total_revenus' => 0];
$inscriptions = [];

// REQUÊTE CORRIGÉE
try {
    $sql = "
        SELECT * FROM (
            SELECT 'Cours' as type_inscription, ic.id_inscription_cours as id_inscription,
                   s.nom_session, c.nom_cours, c.niveau, ic.date_inscription, 
                   ic.montant_paye, ic.montant_total, CONCAT(e.nom, ' ', e.prenom) as nom_eleve,
                   ic.statut_paiement, ic.reference
            FROM inscriptions_cours ic
            JOIN sessions s ON ic.id_session = s.id_session
            JOIN cours c ON ic.id_cours = c.id_cours
            JOIN eleves e ON ic.id_eleve = e.id_eleve
            WHERE ic.id_etablissement = ? AND ic.exercice = ?
            UNION ALL
            SELECT 'Examens', ie.id_inscription_examen, s.nom_session, ex.nom_examen, 
                   ex.niveau, ie.date_inscription, ie.montant_paye, ie.montant_total,
                   CONCAT(e.nom, ' ', e.prenom), ie.statut_paiement, ie.reference
            FROM inscriptions_examens ie
            JOIN sessions s ON ie.id_session = s.id_session
            JOIN examens ex ON ie.id_examen = ex.id_examen
            JOIN eleves e ON ie.id_eleve = e.id_eleve
            WHERE ie.id_etablissement = ? AND ie.exercice = ?
        ) AS combined WHERE 1=1
    ";
    
    $params = [$id_etablissement, $annee_exercice, $id_etablissement, $annee_exercice];
    
    if ($filtre_mois) { $sql .= " AND date_inscription LIKE ?"; $params[] = $filtre_mois.'%'; }
    if ($filtre_type) { $sql .= " AND type_inscription = ?"; $params[] = $filtre_type; }
    if ($filtre_session) { $sql .= " AND nom_session LIKE ?"; $params[] = '%'.$filtre_session.'%'; }
    if ($filtre_niveau) { $sql .= " AND niveau = ?"; $params[] = $filtre_niveau; }
    
    $sql .= " ORDER BY date_inscription DESC LIMIT 1000";
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $inscriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($inscriptions as $ins) {
        $stats['total_revenus'] += (float)$ins['montant_paye'];
        if ($ins['type_inscription'] === 'Cours') $stats['total_cours']++;
        elseif ($ins['type_inscription'] === 'Examens') $stats['total_examens']++;
        $stats[$ins['statut_paiement'] === 'paye' ? 'total_paye' : 'total_impaye']++;
    }
    
} catch (Exception $e) {
    error_log("Erreur rapport: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapport Inscriptions - <?= APP_NAME ?></title>
    <link href="<?= ASSETS_URL ?>/libs/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    
    <style>
        :root {
            --af-blue: #003DA5; --af-red: #ED2939;
            --success: #059669; --warning: #f59e0b;
            --primary: #6366f1; --bg-main: #f8fafc;
            --surface: #ffffff; --text-primary: #0f172a;
            --text-secondary: #64748b; --border-color: #e2e8f0;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.08);
            --shadow-md: 0 4px 6px rgba(0,0,0,0.1);
            --shadow-lg: 0 8px 15px rgba(0,0,0,0.12);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; background: var(--bg-main); font-size: 14px; color: var(--text-primary); line-height: 1.5; }

        /* NAVBAR & SIDEBAR */
        .navbar { position: fixed; top: 0; left: 0; right: 0; z-index: 1030; background: var(--surface); box-shadow: var(--shadow-sm); height: 60px; }
        .sidebar { position: fixed; left: 0; top: 60px; bottom: 0; width: 260px; background: var(--surface); box-shadow: var(--shadow-sm); overflow-y: auto; z-index: 1020; }
        .sidebar .logo { padding: 1.5rem; border-bottom: 1px solid var(--border-color); text-align: center; }
        .sidebar-nav .nav-link { padding: 0.875rem 1.25rem; color: var(--text-secondary); border-left: 3px solid transparent; transition: all 0.2s; display: flex; align-items: center; gap: 0.75rem; }
        .sidebar-nav .nav-link:hover, .sidebar-nav .nav-link.active { background: #f1f5f9; color: var(--af-blue); border-left-color: var(--af-blue); }
        
        .main-content { margin-left: 260px; margin-top: 60px; padding: 1.25rem; min-height: calc(100vh - 60px); }
        
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); }
            .main-content { margin-left: 0; }
        }

        /* STYLES ACHATS.PHP */
        .page-header { background: var(--surface); border-radius: 12px; padding: 1.25rem 1.5rem; box-shadow: var(--shadow-sm); margin-bottom: 1.25rem; border: 1px solid var(--border-color); }
        .page-title h1 { font-size: 1.5rem; font-weight: 700; background: linear-gradient(135deg, var(--af-blue), var(--af-red)); -webkit-background-clip: text; -webkit-text-fill-color: transparent; margin: 0 0 0.25rem 0; display: flex; align-items: center; gap: 0.5rem; }
        .page-subtitle { color: var(--text-secondary); font-size: 0.875rem; margin: 0; }

        .card { background: var(--surface); border-radius: 12px; padding: 1.25rem; box-shadow: var(--shadow-sm); margin-bottom: 1.25rem; border: 1px solid var(--border-color); }
        .card h3 { font-size: 1.1rem; font-weight: 600; color: var(--text-primary); margin: 0 0 1rem 0; display: flex; align-items: center; gap: 0.5rem; }

        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .stat-card { background: linear-gradient(135deg, var(--af-blue), #1e3a8a); color: white; padding: 1.5rem; border-radius: 12px; text-align: center; box-shadow: var(--shadow-lg); }
        .stat-number { font-size: 2rem; font-weight: 700; margin-bottom: 0.25rem; }
        .stat-label { font-size: 0.875rem; opacity: 0.9; }

        .filters { display: flex; gap: 0.875rem; flex-wrap: wrap; align-items: flex-end; }
        .filters > div { min-width: 160px; flex: 1; }
        .form-label { display: block; margin-bottom: 0.375rem; font-weight: 600; font-size: 0.8rem; color: var(--text-primary); text-transform: uppercase; letter-spacing: 0.025em; }
        .form-control, select.form-control { padding: 0.625rem 0.875rem; border: 1px solid var(--border-color); border-radius: 8px; font-size: 0.875rem; background: var(--surface); width: 100%; transition: all 0.2s ease; height: 38px; }
        .form-control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(99,102,241,0.1); }

        .btn { padding: 0.625rem 1.25rem; border-radius: 8px; font-weight: 600; border: none; cursor: pointer; font-size: 0.875rem; display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; transition: all 0.2s ease; height: 38px; text-decoration: none; }
        .btn-primary { background: linear-gradient(135deg, var(--primary), #4f46e5); color: #fff; }
        .btn-success { background: linear-gradient(135deg, var(--success), #16a34a); color: #fff; }

        .table-responsive { overflow-x: auto; border-radius: 8px; margin-top: 1rem; }
        .table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 0.875rem; }
        .table thead { background: linear-gradient(135deg, #f8fafc, #f1f5f9); }
        .table th { padding: 0.75rem 1rem; font-weight: 700; color: var(--text-primary); text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.05em; border-bottom: 2px solid var(--border-color); text-align: left; }
        .table td { padding: 0.875rem 1rem; background: var(--surface); border-bottom: 1px solid #f1f5f9; color: var(--text-secondary); }
        .table tbody tr:hover { background: #f8fafc; }
        .total-row { background: linear-gradient(135deg, var(--af-blue), #1e40af) !important; color: #fff !important; font-weight: 700; }
        .badge { padding: 0.375rem 0.625rem; border-radius: 6px; font-size: 0.75rem; font-weight: 600; }
    </style>
</head>

<body>
    <!-- ✅ NAVBAR -->
    <?php include INCLUDES_PATH . '/navbar.php'; ?>
<?php include INCLUDES_PATH . '/sidebar.php'; ?>


    <!-- ✅ MAIN CONTENT -->
    <div class="main-content">
        <?php show_flash_messages(); ?>

        <div class="page-header">
            <div class="page-title">
                <h1><i class="fas fa-chart-bar"></i> Rapport Inscriptions</h1>
                <p class="page-subtitle">
                    Exercice <?= $annee_exercice ?> · 
                    <?= count($inscriptions) ?> inscription(s) · 
                    Revenus: <?= number_format($stats['total_revenus'], 0, ',', ' ') ?> FCFA
                </p>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?= $stats['total_cours'] ?></div>
                <div class="stat-label">Cours</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, var(--af-red), #dc2626);">
                <div class="stat-number"><?= $stats['total_examens'] ?></div>
                <div class="stat-label">Examens</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #10b981, #059669);">
                <div class="stat-number"><?= $stats['total_paye'] ?></div>
                <div class="stat-label">Payées</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                <div class="stat-number"><?= $stats['total_impaye'] ?></div>
                <div class="stat-label">Impayées</div>
            </div>
        </div>

        <div class="card">
            <h3><i class="fas fa-filter"></i> Filtres</h3>
            <div class="filters">
                <div><label class="form-label">Mois</label><input type="month" id="filtreMois" class="form-control" value="<?= htmlspecialchars($filtre_mois) ?>"></div>
                <div><label class="form-label">Type</label>
                    <select id="filtreType" class="form-control">
                        <option value="">Tous</option>
                        <option value="Cours" <?= $filtre_type === 'Cours' ? 'selected' : '' ?>>Cours</option>
                        <option value="Examens" <?= $filtre_type === 'Examens' ? 'selected' : '' ?>>Examens</option>
                    </select>
                </div>
                <button class="btn btn-primary" onclick="filtrer()"><i class="fas fa-search"></i> Filtrer</button>
                <a href="?export=excel" class="btn btn-success"><i class="fas fa-file-excel"></i> Excel</a>
            </div>
        </div>

        <div class="card">
            <h3><i class="fas fa-table"></i> Liste des inscriptions</h3>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr><th>Type</th><th>Élève</th><th>Session</th><th>Cours/Examen</th><th>Niveau</th><th>Date</th><th>Payé</th><th>Statut</th><th>Réf</th></tr>
                    </thead>
                    <tbody>
                    <?php if (empty($inscriptions)): ?>
                        <tr><td colspan="9" class="text-center py-5 text-muted">Aucune inscription trouvée</td></tr>
                    <?php else: 
                        $grand_total = 0;
                        foreach ($inscriptions as $ins):
                            $grand_total += $ins['montant_paye'];
                    ?>
                        <tr>
                            <td><span class="badge bg-primary"><?= htmlspecialchars($ins['type_inscription']) ?></span></td>
                            <td><?= htmlspecialchars($ins['nom_eleve']) ?></td>
                            <td><?= htmlspecialchars($ins['nom_session']) ?></td>
                            <td><?= htmlspecialchars($ins['nom_cours']) ?></td>
                            <td><strong><?= htmlspecialchars($ins['niveau']) ?></strong></td>
                            <td><?= date('d/m/Y', strtotime($ins['date_inscription'])) ?></td>
                            <td><?= number_format($ins['montant_paye'], 0, ',', ' ') ?> FCFA</td>
                            <td><span class="badge <?= $ins['statut_paiement'] === 'paye' ? 'bg-success' : 'bg-warning' ?>"><?= $ins['statut_paiement'] === 'paye' ? 'Payé' : 'Impayé' ?></span></td>
                            <td><code><?= htmlspecialchars($ins['reference']) ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="6"><strong>GRAND TOTAL</strong></td>
                            <td><strong><?= number_format($grand_total, 0, ',', ' ') ?> FCFA</strong></td>
                            <td colspan="2"></td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="<?= ASSETS_URL ?>/libs/bootstrap.bundle.min.js"></script>
    <script>
        function filtrer() {
            const params = new URLSearchParams();
            const mois = document.getElementById('filtreMois').value;
            const type = document.getElementById('filtreType').value;
            if (mois) params.set('mois', mois);
            if (type) params.set('type', type);
            window.location = '?' + params.toString();
        }
        
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('d-none');
        }
    </script>
</body>
</html>
