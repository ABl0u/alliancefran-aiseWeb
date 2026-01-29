<?php
require_once __DIR__ . '/../../config/init.php';

// Vérification de l'accès
if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Accueil') {
    header('Location: ../../auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_responsable = SessionManager::getUserId();
$active_page = 'formations';

// === FONCTIONS UTILITAIRES ===
function genererRefInscriptionFormation($db, $id_etablissement) {
    $prefix = 'INSFORMATION-' . date('Y') . '-';
    $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(reference, '-', -1) AS UNSIGNED)), 0) + 1 as next_num FROM inscriptions_formations WHERE reference LIKE ? AND id_etablissement = ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$prefix . '%', $id_etablissement]);
    $next_num = $stmt->fetch(PDO::FETCH_ASSOC)['next_num'];
    return $prefix . str_pad($next_num, 4, '0', STR_PAD_LEFT);
}

// === CRÉER NOUVELLE INSCRIPTION FORMATION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['creer_inscription'])) {
    try {
        $db->beginTransaction();

        $reference = genererRefInscriptionFormation($db, $id_etablissement);
        $nom_formation = trim($_POST['nom_formation']);
        $periode = trim($_POST['periode']);
        $categorie = $_POST['categorie'];
        $montant = (float)$_POST['montant'];
        $statut_paiement = $_POST['statut_paiement'];
        $nom_client = trim($_POST['nom_client']);
        $prenom_client = trim($_POST['prenom_client'] ?? '');
        $profession = trim($_POST['profession'] ?? '');
        $date_naissance = $_POST['date_naissance'];
        $lieu_naissance = trim($_POST['lieu_naissance'] ?? '');
        $sexe = $_POST['sexe'];
        $adresse = trim($_POST['adresse'] ?? '');
        $contact = trim($_POST['contact'] ?? '');

        // Date d'inscription (optionnel) et exercice
        $date_inscription = !empty($_POST['date_inscription']) ? date('Y-m-d H:i:s', strtotime($_POST['date_inscription'])) : date('Y-m-d H:i:s');
        $exercice = $_POST['exercice'] ?? date('Y');

        // Calcul des montants selon le statut de paiement
        $montant_paye = 0;
        $montant_restant = 0;
        
        if ($statut_paiement == 'Payé') {
            $montant_paye = $montant;
            $montant_restant = 0;
        } elseif ($statut_paiement == 'Avancé') {
            $montant_paye = 0;
            $montant_restant = $montant;
        }

        if (empty($nom_formation) || empty($periode) || empty($categorie) || empty($montant) ||
            empty($statut_paiement) || empty($nom_client) || empty($date_naissance) || empty($sexe)) {
            throw new Exception('Champs obligatoires manquants');
        }

        $stmt = $db->prepare("
            INSERT INTO inscriptions_formations (
                reference, nom_formation, periode, categorie, montant, montant_paye, montant_restant, statut_paiement,
                nom_client, prenom_client, profession, date_naissance, lieu_naissance, sexe,
                adresse, contact, date_inscription, exercice, id_responsable, id_etablissement
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $reference, $nom_formation, $periode, $categorie, $montant, $montant_paye, $montant_restant, $statut_paiement,
            $nom_client, $prenom_client, $profession, $date_naissance, $lieu_naissance, $sexe,
            $adresse, $contact, $date_inscription, $exercice, $id_responsable, $id_etablissement
        ]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription créée avec succès ! Référence: <strong>$reference</strong>";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur: ' . $e->getMessage();
    }
}

