<?php
/**
 * direction/professeurs.php - Gestion complète des professeurs (Version optimisée)
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Coordinateur') {
    header('Location: ../auth/login.php');
    exit;
}

$db               = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_responsable   = SessionManager::getUserId();

// ✅ CSRF Protection
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}



// Génération référence professeur (protégée race-condition)
function generer_reference_professeur($db, $id_etablissement) {
    $exercice = date('Y');
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) as total 
            FROM professeurs 
            WHERE id_etablissement = ? AND YEAR(date_creation) = ? AND reference LIKE 'PROF-" . $exercice . "-%'
            FOR UPDATE
        ");
        $stmt->execute([$id_etablissement, $exercice]);
        $count = $stmt->fetch(PDO::FETCH_ASSOC)['total'] + 1;
        $reference = 'PROF-' . $exercice . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);
        $db->commit();
        return $reference;
    } catch (Throwable $e) {
        $db->rollBack();
        error_log("Erreur génération référence professeur: " . $e->getMessage());
        return 'PROF-' . $exercice . '-ERR';
    }
}

// Vérification CSRF
function verify_csrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Filtres et pagination
$filtre_search = filter_input(INPUT_GET, 'search', FILTER_SANITIZE_STRING) ?? '';
$filtre_statut = filter_input(INPUT_GET, 'statut', FILTER_SANITIZE_STRING) ?? '';
$page = max(1, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?? 1);
$per_page = 25;
$offset = ($page - 1) * $per_page;

// SUPPRESSION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer']) && verify_csrf($_POST['csrf_token'] ?? '')) {
    try {
        $id_professeur = (int)$_POST['id_professeur'];
        $stmt = $db->prepare("SELECT nom, prenom FROM professeurs WHERE id_professeur = ? AND id_etablissement = ?");
        $stmt->execute([$id_professeur, $id_etablissement]);
        $prof = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($prof) {
            $db->beginTransaction();
            $stmt = $db->prepare("DELETE FROM professeurs WHERE id_professeur = ? AND id_etablissement = ?");
            $stmt->execute([$id_professeur, $id_etablissement]);
            journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Professeurs', $id_professeur, 'Suppression', 0, $prof['nom'], "Suppression professeur: {$prof['nom']} {$prof['prenom']}");
            $db->commit();
            $_SESSION['flash']['success'][] = 'Professeur "' . htmlspecialchars($prof['nom'] . ' ' . $prof['prenom']) . '" supprimé.';
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?search=' . urlencode($filtre_search) . '&statut=' . urlencode($filtre_statut) . '&page=' . $page);
        exit;
    } catch (Throwable $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = 'Erreur suppression : ' . $e->getMessage();
    }
}

// AJOUT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter']) && verify_csrf($_POST['csrf_token'] ?? '')) {
    $nom = trim(filter_input(INPUT_POST, 'nom', FILTER_SANITIZE_STRING) ?? '');
    $prenom = trim(filter_input(INPUT_POST, 'prenom', FILTER_SANITIZE_STRING) ?? '');
    $categorie = filter_input(INPUT_POST, 'categorie', FILTER_SANITIZE_STRING) ?? '';
    $niveau = trim(filter_input(INPUT_POST, 'niveau', FILTER_SANITIZE_STRING) ?? '');
    $contact = trim(filter_input(INPUT_POST, 'contact', FILTER_SANITIZE_STRING) ?? '');
    $mail = filter_input(INPUT_POST, 'mail', FILTER_VALIDATE_EMAIL) ? trim($_POST['mail']) : '';
    $statut = filter_input(INPUT_POST, 'statut', FILTER_SANITIZE_STRING) ?? 'actif';

    $valid_categories = ['Vacataire', 'Permanent', 'Formateur', 'Consultant'];
    if (strlen($nom) >= 2 && strlen($prenom) >= 2 && in_array($categorie, $valid_categories)) {
        try {
            $db->beginTransaction();
            $reference = generer_reference_professeur($db, $id_etablissement);
            
            $stmt = $db->prepare("
                INSERT INTO professeurs (reference, nom, prenom, categorie, niveau, contact, email, statut, date_creation, id_etablissement, id_user)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)
            ");
            $stmt->execute([$reference, $nom, $prenom, $categorie, $niveau, $contact, $mail, $statut, $id_etablissement, $id_responsable]);
            
            $id_professeur = $db->lastInsertId();
            journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Professeurs', $id_professeur, 'Ajout', 0, $nom, "Nouveau professeur: $nom $prenom");
            $db->commit();
            
            $_SESSION['flash']['success'][] = 'Professeur "' . htmlspecialchars($nom . ' ' . $prenom) . '" ajouté.';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        } catch (Throwable $e) {
            $db->rollBack();
            $_SESSION['flash']['danger'][] = 'Erreur ajout : ' . $e->getMessage();
        }
    } else {
        $_SESSION['flash']['danger'][] = 'Données invalides (nom/prénom/catégorie requis).';
    }
}

// MODIFICATION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['modifier']) && verify_csrf($_POST['csrf_token'] ?? '')) {
    $id_professeur = (int)$_POST['id_professeur'];
    $nom = trim(filter_input(INPUT_POST, 'nom', FILTER_SANITIZE_STRING) ?? '');
    $prenom = trim(filter_input(INPUT_POST, 'prenom', FILTER_SANITIZE_STRING) ?? '');
    $categorie = filter_input(INPUT_POST, 'categorie', FILTER_SANITIZE_STRING) ?? '';
    $niveau = trim(filter_input(INPUT_POST, 'niveau', FILTER_SANITIZE_STRING) ?? '');
    $contact = trim(filter_input(INPUT_POST, 'contact', FILTER_SANITIZE_STRING) ?? '');
    $mail = filter_input(INPUT_POST, 'mail', FILTER_VALIDATE_EMAIL) ? trim($_POST['mail']) : '';
    $statut = filter_input(INPUT_POST, 'statut', FILTER_SANITIZE_STRING) ?? 'actif';

    $valid_categories = ['Vacataire', 'Permanent', 'Formateur', 'Consultant'];
    if (strlen($nom) >= 2 && strlen($prenom) >= 2 && in_array($categorie, $valid_categories)) {
        try {
            $stmt = $db->prepare("SELECT nom, prenom FROM professeurs WHERE id_professeur = ? AND id_etablissement = ?");
            $stmt->execute([$id_professeur, $id_etablissement]);
            $ancien = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $db->beginTransaction();
            $stmt = $db->prepare("
                UPDATE professeurs SET nom=?, prenom=?, categorie=?, niveau=?, contact=?, email=?, statut=?, date_modification=NOW()
                WHERE id_professeur=? AND id_etablissement=?
            ");
            $stmt->execute([$nom, $prenom, $categorie, $niveau, $contact, $mail, $statut, $id_professeur, $id_etablissement]);
            
            journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Professeurs', $id_professeur, 'Modif', 0, $nom, "MODIF: $nom $prenom");
            $db->commit();
            
            $_SESSION['flash']['success'][] = 'Professeur modifié avec succès.';
            header('Location: ' . $_SERVER['PHP_SELF'] . '?search=' . urlencode($filtre_search) . '&statut=' . urlencode($filtre_statut) . '&page=' . $page);
            exit;
        } catch (Throwable $e) {
            $db->rollBack();
            $_SESSION['flash']['danger'][] = 'Erreur modification : ' . $e->getMessage();
        }
    }
}

// COMPTE TOTAL (pagination)
$total_sql = "SELECT COUNT(*) as total FROM professeurs WHERE id_etablissement = ?";
$total_params = [$id_etablissement];
if ($filtre_search) {
    $total_sql .= " AND (nom LIKE ? OR prenom LIKE ? OR reference LIKE ?)";
    $total_params[] = '%' . $filtre_search . '%';
    $total_params[] = '%' . $filtre_search . '%';
    $total_params[] = '%' . $filtre_search . '%';
}
if ($filtre_statut) {
    $total_sql .= " AND statut = ?";
    $total_params[] = $filtre_statut;
}
$total_stmt = $db->prepare($total_sql);
$total_stmt->execute($total_params);
$total_professeurs = $total_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_professeurs / $per_page);

// LISTE PROFESSEURS (pagination)
$sql = "SELECT p.*, u.nom as nom_user, u.prenom as prenom_user FROM professeurs p LEFT JOIN utilisateurs u ON p.id_user = u.id_user WHERE p.id_etablissement = ?";
$params = [$id_etablissement];

if ($filtre_search) {
    $sql .= " AND (p.nom LIKE ? OR p.prenom LIKE ? OR p.reference LIKE ?)";
    $params[] = '%' . $filtre_search . '%';
    $params[] = '%' . $filtre_search . '%';
    $params[] = '%' . $filtre_search . '%';
}
if ($filtre_statut) {
    $sql .= " AND p.statut = ?";
    $params[] = $filtre_statut;
}

$sql .= " ORDER BY p.date_creation DESC LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;

$stmt = $db->prepare($sql);
$stmt->execute($params);
$professeurs = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
    <title>Gestion des professeurs - <?= APP_NAME ?></title>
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

        /* Badges spécifiques professeurs */
        .badge-actif { background: #d1fae5; color: #059669; }
        .badge-inactif { background: #fee2e2; color: #dc2626; }
        .badge-categorie { 
            background: #e2e8f0; 
            color: var(--text-primary); 
            font-size: 0.7rem;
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

        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 2rem;
        }
        .page-link {
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--border-color);
            background: var(--surface);
            color: var(--text-primary);
            text-decoration: none;
            border-radius: 6px;
            transition: all 0.2s ease;
        }
        .page-link:hover, .page-link.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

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
            <h1><i class="fas fa-chalkboard-teacher"></i>Gestion des professeurs</h1>
            <p class="page-subtitle">
                <?= $filtre_search || $filtre_statut ? 'Filtres actifs' : 'Tous les professeurs' ?> · 
                <?= $total_professeurs ?> professeur<?= $total_professeurs > 1 ? 's' : '' ?> 
                (Page <?= $page ?> / <?= $total_pages ?>)
            </p>
        </div>
    </div>

    <div class="card">
        <h3><i class="fas fa-filter"></i>Filtres & actions</h3>
        <div class="filters">
            <div>
                <label class="form-label">Rechercher</label>
                <input type="text" id="filtreSearch" class="form-control" 
                       value="<?= htmlspecialchars($filtre_search) ?>" placeholder="Nom, référence...">
            </div>
            <div>
                <label class="form-label">Statut</label>
                <select id="filtreStatut" class="form-control">
                    <option value="">Tous</option>
                    <option value="actif" <?= $filtre_statut === 'actif' ? 'selected' : '' ?>>Actif</option>
                    <option value="inactif" <?= $filtre_statut === 'inactif' ? 'selected' : '' ?>>Inactif</option>
                </select>
            </div>
            <div style="min-width: 100px;">
                <label class="form-label">Page</label>
                <input type="number" id="pageInput" class="form-control" min="1" max="<?= $total_pages ?>" 
                       value="<?= $page ?>" style="width: 70px;">
            </div>
            <button class="btn btn-primary" onclick="filtrer()">
                <i class="fas fa-search"></i> Filtrer
            </button>
            <button class="btn btn-success" onclick="openModal('add')">
                <i class="fas fa-plus"></i> Nouveau professeur
            </button>
        </div>
    </div>

    <div class="card">
        <h3><i class="fas fa-table"></i>Liste des professeurs</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Référence</th>
                    <th>Nom complet</th>
                    <th>Catégorie</th>
                    <th>Niveau</th>
                    <th>Contact</th>
                    <th>Statut</th>
                    <th>Date</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($professeurs)): ?>
                    <tr>
                        <td colspan="9" style="text-align:center; padding:2rem; color:#6b7280;">
                            <i class="fas fa-users fa-2x" style="display:block;margin-bottom:0.5rem;"></i>
                            Aucun professeur trouvé.
                        </td>
                    </tr>
                <?php else: foreach ($professeurs as $prof): ?>
                    <tr>
                        <td><strong>#<?= $prof['id_prof'] ?></strong></td>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($prof['reference']) ?></span></td>
                        <td><strong><?= htmlspecialchars($prof['nom'] . ' ' . $prof['prenom']) ?></strong></td>
                        <td><span class="badge badge-categorie"><?= htmlspecialchars($prof['categorie']) ?></span></td>
                        <td><?= htmlspecialchars($prof['niveau'] ?: '-') ?></td>
                        <td>
                            <?= $prof['contact'] ? '<i class="fas fa-phone me-1"></i>' . htmlspecialchars($prof['contact']) : '-' ?>
                            <?php if ($prof['email']): ?>
                            <br><small><i class="fas fa-envelope me-1 text-muted"></i><?= htmlspecialchars($prof['email']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= $prof['statut'] === 'actif' ? 'badge-actif' : 'badge-inactif' ?>">
                                <?= ucfirst($prof['statut']) ?>
                            </span>
                        </td>
                        <td><?= date('d/m/Y', strtotime($prof['date_creation'])) ?></td>
                        <td>
                            <button class="btn btn-info" onclick="openEdit(<?= json_encode($prof) ?>)" title="Modifier" style="padding:0.375rem 0.625rem;font-size:0.75rem;">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="post" class="delete-form" onsubmit="return confirm('Supprimer \"<?= htmlspecialchars($prof['nom'] . ' ' . $prof['prenom']) ?>\"?')" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="id_professeur" value="<?= (int)$prof['id_prof'] ?>">
                                <button type="submit" name="supprimer" class="btn btn-delete" title="Supprimer">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <div class="pagination">
            <?php 
            $query = http_build_query(['search' => $filtre_search, 'statut' => $filtre_statut]);
            $start = max(1, $page - 2);
            $end = min($total_pages, $page + 2);
            ?>
            <?php if ($page > 1): ?>
                <a href="?<?= $query ?>&page=<?= $page-1 ?>" class="page-link"><i class="fas fa-chevron-left"></i></a>
            <?php endif; ?>
            <?php for ($i = $start; $i <= $end; $i++): ?>
                <a href="?<?= $query ?>&page=<?= $i ?>" class="page-link <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($page < $total_pages): ?>
                <a href="?<?= $query ?>&page=<?= $page+1 ?>" class="page-link"><i class="fas fa-chevron-right"></i></a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- MODAL Ajout/Modification -->
    <div class="modal" id="profModal">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle"><i class="fas fa-chalkboard-teacher"></i> <span id="modalAction">Nouveau</span> professeur</h5>
                    <button type="button" class="btn-close btn-close-white" onclick="closeModal()"></button>
                </div>
                <form method="post" id="profForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="id_professeur" id="idProfesseur">
                    <div class="modal-body">
                        <div class="row">
                            
                            <div class="col-md-12 mb-3">
                                <label class="form-label">Nom *</label>
                                <input type="text" name="nom" class="form-control" id="nomProf" required minlength="2">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Prénom *</label>
                                <input type="text" name="prenom" class="form-control" id="prenomProf" required minlength="2">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Catégorie *</label>
                                <select name="categorie" class="form-control" id="categorieProf" required>
                                    <option value="">Sélectionner...</option>
                                    <option value="Vacataire">Vacataire</option>
                                    <option value="Permanent">Permanent</option>
                                    <option value="Formateur">Formateur</option>
                                    <option value="Consultant">Consultant</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Niveau français</label>
                                <input type="text" name="niveau" class="form-control" id="niveauProf" placeholder="A1, A2, B1, B2, C1, C2">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Contact (tél.)</label>
                                <input type="tel" name="contact" class="form-control" id="contactProf">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" name="mail" class="form-control" id="mailProf">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Statut *</label>
                                <select name="statut" class="form-control" id="statutProf" required>
                                    <option value="actif">Actif</option>
                                    <option value="inactif">Inactif</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">
                            <i class="fas fa-times"></i> Annuler
                        </button>
                        <button type="submit" id="submitBtn" class="btn btn-primary">
                            <i class="fas fa-save"></i> Enregistrer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="<?= ASSETS_URL ?>/libs/bootstrap.bundle.min.js"></script>
<script>
function openModal(action = 'add') {
    document.getElementById('profModal').classList.add('show');
    document.body.style.overflow = 'hidden';
    
    if (action === 'add') {
        document.getElementById('modalTitle').innerHTML = '<i class="fas fa-chalkboard-teacher"></i> Nouveau professeur';
        document.getElementById('modalAction').textContent = 'Nouveau';
        document.getElementById('profForm').reset();
        document.getElementById('idProfesseur').value = '';
        document.querySelector('#profForm button[type="submit"]').name = 'ajouter';
        document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Enregistrer';
        document.getElementById('referenceAuto').value = 'PROF-<?= date('Y') ?>-XXX (auto)';
        document.getElementById('nomProf').focus();
    }
}

function openEdit(prof) {
    openModal('edit');
    document.getElementById('modalTitle').innerHTML = '<i class="fas fa-edit"></i> Modifier professeur';
    document.getElementById('modalAction').textContent = 'Modifier';
    document.getElementById('idProfesseur').value = prof.id_professeur;
    document.querySelector('#profForm button[type="submit"]').name = 'modifier';
    document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Modifier';
    document.getElementById('referenceAuto').value = prof.reference;
    document.getElementById('nomProf').value = prof.nom || '';
    document.getElementById('prenomProf').value = prof.prenom || '';
    document.getElementById('categorieProf').value = prof.categorie || '';
    document.getElementById('niveauProf').value = prof.niveau || '';
    document.getElementById('contactProf').value = prof.contact || '';
    document.getElementById('mailProf').value = prof.email || '';
    document.getElementById('statutProf').value = prof.statut || 'actif';
}

function closeModal() {
    document.getElementById('profModal').classList.remove('show');
    document.body.style.overflow = 'auto';
}

function filtrer() {
    const search = document.getElementById('filtreSearch').value;
    const statut = document.getElementById('filtreStatut').value;
    const page = document.getElementById('pageInput').value;
    const params = new URLSearchParams();
    if (search) params.set('search', search);
    if (statut) params.set('statut', statut);
    if (page > 1) params.set('page', page);
    window.location = '?' + params.toString();
}

// Auto-submit Enter dans filtre
document.getElementById('filtreSearch').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') filtrer();
});

document.getElementById('profModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeModal();
});

// Auto-dismiss alerts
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
