<?php
/**
 * logistique/gestion_employes.php - Attribution Matériel → Personnel
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Direction') {
    header('Location: ' . APP_URL . '/auth/login.php'); exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();

// ATTRIBUER MATÉRIEL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['attribuer'])) {
    try {
        $ref_materiel = $_POST['ref_materiel'];
        $ref_personnel = $_POST['ref_personnel'];
        $nombre = (int)$_POST['nombre'];
        $date_retour = $_POST['date_retour'];
        
        // Vérifier stock
        $stock = $db->prepare("SELECT stock_disponible FROM materiels WHERE ref_materiel = ? AND id_etablissement = ?");
        $stock->execute([$ref_materiel, $id_etablissement]);
        if ($stock->fetchColumn() < $nombre) throw new Exception('Stock insuffisant');
        
        $sql = "INSERT INTO attributions_employes (ref_materiel, ref_personnel, nombre, date_attribution, date_retour_prevu, id_responsable, id_etablissement) 
                VALUES (?, ?, ?, CURDATE(), ?, ?, ?)";
        $db->prepare($sql)->execute([$ref_materiel, $ref_personnel, $nombre, $date_retour, SessionManager::getUserId(), $id_etablissement]);
        
        // Mise à jour stock
        $db->prepare("UPDATE materiels SET stock_disponible = stock_disponible - ? WHERE ref_materiel = ?")->execute([$nombre, $ref_materiel]);
        
        $_SESSION['flash']['success'][] = "✅ Attribution créée avec succès !";
    } catch (Exception $e) {
        $_SESSION['flash']['danger'][] = '❌ ' . $e->getMessage();
    }
}

// RETIRER ATTRIBUTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['retirer'])) {
    $id_attribution = $_POST['id_attribution'];
    $ref_materiel = $_POST['ref_materiel'];
    $nombre = $_POST['nombre'];
    
    $db->prepare("UPDATE attributions_employes SET statut = 'Retourné', date_retour_reel = CURDATE() WHERE id_attribution = ?")->execute([$id_attribution]);
    $db->prepare("UPDATE materiels SET stock_disponible = stock_disponible + ? WHERE ref_materiel = ?")->execute([$nombre, $ref_materiel]);
    
    $_SESSION['flash']['success'][] = "✅ Matériel retourné avec succès !";
}

// Flash messages
function show_flash() {
    if (empty($_SESSION['flash'])) return;
    foreach ($_SESSION['flash'] as $type => $messages) {
        foreach ((array)$messages as $msg) {
            $cls = $type === 'success' ? 'alert-success' : 'alert-danger';
            echo "<div class=\"alert $cls alert-dismissible fade show\" role=\"alert\">"
               . $msg
               . "<button type=\"button\" class=\"btn-close\" data-bs-dismiss=\"alert\"></button>"
               . "</div>";
        }
    }
    unset($_SESSION['flash']);
}

// DONNÉES
$materiels = $db->query("SELECT ref_materiel, nom, stock_disponible FROM materiels WHERE id_etablissement = $id_etablissement AND stock_disponible > 0 ORDER BY nom")->fetchAll();
$personnel = $db->query("SELECT ref_personnel, CONCAT(prenom, ' ', nom) as nom, poste FROM personnel WHERE id_etablissement = $id_etablissement ORDER BY nom")->fetchAll();
$attributions = $db->query("
    SELECT ae.*, m.nom as materiel, CONCAT(p.prenom, ' ', p.nom) as employe, p.poste, m.ref_materiel as ref_mat
    FROM attributions_employes ae 
    JOIN materiels m ON ae.ref_materiel = m.ref_materiel 
    JOIN personnel p ON ae.ref_personnel = p.ref_personnel 
    WHERE ae.id_etablissement = $id_etablissement AND ae.statut = 'Actif'
    ORDER BY ae.date_attribution DESC
")->fetchAll();

// Stats
$stats = [
    'materiels_dispo' => count($materiels),
    'total_personnel' => count($personnel),
    'attributions_actives' => count($attributions),
    'en_retard' => count(array_filter($attributions, fn($a) => $a['date_retour_prevu'] < date('Y-m-d')))
];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion materiels</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #06b6d4;
            --bg: #f8fafc;
            --surface: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --text-muted: #64748b;
            --shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: var(--bg);
            color: var(--text);
            font-size: 0.875rem;
            line-height: 1.5;
        }
        
        .main-content {
            margin-left: 260px;
            margin-top: 70px;
            padding: 1.25rem;
        }
        
        /* Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            padding: 1rem 1.5rem;
            border-radius: 10px;
            margin-bottom: 1.25rem;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.2);
        }
        
        .page-header h1 {
            font-size: 1.375rem;
            font-weight: 700;
            margin: 0 0 0.25rem 0;
            display: flex;
            align-items: center;
            gap: 0.625rem;
        }
        
        .page-header-meta {
            font-size: 0.8125rem;
            opacity: 0.95;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.875rem;
            margin-bottom: 1.25rem;
        }
        
        .stat-card {
            background: var(--surface);
            border-radius: 10px;
            padding: 1rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            transition: all 0.2s;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
        }
        
        .stat-card.stat-primary::before { background: var(--primary); }
        .stat-card.stat-success::before { background: var(--success); }
        .stat-card.stat-warning::before { background: var(--warning); }
        .stat-card.stat-danger::before { background: var(--danger); }
        
        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 0.5rem;
        }
        
        .stat-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.125rem;
        }
        
        .stat-card.stat-primary .stat-icon { background: rgba(79, 70, 229, 0.1); color: var(--primary); }
        .stat-card.stat-success .stat-icon { background: rgba(16, 185, 129, 0.1); color: var(--success); }
        .stat-card.stat-warning .stat-icon { background: rgba(245, 158, 11, 0.1); color: var(--warning); }
        .stat-card.stat-danger .stat-icon { background: rgba(239, 68, 68, 0.1); color: var(--danger); }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text);
            line-height: 1.2;
        }
        
        .stat-label {
            font-size: 0.75rem;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            font-weight: 600;
            margin-top: 0.25rem;
        }
        
        /* Cards */
        .card {
            background: var(--surface);
            border-radius: 10px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            margin-bottom: 1.25rem;
        }
        
        .card-header {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid var(--border);
            background: #fafbfc;
        }
        
        .card-title {
            font-size: 0.9375rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text);
        }
        
        .card-body {
            padding: 1.25rem;
        }
        
        /* Form */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 0.875rem;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 0.375rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        
        .required { color: var(--danger); }
        
        .form-control, .form-select {
            padding: 0.5rem 0.75rem;
            border: 1.5px solid var(--border);
            border-radius: 6px;
            font-size: 0.8125rem;
            background: var(--surface);
            transition: all 0.2s;
        }
        
        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }
        
        /* Buttons */
        .btn {
            padding: 0.5rem 1rem;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.8125rem;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            white-space: nowrap;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            box-shadow: 0 2px 6px rgba(79, 70, 229, 0.25);
        }
        
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(79, 70, 229, 0.35);
        }
        
        .btn-success {
            background: linear-gradient(135deg, var(--success), #059669);
            color: white;
            box-shadow: 0 2px 6px rgba(16, 185, 129, 0.25);
        }
        
        .btn-success:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(16, 185, 129, 0.35);
        }
        
        .btn-sm {
            padding: 0.375rem 0.625rem;
            font-size: 0.75rem;
        }
        
        .btn-outline-success {
            background: transparent;
            color: var(--success);
            border: 1.5px solid var(--success);
        }
        
        .btn-outline-success:hover {
            background: var(--success);
            color: white;
        }
        
        .btn-outline-danger {
            background: transparent;
            color: var(--danger);
            border: 1.5px solid var(--danger);
        }
        
        .btn-outline-danger:hover {
            background: var(--danger);
            color: white;
        }
        
        /* Table */
        .table-responsive {
            overflow-x: auto;
        }
        
        .table {
            width: 100%;
            font-size: 0.8125rem;
            border-collapse: collapse;
            margin: 0;
        }
        
        .table thead {
            background: #fafbfc;
        }
        
        .table th {
            padding: 0.75rem;
            text-align: left;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.6875rem;
            letter-spacing: 0.05em;
            color: var(--text-muted);
            border-bottom: 2px solid var(--border);
            white-space: nowrap;
        }
        
        .table td {
            padding: 0.75rem;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }
        
        .table tbody tr:hover {
            background: #fafbfc;
        }
        
        .table tbody tr:last-child td {
            border-bottom: none;
        }
        
        /* Badges */
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.625rem;
            border-radius: 6px;
            font-size: 0.6875rem;
            font-weight: 600;
            border: 1px solid;
        }
        
        .badge-success {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
            border-color: rgba(16, 185, 129, 0.3);
        }
        
        .badge-warning {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
            border-color: rgba(245, 158, 11, 0.3);
        }
        
        .badge-danger {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border-color: rgba(239, 68, 68, 0.3);
        }
        
        .badge-info {
            background: rgba(6, 182, 212, 0.1);
            color: var(--info);
            border-color: rgba(6, 182, 212, 0.3);
        }
        
        /* Alert */
        .alert {
            padding: 0.75rem 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.8125rem;
            border: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            color: #065f46;
            border-left: 3px solid var(--success);
        }
        
        .alert-danger {
            background: rgba(239, 68, 68, 0.1);
            color: #991b1b;
            border-left: 3px solid var(--danger);
        }
        
        /* Quick Actions */
        .quick-actions {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--text-muted);
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 56px;
                padding: 1rem;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .table {
                font-size: 0.75rem;
            }
            
            .table th, .table td {
                padding: 0.5rem;
            }
        }
        
        small {
            font-size: 0.75rem;
            color: var(--text-muted);
        }
    </style>
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?>
<?php include INCLUDES_PATH . '/sidebar.php'; ?>