// === ENREGISTRER PAIEMENT PARTIEL ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enregistrer_paiement'])) {
    try {
        $db->beginTransaction();
        
        $id_inscription = (int)$_POST['id_inscription'];
        $paiement_aujourdhui = (float)$_POST['paiement_aujourdhui'];
        
        if ($paiement_aujourdhui <= 0) {
            throw new Exception('Montant paiement invalide');
        }
        
        // Récupérer infos inscription
        $stmt = $db->prepare("
            SELECT montant, montant_restant, reference, nom_client, prenom_client, nom_formation, statut_paiement
            FROM inscriptions_formations
            WHERE id_inscription = ? AND id_etablissement = ?
        ");
        $stmt->execute([$id_inscription, $id_etablissement]);
        $inscription = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$inscription) {
            throw new Exception('Inscription introuvable');
        }
        
        $reste_payer = $inscription['montant_restant'];
        
        // Validation montant
        if ($paiement_aujourdhui > $reste_payer) {
            throw new Exception("Montant trop élevé ! Reste à payer: " . number_format($reste_payer, 0, ',', ' ') . " Ar");
        }
        
        // Calculer nouveau montant payé
        $nouveau_reste = $reste_payer - $paiement_aujourdhui;
        $nouveau_paye = $inscription['montant'] - $nouveau_reste;
        
        // Déterminer statut
        if ($nouveau_reste <= 0) {
            $statut = 'Payé';
        } else {
            $statut = 'Avancé';
        }
        
        // Mise à jour inscription
        $db->prepare("
            UPDATE inscriptions_formations 
            SET montant_paye = ?, montant_restant = ?, statut_paiement = ?, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$nouveau_paye, $nouveau_reste, $statut, $id_inscription, $id_etablissement]);
        
        $db->commit();
        
        // Message de succès détaillé
        $client_complet = trim(($inscription['prenom_client'] ? $inscription['prenom_client'] . ' ' : '') . $inscription['nom_client']);
        $msg_success = "✅ <strong>Paiement enregistré avec succès !</strong><br>";
        $msg_success .= "Référence: <strong>{$inscription['reference']}</strong><br>";
        $msg_success .= "Client: <strong>{$client_complet}</strong><br>";
        $msg_success .= "Formation: <strong>{$inscription['nom_formation']}</strong><br>";
        $msg_success .= "Versement: <strong>" . number_format($paiement_aujourdhui, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Total payé: <strong>" . number_format($nouveau_paye, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Reste à payer: <strong>" . number_format($nouveau_reste, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Statut: <strong>{$statut}</strong>";
        
        $_SESSION['flash']['success'][] = $msg_success;
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors du paiement: ' . $e->getMessage();
    }
}

// === SUPPRIMER INSCRIPTION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_inscription'])) {
    try {
        $db->beginTransaction();
        
        $id_inscription = (int)$_POST['id_inscription'];
        
        // Vérifier que l'inscription existe et appartient à l'établissement
        $stmt = $db->prepare("SELECT reference FROM inscriptions_formations WHERE id_inscription = ? AND id_etablissement = ?");
        $stmt->execute([$id_inscription, $id_etablissement]);
        $inscription = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$inscription) {
            throw new Exception('Inscription introuvable');
        }
        
        // Supprimer l'inscription
        $db->prepare("DELETE FROM inscriptions_formations WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$id_inscription, $id_etablissement]);
        
        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription supprimée avec succès ! Référence: <strong>" . $inscription['reference'] . "</strong>";
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur suppression inscription: ' . $e->getMessage();
    }
}

