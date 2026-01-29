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
$active_page = 'cours';

// === MISE À JOUR BDD + INDEXES ===
$sql_updates = [
    "ALTER TABLE inscriptions_cours ADD COLUMN date_modification TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP",
    "ALTER TABLE inscriptions_cours ADD COLUMN montant_paye DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Montant déjà payé'",
    "ALTER TABLE inscriptions_cours ADD COLUMN montant_restant DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Montant restant à payer'",
    "CREATE INDEX IF NOT EXISTS idx_inscours_ref ON inscriptions_cours(reference)",
    "CREATE INDEX IF NOT EXISTS idx_inscours_session ON inscriptions_cours(reference_session)"
];
foreach ($sql_updates as $sql) {
    try {
        $db->exec($sql);
    } catch (PDOException $e) {
        // Ignorer les erreurs si colonne existe déjà
    }
}

// === GÉNÉRATION RÉFÉRENCE AUTO ===
function genererRefInscriptionCours($db, $id_etablissement) {
    $prefix = 'INSCOURS-' . date('Y') . '-';
    $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(reference, '-', -1) AS UNSIGNED)), 0) + 1 as next_num FROM inscriptions_cours WHERE reference LIKE ? AND id_etablissement = ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$prefix . '%', $id_etablissement]);
    $next_num = $stmt->fetch(PDO::FETCH_ASSOC)['next_num'];
    return $prefix . str_pad($next_num, 4, '0', STR_PAD_LEFT);
}

// === CRÉER NOUVELLE INSCRIPTION COURS ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['creer_inscription'])) {
    try {
        $db->beginTransaction();
        
        $reference = genererRefInscriptionCours($db, $id_etablissement);
        $reference_session = $_POST['reference_session'];
        $niveau = $_POST['niveau'];
        $categorie = $_POST['categorie'];
        $montant = (float)$_POST['montant'];
        if ($categorie == 'Non adhérents') {
            $montant += 10000;
        }
        $statut_paiement = $_POST['statut_paiement'];
        $nom_client = trim($_POST['nom_client']);
        $prenom_client = trim($_POST['prenom_client'] ?? '');
        $profession = trim($_POST['profession'] ?? '');
        $date_naissance = $_POST['date_naissance'];
        $lieu_naissance = trim($_POST['lieu_naissance'] ?? '');
        $sexe = $_POST['sexe'];
        $adresse = trim($_POST['adresse'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        $exercice = date('Y');
        
        // Calcul des montants selon le statut de paiement
        $montant_paye = 0;
        $montant_restant = 0;
        
        if ($statut_paiement == 'Payé') {
            $montant_paye = $montant;     // Tout est payé
            $montant_restant = 0;
        } elseif ($statut_paiement == 'Avancé') {
            $montant_paye = 0;            // Rien n'est payé
            $montant_restant = $montant;  // Tout reste à payer
        } elseif ($statut_paiement == 'Gratuit') {
            $montant_paye = 0;            // Rien à payer
            $montant_restant = 0;         // Rien à payer
        }
        
        if (empty($nom_client) || empty($reference_session) || empty($date_naissance)) {
            throw new Exception('Champs obligatoires manquants');
        }
        
        // Insérer inscription
        $sql = "INSERT INTO inscriptions_cours (
            reference, reference_session, niveau, categorie, montant, montant_paye, montant_restant, statut_paiement,
            nom_client, prenom_client, profession, date_naissance, lieu_naissance, sexe,
            adresse, contact, date_inscription, exercice, id_etablissement, id_responsable
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $reference, $reference_session, $niveau, $categorie, $montant, $montant_paye, $montant_restant, $statut_paiement,
            $nom_client, $prenom_client, $profession, $date_naissance, $lieu_naissance, $sexe,
            $adresse, $contact, $exercice, $id_etablissement, $id_responsable
        ]);
        
        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription créée avec succès ! Référence: <strong>$reference</strong>";
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur: ' . $e->getMessage();
    }
}

