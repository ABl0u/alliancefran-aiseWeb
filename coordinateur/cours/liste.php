<?php
/**
 * direction/depenses/cours.php - Gestion complète des cours (Ajout/Modification/Suppression)
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Coordinateur') {
    header('Location: ../auth/login.php');
    exit;
}

$db               = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_responsable   = SessionManager::getUserId();
$annee_exercice   = date('Y');

// Années à afficher : année actuelle + 2 ans à venir
$annees_affiches = [date('Y'), (int)date('Y')+1, (int)date('Y')+2];

// Génération auto référence cours (COU-2025-001)
function generer_reference_cours($db, $id_etablissement, $exercice) {
    $stmt = $db->prepare("
        SELECT COUNT(*) as total 
        FROM cours 
        WHERE id_etablissement = ? AND exercice = ? AND reference LIKE 'COU-" . $exercice . "-%'
    ");
    $stmt->execute([$id_etablissement, $exercice]);
    $count = $stmt->fetch(PDO::FETCH_ASSOC)['total'] + 1;
    return 'COU-' . $exercice . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);
}

// Récupérer sessions pour dropdown
$sessions_list = [];
try {
    $stmt = $db->prepare("
        SELECT id_session, reference, titre, periode 
        FROM sessions 
        WHERE id_etablissement = ? AND exercice IN (" . implode(',', array_fill(0, count($annees_affiches), '?')) . ")
        ORDER BY reference DESC
    ");
    $stmt->execute(array_merge([$id_etablissement], $annees_affiches));
    $sessions_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Filtres
$filtre_ref = $_GET['ref'] ?? '';

// SUPPRESSION COURS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_cours'])) {
    try {
        $id_cours = (int)$_POST['id_cours'];
        $stmt = $db->prepare("SELECT reference, titre FROM cours WHERE id_cours = ? AND id_etablissement = ?");
        $stmt->execute([$id_cours, $id_etablissement]);
        $cours = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($cours) {
            $stmt = $db->prepare("DELETE FROM cours WHERE id_cours = ? AND id_etablissement = ?");
            $stmt->execute([$id_cours, $id_etablissement]);
            $stmt = $db->prepare("DELETE FROM journal_direction WHERE source = 'Cours' AND reference_id = ? AND id_etablissement = ?");
            $stmt->execute([$id_cours, $id_etablissement]);
            $_SESSION['flash']['success'][] = 'Cours supprimé avec succès.';
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?ref=' . urlencode($filtre_ref));
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur suppression : ' . $e->getMessage();
    }
}

// AJOUT COURS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter_cours'])) {
    try {
        $titre             = trim($_POST['titre'] ?? '');
        $reference_session = $_POST['reference_session'] ?? '';
        $duree             = (float)($_POST['duree'] ?? 0);
        $exercice          = (int)($_POST['exercice'] ?? date('Y'));
        $statut            = $_POST['statut'] ?? 'Planifié';
        $reference         = generer_reference_cours($db, $id_etablissement, $exercice);

        $stmt = $db->prepare("
            INSERT INTO cours (
                reference, titre, id_etablissement, reference_session, duree, 
                exercice, id_responsable, statut, date_saisie
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $reference, $titre, $id_etablissement, $reference_session, 
            $duree, $exercice, $id_responsable, $statut
        ]);
        $id_cours = $db->lastInsertId();
        
        $commentaire = "Cours: {$titre} (REF: {$reference}, Session: {$reference_session}, Durée: {$duree}h)";
        journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Cours', $id_cours, 'Info', 0, $titre, $commentaire);

        $_SESSION['flash']['success'][] = 'Cours "' . htmlspecialchars($titre) . '" enregistré.';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur enregistrement : ' . $e->getMessage();
    }
}

// MODIFICATION COURS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['modifier_cours'])) {
    try {
        $id_cours          = (int)$_POST['id_cours'];
        $titre             = trim($_POST['titre'] ?? '');
        $reference_session = $_POST['reference_session'] ?? '';
        $duree             = (float)($_POST['duree'] ?? 0);
        $exercice          = (int)($_POST['exercice'] ?? date('Y'));
        $statut            = $_POST['statut'] ?? 'Planifié';

        $stmt = $db->prepare("SELECT reference, titre FROM cours WHERE id_cours = ? AND id_etablissement = ?");
        $stmt->execute([$id_cours, $id_etablissement]);
        $ancien = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $stmt = $db->prepare("
            UPDATE cours SET 
                titre = ?, reference_session = ?, duree = ?, exercice = ?, statut = ?, date_modification = NOW()
            WHERE id_cours = ? AND id_etablissement = ?
        ");
        $stmt->execute([$titre, $reference_session, $duree, $exercice, $statut, $id_cours, $id_etablissement]);
        
        $commentaire = "MODIF Cours: {$titre} (REF: {$ancien['reference']}, Session: {$reference_session}, Durée: {$duree}h)";
        journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Cours', $id_cours, 'Modif', 0, $titre, $commentaire);

        $_SESSION['flash']['success'][] = 'Cours modifié avec succès.';
        header('Location: ' . $_SERVER['PHP_SELF'] . '?ref=' . urlencode($filtre_ref));
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['danger'][] = 'Erreur modification : ' . $e->getMessage();
    }
}

// Charger cours pour modification
$cours_a_modifier = null;
if (isset($_GET['edit'])) {
    $id_cours = (int)$_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM cours WHERE id_cours = ? AND id_etablissement = ?");
    $stmt->execute([$id_cours, $id_etablissement]);
    $cours_a_modifier = $stmt->fetch(PDO::FETCH_ASSOC);
}

// TOUTES les cours des années actuelles + futures
$cours = [];
try {
    $sql = "
        SELECT c.*,
               s.titre as session_titre,
               u.nom AS nom_user, u.prenom AS prenom_user
        FROM cours c
        LEFT JOIN sessions s ON c.reference_session = s.reference AND s.id_etablissement = c.id_etablissement
        LEFT JOIN utilisateurs u ON c.id_responsable = u.id_user
        WHERE c.id_etablissement = ? AND c.exercice IN (" . implode(',', array_fill(0, count($annees_affiches), '?')) . ")
    ";
    $params = array_merge([$id_etablissement], $annees_affiches);

    if ($filtre_ref !== '') {
        $sql .= " AND c.reference LIKE ? ";
        $params[] = '%' . $filtre_ref . '%';
    }

    $sql .= " ORDER BY c.exercice DESC, c.date_saisie DESC, c.id_cours DESC";
    $st = $db->prepare($sql);
    $st->execute($params);
    $cours = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Flash messages
function show_flash_messages() {
    if (empty($_SESSION['flash'])) return;
    foreach ($_SESSION['flash'] as $type => $messages) {
        foreach ((array)$messages as $msg) {
            $cls = $type === 'success' ? 'alert-success' : ($type === 'danger' ? 'alert-danger' : ($type === 'warning' ? 'alert-warning' : 'alert-info'));
            echo "<div class=\"alert $cls alert-dismissible fade show\" role=\"alert\">"
               . htmlspecialchars($msg)
               . "<button type=\"button\" class=\"btn-close\" data-bs-dismiss=\"alert\"></button>"
               . "</div>";
        }
    }
    unset($_SESSION['flash']);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des cours - <?= APP_NAME ?></title>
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
            --info: #0ea5e9;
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

        .filters > div { min-width: 160px; flex: 1; }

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

        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(99, 102, 241, 0.35); }

        .btn-success {
            background: linear-gradient(135deg, var(--success), #16a34a);
            color: #fff;
            box-shadow: 0 2px 8px rgba(5, 150, 105, 0.25);
        }

        .btn-success:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(5, 150, 105, 0.35); }

        .btn-info {
            background: linear-gradient(135deg, var(--info), #0284c7);
            color: #fff;
            box-shadow: 0 2px 8px rgba(14, 165, 233, 0.25);
        }

        .btn-info:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(14, 165, 233, 0.35); }

        .btn-secondary { background: var(--text-secondary); color: #fff; }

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

        .table-responsive { overflow-x: auto; border-radius: 8px; margin-top: 1rem; }
        .table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 0.875rem; }

        .table thead { background: linear-gradient(135deg, #f8fafc, #f1f5f9); }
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

        .table tbody tr:hover { background: #f8fafc; }
        .table tbody tr:nth-child(even) { background: #fafbfc; }

        .badge { 
            padding: 0.25em 0.5em; 
            border-radius: 6px; 
            font-size: 0.75rem; 
            font-weight: 600; 
        }

        .badge-planifie { background: #dbeafe; color: #1e40af; }
        .badge-en-cours { background: #fef3c7; color: #d97706; }
        .badge-termine { background: #d1fae5; color: #059669; }
        .badge-annule { background: #fee2e2; color: #dc2626; }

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
            left: 0; top: 0;
            width: 100%; height: 100%;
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

        .modal-dialog { width: 100%; max-width: 900px; margin: auto; position: relative; }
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

        .modal-body { padding: 2rem; overflow-y: auto; flex: 1; }
        .modal-footer {
            padding: 1.5rem 2rem;
            border-top: 1px solid var(--border-color);
            background: #f8fafc;
            border-radius: 0 0 16px 16px;
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
        }

        .modal-body .row { display: flex; flex-wrap: wrap; margin: 0 -0.75rem; }
        .modal-body [class*="col-"] { padding: 0 0.75rem; }
        .modal-body .col-md-6 { flex: 0 0 50%; max-width: 50%; }
        .modal-body .col-md-12 { flex: 0 0 100%; max-width: 100%; }
        .modal-body .mb-3 { margin-bottom: 1.25rem !important; }

        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(30px) scale(0.95); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; margin-top: 56px; padding: 0.875rem; }
            .modal { padding: 0; }
            .modal-dialog { max-width: 100%; margin: 0; }
            .modal-content { border-radius: 0; max-height: 100vh; height: 100vh; }
            .modal-header, .modal-footer { border-radius: 0; }
            .modal-body [class*="col-"] { flex: 0 0 100%; max-width: 100%; }
            .filters { flex-direction: column; }
            .filters > div { width: 100%; }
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
            <h1><i class="fas fa-chalkboard-teacher"></i>Gestion des cours</h1>
            <p class="page-subtitle">
                Années <?= implode(', ', array_map('htmlspecialchars', $annees_affiches)) ?> · 
                <?= $filtre_ref ? 'Filtre: ' . htmlspecialchars($filtre_ref) : 'Tous les cours' ?> · 
                <?= count($cours) ?> cours
            </p>
        </div>
    </div>

    <div class="card">
        <h3><i class="fas fa-filter"></i>Filtres & actions</h3>
        <div class="filters">
            <div>
                <label class="form-label">Référence</label>
                <input type="text" id="filtreRef" class="form-control"
                       value="<?= htmlspecialchars($filtre_ref) ?>" placeholder="COU-2025-001">
            </div>
            <button class="btn btn-primary" onclick="filtrer()">
                <i class="fas fa-search"></i> Filtrer
            </button>
            <?php if (!$cours_a_modifier): ?>
            <button class="btn btn-success" onclick="openModal('add')">
                <i class="fas fa-plus"></i> Nouveau cours
            </button>
            <?php endif; ?>
            <?php if ($cours_a_modifier): ?>
            <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Retour liste
            </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$cours_a_modifier): ?>
    <div class="card">
        <h3><i class="fas fa-table"></i>Liste des cours</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Référence</th>
                    <th>Titre</th>
                    <th>Session</th>
                    <th>Durée (h)</th>
                    <th>Exercice</th>
                    <th>Statut</th>
                    <th>Date saisie</th>
                    <th>Responsable</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($cours)): ?>
                    <tr>
                        <td colspan="10" style="text-align:center; padding:2rem; color:#6b7280;">
                            <i class="fas fa-chalkboard fa-2x" style="display:block;margin-bottom:0.5rem;"></i>
                            Aucun cours trouvé.
                        </td>
                    </tr>
                <?php else: foreach ($cours as $c): ?>
                    <tr>
                        <td><strong>#<?= $c['id_cours'] ?></strong></td>
                        <td><?= htmlspecialchars($c['reference']) ?></td>
                        <td><?= htmlspecialchars($c['titre']) ?></td>
                        <td style="font-size: 0.8rem; max-width: 150px;">
                            <?= $c['reference_session'] ? htmlspecialchars($c['reference_session']) . '<br><small>' . htmlspecialchars($c['session_titre'] ?? '') . '</small>' : '-' ?>
                        </td>
                        <td><strong><?= number_format($c['duree'], 1) ?>h</strong></td>
                        <td><span class="badge bg-primary"><?= $c['exercice'] ?></span></td>
                        <td>
                            <?php 
                            $statut_class = [
                                'Planifié' => 'badge-planifie',
                                'En cours' => 'badge-en-cours', 
                                'Terminé' => 'badge-termine',
                                'Annulé' => 'badge-annule'
                            ][$c['statut'] ?? 'Planifié'] ?? 'badge bg-secondary';
                            ?>
                            <span class="<?= $statut_class ?>"><?= htmlspecialchars($c['statut']) ?></span>
                        </td>
                        <td><?= date('d/m/Y H:i', strtotime($c['date_saisie'])) ?></td>
                        <td><?= htmlspecialchars(trim(($c['nom_user'] ?? '') . ' ' . ($c['prenom_user'] ?? ''))) ?></td>
                        <td>
                            <a href="?edit=<?= $c['id_cours'] ?>" class="btn btn-info" style="padding:0.375rem 0.625rem;font-size:0.75rem;" title="Modifier">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form method="post" class="delete-form" onsubmit="return confirm('Supprimer \"<?= htmlspecialchars($c['titre']) ?>\"?')" style="display:inline;">
                                <input type="hidden" name="id_cours" value="<?= (int)$c['id_cours'] ?>">
                                <button type="submit" name="supprimer_cours" class="btn btn-delete" title="Supprimer">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Modal Ajout -->
    <?php if (!$cours_a_modifier): ?>
    <div class="modal" id="coursModal">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-chalkboard-teacher"></i>Nouveau cours</h5>
                    <button type="button" class="btn-close btn-close-white" onclick="closeModal()"></button>
                </div>
                <form method="post">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label class="form-label">Titre du cours *</label>
                                <input type="text" name="titre" class="form-control" required 
                                       placeholder="Ex: Grammaire française niveau A1">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Session *</label>
                                <select name="reference_session" class="form-control" required>
                                    <option value="">-- --- --</option>
                                    <?php foreach($sessions_list as $s): ?>
                                    <option value="<?= htmlspecialchars($s['reference']) ?>">
                                        <?= htmlspecialchars($s['reference']) ?> - <?= htmlspecialchars($s['periode']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Durée (heures) *</label>
                                <input type="number" name="duree" class="form-control" required 
                                       min="0.5" max="100" step="0.5" value="20">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Exercice *</label>
                                <select name="exercice" class="form-control" required>
                                    <?php foreach($annees_affiches as $y): ?>
                                    <option value="<?= $y ?>"><?= $y ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Statut *</label>
                                <select name="statut" class="form-control" required>
                                    <option value="Planifié">Planifié</option>
                                    <option value="En cours">En cours</option>
                                    <option value="Terminé">Terminé</option>
                                    <option value="Annulé">Annulé</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Référence (auto)</label>
                                <input type="text" class="form-control" value="<?= generer_reference_cours($db, $id_etablissement, date('Y')) ?>" readonly>
                                <small class="text-muted">Générée automatiquement</small>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">
                            <i class="fas fa-times"></i> Annuler
                        </button>
                        <button type="submit" name="ajouter_cours" class="btn btn-primary">
                            <i class="fas fa-save"></i> Enregistrer cours
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php else: ?>
    <!-- Formulaire Modification -->
    <div class="card">
        <h3><i class="fas fa-edit"></i>Modifier cours #<?= $cours_a_modifier['id_cours'] ?></h3>
        <form method="post">
            <div class="row">
                <div class="col-md-12 mb-3">
                    <label class="form-label">Référence</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($cours_a_modifier['reference']) ?>" readonly>
                </div>
                <div class="col-md-12 mb-3">
                    <label class="form-label">Titre du cours *</label>
                    <input type="text" name="titre" class="form-control" required 
                           value="<?= htmlspecialchars($cours_a_modifier['titre']) ?>">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Période</label>
                    <select name="reference_session" class="form-control">
                        <option value="">-- -- --</option>
                        <?php foreach($sessions_list as $s): ?>
                        <option value="<?= htmlspecialchars($s['reference']) ?>" 
                                <?= $s['reference'] === $cours_a_modifier['reference_session'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($s['reference']) ?> - <?= htmlspecialchars($s['periode']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Durée (heures) *</label>
                    <input type="number" name="duree" class="form-control" required 
                           min="0.5" max="100" step="0.5" value="<?= $cours_a_modifier['duree'] ?>">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Exercice *</label>
                    <select name="exercice" class="form-control" required>
                        <?php foreach($annees_affiches as $y): ?>
                        <option value="<?= $y ?>" <?= $y == $cours_a_modifier['exercice'] ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Statut *</label>
                    <select name="statut" class="form-control" required>
                        <option value="Planifié" <?= $cours_a_modifier['statut'] === 'Planifié' ? 'selected' : '' ?>>Planifié</option>
                        <option value="En cours" <?= $cours_a_modifier['statut'] === 'En cours' ? 'selected' : '' ?>>En cours</option>
                        <option value="Terminé" <?= $cours_a_modifier['statut'] === 'Terminé' ? 'selected' : '' ?>>Terminé</option>
                        <option value="Annulé" <?= $cours_a_modifier['statut'] === 'Annulé' ? 'selected' : '' ?>>Annulé</option>
                    </select>
                </div>
            </div>
            <div style="display:flex; gap:1rem; justify-content:flex-end;">
                <a href="<?= $_SERVER['PHP_SELF'] . '?ref=' . urlencode($filtre_ref) ?>" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Annuler
                </a>
                <input type="hidden" name="id_cours" value="<?= $cours_a_modifier['id_cours'] ?>">
                <button type="submit" name="modifier_cours" class="btn btn-primary">
                    <i class="fas fa-save"></i> Modifier cours
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>

<script src="<?= ASSETS_URL ?>/libs/bootstrap.bundle.min.js"></script>
<script>
    <?php if (!$cours_a_modifier): ?>
    function openModal() {
        document.getElementById('coursModal').classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        document.getElementById('coursModal').classList.remove('show');
        document.body.style.overflow = 'auto';
    }

    document.getElementById('coursModal').addEventListener('click', function(e) {
        if (e.target === this) closeModal();
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeModal();
    });

    function filtrer() {
        const ref = document.getElementById('filtreRef').value;
        window.location = '?ref=' + encodeURIComponent(ref);
    }
    <?php endif; ?>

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