// === RECUPERER LES INSCRIPTIONS ===
$inscriptions = [];
try {
    $stmt = $db->prepare("
        SELECT * FROM inscriptions_formations
        WHERE id_etablissement = ?
        ORDER BY date_inscription DESC
    ");
    $stmt->execute([$id_etablissement]);
    $inscriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $_SESSION['flash']['danger'][] = '❌ Erreur lors de la récupération des inscriptions';
}

$total_inscriptions = count($inscriptions);
$inscriptions_payees = 0;
$inscriptions_avancees = 0;
foreach ($inscriptions as $i) {
    if ($i['statut_paiement'] == 'Payé') $inscriptions_payees++;
    if ($i['statut_paiement'] == 'Avancé') $inscriptions_avancees++;
}

// === FONCTIONS UTILITAIRES ===
function show_flash_messages() {
    if (!isset($_SESSION['flash'])) return;

    foreach ($_SESSION['flash'] as $type => $messages) {
        foreach ((array)$messages as $msg) {
            $cls = $type === 'success' ? 'alert-success' : 'alert-danger';
            echo "<div class=\"alert $cls alert-dismissible fade show\" role=\"alert\" style=\"border-radius: 10px; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.08);\">"
               . $msg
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
    <title>Formations - <?= APP_NAME ?></title>
    <link href="<?= ASSETS_URL ?>/libs/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --af-blue: #003DA5; --af-red: #ED2939; --af-white: #FFFFFF;
            --success: #10b981; --warning: #f59e0b; --danger: #ef4444; --info: #3b82f6;
            --dark: #0f172a; --gray-50: #f8fafc; --gray-100: #f1f5f9; --gray-200: #e2e8f0;
            --gray-500: #64748b; --gray-600: #475569; --gray-700: #334155;
            --shadow-xs: 0 1px 2px rgba(0,0,0,0.05); 
            --shadow-sm: 0 2px 4px rgba(0,0,0,0.06); 
            --shadow: 0 4px 12px rgba(0,0,0,0.08);
            --shadow-lg: 0 10px 24px rgba(0,0,0,0.1); 
            --radius: 10px; --radius-sm: 6px;
            --transition: all 0.2s cubic-bezier(0.4,0,0.2,1);
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; 
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: var(--gray-700); font-size: 0.875rem; line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }
        
        .main-content { 
            margin-left: 260px; margin-top: 70px; padding: 1.25rem; 
            min-height: calc(100vh - 70px); max-width: 1800px;
        }
        
        /* Header Compact */
        .page-header {
            background: var(--af-white); border-radius: var(--radius); 
            padding: 1.25rem 1.5rem; box-shadow: var(--shadow-sm); 
            margin-bottom: 1.25rem; border: 1px solid var(--gray-200);
        }
        
        .page-title { 
            font-size: 1.5rem; font-weight: 700; margin: 0 0 0.5rem 0;
            background: linear-gradient(135deg, var(--af-blue), var(--af-red));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            display: flex; align-items: center; gap: 0.75rem;
        }
        
        .page-meta {
            display: flex; gap: 1.5rem; flex-wrap: wrap; font-size: 0.8125rem;
            color: var(--gray-600);
        }
        
        .page-meta-item {
            display: flex; align-items: center; gap: 0.5rem; font-weight: 500;
        }
        
        /* Stats Grid - Ultra Compact */
        .stats-grid {
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem; margin-bottom: 1.25rem;
        }
        
        .stat-card {
            background: var(--af-white); border-radius: var(--radius); 
            padding: 1rem 1.25rem; box-shadow: var(--shadow-xs); 
            border: 1px solid var(--gray-200); transition: var(--transition);
            position: relative; overflow: hidden; height: 95px;
            display: flex; align-items: center; gap: 1rem;
        }
        
        .stat-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0;
            height: 3px; background: linear-gradient(90deg, var(--af-blue), var(--af-red));
            transform: scaleX(0); transition: transform 0.3s ease;
        }
        
        .stat-card:hover { 
            transform: translateY(-2px); box-shadow: var(--shadow); 
            border-color: var(--af-blue);
        }
        
        .stat-card:hover::before { transform: scaleX(1); }
        
        .stat-icon {
            width: 48px; height: 48px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.25rem; flex-shrink: 0;
        }
        
        .stat-content { flex: 1; min-width: 0; }
        
        .stat-value {
            font-size: 1.625rem; font-weight: 800; line-height: 1.1;
            color: var(--dark); margin-bottom: 0.25rem;
            letter-spacing: -0.02em;
        }
        
        .stat-label {
            font-size: 0.6875rem; font-weight: 600; color: var(--gray-500);
            text-transform: uppercase; letter-spacing: 0.05em;
        }
        
        .stat-encours .stat-icon { background: linear-gradient(135deg, var(--info), #60a5fa); color: white; }
        .stat-realise .stat-icon { background: linear-gradient(135deg, var(--success), #34d399); color: white; }
        .stat-avance .stat-icon { background: linear-gradient(135deg, var(--warning), #fbbf24); color: white; }
        
        /* Card Compact */
        .card {
            background: var(--af-white); border-radius: var(--radius); 
            box-shadow: var(--shadow-sm); border: 1px solid var(--gray-200); 
            margin-bottom: 1.25rem; overflow: hidden;
        }
        
        .card-header {
            padding: 1rem 1.25rem; border-bottom: 1px solid var(--gray-200);
            background: linear-gradient(90deg, #fafbfc, #f8fafc);
            display: flex; align-items: center; justify-content: space-between;
        }
        
        .card-title {
            font-size: 0.9375rem; font-weight: 700; color: var(--dark);
            display: flex; align-items: center; gap: 0.5rem; margin: 0;
        }
        
        .card-body { padding: 1.25rem; }
        
        /* Form Compact */
        .form-grid {
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem; margin-bottom: 1rem;
        }
        
        .form-group.full-width { grid-column: 1 / -1; }
        
        .form-label {
            font-size: 0.75rem; font-weight: 700; color: var(--gray-700);
            margin-bottom: 0.375rem; text-transform: uppercase; 
            letter-spacing: 0.03em; display: block;
        }
        
        .required { color: var(--danger); margin-left: 0.125rem; }
        
        .form-control, .form-select {
            padding: 0.625rem 0.875rem; border: 1.5px solid var(--gray-200); 
            border-radius: var(--radius-sm); font-size: 0.875rem; 
            background: var(--af-white); transition: var(--transition); 
            height: 40px; width: 100%;
        }
        
        .form-control:focus, .form-select:focus {
            outline: none; border-color: var(--af-blue);
            box-shadow: 0 0 0 3px rgba(0,61,165,0.12);
        }
        
        textarea.form-control { height: auto; resize: vertical; min-height: 70px; }
        
        /* Buttons Compact */
        .btn {
            padding: 0.625rem 1.25rem; border-radius: var(--radius-sm); 
            font-weight: 600; font-size: 0.8125rem; border: none; 
            cursor: pointer; transition: var(--transition);
            display: inline-flex; align-items: center; gap: 0.5rem;
            text-decoration: none;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--af-blue), #0056d2);
            color: white; box-shadow: 0 2px 8px rgba(0,61,165,0.25);
        }
        
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0,61,165,0.35);
        }
        
        .btn-success {
            background: linear-gradient(135deg, var(--success), #059669);
            color: white; box-shadow: 0 2px 8px rgba(16,185,129,0.25);
        }
        
        .btn-success:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(16,185,129,0.35);
        }
        
        .btn-outline-primary {
            background: transparent; color: var(--af-blue);
            border: 1.5px solid var(--af-blue);
        }
        
        .btn-outline-primary:hover {
            background: var(--af-blue); color: white;
        }
        
        .btn-sm {
            padding: 0.375rem 0.75rem; font-size: 0.75rem;
        }
        
        .form-actions {
            display: flex; gap: 0.875rem; align-items: center;
            padding-top: 1rem; border-top: 1px solid var(--gray-200);
            margin-top: 1rem;
        }
        
/* Table */
        .table-responsive {
            overflow-x: auto; -webkit-overflow-scrolling: touch;
        }

        .table {
            width: 100%; border-collapse: collapse;
        }

        .table th, .table td {
            padding: 0.75rem 1rem; text-align: left;
            border-bottom: 1px solid var(--gray-200);
        }

        .table th {
            background: var(--gray-50); font-weight: 700;
            font-size: 0.75rem; color: var(--gray-700);
            text-transform: uppercase; letter-spacing: 0.05em;
            position: sticky; top: 0; z-index: 10;
        }

        .table tbody tr:hover { background: var(--gray-50); }

        /* Status badges */
        .badge {
            padding: 0.25rem 0.625rem; border-radius: 9999px;
            font-size: 0.6875rem; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.05em;
        }

        .badge.bg-success { background: rgba(16,185,129,0.1); color: var(--success); }
        .badge.bg-warning { background: rgba(245,158,11,0.1); color: var(--warning); }
        .badge.bg-danger { background: rgba(239,68,68,0.1); color: var(--danger); }
        .badge.bg-info { background: rgba(59,130,246,0.1); color: var(--info); }
        
        /* Status Select Compact */
        .status-select {
            font-size: 0.75rem !important; 
            padding: 0.25rem 0.5rem !important; 
            height: 30px !important;
            border: 1px solid var(--gray-200);
        }
        
        /* Code Reference */
        code {
            background: var(--gray-100); padding: 0.25rem 0.5rem;
            border-radius: 4px; font-size: 0.75rem;
            color: var(--af-blue); font-weight: 700;
            font-family: 'Monaco', monospace;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center; padding: 3rem 1rem;
            color: var(--gray-500);
        }
        
        .empty-icon {
            font-size: 3rem; opacity: 0.3; margin-bottom: 1rem;
        }
        
        /* Animations */
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(15px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .stat-card, .card {
            animation: fadeInUp 0.4s ease-out backwards;
        }
        
        .stat-card:nth-child(1) { animation-delay: 0.05s; }
        .stat-card:nth-child(2) { animation-delay: 0.1s; }
        
        /* Responsive */
        @media (max-width: 1400px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        @media (max-width: 992px) {
            .main-content { margin-left: 0; padding: 1rem; }
            .form-grid { grid-template-columns: 1fr; }
        }
        
        @media (max-width: 768px) {
            .main-content { margin-top: 60px; padding: 0.875rem; }
            .stats-grid { grid-template-columns: 1fr; }
            .page-meta { flex-direction: column; gap: 0.5rem; }
        }
        
        /* Utilities */
        .text-success { color: var(--success) !important; }
        .text-danger { color: var(--danger) !important; }
        .text-warning { color: var(--warning) !important; }
        .text-muted { color: var(--gray-500) !important; }
        .fw-bold { font-weight: 700 !important; }
        .fw-semibold { font-weight: 600 !important; }
        .d-flex { display: flex !important; }
        .align-items-center { align-items: center !important; }
        .justify-content-between { justify-content: space-between !important; }
        .gap-2 { gap: 0.5rem !important; }
        .flex-wrap { flex-wrap: wrap !important; }
    </style>
           
<body>
<?php include '../../includes/navbar.php'; ?>
<?php include '../../includes/sidebar.php'; ?>

<div class="main-content">
    <?php show_flash_messages(); ?>

    <!-- Header Compact -->
    <div class="page-header">
        <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
            <div>
                <h1 class="page-title">
                    <i class="fas fa-graduation-cap"></i>
                    Inscriptions Formations
                </h1>
                <div class="page-meta">
                    <div class="page-meta-item">
                        <i class="fas fa-users text-primary"></i>
                        <?= $total_inscriptions ?> inscriptions
                    </div>
                    <div class="page-meta-item">
                        <i class="fas fa-check-circle text-success"></i>
                        <?= $inscriptions_payees ?> payées
                    </div>
                    <div class="page-meta-item">
                        <i class="fas fa-clock text-warning"></i>
                        <?= $inscriptions_avancees ?> avancées
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
                    <i class="fas fa-print"></i>
                    Imprimer
                </button>
            </div>
        </div>
    </div>

    <!-- Stats Ultra Compact -->
    <div class="stats-grid">
        <div class="stat-card stat-encours">
            <div class="stat-icon">
                <i class="fas fa-users"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value">
                    <?= $total_inscriptions ?>
                </div>
                <div class="stat-label">Total Inscriptions</div>
            </div>
        </div>

        <div class="stat-card stat-realise">
            <div class="stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value">
                    <?= $inscriptions_payees ?>
                </div>
                <div class="stat-label">Payées Complètement</div>
            </div>
        </div>

        <div class="stat-card stat-avance">
            <div class="stat-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value">
                    <?= $inscriptions_avancees ?>
                </div>
                <div class="stat-label">Paiements Partiels</div>
            </div>
        </div>
    </div>

    <!-- Formulaire Nouvelle Inscription Formation -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-plus-circle text-success"></i>
                Nouvelle Inscription Formation
            </h3>
        </div>
        <div class="card-body">
            <form method="POST" id="inscriptionForm">
                <div class="form-grid">

                    <div class="form-group">
                        <label class="form-label">
                            Nom de la Formation <span class="required">*</span>
                        </label>
                        <input type="text" name="nom_formation" class="form-control" required
                                placeholder="Ex: Formation en Cuisine Française">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                           Période <span class="required">*</span>
                        </label>
                        <input type="text" name="periode" class="form-control" required
                                   placeholder="Ex: Janvier - Mars 2026">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Catégorie <span class="required">*</span>
                        </label>
                        <select name="categorie" class="form-select" required>
                            <option value="">-- Choisir --</option>
                            <option value="Adhérents">Adhérents</option>
                            <option value="Non adhérents">Non adhérents</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Montant <span class="required">*</span>
                        </label>
                        <input type="number" name="montant" class="form-control" required
                               placeholder="Montant en Ariary" min="0" step="100">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Statut Paiement <span class="required">*</span>
                        </label>
                        <select name="statut_paiement" class="form-select" required>
                            <option value="">-- Choisir --</option>
                            <option value="Payé">Payé</option>
                            <option value="Avancé">Avancé</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Nom <span class="required">*</span>
                        </label>
                        <input type="text" name="nom_client" class="form-control" required
                               placeholder="Nom du client">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Prénom
                        </label>
                        <input type="text" name="prenom_client" class="form-control"
                               placeholder="Prénom du client">
                    </div>

                        <div class="form-group">
                            <label class="form-label">
                                Profession
                            </label>
                            <input type="text" name="profession" class="form-control"
                                   placeholder="Ex: Étudiant, Enseignant...">
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                Date de Naissance <span class="required">*</span>
                            </label>
                            <input type="date" name="date_naissance" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                Lieu de Naissance
                            </label>
                            <input type="text" name="lieu_naissance" class="form-control"
                                   placeholder="Lieu de naissance">
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                Sexe <span class="required">*</span>
                            </label>
                            <select name="sexe" class="form-select" required>
                                <option value="">-- Choisir --</option>
                                <option value="M">Masculin</option>
                                <option value="F">Féminin</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                Adresse
                            </label>
                            <textarea name="adresse" class="form-control" rows="2"
                                      placeholder="Adresse complète"></textarea>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                Contact
                            </label>
                            <input type="text" name="contact" class="form-control"
                                   placeholder="Numéro de téléphone">

<div class="form-group">
                            <label class="form-label">Date d'inscription</label>
                            <input type="datetime-local" name="date_inscription" class="form-control"
                                   value="<?= date('Y-m-d\TH:i') ?>">
                            <small class="form-text text-muted">Laisser vide pour utiliser la date actuelle</small>
                        </div>

                        <input type="hidden" name="exercice" value="<?= date('Y') ?>">
                        <input type="hidden" name="id_responsable" value="<?= $id_responsable ?>">
                        <input type="hidden" name="id_etablissement" value="<?= $id_etablissement ?>">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" name="creer_inscription" class="btn btn-success">
                        <i class="fas fa-check-circle"></i> Créer l'Inscription
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Liste des inscriptions -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-list"></i>
                Liste des Inscriptions
            </h3>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Référence</th>
                            <th>Formation</th>
                            <th>Période</th>
                            <th>Client</th>
                            <th>Montant Total</th>
                            <th>Montant Restant</th>
                            <th>Statut</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($inscriptions)): ?>
                            <tr>
                                <td colspan="9" class="text-center text-muted">
                                    <i class="fas fa-info-circle"></i> Aucune inscription trouvée
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($inscriptions as $inscription): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($inscription['reference']) ?></strong></td>
                                    <td><?= htmlspecialchars($inscription['nom_formation']) ?></td>
                                    <td><?= htmlspecialchars($inscription['periode']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($inscription['nom_client']) ?>
                                        <?php if ($inscription['prenom_client']): ?>
                                            <?= htmlspecialchars($inscription['prenom_client']) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?= number_format($inscription['montant'], 0, ',', ' ') ?> Ar</strong></td>
                                    <td>
                                        <strong class="<?= $inscription['statut_paiement'] === 'Payé' ? 'text-success' : 'text-warning' ?>">
                                            <?= number_format($inscription['montant_restant'] ?? $inscription['montant'], 0, ',', ' ') ?> Ar
                                        </strong>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= $inscription['statut_paiement'] === 'Payé' ? 'success' : 'warning' ?>">
                                            <?= $inscription['statut_paiement'] ?>
                                        </span>
                                    </td>
                                    <td><?= date('d/m/Y', strtotime($inscription['date_inscription'])) ?></td>
                                    <td>
                                        <div class="d-flex gap-1 flex-wrap">
                                            <?php if ($inscription['statut_paiement'] == 'Avancé'): ?>
                                            <!-- Enregistrer paiement partiel -->
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="id_inscription" value="<?= $inscription['id_inscription'] ?>">
                                                <input type="number" name="paiement_aujourdhui" 
                                                       class="form-control" 
                                                       placeholder="Montant"
                                                       style="width: 80px; height: 30px; padding: 0.25rem 0.5rem; font-size: 0.75rem; display: inline-block;" 
                                                       min="1" max="<?= max(1, $inscription['montant_restant']) ?>" step="1"
                                                       required>
                                                <button type="submit" name="enregistrer_paiement" class="btn btn-warning btn-sm" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
                                                    <i class="fas fa-coins"></i>
                                                    Payer
                                                </button>
                                            </form>
                                            <small class="text-muted" style="display: block; font-size: 0.625rem;">
                                                Reste: <strong class="text-danger"><?= number_format($inscription['montant_restant'], 0, ',', ' ') ?> Ar</strong>
                                            </small>
                                            <?php endif; ?>
                                            
                                            <!-- Supprimer inscription -->
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette inscription ? Cette action est irréversible.');">
                                                <input type="hidden" name="id_inscription" value="<?= $inscription['id_inscription'] ?>">
                                                <button type="submit" name="supprimer_inscription" class="btn btn-danger btn-sm" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
                                                    <i class="fas fa-trash"></i>
                                                    Suppr
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Initialisation des tooltips Bootstrap
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });

        // Auto-dismiss alerts après 5 secondes
        setTimeout(function() {
            var alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                var bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
</body>
</html>