// === CHANGER STATUT PAIEMENT ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['changer_statut'])) {
    try {
        $db->beginTransaction();
        
        $id_inscription = (int)$_POST['id_inscription'];
        $nouveau_statut = $_POST['nouveau_statut'];
        
        $db->prepare("UPDATE inscriptions_cours SET statut_paiement = ?, date_modification = NOW() WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$nouveau_statut, $id_inscription, $id_etablissement]);
        
        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Statut paiement mis à jour avec succès !";
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur mise à jour inscription';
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
        
        // Récupérer infos inscription avec verrouillage pour éviter doublons
        $stmt = $db->prepare("
            SELECT ic.montant, ic.montant_restant, ic.reference, ic.nom_client, ic.prenom_client, ic.statut_paiement
            FROM inscriptions_cours ic
            WHERE ic.id_inscription = ? AND ic.id_etablissement = ?
            FOR UPDATE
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
        } elseif ($nouveau_paye > 0) {
            $statut = 'Avancé';
        } else {
            $statut = 'Boursier'; // ou autre
        }
        
        // Mise à jour inscription
        $db->prepare("
            UPDATE inscriptions_cours 
            SET montant_paye = ?, montant_restant = ?, statut_paiement = ?, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$nouveau_paye, $nouveau_reste, $statut, $id_inscription, $id_etablissement]);
        
        $db->commit();
        
        // Message de succès détaillé
        $client_complet = trim(($inscription['prenom_client'] ? $inscription['prenom_client'] . ' ' : '') . $inscription['nom_client']);
        $msg_success = "✅ <strong>Paiement enregistré avec succès !</strong><br>";
        $msg_success .= "Référence: <strong>{$inscription['reference']}</strong><br>";
        $msg_success .= "Client: <strong>{$client_complet}</strong><br>";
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
        $stmt = $db->prepare("SELECT reference FROM inscriptions_cours WHERE id_inscription = ? AND id_etablissement = ?");
        $stmt->execute([$id_inscription, $id_etablissement]);
        $inscription = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$inscription) {
            throw new Exception('Inscription introuvable');
        }
        
        // Supprimer l'inscription
        $db->prepare("DELETE FROM inscriptions_cours WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$id_inscription, $id_etablissement]);
        
        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription supprimée avec succès ! Référence: <strong>" . $inscription['reference'] . "</strong>";
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur suppression inscription: ' . $e->getMessage();
    }
}

