<?php
/**
 * direction/journal_direction.php - Journal Direction Complet
 * ✅ Affichage complet avec totaux par source/type
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== ROLE_DIRECTION) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$exercice = date('Y');

// Filtres
$filtre_mois = $_GET['mois'] ?? date('Y-m');
$filtre_source = $_GET['source'] ?? '';
$filtre_type = $_GET['type'] ?? '';

// Flash messages
function show_flash_messages() {
    if (empty($_SESSION['flash'])) return;
    foreach ($_SESSION['flash'] as $type => $messages) {
        foreach ((array)$messages as $msg) {
            $cls = $type === 'success' ? 'alert-success'
                 : ($type === 'danger' ? 'alert-danger'
                 : ($type === 'warning' ? 'alert-warning' : 'alert-info'));
            echo "<div class=\"alert $cls alert-dismissible fade show\" role=\"alert\">"
               . htmlspecialchars($msg)
               . "<button type=\"button\" class=\"btn-close\" data-bs-dismiss=\"alert\"></button>"
               . "</div>";
        }
    }
    unset($_SESSION['flash']);
}

// Journal filtré
$journal = [];
try {
    $sql = "
        SELECT j.*,
               u.nom AS nom_user, u.prenom AS prenom_user
        FROM journal_direction j
        LEFT JOIN utilisateurs u ON j.id_responsable = u.id_user
        WHERE j.id_etablissement = ? AND j.exercice = ? AND j.date_operation LIKE ?
    ";
    $params = [$id_etablissement, $exercice, $filtre_mois . '%'];

    if ($filtre_source !== '') {
        $sql .= " AND j.source = ?";
        $params[] = $filtre_source;
    }
    if ($filtre_type !== '') {
        $sql .= " AND j.type_operation = ?";
        $params[] = $filtre_type;
    }

    $sql .= " ORDER BY j.date_operation DESC, j.id_journal DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $journal = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $journal = [];
}

// Statistiques par source
$stats_sources = [];
$total_general = 0;
foreach ($journal as $entry) {
    $source = $entry['source'];
    $montant = $entry['montant'];
    
    if (!isset($stats_sources[$source])) {
        $stats_sources[$source] = ['total' => 0, 'count' => 0];
    }
    $stats_sources[$source]['total'] += $montant;
    $stats_sources[$source]['count'] += 1;
    $total_general += $montant;
}

// Sources possibles
$sources_possibles = ['Achat', 'Imprévu', 'Prestation', 'Salaire', 'Vacation'];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="<?= ASSETS_URL ?>/images/logos/logo.png" type="image/png">
    <title>Journal Direction - <?= APP_NAME ?></title>
    <link href="<?= ASSETS_URL ?>/libs/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --af-blue: #1e3a8a;
            --af-red: #dc2626;
            --success: #059669;
            --warning: #f59e0b;
            --primary: #6366f1;
            --primary-hover: #4f46e5;
            --bg-main: #f8fafc;
            --surface: #ffffff;
            --text-primary: #0f172a;
            --text-secondary: #64748b;
            --text-muted: #94a3b8;
            --border-color: #e2e8f0;
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.08);
            --shadow-md: 0 4px 6px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 8px 15px rgba(0, 0, 0, 0.12);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: var(--bg-main);
            font-size: 14px;
            color: var(--text-primary);
            line-height: 1.5;
        }

        .main-content {
            margin-left: 260px;
            margin-top: 60px;
            padding: 1.25rem;
            min-height: calc(100vh - 60px);
        }

        .page-header {
            background: var(--surface);
            border-radius: 12px;
            padding: 1.25rem 1.5rem;
            box-shadow: var(--shadow-sm);
            margin-bottom: 1.25rem;
            border: 1px solid var(--border-color);
        }

        .page-title h1 {
            font-size: 1.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--af-blue), var(--af-red));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin: 0 0 0.25rem 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .page-subtitle {
            color: var(--text-secondary);
            font-size: 0.875rem;
            margin: 0;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 1.25rem;
        }

        .stat-card {
            background: var(--surface);
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
            text-align: center;
            transition: all 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .stat-icon {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
        }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .card {
            background: var(--surface);
            border-radius: 12px;
            padding: 1.25rem;
            box-shadow: var(--shadow-sm);
            margin-bottom: 1.25rem;
            border: 1px solid var(--border-color);
        }

        .card h3 {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0 0 1rem 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .filters {
            display: flex;
            gap: 0.875rem;
            flex-wrap: wrap;
            align-items: flex-end;
        }

        .filters > div {
            min-width: 160px;
            flex: 1;
        }

        .form-label {
            display: block;
            margin-bottom: 0.375rem;
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--text-primary);
            text-transform: uppercase;
            letter-spacing: 0.025em;
        }

        .form-control, select.form-control {
            padding: 0.625rem 0.875rem;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 0.875rem;
            background: var(--surface);
            width: 100%;
            transition: all 0.2s ease;
            height: 38px;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }

        .btn {
            padding: 0.625rem 1.25rem;
            border-radius: 8px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            font-size: 0.875rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.2s ease;
            height: 38px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-hover));
            color: #fff;
            box-shadow: 0 2px 8px rgba(99, 102, 241, 0.25);
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.35);
        }

        .table-responsive {
            overflow-x: auto;
            border-radius: 8px;
            margin-top: 1rem;
        }

        .table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.875rem;
        }

        .table thead {
            background: linear-gradient(135deg, #f8fafc, #f1f5f9);
        }

        .table th {
            padding: 0.75rem 1rem;
            font-weight: 700;
            color: var(--text-primary);
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.05em;
            border-bottom: 2px solid var(--border-color);
            text-align: left;
        }

        .table td {
            padding: 0.875rem 1rem;
            background: var(--surface);
            border-bottom: 1px solid #f1f5f9;
            color: var(--text-secondary);
        }

        .table tbody tr:hover {
            background: #f8fafc;
        }

        .table tbody tr:nth-child(even) {
            background: #fafbfc;
        }

        .total-row {
            background: linear-gradient(135deg, var(--af-blue), #1e40af) !important;
            color: #fff !important;
            font-weight: 700;
        }

        .total-row td {
            color: #fff !important;
            border-bottom: none !important;
        }

        .badge {
            padding: 0.25rem 0.625rem;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-entrée { background: rgba(5, 150, 105, 0.1); color: var(--success); border: 1px solid rgba(5, 150, 105, 0.2); }
        .badge-sortie { background: rgba(220, 38, 38, 0.1); color: var(--af-red); border: 1px solid rgba(220, 38, 38, 0.2); }

        .alert {
            padding: 0.875rem 1.25rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.875rem;
            border: 1px solid;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .alert-success { background: rgba(5, 150, 105, 0.1); color: var(--success); border-color: rgba(5, 150, 105, 0.2); }
        .alert-danger { background: rgba(220, 38, 38, 0.1); color: var(--af-red); border-color: rgba(220, 38, 38, 0.2); }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; margin-top: 56px; padding: 0.875rem; }
            .filters { flex-direction: column; }
            .filters > div { width: 100%; }
            .btn { width: 100%; }
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?>
<?php include INCLUDES_PATH . '/sidebar.php'; ?>

<div class="main-content">
    <?php show_flash_messages(); ?>

    <div class="page-header">
        <div class="page-title">
            <h1><i class="fas fa-book"></i>Journal Direction</h1>
            <p class="page-subtitle">
                Exercice <?= $exercice ?> · Mois <?= date('F Y', strtotime($filtre_mois . '-01')) ?> · 
                <?= count($journal) ?> opérations
            </p>
        </div>
    </div>

    <!-- FILTRES -->
    <div class="card">
        <h3><i class="fas fa-filter"></i>Filtres</h3>
        <div class="filters">
            <div>
                <label class="form-label">Mois</label>
                <input type="month" id="filtreMois" class="form-control" value="<?= htmlspecialchars($filtre_mois) ?>">
            </div>
            <div>
                <label class="form-label">Source</label>
                <select id="filtreSource" class="form-control">
                    <option value="">Toutes sources</option>
                    <?php foreach ($sources_possibles as $source): ?>
                        <option value="<?= htmlspecialchars($source) ?>" <?= $filtre_source === $source ? 'selected' : '' ?>>
                            <?= htmlspecialchars($source) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label">Type</label>
                <select id="filtreType" class="form-control">
                    <option value="">Tous types</option>
                    <option value="Entrée" <?= $filtre_type === 'Entrée' ? 'selected' : '' ?>>Entrée</option>
                    <option value="Sortie" <?= $filtre_type === 'Sortie' ? 'selected' : '' ?>>Sortie</option>
                </select>
            </div>
            <button class="btn btn-primary" onclick="filtrer()">
                <i class="fas fa-search"></i> Filtrer
            </button>
        </div>
    </div>

    <!-- TABLEAU JOURNAL -->
    <div class="card">
        <h3><i class="fas fa-table"></i>Journal des opérations</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    
                    <th>Date</th>
                    <th>Source</th>
                    <th>Type</th>
                    <th>Montant</th>
                    <th>Réference</th>
                    <th>Responsable</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($journal)): ?>
                    <tr>
                        <td colspan="8" style="text-align:center; padding:2rem; color:#6b7280;">
                            <i class="fas fa-inbox fa-2x" style="display:block;margin-bottom:0.5rem;"></i>
                            Aucune opération trouvée pour ces filtres.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($journal as $entry): ?>
                        <tr>
                            
                            <td><?= date('d/m/Y H:i', strtotime($entry['date_operation'])) ?></td>
                            <td><strong><?= htmlspecialchars($entry['source']) ?></strong></td>
                            <td>
                                <span class="badge <?= $entry['type_operation'] === 'Entrée' ? 'badge-entrée' : 'badge-sortie' ?>">
                                    <?= htmlspecialchars($entry['type_operation']) ?>
                                </span>
                            </td>
                            <td>
                                <strong><?= number_format($entry['montant'], 0, ',', ' ') ?> AR</strong>
                                <?php if ($entry['type_operation'] === 'Sortie'): ?>
                                    <span style="color: var(--af-red); font-size: 0.75rem;"></span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($entry['beneficiaire']) ?></td>
                            <td><?= htmlspecialchars(trim(($entry['nom_user'] ?? '') . ' ' . ($entry['prenom_user'] ?? ''))) ?></td>
                            
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="4"><strong>TOTAL <?= strtoupper(date('F Y', strtotime($filtre_mois . '-01'))) ?></strong></td>
                        <td><strong><?= number_format($total_general, 0, ',', ' ') ?> AR</strong></td>
                        <td colspan="4"></td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- RÉCAPITULATIF PAR SOURCE -->
    <?php if (!empty($stats_sources)): ?>
    <div class="card">
        <h3><i class="fas fa-chart-pie"></i>Récapitulatif par source</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>Source</th>
                    <th>Nombre d'opérations</th>
                    <th>Total</th>
                </tr>
                </thead>
                <tbody>
                    <?php foreach ($stats_sources as $source => $stats): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($source) ?></strong></td>
                            <td><?= $stats['count'] ?></td>
                            <td><?= number_format($stats['total'], 0, ',', ' ') ?> AR</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<script src="<?= ASSETS_URL ?>/libs/bootstrap.bundle.min.js"></script>
<script>
    function filtrer() {
        const mois = document.getElementById('filtreMois').value;
        const source = document.getElementById('filtreSource').value;
        const type = document.getElementById('filtreType').value;
        const params = new URLSearchParams({ mois, source, type });
        window.location = 'journal_direction.php?' + params.toString();
    }

    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(function(alert) {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(function() { alert.remove(); }, 500);
        });
    }, 5000);
</script>
</body>
</html>