<div class="main-content">
    <?php show_flash(); ?>

    <!-- HEADER -->
    <div class="page-header">
        <h1><i class="fas fa-users-cog"></i> Gestion des Employés</h1>
        <div class="page-header-meta">
            <?= $stats['attributions_actives'] ?> attributions actives • <?= $stats['materiels_dispo'] ?> matériels disponibles
        </div>
    </div>

    <!-- STATS -->
    <div class="stats-grid">
        <div class="stat-card stat-primary">
            <div class="stat-header">
                <div>
                    <div class="stat-value"><?= $stats['materiels_dispo'] ?></div>
                    <div class="stat-label">Matériels Disponibles</div>
                </div>
                <div class="stat-icon"><i class="fas fa-boxes"></i></div>
            </div>
        </div>
        
        <div class="stat-card stat-success">
            <div class="stat-header">
                <div>
                    <div class="stat-value"><?= $stats['total_personnel'] ?></div>
                    <div class="stat-label">Employés</div>
                </div>
                <div class="stat-icon"><i class="fas fa-users"></i></div>
            </div>
        </div>
        
        <div class="stat-card stat-warning">
            <div class="stat-header">
                <div>
                    <div class="stat-value"><?= $stats['attributions_actives'] ?></div>
                    <div class="stat-label">Attributions Actives</div>
                </div>
                <div class="stat-icon"><i class="fas fa-handshake"></i></div>
            </div>
        </div>
        
        <div class="stat-card stat-danger">
            <div class="stat-header">
                <div>
                    <div class="stat-value"><?= $stats['en_retard'] ?></div>
                    <div class="stat-label">Retours en Retard</div>
                </div>
                <div class="stat-icon"><i class="fas fa-exclamation-triangle"></i></div>
            </div>
        </div>
    </div>

    <!-- NOUVELLE ATTRIBUTION -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-plus-circle"></i> Nouvelle Attribution</h3>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Matériel <span class="required">*</span></label>
                        <select name="ref_materiel" class="form-select" required>
                            <option value="">Sélectionner un matériel...</option>
                            <?php foreach($materiels as $m): ?>
                                <option value="<?= htmlspecialchars($m['ref_materiel']) ?>">
                                    <?= htmlspecialchars($m['nom']) ?> (<?= $m['stock_disponible'] ?> dispo)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Employé <span class="required">*</span></label>
                        <select name="ref_personnel" class="form-select" required>
                            <option value="">Sélectionner un employé...</option>
                            <?php foreach($personnel as $p): ?>
                                <option value="<?= htmlspecialchars($p['ref_personnel']) ?>">
                                    <?= htmlspecialchars($p['nom']) ?> - <?= htmlspecialchars($p['poste']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Quantité <span class="required">*</span></label>
                        <input type="number" name="nombre" class="form-control" min="1" value="1" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Date Retour Prévue <span class="required">*</span></label>
                        <input type="date" name="date_retour" class="form-control" 
                               min="<?= date('Y-m-d') ?>" 
                               value="<?= date('Y-m-d', strtotime('+30 days')) ?>" 
                               required>
                    </div>
                </div>
                
                <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">
                    <button type="submit" name="attribuer" class="btn btn-success">
                        <i class="fas fa-check"></i> Créer Attribution
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- LISTE ATTRIBUTIONS -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-list"></i> Attributions Actives (<?= count($attributions) ?>)</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Matériel</th>
                            <th>Employé</th>
                            <th>Poste</th>
                            <th>Quantité</th>
                            <th>Date Attribution</th>
                            <th>Retour Prévu</th>
                            <th>Statut</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($attributions)): ?>
                            <tr>
                                <td colspan="8">
                                    <div class="empty-state">
                                        <i class="fas fa-inbox"></i>
                                        <div>Aucune attribution active</div>
                                        <small>Créez votre première attribution ci-dessus</small>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($attributions as $a): ?>
                                <?php
                                $is_late = $a['date_retour_prevu'] < date('Y-m-d');
                                $days_diff = floor((strtotime($a['date_retour_prevu']) - time()) / 86400);
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($a['materiel']) ?></strong>
                                        <br><small><code><?= htmlspecialchars($a['ref_mat']) ?></code></small>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($a['employe']) ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge badge-info"><?= htmlspecialchars($a['poste']) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge badge-warning"><?= $a['nombre'] ?></span>
                                    </td>
                                    <td>
                                        <small><?= date('d/m/Y', strtotime($a['date_attribution'])) ?></small>
                                    </td>
                                    <td>
                                        <span class="badge <?= $is_late ? 'badge-danger' : 'badge-success' ?>">
                                            <?= date('d/m/Y', strtotime($a['date_retour_prevu'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($is_late): ?>
                                            <span class="badge badge-danger">
                                                <i class="fas fa-exclamation-triangle"></i> 
                                                Retard <?= abs($days_diff) ?>j
                                            </span>
                                        <?php elseif ($days_diff <= 7): ?>
                                            <span class="badge badge-warning">
                                                <i class="fas fa-clock"></i> 
                                                <?= $days_diff ?>j restants
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-success">
                                                <i class="fas fa-check"></i> 
                                                En cours
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" style="display: inline-block;" 
                                              onsubmit="return confirm('Confirmer le retour de ce matériel ?')">
                                            <input type="hidden" name="id_attribution" value="<?= $a['id_attribution'] ?>">
                                            <input type="hidden" name="ref_materiel" value="<?= $a['ref_materiel'] ?>">
                                            <input type="hidden" name="nombre" value="<?= $a['nombre'] ?>">
                                            <button type="submit" name="retirer" class="btn btn-sm btn-outline-success" title="Retourner">
                                                <i class="fas fa-undo"></i> Retourner
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ACTIONS RAPIDES -->
    <div class="quick-actions">
        <a href="inventaire.php" class="btn btn-primary">
            <i class="fas fa-clipboard-list"></i> Inventaire
        </a>
        <a href="location.php" class="btn btn-outline-primary">
            <i class="fas fa-handshake"></i> Locations
        </a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>