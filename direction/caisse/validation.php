<?php
/**
 * caisse/validation.php - Validation des opérations caisse
 * ✅ STRUCTURE IDENTIQUE aux pages direction (salaires/vacations)
 */
require_once __DIR__ . '/../../config/init.php';

// Vérification accès CAISSE (même structure que direction)
if (!SessionManager::isLoggedIn()) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_caissier = SessionManager::getUserId();

// ✅ VÉRIFICATION RÔLE CAISSE (CORRIGÉE)
try {
    $stmt_role = $db->prepare("
        SELECT r.nom_role 
        FROM roles r 
        JOIN utilisateurs_roles ur ON r.id_role = ur.id_role 
        WHERE ur.id_user = ?
    ");
    $stmt_role->execute([$id_caissier]);
    $role_caisse = $stmt_role->fetchColumn();
    
    if ($role_caisse !== 'Caisse') {
        header('Location: ' . APP_URL . '/auth/login.php');
        exit;
    }
} catch (Exception $e) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$exercice = date('Y');

// Filtres (même structure)
$filtre_mois = $_GET['mois'] ?? date('Y-m');
$filtre_statut = $_GET['statut'] ?? '';

// ✅ SUPPRESSION (même logique que salaires/vacations)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_operation'])) {
    try {
        $id_operation = (int)$_POST['id_operation'];
        $type_table = $_POST['type_table'];
        
        // Supprimer journal en premier
        $stmt = $db->prepare("DELETE FROM journal_direction WHERE source != '' AND reference_id = ? AND id_etablissement = ?");
        $stmt->execute([$id_operation, $id_etablissement]);
        
        // Supprimer opération
        $id_colonne = $type_table === 'prestations' ? 'id_prestation' : 
                     ($type_table === 'paiements_salaires' ? 'id_paiement_salaire' : 'id_vacation');
        $stmt = $db->prepare("DELETE FROM $type_table WHERE $id_colonne = ? AND id_etablissement = ?");
        $stmt->execute([$id_operation, $id_etablissement]);
        
        $_SESSION['flash']['success'][] = 'Opération supprimée avec succès.';
        header('Location: validation.php?mois=' . $filtre_mois);
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur suppression : ' . $e->getMessage();
    }
}

// ✅ VALIDATION (même logique)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['valider_operation'])) {
    try {
        $id_operation = (int)$_POST['id_operation'];
        $type_table = $_POST['type_table'];
        $id_colonne = $type_table === 'prestations' ? 'id_prestation' : 
                     ($type_table === 'paiements_salaires' ? 'id_paiement_salaire' : 'id_vacation');
        
        $stmt = $db->prepare("UPDATE $type_table SET statut_validation = 'Validé', id_caissier = ?, date_validation = NOW() WHERE $id_colonne = ? AND id_etablissement = ?");
        $stmt->execute([$id_caissier, $id_operation, $id_etablissement]);
        
        $_SESSION['flash']['success'][] = 'Opération validée avec succès.';
        header('Location: validation.php?mois=' . $filtre_mois);
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur validation : ' . $e->getMessage();
    }
}

// ✅ REFUS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['refuser_operation'])) {
    try {
        $id_operation = (int)$_POST['id_operation'];
        $type_table = $_POST['type_table'];
        $id_colonne = $type_table === 'prestations' ? 'id_prestation' : 
                     ($type_table === 'paiements_salaires' ? 'id_paiement_salaire' : 'id_vacation');
        $motif_refus = trim($_POST['motif_refus'] ?? 'Non spécifié');
        
        $stmt = $db->prepare("UPDATE $type_table SET statut_validation = 'Refusé', motif_refus = ?, id_caissier = ?, date_validation = NOW() WHERE $id_colonne = ? AND id_etablissement = ?");
        $stmt->execute([$motif_refus, $id_caissier, $id_operation, $id_etablissement]);
        
        $_SESSION['flash']['success'][] = 'Opération refusée avec motif.';
        header('Location: validation.php?mois=' . $filtre_mois);
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur refus : ' . $e->getMessage();
    }
}

// Flash messages (IDENTIQUE)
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