function show_flash_messages() {
    if (empty($_SESSION['flash'])) return;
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

// === DONNÉES ===
// Récupérer toutes les sessions disponibles
$sessions = $db->query("
    SELECT s.reference, s.titre, s.periode, u.nom, u.prenom
    FROM sessions s 
    JOIN utilisateurs u ON s.id_user = u.id_user
    WHERE s.id_etablissement = $id_etablissement 
    AND u.role = 'Coordinateur'
    ORDER BY s.date_saisie DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Récupérer la dernière session créée par un coordinateur
$derniere_session = !empty($sessions) ? $sessions[0] : null;

$inscriptions = $db->query("
    SELECT ic.*, s.titre as titre_session, s.periode
    FROM inscriptions_cours ic 
    JOIN sessions s ON ic.reference_session = s.reference
    WHERE ic.id_etablissement = $id_etablissement 
    ORDER BY ic.date_inscription DESC
")->fetchAll(PDO::FETCH_ASSOC);

$total_inscriptions = count($inscriptions);
$inscriptions_payees = 0;
$inscriptions_avancees = 0;
$inscriptions_boursiers = 0;
foreach ($inscriptions as $i) {
    if ($i['statut_paiement'] == 'Payé') $inscriptions_payees++;
    if ($i['statut_paiement'] == 'Avancé') $inscriptions_avancees++;
    if ($i['statut_paiement'] == 'Boursier') $inscriptions_boursiers++;
}
?>
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscriptions Cours - <?= APP_NAME ?></title>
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
        
        .stat-payees .stat-icon { background: rgba(16, 185, 129, 0.12); color: var(--success); }
        .stat-avancees .stat-icon { background: rgba(245, 158, 11, 0.12); color: var(--warning); }
        .stat-boursiers .stat-icon { background: rgba(59, 130, 246, 0.12); color: var(--info); }
        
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
        
        /* Table Ultra Compact */
        .table-responsive {
            overflow-x: auto; -webkit-overflow-scrolling: touch;
        }
        
        .table {
            width: 100%; border-collapse: collapse;
            font-size: 0.8125rem;
        }
        
        .table th {
            padding: 0.75rem; text-align: left; font-weight: 700;
            text-transform: uppercase; font-size: 0.6875rem;
            letter-spacing: 0.05em; color: var(--gray-600);
            border-bottom: 2px solid var(--gray-200);
            background: linear-gradient(90deg, #fafbfc, #f8fafc);
            white-space: nowrap;
        }
        
        .table td {
            padding: 0.875rem 0.75rem; border-bottom: 1px solid var(--gray-100);
            vertical-align: middle;
        }
        
        .table tbody tr {
            transition: var(--transition);
        }
        
        .table tbody tr:hover {
            background: linear-gradient(90deg, #f8fafc, #f1f5f9);
        }
        
        /* Badges Compact */
        .badge {
            display: inline-flex; align-items: center; gap: 0.25rem;
            padding: 0.25rem 0.625rem; border-radius: 12px;
            font-size: 0.6875rem; font-weight: 700;
            border: 1px solid; white-space: nowrap;
        }
        
        .badge-paye {
            background: rgba(16, 185, 129, 0.12); 
            color: var(--success); 
            border-color: rgba(16, 185, 129, 0.3);
        }
        
        .badge-avance {
            background: rgba(245, 158, 11, 0.12); 
            color: var(--warning); 
            border-color: rgba(245, 158, 11, 0.3);
        }
        
        .badge-boursier {
            background: rgba(59, 130, 246, 0.12); 
            color: var(--info); 
            border-color: rgba(59, 130, 246, 0.3);
        }
        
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
        .stat-card:nth-child(3) { animation-delay: 0.15s; }
        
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
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?>
<?php include INCLUDES_PATH . '/sidebar.php'; ?>

<div class="main-content">
    <?php show_flash_messages(); ?>

    <!-- Header Compact -->
    <div class="page-header">
        <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
            <div>
                <h1 class="page-title">
                    <i class="fas fa-user-graduate"></i>
                    Inscriptions aux Cours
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
                    <div class="page-meta-item">
                        <i class="fas fa-graduation-cap text-info"></i>
                        <?= $inscriptions_boursiers ?> boursiers
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
                    <i class="fas fa-print"></i>
                    Imprimer
                </button>
                <a href="liste.php" class="btn btn-primary btn-sm">
                    <i class="fas fa-list"></i>
                    Liste Inscriptions
                </a>
            </div>
        </div>
    </div>

    <!-- Informations Session Actuelle -->
    <?php if ($derniere_session): ?>
    <div class="card" style="margin-bottom: 1.25rem;">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width: 48px; height: 48px; border-radius: 10px; background: linear-gradient(135deg, var(--af-blue), var(--af-red)); display: flex; align-items: center; justify-content: center; color: white;">
                        <i class="fas fa-calendar-alt" style="font-size: 1.25rem;"></i>
                    </div>
                    <div>
                        <h6 style="margin: 0 0 0.25rem 0; font-weight: 700; color: var(--dark);">
                            Session Active
                        </h6>
                        <div style="font-size: 0.875rem; color: var(--gray-600);">
                            <strong>Référence:</strong> <code style="background: var(--gray-100); padding: 0.125rem 0.375rem; border-radius: 4px; font-size: 0.75rem;"><?= htmlspecialchars($derniere_session['reference']) ?></code>
                            <span style="margin: 0 0.5rem; color: var(--gray-400);">•</span>
                            <strong>Titre:</strong> <?= htmlspecialchars($derniere_session['titre']) ?>
                            <span style="margin: 0 0.5rem; color: var(--gray-400);">•</span>
                            <strong>Période:</strong> <?= htmlspecialchars($derniere_session['periode']) ?>
                        </div>
                        <div style="font-size: 0.75rem; color: var(--gray-500); margin-top: 0.25rem;">
                            <i class="fas fa-user-tie"></i>
                            Créée par: <?= htmlspecialchars(trim(($derniere_session['prenom'] ? $derniere_session['prenom'] . ' ' : '') . $derniere_session['nom'])) ?> (Coordinateur)
                        </div>
                    </div>
                </div>
                <div class="text-end">
                    <small class="text-muted">Toutes les nouvelles inscriptions utiliseront cette session</small>
                </div>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="card" style="margin-bottom: 1.25rem; border-color: var(--warning);">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div class="d-flex align-items-center gap-3">
                <div style="width: 48px; height: 48px; border-radius: 10px; background: rgba(245, 158, 11, 0.12); color: var(--warning); display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-exclamation-triangle" style="font-size: 1.25rem;"></i>
                </div>
                <div>
                    <h6 style="margin: 0 0 0.25rem 0; font-weight: 700; color: var(--dark);">
                        Aucune Session Active
                    </h6>
                    <div style="font-size: 0.875rem; color: var(--gray-600);">
                        Aucun coordinateur n'a encore créé de session. Les inscriptions ne pourront pas être créées tant qu'une session n'est pas disponible.
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Stats Ultra Compact -->
    <div class="stats-grid">
        <div class="stat-card stat-payees">
            <div class="stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value">
                    <?= $inscriptions_payees ?>
                </div>
                <div class="stat-label">Inscriptions Payées</div>
            </div>
        </div>

        <div class="stat-card stat-avancees">
            <div class="stat-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value">
                    <?= $inscriptions_avancees ?>
                </div>
                <div class="stat-label">Paiements Avancés</div>
            </div>
        </div>

        <div class="stat-card stat-boursiers">
            <div class="stat-icon">
                <i class="fas fa-graduation-cap"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value">
                    <?= $inscriptions_boursiers ?>
                </div>
                <div class="stat-label">Boursiers</div>
            </div>
        </div>
    </div>

    <!-- Formulaire Nouvelle Inscription -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-plus-circle text-success"></i>
                Nouvelle Inscription
            </h3>
        </div>
        <div class="card-body">
            <form method="POST" id="inscriptionForm">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">
                            Session <span class="required">*</span>
                        </label>
                        <select name="reference_session" class="form-select" required>
                            <option value="">Sélectionner une session...</option>
                            <?php foreach ($sessions as $session): ?>
                            <option value="<?= htmlspecialchars($session['reference']) ?>" <?= $session['reference'] == ($derniere_session ? $derniere_session['reference'] : '') ? 'selected' : '' ?>>
                                <?= htmlspecialchars($session['titre']) ?> (<?= htmlspecialchars($session['periode']) ?>) - <?= htmlspecialchars($session['reference']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">
                            Niveau <span class="required">*</span>
                        </label>
                        <select name="niveau" class="form-select" required>
                            <option value="">Sélectionner...</option>
                            <option value="A1">A1 - Débutant</option>
                            <option value="A2">A2 - Élémentaire</option>
                            <option value="B1">B1 - Intermédiaire</option>
                            <option value="B2">B2 - Avancé</option>
                            <option value="C1">C1 - Autonome</option>
                            <option value="C2">C2 - Maîtrise</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Catégorie <span class="required">*</span>
                        </label>
                        <select name="categorie" class="form-select" required>
                            <option value="Adhérents">Adhérents</option>
                            <option value="Non adhérents">Non adhérents</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Montant (Ar) <span class="required">*</span>
                        </label>
                        <input type="number" name="montant" class="form-control" min="0" step="1000" required placeholder="Ex: 150000">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Statut Paiement <span class="required">*</span>
                        </label>
                        <select name="statut_paiement" class="form-select" required>
                            <option value="Payé">✅ Payé</option>
                            <option value="Avancé">⏳ Avancé</option>
                            <option value="Boursier">🎓 Boursier</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Nom Client <span class="required">*</span>
                        </label>
                        <input type="text" name="nom_client" class="form-control" required placeholder="Nom de famille">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Prénom Client</label>
                        <input type="text" name="prenom_client" class="form-control" placeholder="Prénom">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Profession</label>
                        <input type="text" name="profession" class="form-control" placeholder="Profession">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Date de Naissance <span class="required">*</span>
                        </label>
                        <input type="date" name="date_naissance" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Lieu de Naissance</label>
                        <input type="text" name="lieu_naissance" class="form-control" placeholder="Lieu de naissance">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Sexe <span class="required">*</span>
                        </label>
                        <select name="sexe" class="form-select" required>
                            <option value="M">Masculin</option>
                            <option value="F">Féminin</option>
                        </select>
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Adresse</label>
                        <textarea name="adresse" class="form-control" rows="2" placeholder="Adresse complète"></textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Contact</label>
                        <input type="tel" name="contact" class="form-control" placeholder="+261 XX XXX XXXX">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" name="creer_inscription" class="btn btn-success">
                        <i class="fas fa-check-circle"></i>
                        Créer l'Inscription
                    </button>
                    <button type="reset" class="btn btn-outline-primary">
                        <i class="fas fa-redo"></i>
                        Réinitialiser
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Liste des Inscriptions -->
    <div class="card">
        <div class="card-header">
            <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
                <h3 class="card-title">
                    <i class="fas fa-list"></i>
                    Historique des Inscriptions (<?= $total_inscriptions ?>)
                </h3>
                <div class="d-flex gap-2">
                    <input type="search" id="searchTable" class="form-control" placeholder="Rechercher..." style="width: 250px; height: 36px;">
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table" id="inscriptionsTable">
                    <thead>
                        <tr>
                            <th>Référence</th>
                            <th>Client</th>
                            <th>Niveau</th>
                            <th>Session</th>
                            <th>Montant Total</th>
                            <th>Montant à Payer</th>
                            <th>Statut Paiement</th>
                            <th>Date Inscription</th>
                            <th style="min-width: 120px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($inscriptions)): ?>
                            <tr>
                                <td colspan="9">
                                    <div class="empty-state">
                                        <i class="fas fa-user-graduate empty-icon"></i>
                                        <div style="font-size: 1.1rem; font-weight: 500; color: var(--gray-600);">
                                            Aucune inscription enregistrée
                                        </div>
                                        <small class="text-muted">Créez votre première inscription ci-dessus</small>
                                    </div>
                                </td>
                            </tr>
                        <?php else: foreach ($inscriptions as $i): ?>
                        <tr>
                            <td>
                                <code><?= htmlspecialchars($i['reference']) ?></code>
                            </td>
                            <td>
                                <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                    <?= htmlspecialchars(trim(($i['prenom_client'] ? $i['prenom_client'] . ' ' : '') . $i['nom_client'])) ?>
                                </div>
                                <?php if($i['contact']): ?>
                                <small class="text-muted">
                                    <i class="fas fa-phone" style="font-size: 0.625rem;"></i>
                                    <?= htmlspecialchars($i['contact']) ?>
                                </small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-primary">
                                    <?= htmlspecialchars($i['niveau']) ?>
                                </span>
                            </td>
                            <td>
                                <div style="font-weight: 500; margin-bottom: 0.125rem;">
                                    <?= htmlspecialchars($i['titre_session']) ?>
                                </div>
                                <small class="text-muted">
                                    <?= htmlspecialchars($i['periode']) ?>
                                </small>
                            </td>
                            <td>
                                <strong class="text-success">
                                    <?= number_format($i['montant'], 0, ',', ' ') ?> Ar
                                </strong>
                            </td>
                            <td>
                                <strong class="text-warning">
                                    <?php 
                                    $montant_restant = $i['montant_restant'] ?? $i['montant'];
                                    $montant_a_payer = 0;
                                    if ($i['statut_paiement'] == 'Avancé') {
                                        $montant_a_payer = $montant_restant;
                                    }
                                    echo number_format($montant_a_payer, 0, ',', ' ') . ' Ar';
                                    ?>
                                </strong>
                            </td>
                            <td>
                                <?php $statut_paiement = $i['statut_paiement']; ?>
                                <span class="badge <?= $statut_paiement == 'Payé' ? 'badge-paye' : ($statut_paiement == 'Avancé' ? 'badge-avance' : 'badge-boursier') ?>">
                                    <?php if($statut_paiement == 'Payé'): ?>
                                        <i class="fas fa-check-circle"></i>
                                    <?php elseif($statut_paiement == 'Avancé'): ?>
                                        <i class="fas fa-clock"></i>
                                    <?php else: ?>
                                        <i class="fas fa-graduation-cap"></i>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($statut_paiement) ?>
                                </span>
                            </td>
                            <td style="white-space: nowrap;">
                                <div style="font-weight: 600; font-size: 0.8125rem;">
                                    <?= date('d/m/Y', strtotime($i['date_inscription'])) ?>
                                </div>
                                <small class="text-muted">
                                    <?= date('H:i', strtotime($i['date_inscription'])) ?>
                                </small>
                            </td>
                            <td>
                                <div class="d-flex gap-1 flex-wrap">
                                    <?php if ($i['statut_paiement'] == 'Avancé'): ?>
                                    <!-- Enregistrer paiement partiel -->
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="id_inscription" value="<?= $i['id_inscription'] ?>">
                                        <?php $montant_restant = $i['montant_restant'] ?? $i['montant']; ?>
                                        <input type="number" name="paiement_aujourdhui" 
                                               class="form-control" 
                                               placeholder="Montant"
                                               style="width: 80px; height: 30px; padding: 0.25rem 0.5rem; font-size: 0.75rem; display: inline-block;" 
                                               min="1" max="<?= max(1, $montant_restant) ?>" step="1"
                                               required>
                                        <button type="submit" name="enregistrer_paiement" class="btn btn-warning btn-sm" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
                                            <i class="fas fa-coins"></i>
                                            Payer
                                        </button>
                                    </form>
                                    <small class="text-muted" style="display: block; font-size: 0.625rem;">
                                        Reste: <strong class="text-danger"><?= number_format($montant_restant, 0, ',', ' ') ?> Ar</strong>
                                    </small>
                                    <?php endif; ?>
                                    
                                    <!-- Changer statut paiement -->
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="id_inscription" value="<?= $i['id_inscription'] ?>">
                                        <input type="hidden" name="changer_statut" value="1">
                                        <select name="nouveau_statut" 
                                                onchange="if(confirm('Changer le statut de paiement ?')) this.form.submit();" 
                                                class="form-select status-select">
                                            <option value="Payé" <?= $i['statut_paiement']=='Payé'?'selected':''?>>
                                                ✅ Payé
                                            </option>
                                            <option value="Avancé" <?= $i['statut_paiement']=='Avancé'?'selected':''?>>
                                                ⏳ Avancé
                                            </option>
                                            <option value="Boursier" <?= $i['statut_paiement']=='Boursier'?'selected':''?>>
                                                🎓 Boursier
                                            </option>
                                        </select>
                                    </form>
                                    
                                    <!-- Supprimer inscription -->
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette inscription ? Cette action est irréversible.');">
                                        <input type="hidden" name="id_inscription" value="<?= $i['id_inscription'] ?>">
                                        <button type="submit" name="supprimer_inscription" class="btn btn-danger btn-sm" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
                                            <i class="fas fa-trash"></i>
                                            Suppr
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="<?= ASSETS_URL ?>/libs/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // === RECHERCHE DANS TABLE ===
    const searchInput = document.getElementById('searchTable');
    const table = document.getElementById('inscriptionsTable');
    
    if (searchInput && table) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = table.querySelectorAll('tbody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
    }
    
    // === VALIDATION FORMULAIRE ===
    const form = document.getElementById('inscriptionForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const nom = form.nom_client.value.trim();
            const session = form.reference_session.value;
            const montant = parseFloat(form.montant.value);
            const dateNaissance = form.date_naissance.value;
            
            if (!session) {
                e.preventDefault();
                alert('❌ Veuillez sélectionner une session.');
                return false;
            }
            
            if (!nom || !dateNaissance) {
                e.preventDefault();
                alert('❌ Veuillez remplir tous les champs obligatoires');
                return false;
            }
            
            if (montant < 0) {
                e.preventDefault();
                alert('❌ Le montant ne peut pas être négatif');
                return false;
            }
            
            if (!confirm(`Créer l'inscription pour "${nom}" ?`)) {
                e.preventDefault();
                return false;
            }
        });
    }
    
    // === CONFIRMATION CHANGEMENT STATUT ===
    document.querySelectorAll('.status-select').forEach(select => {
        const originalValue = select.value;
        
        select.addEventListener('change', function() {
            if (!confirm('Confirmer le changement de statut de paiement ?')) {
                this.value = originalValue;
                return false;
            }
        });
    });
});
</script>
</body>
</html>