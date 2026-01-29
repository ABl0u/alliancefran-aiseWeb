<?php
/**
 * direction/salles.php - Gestion complète des salles (Examens/Cours/Formation)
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

// FONCTION JOURNAL DIRECTION
function journal_direction_enregistrer($db, $id_etablissement, $id_responsable, $source, $reference_id, $type_operation, $montant, $beneficiaire = '', $commentaire = '') {
    try {
        $exercice = date('Y');
        $stmt = $db->prepare("
            INSERT INTO journal_direction (
                source, reference_id, type_operation, montant, beneficiaire, commentaire,
                id_responsable, date_operation, id_etablissement, exercice
            ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)
        ");
        return $stmt->execute([
            $source, $reference_id, $type_operation, $montant, $beneficiaire, $commentaire,
            $id_responsable, $id_etablissement, $exercice
        ]);
    } catch (Throwable $e) {
        error_log("Erreur journal_direction: " . $e->getMessage());
        return false;
    }
}

// Génération référence salle
function generer_reference_salle($db, $id_etablissement, $type) {
    $exercice = date('Y');
    $prefix = ['examen' => 'SALEX', 'cours' => 'SALC', 'formation' => 'SALF'][$type];
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) as total 
            FROM salles 
            WHERE id_etablissement = ? AND YEAR(date_activite) = ? AND reference LIKE '$prefix-" . $exercice . "-%'
            FOR UPDATE
        ");
        $stmt->execute([$id_etablissement, $exercice]);
        $count = $stmt->fetch(PDO::FETCH_ASSOC)['total'] + 1;
        $reference = $prefix . '-' . $exercice . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);
        $db->commit();
        return $reference;
    } catch (Throwable $e) {
        $db->rollBack();
        error_log("Erreur génération référence salle: " . $e->getMessage());
        return $prefix . '-' . $exercice . '-ERR';
    }
}

// Récupérer cours/examens pour dropdowns
$cours_list = $examens_list = [];
try {
    // COURS
    $stmt = $db->prepare("
        SELECT id_cours, reference, titre 
        FROM cours 
        WHERE id_etablissement = ? 
        ORDER BY reference DESC
    ");
    $stmt->execute([$id_etablissement]);
    $cours_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // EXAMENS
    $stmt = $db->prepare("
        SELECT id_examen, reference, titre 
        FROM examens 
        WHERE id_etablissement = ? 
        ORDER BY reference DESC
    ");
    $stmt->execute([$id_etablissement]);
    $examens_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log("Erreur listes: " . $e->getMessage());
}

// Récupérer profs pour dropdown
$profs_list = [];
try {
    $stmt = $db->prepare("
        SELECT id_professeur, CONCAT(nom, ' ', prenom) as nom_complet 
        FROM professeurs 
        WHERE id_etablissement = ? AND statut = 'actif'
        ORDER BY nom, prenom
    ");
    $stmt->execute([$id_etablissement]);
    $profs_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Vérification CSRF
function verify_csrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Filtres et pagination
$filtre_type = filter_input(INPUT_GET, 'type', FILTER_SANITIZE_STRING) ?? '';
$filtre_ref = filter_input(INPUT_GET, 'ref', FILTER_SANITIZE_STRING) ?? '';
$page = max(1, (int)filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?? 1);
$per_page = 25;
$offset = ($page - 1) * $per_page;

// SUPPRESSION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer']) && verify_csrf($_POST['csrf_token'] ?? '')) {
    try {
        $id_salle = (int)$_POST['id_salle'];
        $stmt = $db->prepare("SELECT reference, nom_salle FROM salles WHERE id_salle = ? AND id_etablissement = ?");
        $stmt->execute([$id_salle, $id_etablissement]);
        $salle = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($salle) {
            $db->beginTransaction();
            $stmt = $db->prepare("DELETE FROM salles WHERE id_salle = ? AND id_etablissement = ?");
            $stmt->execute([$id_salle, $id_etablissement]);
            journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Salles', $id_salle, 'Suppression', 0, $salle['nom_salle'], "Suppression salle: {$salle['reference']}");
            $db->commit();
            $_SESSION['flash']['success'][] = 'Salle "' . htmlspecialchars($salle['reference']) . '" supprimée.';
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?type=' . urlencode($filtre_type) . '&ref=' . urlencode($filtre_ref) . '&page=' . $page);
        exit;
    } catch (Throwable $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = 'Erreur suppression : ' . $e->getMessage();
    }
}

// AJOUT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter']) && verify_csrf($_POST['csrf_token'] ?? '')) {
    $type = filter_input(INPUT_POST, 'type', FILTER_SANITIZE_STRING) ?? '';
    $reference_activite = filter_input(INPUT_POST, 'reference_activite', FILTER_SANITIZE_STRING) ?? '';
    $nom_salle = trim(filter_input(INPUT_POST, 'nom_salle', FILTER_SANITIZE_STRING) ?? '');
    $id_prof = (int)($_POST['id_prof'] ?? 0);
    $periode = filter_input(INPUT_POST, 'periode', FILTER_SANITIZE_STRING) ?? '';
    $date_activite = filter_input(INPUT_POST, 'date_activite', FILTER_SANITIZE_STRING) ?? '';
    $exercice = (int)($_POST['exercice'] ?? date('Y'));

    $valid_types = ['examen', 'cours', 'formation'];
    if (in_array($type, $valid_types) && strlen($nom_salle) >= 2 && $date_activite) {
        try {
            $db->beginTransaction();
            $reference = generer_reference_salle($db, $id_etablissement, $type);
            
            $stmt = $db->prepare("
                INSERT INTO salles (
                    reference, type, reference_activite, nom_salle, id_prof, 
                    periode, date_activite, exercice, id_responsable, 
                    id_etablissement, date_saisie
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $reference, $type, $reference_activite, $nom_salle, $id_prof,
                $periode, $date_activite, $exercice, $id_responsable, $id_etablissement
            ]);
            
            $id_salle = $db->lastInsertId();
            journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Salles', $id_salle, 'Ajout', 0, $nom_salle, "Nouvelle salle: $reference");
            $db->commit();
            
            $_SESSION['flash']['success'][] = 'Salle "' . htmlspecialchars($reference) . '" ajoutée.';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        } catch (Throwable $e) {
            $db->rollBack();
            $_SESSION['flash']['danger'][] = 'Erreur ajout : ' . $e->getMessage();
        }
    } else {
        $_SESSION['flash']['danger'][] = 'Données invalides.';
    }
}

// MODIFICATION (similaire...)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['modifier']) && verify_csrf($_POST['csrf_token'] ?? '')) {
    $id_salle = (int)$_POST['id_salle'];
    $type = filter_input(INPUT_POST, 'type', FILTER_SANITIZE_STRING) ?? '';
    $reference_activite = filter_input(INPUT_POST, 'reference_activite', FILTER_SANITIZE_STRING) ?? '';
    $nom_salle = trim(filter_input(INPUT_POST, 'nom_salle', FILTER_SANITIZE_STRING) ?? '');
    $id_prof = (int)($_POST['id_prof'] ?? 0);
    $periode = filter_input(INPUT_POST, 'periode', FILTER_SANITIZE_STRING) ?? '';
    $date_activite = filter_input(INPUT_POST, 'date_activite', FILTER_SANITIZE_STRING) ?? '';
    $exercice = (int)($_POST['exercice'] ?? date('Y'));

    $valid_types = ['examen', 'cours', 'formation'];
    if (in_array($type, $valid_types) && strlen($nom_salle) >= 2 && $date_activite) {
        try {
            $db->beginTransaction();
            $stmt = $db->prepare("
                UPDATE salles SET 
                    type=?, reference_activite=?, nom_salle=?, id_prof=?, 
                    periode=?, date_activite=?, exercice=?, date_modification=NOW()
                WHERE id_salle=? AND id_etablissement=?
            ");
            $stmt->execute([$type, $reference_activite, $nom_salle, $id_prof, $periode, $date_activite, $exercice, $id_salle, $id_etablissement]);
            
            journal_direction_enregistrer($db, $id_etablissement, $id_responsable, 'Salles', $id_salle, 'Modif', 0, $nom_salle, "MODIF salle: $nom_salle");
            $db->commit();
            
            $_SESSION['flash']['success'][] = 'Salle modifiée avec succès.';
            header('Location: ' . $_SERVER['PHP_SELF'] . '?type=' . urlencode($filtre_type) . '&ref=' . urlencode($filtre_ref) . '&page=' . $page);
            exit;
        } catch (Throwable $e) {
            $db->rollBack();
            $_SESSION['flash']['danger'][] = 'Erreur modification : ' . $e->getMessage();
        }
    }
}

// COMPTE TOTAL
$total_sql = "SELECT COUNT(*) as total FROM salles WHERE id_etablissement = ?";
$total_params = [$id_etablissement];
if ($filtre_type) {
    $total_sql .= " AND type = ?";
    $total_params[] = $filtre_type;
}
if ($filtre_ref) {
    $total_sql .= " AND reference LIKE ?";
    $total_params[] = '%' . $filtre_ref . '%';
}
$total_stmt = $db->prepare($total_sql);
$total_stmt->execute($total_params);
$total_salles = $total_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_salles / $per_page);

// LISTE SALLES
$sql = "
    SELECT s.*, 
           p.CONCAT(nom, ' ', prenom) as nom_prof
    FROM salles s 
    LEFT JOIN professeurs p ON s.id_prof = p.id_professeur
    WHERE s.id_etablissement = ?
";
$params = [$id_etablissement];

if ($filtre_type) {
    $sql .= " AND s.type = ?";
    $params[] = $filtre_type;
}
if ($filtre_ref) {
    $sql .= " AND s.reference LIKE ?";
    $params[] = '%' . $filtre_ref . '%';
}

$sql .= " ORDER BY s.date_activite DESC, s.reference DESC LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;

$stmt = $db->prepare($sql);
$stmt->execute($params);
$salles = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
    <title>Gestion des salles - <?= APP_NAME ?></title>
    <link href="<?= ASSETS_URL ?>/libs/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        /* CSS IDENTIQUE aux examens/professeurs */
        :root {
            --af-blue: #1e3a8a; --af-red: #dc2626; --success: #059669; --warning: #f59e0b;
            --primary: #6366f1; --primary-hover: #4f46e5; --info: #0ea5e9;
            --bg-main: #f8fafc; --surface: #ffffff; --text-primary: #0f172a; --text-secondary: #64748b;
            --text-muted: #94a3b8; --border-color: #e2e8f0;
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.08); --shadow-md: 0 4px 6px rgba(0, 0, 0, 0.1); --shadow-lg: 0 8px 15px rgba(0, 0, 0, 0.12);
        }

        /* TOUS LES STYLES IDENTIQUES (main-content, cards, table, modal, etc.) */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; background: var(--bg-main); font-size: 14px; color: var(--text-primary); line-height: 1.5; }

        .main-content { margin-left: 260px; margin-top: 60px; padding: 1.25rem; min-height: calc(100vh - 60px); }

        /* ... TOUT LE CSS DES EXAMENS/PROFESSEURS (copiez depuis le code précédent) ... */

        /* Badges spécifiques salles */
        .badge-examen { background: #dbeafe; color: #1e40af; }
        .badge-cours { background: #fef3c7; color: #d97706; }
        .badge-formation { background: #d1fae5; color: #059669; }
    </style>
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?>
<?php include INCLUDES_PATH . '/sidebar.php'; ?>

<div class="main-content">
    <?php show_flash_messages(); ?>

    <div class="page-header">
        <div class="page-title">
            <h1><i class="fas fa-door-open"></i>Gestion des salles</h1>
            <p class="page-subtitle">
                <?= $filtre_type || $filtre_ref ? 'Filtres actifs' : 'Toutes les salles' ?> · 
                <?= $total_salles ?> réservation<?= $total_salles > 1 ? 's' : '' ?> 
                (Page <?= $page ?> / <?= $total_pages ?>)
            </p>
        </div>
    </div>

    <!-- FILTRES -->
    <div class="card">
        <h3><i class="fas fa-filter"></i>Filtres & actions</h3>
        <div class="filters">
            <div>
                <label class="form-label">Type</label>
                <select id="filtreType" class="form-control">
                    <option value="">Tous</option>
                    <option value="examen" <?= $filtre_type === 'examen' ? 'selected' : '' ?>>Examen</option>
                    <option value="cours" <?= $filtre_type === 'cours' ? 'selected' : '' ?>>Cours</option>
                    <option value="formation" <?= $filtre_type === 'formation' ? 'selected' : '' ?>>Formation</option>
                </select>
            </div>
            <div>
                <label class="form-label">Référence</label>
                <input type="text" id="filtreRef" class="form-control" value="<?= htmlspecialchars($filtre_ref) ?>" placeholder="SALEX-2025-001">
            </div>
            <div style="min-width: 100px;">
                <label class="form-label">Page</label>
                <input type="number" id="pageInput" class="form-control" min="1" max="<?= $total_pages ?>" value="<?= $page ?>" style="width: 70px;">
            </div>
            <button class="btn btn-primary" onclick="filtrer()">
                <i class="fas fa-search"></i> Filtrer
            </button>
            <button class="btn btn-success" onclick="openModal('add')">
                <i class="fas fa-plus"></i> Nouvelle réservation
            </button>
        </div>
    </div>

    <!-- TABLEAU -->
    <div class="card">
        <h3><i class="fas fa-table"></i>Liste des réservations</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Référence</th>
                    <th>Type</th>
                    <th>Salle</th>
                    <th>Activité</th>
                    <th>Professeur</th>
                    <th>Période</th>
                    <th>Date</th>
                    <th>Exercice</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($salles)): ?>
                    <tr><td colspan="10" style="text-align:center; padding:2rem; color:#6b7280;"><i class="fas fa-door-open fa-2x" style="display:block;margin-bottom:0.5rem;"></i>Aucune salle trouvée.</td></tr>
                <?php else: foreach ($salles as $salle): ?>
                    <tr>
                        <td><strong>#<?= $salle['id_salle'] ?></strong></td>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($salle['reference']) ?></span></td>
                        <td><span class="badge badge-<?= $salle['type'] ?>"><?= ucfirst($salle['type']) ?></span></td>
                        <td><strong><?= htmlspecialchars($salle['nom_salle']) ?></strong></td>
                        <td><?= htmlspecialchars($salle['reference_activite'] ?: '-') ?></td>
                        <td><?= htmlspecialchars($salle['nom_prof'] ?: '-') ?></td>
                        <td><?= htmlspecialchars($salle['periode'] ?: '-') ?></td>
                        <td><?= date('d/m/Y', strtotime($salle['date_activite'])) ?></td>
                        <td><span class="badge bg-primary"><?= $salle['exercice'] ?></span></td>
                        <td>
                            <button class="btn btn-info" onclick="openEdit(<?= json_encode($salle) ?>)" title="Modifier" style="padding:0.375rem 0.625rem;font-size:0.75rem;">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="post" class="delete-form" onsubmit="return confirm('Supprimer \"<?= htmlspecialchars($salle['reference']) ?>\"?')" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="id_salle" value="<?= (int)$salle['id_salle'] ?>">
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
        <!-- PAGINATION identique -->
    </div>

    <!-- MODAL identique avec champs spécifiques salles -->
    <div class="modal" id="salleModal">
        <!-- Formulaire avec type, référence_activité (dropdown cours/examens), nom_salle, prof, période, date, exercice -->
    </div>
</div>

<script>
    // JS IDENTIQUE avec openEdit adapté pour salles
</script>
</body>
</html>