// Opérations (même structure que salaires)
$operations = [];
try {
    $sql = "
        SELECT 'prestations' as type_table, p.id_prestation, p.reference, p.nom_prestataire, p.prestation,
               p.montant, p.date_prestation, COALESCE(p.statut_validation, 'En attente') as statut_validation,
               CONCAT(u.prenom, ' ', u.nom) as responsable
        FROM prestations p
        LEFT JOIN utilisateurs u ON p.id_responsable = u.id_user
        WHERE p.id_etablissement = ? AND p.exercice = ? AND p.date_prestation LIKE ?
        
        UNION ALL
        
        SELECT 'paiements_salaires' as type_table, ps.id_paiement_salaire, ps.ref_personnel as reference, 
               CONCAT(per.prenom, ' ', per.nom) as nom_prestataire, 'Salaire' as prestation,
               ps.montant, ps.date_operation as date_prestation, COALESCE(ps.statut_validation, 'En attente') as statut_validation,
               CONCAT(u.prenom, ' ', u.nom) as responsable
        FROM paiements_salaires ps
        JOIN personnel per ON ps.ref_personnel = per.ref_personnel
        LEFT JOIN utilisateurs u ON ps.id_responsable = u.id_user
        WHERE ps.id_etablissement = ? AND ps.exercice = ? AND ps.date_operation LIKE ?
        
        UNION ALL
        
        SELECT 'vacations' as type_table, v.id_vacation, v.reference, 
               CONCAT(pr.nom, ' ', pr.prenom) as nom_prestataire, v.reference_session as prestation,
               v.montant, v.date_operation as date_prestation, COALESCE(v.statut_validation, 'En attente') as statut_validation,
               CONCAT(u.prenom, ' ', u.nom) as responsable
        FROM vacations v
        JOIN professeurs pr ON v.id_prof = pr.id_prof
        LEFT JOIN utilisateurs u ON v.id_responsable = u.id_user
        WHERE v.id_etablissement = ? AND v.exercice = ? AND v.date_operation LIKE ?
        
        ORDER BY date_prestation DESC
    ";
    $params = [$id_etablissement, $exercice, $filtre_mois . '%',
               $id_etablissement, $exercice, $filtre_mois . '%',
               $id_etablissement, $exercice, $filtre_mois . '%'];
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $operations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $operations = [];
}

$total_montant = array_sum(array_column($operations, 'montant'));
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Validation Caisse - <?= APP_NAME ?? 'Alliance Française' ?></title>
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

        .btn-success {
            background: linear-gradient(135deg, var(--success), #16a34a);
            color: #fff;
            box-shadow: 0 2px 8px rgba(5, 150, 105, 0.25);
        }

        .btn-success:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.35);
        }

        /* ✅ BOUTON DELETE (IDENTIQUE) */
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
            display: inline-block;
        }

        .badge-en-attente { background: rgba(245, 158, 11, 0.1); color: var(--warning); border: 1px solid rgba(245, 158, 11, 0.2); }
        .badge-valide { background: rgba(5, 150, 105, 0.1); color: var(--success); border: 1px solid rgba(5, 150, 105, 0.2); }
        .badge-refuse { background: rgba(220, 38, 38, 0.1); color: var(--af-red); border: 1px solid rgba(220, 38, 38, 0.2); }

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

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; margin-top: 56px; padding: 0.875rem; }
            .filters { flex-direction: column; }
            .filters > div { width: 100%; }
            .btn { width: 100%; }
        }
    </style>
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?>
<?php include INCLUDES_PATH . '/sidebar.php'; ?>

