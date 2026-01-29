<?php
/**
 * direction/personnel/salaires.php - GESTION PAIEMENTS SALAIRES
 * ✅ reference_id = id_paiement (NUMÉRIQUE)
 */
require_once __DIR__ . '/../../config/init.php';

// Vérification accès Direction
if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== ROLE_DIRECTION) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_responsable = SessionManager::getUserId();
$exercice = date('Y');

// ✅ FONCTION JOURNAL DIRECTION (reference_id = id_paiement)
function journal_direction_enregistrer($db, $id_etablissement, $id_responsable, $source, $reference_id, $type_operation, $montant, $beneficiaire = '', $commentaire = '') {
    try {
        $exercice = date('Y');
        $stmt = $db->prepare("
            INSERT INTO journal_direction (
                source, reference_id, type_operation, montant, beneficiaire, commentaire,
                id_responsable, date_operation, id_etablissement, exercice
            ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)
        ");
        $stmt->execute([
            $source, $reference_id, $type_operation, $montant, $beneficiaire, $commentaire,
            $id_responsable, $id_etablissement, $exercice
        ]);
        return true;
    } catch (Throwable $e) {
        error_log("Erreur journal_direction: " . $e->getMessage());
        return false;
    }
}

$filtre_mois = $_GET['mois'] ?? date('Y-m');
$filtre_personnel = $_GET['personnel'] ?? '';

// ✅ SUPPRESSION PAIEMENT (reference_id = id_paiement)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_paiement'])) {
    try {
        $id_paiement = (int)$_POST['id_paiement'];
        
        // Récupérer infos avant suppression
        $stmt = $db->prepare("
            SELECT ps.ref_personnel, ps.montant, p.prenom, p.nom 
            FROM paiements_salaires ps
            JOIN personnel p ON ps.ref_personnel = p.ref_personnel
            WHERE ps.id_paiement = ? AND ps.id_etablissement = ?
        ");
        $stmt->execute([$id_paiement, $id_etablissement]);
        $paiement = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($paiement) {
            // 1. Supprimer le paiement
            $stmt = $db->prepare("DELETE FROM paiements_salaires WHERE id_paiement = ? AND id_etablissement = ?");
            $stmt->execute([$id_paiement, $id_etablissement]);
            
            // 2. Supprimer journal avec reference_id = id_paiement
            $stmt = $db->prepare("DELETE FROM journal_direction WHERE source = 'Salaire' AND reference_id = ? AND id_etablissement = ?");
            $stmt->execute([$id_paiement, $id_etablissement]);
            
            $_SESSION['flash']['success'][] = 'Paiement salaire supprimé avec succès.';
        } else {
            $_SESSION['flash']['danger'][] = 'Paiement non trouvé.';
        }
        header('Location: salaires.php?mois=' . $filtre_mois . '&personnel=' . urlencode($filtre_personnel));
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur suppression : ' . $e->getMessage();
    }
}

// ✅ AFFICHAGE FLASH MESSAGES
function show_flash_messages() {
    if (isset($_SESSION['flash'])) {
        foreach ($_SESSION['flash'] as $type => $messages) {
            foreach ((array)$messages as $message) {
                $alert_class = $type === 'success' ? 'alert-success' : 
                              ($type === 'danger' ? 'alert-danger' : 
                              ($type === 'warning' ? 'alert-warning' : 'alert-info'));
                echo "<div class='alert $alert_class alert-dismissible fade show' role='alert'>";
                echo htmlspecialchars($message);
                echo "<button type='button' class='btn-close' data-bs-dismiss='alert'></button>";
                echo "</div>";
            }
        }
        unset($_SESSION['flash']);
    }
}

$personnel_liste = [];
$paiements = [];

// 1. LISTE PERSONNEL
try {
    $stmt = $db->prepare("
        SELECT id_personnel, ref_personnel, prenom, nom, poste, salaire
        FROM personnel 
        WHERE id_etablissement = ? AND salaire > 0
        ORDER BY nom, prenom
    ");
    $stmt->execute([$id_etablissement]);
    $personnel_liste = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $personnel_liste = [];
}

// 2. PAIEMENTS FILTRES
try {
    $sql = "
        SELECT ps.*, p.prenom, p.nom, p.poste
        FROM paiements_salaires ps
        JOIN personnel p ON ps.ref_personnel = p.ref_personnel
        WHERE ps.id_etablissement = ? 
          AND ps.date_operation LIKE ? 
          AND ps.exercice = ?
    ";
    $params = [$id_etablissement, $filtre_mois . '%', $exercice];

    if ($filtre_personnel !== '') {
        $sql .= " AND ps.ref_personnel = ?";
        $params[] = $filtre_personnel;
    }

    $sql .= " ORDER BY p.nom, p.prenom, ps.date_operation DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $paiements = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $paiements = [];
}

// 3. AJOUT PAIEMENT ✅ reference_id = id_paiement
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter_paiement'])) {
    try {
        $ref_personnel = trim($_POST['ref_personnel']);
        $montant = floatval(str_replace([' ', ','], ['', '.'], $_POST['montant']));
        $date_operation = $_POST['date_operation'];
        
        $stmt = $db->prepare("
            INSERT INTO paiements_salaires 
            (ref_personnel, montant, statut_paiement, date_operation, id_responsable, id_etablissement, exercice)
            VALUES (?, ?, 'Payé', ?, ?, ?, ?)
        ");
        $stmt->execute([$ref_personnel, $montant, $date_operation, $id_responsable, $id_etablissement, $exercice]);
        
        // ✅ RÉCUPERER id_paiement AUTO-INCRÉMENTÉ
        $id_paiement = $db->lastInsertId();
        
        // ✅ JOURNAL avec reference_id = id_paiement
        $stmt_personnel = $db->prepare("SELECT prenom, nom FROM personnel WHERE ref_personnel = ? AND id_etablissement = ?");
        $stmt_personnel->execute([$ref_personnel, $id_etablissement]);
        $personnel = $stmt_personnel->fetch(PDO::FETCH_ASSOC);
        $nom_complet = $personnel ? trim($personnel['prenom'] . ' ' . $personnel['nom']) : $ref_personnel;
        
        $commentaire_journal = "Salaire: {$nom_complet} (REF: {$ref_personnel})";
        journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Salaire', $id_paiement, 'Sortie', $montant, $nom_complet, $commentaire_journal);
        
        $_SESSION['flash']['success'][] = 'Paiement salaire ajouté avec succès';
        header('Location: salaires.php?mois=' . date('Y-m', strtotime($date_operation)));
        exit;
        
    } catch (Exception $e) {
        $_SESSION['flash']['danger'][] = 'Erreur: ' . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion Salaires - <?= APP_NAME ?? 'Alliance Française' ?></title>
    <link href="<?= ASSETS_URL ?? '/assets' ?>/libs/bootstrap.min.css" rel="stylesheet">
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
            min-width: 220px;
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

        .form-control,
        select.form-control {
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

        .btn-success {
            background: linear-gradient(135deg, var(--success), #16a34a);
            color: #fff;
            box-shadow: 0 2px 8px rgba(5, 150, 105, 0.25);
        }

        .btn-success:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.35);
        }

        .btn-secondary {
            background: var(--text-secondary);
            color: #fff;
        }

        /* ✅ BOUTON DELETE */
        .btn-delete {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            border: none;
            padding: 0.375rem 0.625rem;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            transition: all 0.2s ease;
            width: 75px;
            height: 34px;
            justify-content: center;
        }

        .btn-delete:hover {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.4);
            color: white;
        }

        .delete-form { display: inline-block; }

        .btn-close {
            width: 24px;
            height: 24px;
            opacity: 0.6;
            background: transparent;
            border: none;
            cursor: pointer;
        }

        .btn-close-white {
            filter: brightness(0) invert(1);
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

        .alert-success {
            background: rgba(5, 150, 105, 0.1);
            color: var(--success);
            border-color: rgba(5, 150, 105, 0.2);
        }

        .alert-danger {
            background: rgba(220, 38, 38, 0.1);
            color: var(--af-red);
            border-color: rgba(220, 38, 38, 0.2);
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(4px);
            overflow-y: auto;
            padding: 2rem 1rem;
        }

        .modal.show {
            display: flex;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }

        .modal-dialog {
            width: 100%;
            max-width: 500px;
            margin: auto;
        }

        .modal-content {
            background: var(--surface);
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            max-height: 90vh;
            display: flex;
            flex-direction: column;
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-hover));
            color: #fff;
            padding: 1.5rem 2rem;
            border-radius: 16px 16px 0 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .modal-title {
            font-size: 1.2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin: 0;
        }

        .modal-body {
            padding: 2rem;
            flex: 1;
        }

        .modal-footer {
            padding: 1.5rem 2rem;
            border-top: 1px solid var(--border-color);
            background: #f8fafc;
            border-radius: 0 0 16px 16px;
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
        }

        .input-group { display: flex; }
        .input-group-text {
            background: var(--bg-main);
            border: 1px solid var(--border-color);
            border-right: none;
            padding: 0.625rem 0.875rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--text-secondary);
            border-radius: 8px 0 0 8px;
        }

        .input-group .form-control {
            border-left: none;
            border-radius: 0 8px 8px 0;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 56px;
                padding: 0.875rem;
            }
            .filters {
                flex-direction: column;
            }
            .filters > div {
                width: 100%;
            }
            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <?php include INCLUDES_PATH . '/navbar.php'; ?>
    <?php include INCLUDES_PATH . '/sidebar.php'; ?>

    <div class="main-content">
        <?php show_flash_messages(); ?>

        <!-- HEADER -->
        <div class="page-header">
            <div class="page-title">
                <h1><i class="fas fa-money-bill-wave"></i>Gestion Salaires</h1>
                <p class="page-subtitle">
                    Exercice <?= $exercice ?> ·
                    Mois <?= date('F Y', strtotime($filtre_mois . '-01')) ?> ·
                    <?= count($paiements) ?> paiement(s)
                </p>
            </div>
        </div>

        <!-- FILTRES -->
        <div class="card">
            <h3><i class="fas fa-filter"></i>Filtres & Actions</h3>
            <div class="filters">
                <div>
                    <label class="form-label">Mois</label>
                    <input type="month" id="filtreMois" class="form-control" value="<?= htmlspecialchars($filtre_mois) ?>">
                </div>
                <div>
                    <label class="form-label">Personnel</label>
                    <select id="filtrePersonnel" class="form-control">
                        <option value="">Tous les personnels</option>
                        <?php foreach ($personnel_liste as $p): ?>
                            <option value="<?= htmlspecialchars($p['ref_personnel']) ?>" <?= $filtre_personnel === $p['ref_personnel'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p['prenom'] . ' ' . $p['nom']) ?> (<?= $p['ref_personnel'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-primary" onclick="filtrer()">
                    <i class="fas fa-search"></i> Filtrer
                </button>
                <button class="btn btn-success" onclick="openModal()">
                    <i class="fas fa-plus"></i> Nouveau paiement
                </button>
            </div>
        </div>

        <!-- TABLEAU -->
        <div class="card">
            <h3><i class="fas fa-table"></i>Paiements enregistrés</h3>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Réf.</th>
                            <th>Personnel</th>
                            <th>Poste</th>
                            <th>Montant</th>
                            <th>Date</th>
                            <th>Statut</th>
                            <th>Exercice</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $total_mois = 0; ?>
                        <?php if (empty($paiements)): ?>
                            <tr>
                                <td colspan="9" style="text-align:center; padding:2rem; color:#6b7280;">
                                    <i class="fas fa-inbox fa-2x" style="display:block;margin-bottom:0.5rem;"></i>
                                    Aucun paiement trouvé
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($paiements as $paiement): ?>
                                <?php $total_mois += $paiement['montant']; ?>
                                <tr>
                                    <td><strong>#<?= $paiement['id_paiement'] ?></strong></td>
                                    <td><?= htmlspecialchars($paiement['ref_personnel']) ?></td>
                                    <td><?= htmlspecialchars($paiement['prenom'] . ' ' . $paiement['nom']) ?></td>
                                    <td><?= htmlspecialchars($paiement['poste']) ?></td>
                                    <td><?= number_format($paiement['montant'], 0, ',', ' ') ?> AR</td>
                                    <td><?= date('d/m/Y', strtotime($paiement['date_operation'])) ?></td>
                                    <td><?= htmlspecialchars($paiement['statut_paiement']) ?></td>
                                    <td><?= $paiement['exercice'] ?></td>
                                    <td>
                                        <form method="post" class="delete-form" onsubmit="return confirm('Supprimer paiement #<?= $paiement['id_paiement'] ?> (<?= htmlspecialchars($paiement['prenom']) ?>)?')">
                                            <input type="hidden" name="id_paiement" value="<?= (int)$paiement['id_paiement'] ?>">
                                            <button type="submit" name="supprimer_paiement" class="btn btn-delete" title="Supprimer">
                                                <i class="fas fa-trash"></i> Suppr
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="total-row">
                                <td colspan="4">TOTAL</td>
                                <td><?= number_format($total_mois, 0, ',', ' ') ?> AR</td>
                                <td colspan="4"></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL -->
    <div class="modal" id="ajoutPaiementModal">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus"></i>Nouveau paiement salaire</h5>
                    <button type="button" class="btn-close btn-close-white" onclick="closeModal()"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Personnel <span style="color:#dc2626;">*</span></label>
                                <select name="ref_personnel" class="form-control" required>
                                    <option value="">Choisir un personnel...</option>
                                    <?php foreach ($personnel_liste as $p): ?>
                                        <option value="<?= htmlspecialchars($p['ref_personnel']) ?>" data-salaire="<?= $p['salaire'] ?>">
                                            <?= htmlspecialchars($p['prenom'] . ' ' . $p['nom']) ?> (<?= $p['ref_personnel'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Montant <span style="color:#dc2626;">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">AR</span>
                                    <input type="text" name="montant" class="form-control " required>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Date opération <span style="color:#dc2626;">*</span></label>
                                <input type="date" name="date_operation" class="form-control" required value="<?= date('Y-m-d') ?>">
                            </div>
                            <input type="hidden" name="exercice" value="<?= $exercice ?>">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">Annuler</button>
                        <button type="submit" name="ajouter_paiement" class="btn btn-primary">
                            <i class="fas fa-save"></i>Enregistrer paiement
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="<?= ASSETS_URL ?? '/assets' ?>/libs/bootstrap.bundle.min.js"></script>
    <script>
        function openModal() {
            document.getElementById('ajoutPaiementModal').classList.add('show');
            document.body.style.overflow = 'hidden';
        }

        function closeModal() {
            document.getElementById('ajoutPaiementModal').classList.remove('show');
            document.body.style.overflow = 'auto';
        }

        document.getElementById('ajoutPaiementModal').addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeModal();
        });

        function filtrer() {
            const mois = document.getElementById('filtreMois').value;
            const personnel = document.getElementById('filtrePersonnel').value;
            const params = new URLSearchParams({ mois, personnel });
            window.location = 'salaires.php?' + params.toString();
        }

        // Auto-remplir salaire
        document.querySelector('[name="ref_personnel"]')?.addEventListener('change', function() {
            const salaire = this.selectedOptions[0]?.dataset.salaire || 0;
            document.querySelector('[name="montant"]').value = parseFloat(salaire).toLocaleString('fr-FR');
        });

        // Format montant
        // document.querySelectorAll('.salaire-input').forEach(input => {
        //     input.addEventListener('input', function() {
        //         let value = this.value.replace(/[^\d]/g, '');
        //         this.value = parseInt(value) ? parseInt(value).toLocaleString('fr-FR') : '';
        //     });
        // });

        // Auto-hide alerts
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
