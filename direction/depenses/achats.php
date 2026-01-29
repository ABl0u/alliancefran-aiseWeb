<?php
/**
 * direction/depenses/achats.php - Gestion des achats
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== ROLE_DIRECTION) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db               = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_responsable   = SessionManager::getUserId();
$annee_exercice   = date('Y');

// ✅ FONCTION JOURNAL DIRECTION (reference_id = ID numérique)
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

// Filtres
$filtre_mois = $_GET['mois'] ?? date('Y-m');
$filtre_ref  = $_GET['ref']  ?? '';

// ✅ SUPPRESSION ACHAT (SUPPRIME DIRECT - reference_id = id_achat)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_achat'])) {
    try {
        $id_achat = (int)$_POST['id_achat'];
        
        // Récupérer infos avant suppression
        $stmt = $db->prepare("SELECT reference, nom_achat, montant, fournisseur FROM achats WHERE id_achat = ? AND id_etablissement = ?");
        $stmt->execute([$id_achat, $id_etablissement]);
        $achat = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($achat) {
            // 1. Supprimer l'achat
            $stmt = $db->prepare("DELETE FROM achats WHERE id_achat = ? AND id_etablissement = ?");
            $stmt->execute([$id_achat, $id_etablissement]);
            
            // 2. Supprimer journal avec reference_id = id_achat (NUMÉRIQUE)
            $stmt = $db->prepare("DELETE FROM journal_direction WHERE source = 'Achat' AND reference_id = ? AND id_etablissement = ?");
            $stmt->execute([$id_achat, $id_etablissement]);
            
            $_SESSION['flash']['success'][] = 'Achat supprimé avec succès.';
        } else {
            $_SESSION['flash']['danger'][] = 'Achat non trouvé.';
        }
        header('Location: achats.php?mois=' . $filtre_mois . '&ref=' . urlencode($filtre_ref));
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur suppression : ' . $e->getMessage();
    }
}

// Flash simple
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

// Ajout d'un achat ✅ reference_id = id_achat (NUMÉRIQUE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter_achat'])) {
    try {
        $reference       = trim($_POST['reference'] ?? '');
        $nom_achat       = trim($_POST['nom_achat'] ?? '');
        $prix_unitaire   = (float)str_replace([' ', ','], ['', '.'], $_POST['prix_unitaire'] ?? 0);
        $quantite        = (int)($_POST['quantite'] ?? 0);
        $montant         = $prix_unitaire * $quantite;
        $date_achat      = $_POST['date_achat'] ?? date('Y-m-d');
        $fournisseur     = trim($_POST['fournisseur'] ?? '');
        $reference_fact  = trim($_POST['reference_facture'] ?? '');
        $exercice        = (int)($_POST['exercice'] ?? $annee_exercice);

        $stmt = $db->prepare("
            INSERT INTO achats (
                reference, nom_achat, prix_unitaire, quantite, montant,
                date_achat, fournisseur, reference_facture,
                id_responsable, id_etablissement, exercice
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $reference, $nom_achat, $prix_unitaire, $quantite, $montant,
            $date_achat, $fournisseur, $reference_fact,
            $id_responsable, $id_etablissement, $exercice
        ]);

        // ✅ RÉCUPERER ID AUTO-INCRÉMENTÉ
        $id_achat = $db->lastInsertId();
        
        // ✅ JOURNAL avec reference_id = id_achat (NUMÉRIQUE)
        $beneficiaire = $fournisseur ?: $nom_achat;
        $commentaire = "Achat: {$nom_achat} (REF: {$reference}, Qté: {$quantite}, PU: " . number_format($prix_unitaire, 0, ',', ' ') . " FCFA)";
        journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Achat', $id_achat, 'Sortie', $montant, $beneficiaire, $commentaire);

        $_SESSION['flash']['success'][] = 'Achat enregistré avec succès.';
        header('Location: achats.php?mois=' . date('Y-m', strtotime($date_achat)));
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur lors de l\'enregistrement : ' . $e->getMessage();
    }
}

// Achats filtrés
$achats = [];
try {
    $sql = "
        SELECT a.*,
               u.nom AS nom_user, u.prenom AS prenom_user
        FROM achats a
        JOIN utilisateurs u ON a.id_responsable = u.id_user
        WHERE a.id_etablissement = ?
          AND a.exercice = ?
          AND a.date_achat LIKE ?
    ";
    $params = [$id_etablissement, $annee_exercice, $filtre_mois . '%'];

    if ($filtre_ref !== '') {
        $sql .= " AND a.reference LIKE ? ";
        $params[] = '%' . $filtre_ref . '%';
    }

    $sql .= " ORDER BY a.date_achat DESC, a.id_achat DESC";
    $st = $db->prepare($sql);
    $st->execute($params);
    $achats = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des achats - <?= APP_NAME ?></title>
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
            max-width: 900px;
            margin: auto;
            position: relative;
        }

        .modal-content {
            background: var(--surface);
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.3s ease;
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
            font-size: 1.4rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin: 0;
        }

        .modal-body {
            padding: 2rem;
            overflow-y: auto;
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

        .modal-body .row {
            display: flex;
            flex-wrap: wrap;
            margin: 0 -0.75rem;
        }

        .modal-body [class*="col-"] {
            padding: 0 0.75rem;
        }

        .modal-body .col-md-3 { flex: 0 0 25%; max-width: 25%; }
        .modal-body .col-md-4 { flex: 0 0 33.333%; max-width: 33.333%; }
        .modal-body .col-md-6 { flex: 0 0 50%; max-width: 50%; }
        .modal-body .col-md-8 { flex: 0 0 66.666%; max-width: 66.666%; }
        .modal-body .col-md-12 { flex: 0 0 100%; max-width: 100%; }

        .modal-body .mb-3 {
            margin-bottom: 1.25rem !important;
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

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px) scale(0.95);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 56px;
                padding: 0.875rem;
            }

            .modal {
                padding: 0;
            }

            .modal-dialog {
                max-width: 100%;
                margin: 0;
            }

            .modal-content {
                border-radius: 0;
                max-height: 100vh;
                height: 100vh;
            }

            .modal-header,
            .modal-footer {
                border-radius: 0;
            }

            .modal-body [class*="col-"] {
                flex: 0 0 100%;
                max-width: 100%;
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

    <div class="page-header">
        <div class="page-title">
            <h1><i class="fas fa-shopping-cart"></i>Gestion des achats</h1>
            <p class="page-subtitle">
                Exercice <?= htmlspecialchars($annee_exercice) ?> ·
                Mois <?= date('F Y', strtotime($filtre_mois . '-01')) ?> ·
                <?= count($achats) ?> ligne(s)
            </p>
        </div>
    </div>

    <div class="card">
        <h3><i class="fas fa-filter"></i>Filtres & actions</h3>
        <div class="filters">
            <div>
                <label class="form-label">Mois</label>
                <input type="month" id="filtreMois" class="form-control" value="<?= htmlspecialchars($filtre_mois) ?>">
            </div>
            <div>
                <label class="form-label">Référence</label>
                <input type="text" id="filtreRef" class="form-control"
                       value="<?= htmlspecialchars($filtre_ref) ?>" placeholder="ACH-2025-001">
            </div>
            <button class="btn btn-primary" onclick="filtrer()">
                <i class="fas fa-search"></i> Filtrer
            </button>
            <button class="btn btn-success" onclick="openModal()">
                <i class="fas fa-plus"></i> Nouvel achat
            </button>
        </div>
    </div>

    <div class="card">
        <h3><i class="fas fa-table"></i>Liste des achats</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Référence</th>
                    <th>Désignation</th>
                    <th>Fournisseur</th>
                    <th>Qté</th>
                    <th>PU</th>
                    <th>Montant</th>
                    <th>Date</th>
                    <th>Responsable</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php
                $total_montant = 0;
                if (empty($achats)): ?>
                    <tr>
                        <td colspan="10" style="text-align:center; padding:2rem; color:#6b7280;">
                            <i class="fas fa-inbox fa-2x" style="display:block;margin-bottom:0.5rem;"></i>
                            Aucun achat trouvé pour ces filtres.
                        </td>
                    </tr>
                <?php else:
                    foreach ($achats as $a):
                        $total_montant += $a['montant']; ?>
                        <tr>
                            <td><strong>#<?= $a['id_achat'] ?></strong></td>
                            <td><?= htmlspecialchars($a['reference']) ?></td>
                            <td><?= htmlspecialchars($a['nom_achat']) ?></td>
                            <td><?= htmlspecialchars($a['fournisseur'] ?? '') ?></td>
                            <td><?= (int)$a['quantite'] ?></td>
                            <td><?= number_format($a['prix_unitaire'], 0, ',', ' ') ?> FCFA</td>
                            <td><?= number_format($a['montant'], 0, ',', ' ') ?> FCFA</td>
                            <td><?= date('d/m/Y', strtotime($a['date_achat'])) ?></td>
                            <td><?= htmlspecialchars(trim(($a['nom_user'] ?? '') . ' ' . ($a['prenom_user'] ?? ''))) ?></td>
                            <td>
                                <form method="post" class="delete-form" onsubmit="return confirm('Supprimer achat \"<?= htmlspecialchars($a['nom_achat']) ?>\" (ID: <?= $a['id_achat'] ?>)?')">
                                    <input type="hidden" name="id_achat" value="<?= (int)$a['id_achat'] ?>">
                                    <button type="submit" name="supprimer_achat" class="btn btn-delete" title="Supprimer">
                                        <i class="fas fa-trash"></i> Suppr
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="6">TOTAL</td>
                        <td><?= number_format($total_montant, 0, ',', ' ') ?> FCFA</td>
                        <td colspan="3"></td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal ajout achat -->
<div class="modal" id="ajoutAchatModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-plus"></i>Nouvel achat</h5>
                <button type="button" class="btn-close btn-close-white" onclick="closeModal()"></button>
            </div>
            <form method="post">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Référence</label>
                            <input type="text" name="reference" class="form-control" required placeholder="ACH-2025-001">
                        </div>
                        <div class="col-md-8 mb-3">
                            <label class="form-label">Désignation *</label>
                            <input type="text" name="nom_achat" class="form-control" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Prix unitaire</label>
                            <div class="input-group">
                                <span class="input-group-text">FCFA</span>
                                <input type="text" name="prix_unitaire" class="form-control montant-input" required placeholder="50 000">
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Quantité</label>
                            <input type="number" name="quantite" class="form-control" min="1" value="1" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Date achat</label>
                            <input type="date" name="date_achat" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Fournisseur</label>
                            <input type="text" name="fournisseur" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Référence facture</label>
                            <input type="text" name="reference_facture" class="form-control">
                        </div>
                        <input type="hidden" name="exercice" value="<?= $annee_exercice ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">
                        <i class="fas fa-times"></i> Annuler
                    </button>
                    <button type="submit" name="ajouter_achat" class="btn btn-primary">
                        <i class="fas fa-save"></i> Enregistrer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?= ASSETS_URL ?>/libs/bootstrap.bundle.min.js"></script>
<script>
    function openModal() {
        document.getElementById('ajoutAchatModal').classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        document.getElementById('ajoutAchatModal').classList.remove('show');
        document.body.style.overflow = 'auto';
    }

    document.getElementById('ajoutAchatModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeModal();
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeModal();
        }
    });

    function filtrer() {
        const mois = document.getElementById('filtreMois').value;
        const ref  = document.getElementById('filtreRef').value;
        const params = new URLSearchParams({ mois, ref });
        window.location = 'achats.php?' + params.toString();
    }

    document.querySelectorAll('.montant-input').forEach(inp => {
        inp.addEventListener('input', function () {
            let v = this.value.replace(/[^\d]/g, '');
            if (v === '') {
                this.value = '';
                return;
            }
            this.value = parseInt(v, 10).toLocaleString('fr-FR');
        });
    });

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