<div class="main-content">
    <?php show_flash_messages(); ?>

    <!-- HEADER (IDENTIQUE) -->
    <div class="page-header">
        <div class="page-title">
            <h1><i class="fas fa-cash-register"></i>Validation Caisse</h1>
            <p class="page-subtitle">
                Exercice <?= $exercice ?> ·
                Mois <?= date('F Y', strtotime($filtre_mois . '-01')) ?> ·
                <?= count($operations) ?> opération(s)
            </p>
        </div>
    </div>

    <!-- FILTRES (IDENTIQUE) -->
    <div class="card">
        <h3><i class="fas fa-filter"></i>Filtres & Actions</h3>
        <div class="filters">
            <div>
                <label class="form-label">Mois</label>
                <input type="month" id="filtreMois" class="form-control" value="<?= htmlspecialchars($filtre_mois) ?>">
            </div>
            <div>
                <label class="form-label">Statut</label>
                <select id="filtreStatut" class="form-control">
                    <option value="">Tous statuts</option>
                    <option value="En attente" <?= $filtre_statut === 'En attente' ? 'selected' : '' ?>>En attente</option>
                    <option value="Validé" <?= $filtre_statut === 'Validé' ? 'selected' : '' ?>>Validé</option>
                    <option value="Refusé" <?= $filtre_statut === 'Refusé' ? 'selected' : '' ?>>Refusé</option>
                </select>
            </div>
            <button class="btn btn-primary" onclick="filtrer()">
                <i class="fas fa-search"></i> Filtrer
            </button>
        </div>
    </div>

    <!-- TABLEAU (IDENTIQUE) -->
    <div class="card">
        <h3><i class="fas fa-table"></i>Opérations caisse</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Type</th>
                    <th>Réf.</th>
                    <th>Bénéficiaire</th>
                    <th>Prestation</th>
                    <th>Montant</th>
                    <th>Date</th>
                    <th>Responsable</th>
                    <th>Statut</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($operations)): ?>
                    <tr>
                        <td colspan="10" style="text-align:center; padding:2rem; color:#6b7280;">
                            <i class="fas fa-inbox fa-2x" style="display:block;margin-bottom:0.5rem;"></i>
                            Aucune opération trouvée
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($operations as $operation): ?>
                        <?php $total_montant += $operation['montant']; ?>
                        <tr>
                            <td><strong>#<?= $operation['id_prestation'] ?? $operation['id_paiement_salaire'] ?? $operation['id_vacation'] ?></strong></td>
                            <td><?= ucfirst($operation['type_table']) ?></td>
                            <td><?= htmlspecialchars($operation['reference']) ?></td>
                            <td><?= htmlspecialchars($operation['nom_prestataire']) ?></td>
                            <td><?= htmlspecialchars($operation['prestation']) ?></td>
                            <td><?= number_format($operation['montant'], 0, ',', ' ') ?> FCFA</td>
                            <td><?= date('d/m/Y', strtotime($operation['date_prestation'])) ?></td>
                            <td><?= htmlspecialchars($operation['responsable']) ?></td>
                            <td>
                                <span class="badge badge-<?= strtolower($operation['statut_validation']) ?>">
                                    <?= htmlspecialchars($operation['statut_validation']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($operation['statut_validation'] === 'En attente'): ?>
                                    <div style="display:flex; gap:0.5rem;">
                                        <form method="post" class="delete-form" style="display:inline;">
                                            <input type="hidden" name="id_operation" value="<?= $operation['id_prestation'] ?? $operation['id_paiement_salaire'] ?? $operation['id_vacation'] ?>">
                                            <input type="hidden" name="type_table" value="<?= htmlspecialchars($operation['type_table']) ?>">
                                            <button type="submit" name="valider_operation" class="btn btn-success" style="padding:0.25rem 0.5rem; font-size:0.75rem;">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                        <button class="btn btn-danger" onclick="openRefusModal(<?= $operation['id_prestation'] ?? $operation['id_paiement_salaire'] ?? $operation['id_vacation'] ?>, '<?= addslashes($operation['type_table']) ?>')" style="padding:0.25rem 0.5rem; font-size:0.75rem;">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">Terminé</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="5">TOTAL</td>
                        <td><?= number_format($total_montant, 0, ',', ' ') ?> FCFA</td>
                        <td colspan="4"></td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL REFUS (IDENTIQUE) -->
<div class="modal" id="refusModal">
    <div style="width:100%; max-width:500px; margin:auto;">
        <div style="background:var(--surface); border-radius:16px; box-shadow:var(--shadow-lg); max-height:90vh; overflow:auto;">
            <div style="background:linear-gradient(135deg,var(--primary),var(--primary-hover)); color:#fff; padding:1.5rem 2rem; border-radius:16px 16px 0 0; display:flex; align-items:center; justify-content:space-between;">
                <h5 style="font-size:1.2rem; font-weight:600; margin:0; display:flex; align-items:center; gap:0.75rem;"><i class="fas fa-times"></i>Refuser opération</h5>
                <button type="button" class="btn-close" style="width:24px;height:24px;opacity:0.6;background:transparent;border:none;cursor:pointer;filter:brightness(0) invert(1);" onclick="closeModal()"></button>
            </div>
            <form method="post">
                <div style="padding:2rem;">
                    <input type="hidden" name="id_operation" id="refusId">
                    <input type="hidden" name="type_table" id="refusType">
                    <div style="margin-bottom:1.25rem;">
                        <label style="display:block;margin-bottom:0.375rem;font-weight:600;font-size:0.875rem;color:var(--text-primary);">Motif refus <span style="color:var(--af-red);">★</span></label>
                        <textarea name="motif_refus" class="form-control" rows="4" required style="width:100%;padding:0.625rem 0.875rem;border:1px solid var(--border-color);border-radius:8px;"></textarea>
                    </div>
                </div>
                <div style="padding:1.5rem 2rem;border-top:1px solid var(--border-color);background:#f8fafc;border-radius:0 0 16px 16px;display:flex;gap:1rem;justify-content:flex-end;">
                    <button type="button" class="btn" style="background:var(--text-secondary);color:#fff;padding:0.625rem 1.25rem;border-radius:8px;font-weight:600;" onclick="closeModal()">Annuler</button>
                    <button type="submit" name="refuser_operation" class="btn" style="background:linear-gradient(135deg,#ef4444,#dc2626);color:#fff;padding:0.625rem 1.25rem;border-radius:8px;font-weight:600;display:inline-flex;align-items:center;gap:0.5rem;">
                        <i class="fas fa-times"></i>Confirmer refus
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?= ASSETS_URL ?? '/assets' ?>/libs/bootstrap.bundle.min.js"></script>
<script>
function filtrer() {
    const mois = document.getElementById('filtreMois').value;
    const statut = document.getElementById('filtreStatut').value;
    const params = new URLSearchParams({ mois, statut });
    window.location = 'validation.php?' + params.toString();
}

function openRefusModal(id, type) {
    document.getElementById('refusId').value = id;
    document.getElementById('refusType').value = type;
    document.getElementById('refusModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeModal() {
    document.getElementById('refusModal').classList.remove('show');
    document.body.style.overflow = 'auto';
}

document.getElementById('refusModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
</script>
</body>
</html>
