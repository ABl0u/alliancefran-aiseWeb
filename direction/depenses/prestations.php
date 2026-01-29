<?php
/**
 * direction/depenses/prestations.php - Gestion des prestations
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
$filtre_mois     = $_GET['mois']     ?? date('Y-m');
$filtre_prestat  = $_GET['prestat']  ?? '';
$filtre_facture  = $_GET['facture']  ?? '';

// ✅ SUPPRESSION PRESTATION (SUPPRIME DIRECT - reference_id = id_prestation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_prestation'])) {
    try {
        $id_prestation = (int)$_POST['id_prestation'];
        
        // Récupérer infos avant suppression
        $stmt = $db->prepare("SELECT reference, nom_prestataire, prestation, montant FROM prestations WHERE id_prestation = ? AND id_etablissement = ?");
        $stmt->execute([$id_prestation, $id_etablissement]);
        $prestation = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($prestation) {
            // 1. Supprimer la prestation
            $stmt = $db->prepare("DELETE FROM prestations WHERE id_prestation = ? AND id_etablissement = ?");
            $stmt->execute([$id_prestation, $id_etablissement]);
            
            // 2. Supprimer journal avec reference_id = id_prestation (NUMÉRIQUE)
            $stmt = $db->prepare("DELETE FROM journal_direction WHERE source = 'Prestation' AND reference_id = ? AND id_etablissement = ?");
            $stmt->execute([$id_prestation, $id_etablissement]);
            
            $_SESSION['flash']['success'][] = 'Prestation supprimée avec succès.';
        } else {
            $_SESSION['flash']['danger'][] = 'Prestation non trouvée.';
        }
        header('Location: prestations.php?mois=' . $filtre_mois . '&prestat=' . urlencode($filtre_prestat) . '&facture=' . urlencode($filtre_facture));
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

// Ajout d'une prestation ✅ reference_id = id_prestation (NUMÉRIQUE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter_prestation'])) {
    try {
        $reference       = trim($_POST['reference'] ?? '');
        $nom_prestataire = trim($_POST['nom_prestataire'] ?? '');
        $prestation      = trim($_POST['prestation'] ?? '');
        $date_prestation = $_POST['date_prestation'] ?? date('Y-m-d');
        $motif           = trim($_POST['motif'] ?? '');
        $montant         = (float)str_replace([' ', ','], ['', '.'], $_POST['montant'] ?? 0);
        $ref_facture     = trim($_POST['ref_facture'] ?? '');
        $date_paiement   = !empty($_POST['date_paiement']) ? $_POST['date_paiement'] : null;
        $exercice        = (int)($_POST['exercice'] ?? $annee_exercice);

        $stmt = $db->prepare("
            INSERT INTO prestations (
                reference, nom_prestataire, prestation, date_prestation,
                motif, montant, ref_facture, date_paiement,
                id_responsable, id_etablissement, exercice
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $reference, $nom_prestataire, $prestation, $date_prestation,
            $motif, $montant, $ref_facture, $date_paiement,
            $id_responsable, $id_etablissement, $exercice
        ]);

        // ✅ RÉCUPERER ID AUTO-INCRÉMENTÉ
        $id_prestation = $db->lastInsertId();
        
        // ✅ JOURNAL avec reference_id = id_prestation (NUMÉRIQUE)
        $commentaire_journal = "Prestation: {$prestation} (Prestataire: {$nom_prestataire}, REF: {$reference})";
        journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Prestation', $id_prestation, 'Sortie', $montant, $nom_prestataire, $commentaire_journal);

        $_SESSION['flash']['success'][] = 'Prestation enregistrée avec succès.';
        header('Location: prestations.php?mois=' . date('Y-m', strtotime($date_prestation)));
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur lors de l\'enregistrement : ' . $e->getMessage();
    }
}

// Prestations filtrées
$prestations = [];
try {
    $sql = "
        SELECT p.*,
               u.nom AS nom_user, u.prenom AS prenom_user
        FROM prestations p
        JOIN utilisateurs u ON p.id_responsable = u.id_user
        WHERE p.id_etablissement = ?
          AND p.exercice = ?
          AND p.date_prestation LIKE ?
    ";
    $params = [$id_etablissement, $annee_exercice, $filtre_mois . '%'];

    if ($filtre_prestat !== '') {
        $sql .= " AND p.nom_prestataire LIKE ? ";
        $params[] = '%' . $filtre_prestat . '%';
    }
    if ($filtre_facture !== '') {
        $sql .= " AND p.ref_facture LIKE ? ";
        $params[] = '%' . $filtre_facture . '%';
    }

    $sql .= " ORDER BY p.date_prestation DESC, p.id_prestation DESC";
    $st = $db->prepare($sql);
    $st->execute($params);
    $prestations = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des prestations - <?= APP_NAME ?></title>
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
            <h1><i class="fas fa-handshake"></i>Gestion des prestations</h1>
            <p class="page-subtitle">
                Exercice <?= htmlspecialchars($annee_exercice) ?> ·
                Mois <?= date('F Y', strtotime($filtre_mois . '-01')) ?> ·
                <?= count($prestations) ?> ligne(s)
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
                <label class="form-label">Prestataire</label>
                <input type="text" id="filtrePrestat" class="form-control"
                       value="<?= htmlspecialchars($filtre_prestat) ?>" placeholder="Nom du prestataire">
            </div>
            <div>
                <label class="form-label">Réf. facture</label>
                <input type="text" id="filtreFacture" class="form-control"
                       value="<?= htmlspecialchars($filtre_facture) ?>" placeholder="FAC-2025-001">
            </div>
            <button class="btn btn-primary" onclick="filtrer()">
                <i class="fas fa-search"></i> Filtrer
            </button>
            <button class="btn btn-success" onclick="openModal()">
                <i class="fas fa-plus"></i> Nouvelle prestation
            </button>
        </div>
    </div>

    <div class="card">
        <h3><i class="fas fa-table"></i>Liste des prestations</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Référence</th>
                    <th>Prestataire</th>
                    <th>Prestation</th>
                    <th>Montant</th>
                    <th>Date prestation</th>
                    <th>Réf. facture</th>
                    <th>Date paiement</th>
                    <th>Responsable</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php
                $total_montant = 0;
                if (empty($prestations)): ?>
                    <tr>
                        <td colspan="10" style="text-align:center; padding:2rem; color:#6b7280;">
                            <i class="fas fa-inbox fa-2x" style="display:block;margin-bottom:0.5rem;"></i>
                            Aucune prestation trouvée pour ces filtres.
                        </td>
                    </tr>
                <?php else:
                    foreach ($prestations as $p):
                        $total_montant += $p['montant']; ?>
                        <tr>
                            <td><strong>#<?= $p['id_prestation'] ?></strong></td>
                            <td><?= htmlspecialchars($p['reference']) ?></td>
                            <td><?= htmlspecialchars($p['nom_prestataire']) ?></td>
                            <td>
                                <?= nl2br(htmlspecialchars($p['prestation'])) ?>
                                <?php if (!empty($p['motif'])): ?>
                                    <br><small style="color:var(--text-muted);">
                                        Motif : <?= htmlspecialchars($p['motif']) ?>
                                    </small>
                                <?php endif; ?>
                            </td>
                            <td><?= number_format($p['montant'], 0, ',', ' ') ?> FCFA</td>
                            <td><?= date('d/m/Y', strtotime($p['date_prestation'])) ?></td>
                            <td><?= htmlspecialchars($p['ref_facture'] ?? '') ?></td>
                            <td>
                                <?= $p['date_paiement']
                                    ? date('d/m/Y', strtotime($p['date_paiement']))
                                    : '<span style="color:#dc2626;font-weight:600;">Non payé</span>' ?>
                            </td>
                            <td><?= htmlspecialchars(trim(($p['nom_user'] ?? '') . ' ' . ($p['prenom_user'] ?? ''))) ?></td>
                            <td>
                                <!-- ✅ BOUTON DELETE -->
                                <form method="post" class="delete-form" onsubmit="return confirm('Supprimer prestation \"<?= htmlspecialchars($p['nom_prestataire']) ?>\" (ID: <?= $p['id_prestation'] ?>)?')">
                                    <input type="hidden" name="id_prestation" value="<?= (int)$p['id_prestation'] ?>">
                                    <button type="submit" name="supprimer_prestation" class="btn btn-delete" title="Supprimer">
                                        <i class="fas fa-trash"></i> Suppr
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="4">TOTAL</td>
                        <td><?= number_format($total_montant, 0, ',', ' ') ?> FCFA</td>
                        <td colspan="5"></td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal ajout prestation -->
<div class="modal" id="ajoutPrestationModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-plus"></i>Nouvelle prestation</h5>
                <button type="button" class="btn-close btn-close-white" onclick="closeModal()"></button>
            </div>
            <form method="post">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Référence</label>
                            <input type="text" name="reference" class="form-control" required placeholder="PREST-2025-001">
                        </div>
                        <div class="col-md-8 mb-3">
                            <label class="form-label">Prestataire *</label>
                            <input type="text" name="nom_prestataire" class="form-control" required>
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Description de la prestation *</label>
                            <textarea name="prestation" class="form-control" rows="3" required></textarea>
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Motif / Détails</label>
                            <textarea name="motif" class="form-control" rows="2" placeholder="Optionnel"></textarea>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Montant</label>
                            <div class="input-group">
                                <span class="input-group-text">FCFA</span>
                                <input type="text" name="montant" class="form-control montant-input" required placeholder="150 000">
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Date prestation</label>
                            <input type="date" name="date_prestation" class="form-control"
                                   value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Date paiement</label>
                            <input type="date" name="date_paiement" class="form-control">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Réf. facture</label>
                            <input type="text" name="ref_facture" class="form-control" placeholder="FAC-2025-001">
                        </div>
                        <input type="hidden" name="exercice" value="<?= $annee_exercice ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">
                        <i class="fas fa-times"></i> Annuler
                    </button>
                    <button type="submit" name="ajouter_prestation" class="btn btn-primary">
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
        document.getElementById('ajoutPrestationModal').classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        document.getElementById('ajoutPrestationModal').classList.remove('show');
        document.body.style.overflow = 'auto';
    }

    document.getElementById('ajoutPrestationModal').addEventListener('click', function(e) {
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
        const mois    = document.getElementById('filtreMois').value;
        const prestat = document.getElementById('filtrePrestat').value;
        const facture = document.getElementById('filtreFacture').value;
        const params  = new URLSearchParams({ mois, prestat, facture });
        window.location = 'prestations.php?' + params.toString();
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
