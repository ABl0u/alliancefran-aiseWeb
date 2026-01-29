<?php
/**
 * logistique/inventaire.php - Inventaire Complet (Nouvelle BDD)
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Direction') {
    header('Location: ' . APP_URL . '/auth/login.php'); exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();

$filtre_categorie = $_GET['categorie'] ?? '';
$filtre_etat = $_GET['etat'] ?? '';
$filtre_recherche = $_GET['recherche'] ?? '';

$sql = "SELECT m.*, u.nom as nom_user, u.prenom as prenom_user, 
        (SELECT COUNT(*) FROM attributions_employes ae WHERE ae.ref_materiel = m.ref_materiel AND ae.statut = 'Actif') as attribues,
        (SELECT COUNT(*) FROM locations_materiels lm WHERE lm.ref_materiel = m.ref_materiel AND lm.statut_location = 'En cours') as en_location
        FROM materiels m LEFT JOIN utilisateurs u ON m.id_responsable = u.id_user 
        WHERE m.id_etablissement = ?";

$params = [$id_etablissement];
if ($filtre_categorie) { $sql .= " AND m.categorie = ?"; $params[] = $filtre_categorie; }
if ($filtre_etat) { $sql .= " AND m.etat = ?"; $params[] = $filtre_etat; }
if ($filtre_recherche) { $sql .= " AND (m.nom LIKE ? OR m.ref_materiel LIKE ?)"; $params[] = "%$filtre_recherche%"; $params[] = "%$filtre_recherche%"; }

$sql .= " ORDER BY m.date_creation DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$inventaire = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stats = [
    'total' => count($inventaire),
    'neuf' => count(array_filter($inventaire, fn($i) => $i['etat'] == 'Neuf')),
    'en_location' => array_sum(array_column($inventaire, 'en_location')),
    'attribues' => array_sum(array_column($inventaire, 'attribues')),
    'valeur_totale' => array_sum(array_column($inventaire, 'prix_achat'))
];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventaire Matériels</title>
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
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .page-header h1 {
            font-size: 1.375rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.625rem;
        }
        
        .header-actions {
            display: flex;
            gap: 0.75rem;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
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
            background: var(--primary);
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
        }
        
        .stat-card.stat-success::before { background: var(--success); }
        .stat-card.stat-warning::before { background: var(--warning); }
        .stat-card.stat-info::before { background: var(--info); }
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
        .stat-card.stat-info .stat-icon { background: rgba(6, 182, 212, 0.1); color: var(--info); }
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
        
        /* Filters */
        .filters-card {
            background: var(--surface);
            border-radius: 10px;
            padding: 1.25rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            margin-bottom: 1.25rem;
        }
        
        .filters-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 0.875rem;
            align-items: end;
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
        
        .btn-outline-primary {
            background: transparent;
            color: var(--primary);
            border: 1.5px solid var(--primary);
        }
        
        .btn-outline-primary:hover {
            background: var(--primary);
            color: white;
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
        
        .btn-outline-warning {
            background: transparent;
            color: var(--warning);
            border: 1.5px solid var(--warning);
        }
        
        .btn-outline-warning:hover {
            background: var(--warning);
            color: white;
        }
        
        /* Table */
        .table-card {
            background: var(--surface);
            border-radius: 10px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            overflow: hidden;
        }
        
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
        
        .badge-info {
            background: rgba(6, 182, 212, 0.1);
            color: var(--info);
            border-color: rgba(6, 182, 212, 0.3);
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
        
        .badge-secondary {
            background: rgba(100, 116, 139, 0.1);
            color: var(--text-muted);
            border-color: rgba(100, 116, 139, 0.3);
        }
        
        /* Stock indicator */
        .stock-indicator {
            display: flex;
            align-items: center;
            gap: 0.375rem;
        }
        
        .stock-bar {
            width: 40px;
            height: 4px;
            background: #e2e8f0;
            border-radius: 2px;
            overflow: hidden;
        }
        
        .stock-fill {
            height: 100%;
            background: var(--success);
            transition: width 0.3s;
        }
        
        .stock-fill.medium { background: var(--warning); }
        .stock-fill.low { background: var(--danger); }
        
        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 56px;
                padding: 1rem;
            }
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .header-actions {
                width: 100%;
            }
            
            .header-actions .btn {
                flex: 1;
                justify-content: center;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .filters-grid {
                grid-template-columns: 1fr;
            }
            
            .table {
                font-size: 0.75rem;
            }
            
            .table th, .table td {
                padding: 0.5rem;
            }
        }
        
        code {
            background: #f1f5f9;
            padding: 0.125rem 0.375rem;
            border-radius: 4px;
            font-size: 0.75rem;
            color: var(--primary);
            font-weight: 600;
        }
        
        small {
            font-size: 0.75rem;
            color: var(--text-muted);
        }
        
        .text-muted {
            color: var(--text-muted);
        }
        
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
    </style>
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?>
<?php include INCLUDES_PATH . '/sidebar.php'; ?>

<div class="main-content">
    <!-- HEADER -->
    <div class="page-header">
        <div>
            <h1><i class="fas fa-clipboard-list"></i> Inventaire Matériels</h1>
            <div style="font-size: 0.8125rem; opacity: 0.95; margin-top: 0.25rem;">
                <?= $stats['total'] ?> matériels • <?= number_format($stats['valeur_totale'], 0, ',', ' ') ?> Ar
            </div>
        </div>
        <div class="header-actions">
            <a href="materiel_ajouter.php" class="btn btn-success">
                <i class="fas fa-plus"></i> Nouveau Matériel
            </a>
        </div>
    </div>

    <!-- STATS -->
    <div class="stats-grid">
        <div class="stat-card stat-primary">
            <div class="stat-header">
                <div>
                    <div class="stat-value"><?= $stats['total'] ?></div>
                    <div class="stat-label">Total Matériels</div>
                </div>
                <div class="stat-icon"><i class="fas fa-boxes"></i></div>
            </div>
        </div>
        
        <div class="stat-card stat-success">
            <div class="stat-header">
                <div>
                    <div class="stat-value"><?= $stats['neuf'] ?></div>
                    <div class="stat-label">État Neuf</div>
                </div>
                <div class="stat-icon"><i class="fas fa-star"></i></div>
            </div>
        </div>
        
        <div class="stat-card stat-warning">
            <div class="stat-header">
                <div>
                    <div class="stat-value"><?= $stats['en_location'] ?></div>
                    <div class="stat-label">En Location</div>
                </div>
                <div class="stat-icon"><i class="fas fa-handshake"></i></div>
            </div>
        </div>
        
        <div class="stat-card stat-info">
            <div class="stat-header">
                <div>
                    <div class="stat-value"><?= $stats['attribues'] ?></div>
                    <div class="stat-label">Attribués</div>
                </div>
                <div class="stat-icon"><i class="fas fa-user-check"></i></div>
            </div>
        </div>
        
        <div class="stat-card stat-danger">
            <div class="stat-header">
                <div>
                    <div class="stat-value"><?= number_format($stats['valeur_totale'] / 1000000, 1) ?>M</div>
                    <div class="stat-label">Valeur Totale</div>
                </div>
                <div class="stat-icon"><i class="fas fa-coins"></i></div>
            </div>
        </div>
    </div>

    <!-- FILTERS -->
    <div class="filters-card">
        <div class="filters-grid">
            <div class="form-group">
                <label class="form-label">Rechercher</label>
                <input type="text" id="recherche" class="form-control" 
                       placeholder="Nom, référence..." 
                       value="<?= htmlspecialchars($filtre_recherche) ?>">
            </div>
            
            <div class="form-group">
                <label class="form-label">Catégorie</label>
                <select id="categorie" class="form-select">
                    <option value="">Toutes</option>
                    <option value="Informatique" <?= $filtre_categorie=='Informatique'?'selected':'' ?>>Informatique</option>
                    <option value="Audiovisuel" <?= $filtre_categorie=='Audiovisuel'?'selected':'' ?>>Audiovisuel</option>
                    <option value="Mobilier" <?= $filtre_categorie=='Mobilier'?'selected':'' ?>>Mobilier</option>
                    <option value="Bureau" <?= $filtre_categorie=='Bureau'?'selected':'' ?>>Bureau</option>
                    <option value="Autres" <?= $filtre_categorie=='Autres'?'selected':'' ?>>Autres</option>
                </select>
            </div>
            
            <div class="form-group">
                <label class="form-label">État</label>
                <select id="etat" class="form-select">
                    <option value="">Tous</option>
                    <option value="Neuf" <?= $filtre_etat=='Neuf'?'selected':'' ?>>Neuf</option>
                    <option value="Bon" <?= $filtre_etat=='Bon'?'selected':'' ?>>Bon</option>
                    <option value="Usé" <?= $filtre_etat=='Usé'?'selected':'' ?>>Usé</option>
                    <option value="HS" <?= $filtre_etat=='HS'?'selected':'' ?>>Hors Service</option>
                </select>
            </div>
            
            <button class="btn btn-primary" onclick="filtrer()">
                <i class="fas fa-search"></i> Filtrer
            </button>
        </div>
    </div>

    <!-- TABLE -->
    <div class="table-card">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Matériel</th>
                        <th>Catégorie</th>
                        <th>Stock</th>
                        <th>État</th>
                        <th>Prix</th>
                        <th>Location</th>
                        <th>Attribué</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($inventaire)): ?>
                        <tr>
                            <td colspan="10">
                                <div class="empty-state">
                                    <i class="fas fa-inbox"></i>
                                    <div>Aucun matériel trouvé</div>
                                    <small>Ajoutez votre premier matériel pour commencer</small>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($inventaire as $item): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($item['ref_materiel']) ?></code></td>
                                <td>
                                    <strong><?= htmlspecialchars($item['nom']) ?></strong>
                                    <?php if ($item['marque'] || $item['modele']): ?>
                                        <br><small><?= htmlspecialchars($item['marque'] ?? '') ?> <?= htmlspecialchars($item['modele'] ?? '') ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge badge-info"><?= htmlspecialchars($item['categorie']) ?></span></td>
                                <td>
                                    <div class="stock-indicator">
                                        <strong><?= $item['stock_disponible'] ?>/<?= $item['stock_total'] ?></strong>
                                        <div class="stock-bar">
                                            <?php 
                                            $percent = $item['stock_total'] > 0 ? ($item['stock_disponible'] / $item['stock_total']) * 100 : 0;
                                            $class = $percent > 50 ? '' : ($percent > 25 ? 'medium' : 'low');
                                            ?>
                                            <div class="stock-fill <?= $class ?>" style="width: <?= $percent ?>%"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php
                                    $etatClass = match($item['etat']) {
                                        'Neuf' => 'badge-success',
                                        'Bon' => 'badge-info',
                                        'Usé' => 'badge-warning',
                                        'HS' => 'badge-danger',
                                        default => 'badge-secondary'
                                    };
                                    ?>
                                    <span class="badge <?= $etatClass ?>"><?= htmlspecialchars($item['etat']) ?></span>
                                </td>
                                <td>
                                    <?php if ($item['prix_achat'] > 0): ?>
                                        <strong><?= number_format($item['prix_achat'], 0, ',', ' ') ?></strong> <small>Ar</small>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($item['en_location'] > 0): ?>
                                        <span class="badge badge-warning"><?= $item['en_location'] ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($item['attribues'] > 0): ?>
                                        <span class="badge badge-info"><?= $item['attribues'] ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small><?= date('d/m/Y', strtotime($item['date_creation'])) ?></small>
                                </td>
                              
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function filtrer() {
    const params = new URLSearchParams({
        recherche: document.getElementById('recherche').value,
        categorie: document.getElementById('categorie').value,
        etat: document.getElementById('etat').value
    });
    window.location = 'inventaire.php?' + params.toString();
}

// Filter on Enter key
document.getElementById('recherche')?.addEventListener('keypress', function(e) {
    if (e.key === 'Enter') filtrer();
});
</script>
</body>
</html>