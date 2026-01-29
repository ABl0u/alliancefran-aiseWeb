<?php
/**
 * direction/personnel/liste.php - Design Compact & Ultra Responsive
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== ROLE_DIRECTION) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();

// Statistiques
$stmt = $db->prepare("SELECT COUNT(*) FROM personnel WHERE id_etablissement = ?");
$stmt->execute([$id_etablissement]);
$total_personnel = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COALESCE(SUM(salaire), 0) FROM personnel WHERE id_etablissement = ?");
$stmt->execute([$id_etablissement]);
$masse_salariale = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(DISTINCT poste) FROM personnel WHERE id_etablissement = ?");
$stmt->execute([$id_etablissement]);
$total_postes = $stmt->fetchColumn();

// Liste personnel
$stmt = $db->prepare("
    SELECT p.*, 
           CONCAT(u.prenom, ' ', u.nom) as responsable_complet
    FROM personnel p
    LEFT JOIN utilisateurs u ON p.id_responsable = u.id_user
    WHERE p.id_etablissement = ?
    ORDER BY p.date_creation DESC
");
$stmt->execute([$id_etablissement]);
$personnel_list = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Personnel - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {margin: 0; padding: 0; box-sizing: border-box;}
        
        :root {
            --primary: #2563eb;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --bg: #f1f5f9;
            --card: #ffffff;
            --text: #1e293b;
            --text-light: #64748b;
            --border: #e2e8f0;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            font-size: 14px;
            color: var(--text);
        }
        
        .main-content {
            margin-left: 260px;
            margin-top: 70px;
            padding: 1.5rem;
        }
        
        /* Header Compact */
        .header {
            background: linear-gradient(135deg, var(--primary), #1e40af);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: white;
        }
        
        .header h1 {
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .header p {
            font-size: 0.875rem;
            opacity: 0.9;
            margin-top: 0.25rem;
        }
        
        .btn {
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .btn-white {
            background: white;
            color: var(--primary);
        }
        
        .btn-white:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        /* Stats Compact */
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .stat {
            background: var(--card);
            border-radius: 10px;
            padding: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            border: 1px solid var(--border);
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            color: white;
            flex-shrink: 0;
        }
        
        .bg-blue {background: var(--primary);}
        .bg-green {background: var(--success);}
        .bg-orange {background: var(--warning);}
        
        .stat-info h3 {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-light);
            font-weight: 600;
        }
        
        .stat-info .value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text);
        }
        
        /* Card Table */
        .card {
            background: var(--card);
            border-radius: 12px;
            border: 1px solid var(--border);
            overflow: hidden;
        }
        
        .card-header {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border);
            background: #fafafa;
        }
        
        .search-box {
            position: relative;
        }
        
        .search-box input {
            width: 100%;
            max-width: 400px;
            padding: 0.625rem 1rem 0.625rem 2.5rem;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 0.875rem;
            transition: border 0.2s;
        }
        
        .search-box input:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .search-box i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
        }
        
        .card-body {
            padding: 1.5rem;
        }
        
        /* Table Responsive */
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.875rem;
        }
        
        thead {
            background: #f8fafc;
        }
        
        th {
            padding: 0.75rem 1rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-light);
            border-bottom: 2px solid var(--border);
            white-space: nowrap;
        }
        
        td {
            padding: 0.875rem 1rem;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }
        
        tbody tr {
            transition: background 0.2s;
        }
        
        tbody tr:hover {
            background: #f8fafc;
        }
        
        /* User Cell */
        .user-cell {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 200px;
        }
        
        .avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), #1e40af);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 0.75rem;
            flex-shrink: 0;
        }
        
        .user-name {
            font-weight: 600;
            color: var(--text);
            display: block;
        }
        
        .user-email {
            font-size: 0.75rem;
            color: var(--text-light);
            display: block;
        }
        
        /* Badge */
        .badge {
            padding: 0.25rem 0.625rem;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
        }
        
        .badge-primary {background: #dbeafe; color: #1e40af;}
        .badge-info {background: #e0e7ff; color: #4338ca;}
        .badge-success {background: #d1fae5; color: #065f46;}
        
        /* Actions */
        .actions {
            display: flex;
            gap: 0.375rem;
        }
        
        .btn-sm {
            width: 30px;
            height: 30px;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            font-size: 0.75rem;
            transition: all 0.2s;
        }
        
        .btn-view {background: #dbeafe; color: #1e40af;}
        .btn-edit {background: #fef3c7; color: #92400e;}
        .btn-delete {background: #fee2e2; color: #991b1b;}
        
        .btn-sm:hover {
            transform: scale(1.1);
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        
        /* Empty State */
        .empty {
            text-align: center;
            padding: 3rem 1.5rem;
        }
        
        .empty i {
            font-size: 3rem;
            color: var(--text-light);
            opacity: 0.5;
            margin-bottom: 1rem;
        }
        
        .empty h4 {
            font-size: 1.125rem;
            color: var(--text);
            margin-bottom: 0.5rem;
        }
        
        .empty p {
            color: var(--text-light);
            margin-bottom: 1.5rem;
        }
        
        /* Pagination Compact */
        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 1.5rem;
            border-top: 1px solid var(--border);
            font-size: 0.875rem;
        }
        
        .pagination-info {
            color: var(--text-light);
        }
        
        .pagination-btns {
            display: flex;
            gap: 0.5rem;
        }
        
        .page-btn {
            padding: 0.375rem 0.75rem;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: white;
            color: var(--text);
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .page-btn:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .page-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        /* Mobile Responsive */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
            
            .header {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
            }
            
            .stats {
                grid-template-columns: 1fr;
            }
            
            .card-body {
                padding: 1rem;
            }
            
            /* Mobile Table Cards */
            .table-responsive {
                overflow: visible;
            }
            
            table, thead, tbody, th, td, tr {
                display: block;
            }
            
            thead {
                display: none;
            }
            
            tbody tr {
                margin-bottom: 1rem;
                border: 1px solid var(--border);
                border-radius: 10px;
                padding: 1rem;
                background: white;
            }
            
            td {
                padding: 0.5rem 0;
                border: none;
                size: 0.45rem;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
            
            td::before {
                content: attr(data-label);
                font-weight: 600;
                color: var(--text-light);
                font-size: 0.45rem;
                text-transform: uppercase;
            }
            
            .user-cell {
                min-width: auto;
                flex-direction: row;
            }
            
            .actions {
                margin-left: auto;
            }
        }
        
        /* Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: var(--bg);
        }
        
        ::-webkit-scrollbar-thumb {
            background: var(--border);
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: var(--text-light);
        }
    </style>
</head>
<body>
    <?php include INCLUDES_PATH . '/navbar.php'; ?>
    <?php include INCLUDES_PATH . '/sidebar.php'; ?>

    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <div>
                <h1><i class="fas fa-users"></i> Personnel</h1>
                <p><?= $total_personnel ?> employé<?= $total_personnel > 1 ? 's' : '' ?></p>
            </div>
            <a href="ajouter.php" class="btn btn-white">
                <i class="fas fa-plus"></i> Ajouter
            </a>
        </div>

        <!-- Stats -->
        <div class="stats">
            <div class="stat">
                <div class="stat-icon bg-blue">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-info">
                    <h3>Total</h3>
                    <div class="value"><?= $total_personnel ?></div>
                </div>
            </div>
            
            <div class="stat">
                <div class="stat-icon bg-green">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="stat-info">
                    <h3>Masse Salariale</h3>
                    <div class="value"><?= format_montant($masse_salariale) ?></div>
                </div>
            </div>
            
            <div class="stat">
                <div class="stat-icon bg-orange">
                    <i class="fas fa-briefcase"></i>
                </div>
                <div class="stat-info">
                    <h3>Postes</h3>
                    <div class="value"><?= $total_postes ?></div>
                </div>
            </div>
        </div>

        <!-- Table Card -->
        <div class="card">
            <div class="card-header">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Rechercher...">
                </div>
            </div>
            
            <div class="card-body">
                <?php if (empty($personnel_list)): ?>
                    <div class="empty">
                        <i class="fas fa-users"></i>
                        <h4>Aucun personnel</h4>
                        <p>Commencez par ajouter votre premier employé</p>
                        <a href="ajouter.php" class="btn btn-white" style="background: var(--primary); color: white;">
                            <i class="fas fa-plus"></i> Ajouter un employé
                        </a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table id="personnelTable">
                            <thead>
                                <tr>
                                    <th>Réf</th>
                                    <th>Employé</th>
                                    <th>Poste</th>
                                    <th>Contact</th>
                                    <th>Diplôme</th>
                                    <th>Niv. FR</th>
                                    <th>Embauche</th>
                                    <th>Salaire</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($personnel_list as $p): ?>
                                <tr >
                                    <td  data-label="Réf">
                                        <strong >#<?= htmlspecialchars($p['ref_personnel'] ?? 'N/A') ?></strong>
                                    </td>
                                    
                                    <td  data-label="Employé">
                                        <div class="user-cell">
                                            <div class="avatar">
                                                <?= strtoupper(substr($p['prenom'] ?? 'U', 0, 1) . substr($p['nom'] ?? 'N', 0, 1)) ?>
                                            </div>
                                            <div>
                                                <span class="user-name"><?= htmlspecialchars($p['prenom'] . ' ' . $p['nom']) ?></span>
                                                <?php if ($p['email']): ?>
                                                <span class="user-email"><?= htmlspecialchars($p['email']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    
                                    <td  data-label="Poste">
                                        <span class="badge badge-primary"><?= htmlspecialchars($p['poste'] ?? 'N/A') ?></span>
                                    </td>
                                    
                                    <td  data-label="Contact"><?= htmlspecialchars($p['contact'] ?? 'N/A') ?></td>
                                    
                                    <td  data-label="Diplôme" title="<?= htmlspecialchars($p['diplome'] ?? '') ?>">
                                        <?= htmlspecialchars(substr($p['diplome'] ?? 'N/A', 0, 25)) . (strlen($p['diplome'] ?? '') > 25 ? '...' : '') ?>
                                    </td>
                                    
                                    <td  data-label="Niv. FR">
                                        <span class="badge badge-info"><?= htmlspecialchars($p['niveau_francais'] ?? 'N/A') ?></span>
                                    </td>
                                    
                                    <td  data-label="Embauche"><?= format_date($p['date_embauche']) ?></td>
                                    
                                    <td  data-label="Salaire">
                                        <strong style="color: var(--success)"><?= format_montant($p['salaire'] ?? 0) ?></strong>
                                    </td>
                                    
                                    <td  data-label="Actions">
                                        <div class="actions">
                                            <a href="fiche.php?id=<?= $p['id_personnel'] ?>" class="btn-sm btn-view" title="Voir">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="editer.php?id=<?= $p['id_personnel'] ?>" class="btn-sm btn-edit" title="Modifier">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="supprimer.php?id=<?= $p['id_personnel'] ?>" 
                                               class="btn-sm btn-delete" 
                                               onclick="return confirm('Supprimer <?= htmlspecialchars($p['prenom'] . ' ' . $p['nom']) ?> ?')"
                                               title="Supprimer">
                                                <i class="fas fa-trash-alt"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
    // Recherche simple
    const searchInput = document.getElementById('searchInput');
    const table = document.getElementById('personnelTable');
    
    if (searchInput && table) {
        searchInput.addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
            
            Array.from(rows).forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(filter) ? '' : 'none';
            });
        });
    }
    </script>
</body>
</html>