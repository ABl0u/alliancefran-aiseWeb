<?php
/**
 * logistique/location.php - Gestion Locations avec Journal Direction OPTIMISÉ
 * ✅ Paiements partiels sans doublons
 * ✅ Journal Direction avec traçabilité complète
 * ✅ Validation stricte des montants
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Accueil') {
    header('Location: ' . APP_URL . '/auth/login.php'); 
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_responsable = SessionManager::getUserId();
$active_page = 'location';

// === MISE À JOUR BDD + INDEXES ===
$sql_updates = [
    "ALTER TABLE locations_materiels 
     ADD COLUMN montant_paye DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Montant déjà payé',
     ADD COLUMN reste_payer DECIMAL(10,2) GENERATED ALWAYS AS (montant_total - montant_paye) STORED,
     ADD COLUMN statut_paiement_detaille ENUM('Impayé', 'Avancé', 'Payé') NOT NULL DEFAULT 'Impayé',
     ADD COLUMN date_modification TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP",
     
    "ALTER TABLE journal_direction 
     MODIFY COLUMN source VARCHAR(50) NOT NULL DEFAULT 'Location' COMMENT 'Source opération'",
     
    "CREATE INDEX IF NOT EXISTS idx_location_ref ON locations_materiels(reference)",
    "CREATE INDEX IF NOT EXISTS idx_journal_ref ON journal_direction(reference_id, source)"
];
foreach ($sql_updates as $sql) {
    try {
        $db->exec($sql);
    } catch (PDOException $e) {
        // Ignorer les erreurs si colonne existe déjà
    }
}

// === GÉNÉRATION RÉFÉRENCE AUTO ===
function genererRefLocation($db, $id_etablissement) {
    $prefix = 'LOC-' . date('Y') . '-';
    $sql = "SELECT COUNT(*) as count FROM locations_materiels WHERE reference LIKE ? AND id_etablissement = ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$prefix . '%', $id_etablissement]);
    return $prefix . str_pad($stmt->fetch(PDO::FETCH_ASSOC)['count'] + 1, 4, '0', STR_PAD_LEFT);
}

// === CRÉER NOUVELLE LOCATION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['creer_location'])) {
    try {
        $db->beginTransaction();
        
        $reference = genererRefLocation($db, $id_etablissement);
        $ref_materiel = $_POST['ref_materiel'];
        $nom_client = trim($_POST['nom_client']);
        $prenom_client = trim($_POST['prenom_client']);
        $contact_client = trim($_POST['contact_client']);
        $adresse_client = trim($_POST['adresse_client']);
        $nombre = (int)$_POST['nombre'];
        $date_debut = $_POST['date_debut'];
        $date_fin = $_POST['date_fin'];
        $montant_total = (float)$_POST['montant_total'];
        $montant_paye = (float)($_POST['montant_paye'] ?? 0);
        $statut_paiement = $montant_paye >= $montant_total ? 'Payé' : 
                          ($montant_paye > 0 ? 'Avancé' : 'Impayé');
        $statut_location = $_POST['statut_location'];
        $commentaire = trim($_POST['commentaire']);
        
        if (empty($nom_client) || empty($ref_materiel) || $nombre <= 0) {
            throw new Exception('Champs obligatoires manquants');
        }
        
        // Vérifier stock
        $check_stock = $db->prepare("SELECT stock_disponible FROM materiels WHERE ref_materiel = ? AND id_etablissement = ?");
        $check_stock->execute([$ref_materiel, $id_etablissement]);
        $stock = $check_stock->fetchColumn();
        if ($stock < $nombre) {
            throw new Exception("Stock insuffisant : $stock disponible(s)");
        }
        
        // Insérer location
        $sql = "INSERT INTO locations_materiels (
            reference, ref_materiel, nom_client, prenom_client, contact_client, adresse_client, 
            nombre, date_debut, date_fin, montant_total, montant_paye, statut_paiement_detaille, 
            statut_location, commentaire, id_responsable, id_etablissement, date_creation
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $reference, $ref_materiel, $nom_client, $prenom_client, $contact_client, 
            $adresse_client, $nombre, $date_debut, $date_fin, $montant_total, $montant_paye, 
            $statut_paiement, $statut_location, $commentaire, $id_responsable, $id_etablissement
        ]);

        $id_location = $db->lastInsertId();
        $client_complet = trim(($prenom_client ? $prenom_client . ' ' : '') . $nom_client);
        
        // ✅ JOURNAL DIRECTION - Création location
        if ($montant_paye > 0) {
            $commentaire_journal = sprintf(
                "Création location %s - %s | Acompte: %s Ar | Total: %s Ar | Reste: %s Ar",
                $reference,
                $ref_materiel,
                number_format($montant_paye, 0, ',', ' '),
                number_format($montant_total, 0, ',', ' '),
                number_format($montant_total - $montant_paye, 0, ',', ' ')
            );
            
            $stmtJournal = $db->prepare("
                INSERT INTO journal_direction 
                (source, reference_id, type_operation, montant, beneficiaire, 
                 commentaire, id_responsable, date_operation, id_etablissement, exercice)
                VALUES ('Location', ?, 'Entrée', ?, ?, ?, ?, CURDATE(), ?, YEAR(CURDATE()))
            ");
            $stmtJournal->execute([
                $id_location, $montant_paye, $client_complet, 
                $commentaire_journal, $id_responsable, $id_etablissement
            ]);
        }
        
        // Mettre à jour stock
        $db->prepare("UPDATE materiels SET stock_disponible = stock_disponible - ? WHERE ref_materiel = ? AND id_etablissement = ?")
           ->execute([$nombre, $ref_materiel, $id_etablissement]);
        
        // Historique matériels
        $db->prepare("INSERT INTO historique_materiels (ref_materiel, type_action, destinataire, nombre, details, id_responsable, id_etablissement) 
                     VALUES (?, 'Location', ?, ?, ?, ?, ?)")
           ->execute([$ref_materiel, $nom_client, $nombre, "Location $reference", $id_responsable, $id_etablissement]);
        
        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Location créée avec succès ! Référence: <strong>$reference</strong>";
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur: ' . $e->getMessage();
    }
}

// === ENREGISTRER PAIEMENT PARTIEL ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enregistrer_paiement'])) {
    try {
        $db->beginTransaction();
        
        $id_location = (int)$_POST['id_location'];
        $paiement_aujourdhui = (float)$_POST['paiement_aujourdhui'];
        
        if ($paiement_aujourdhui <= 0) {
            throw new Exception('Montant paiement invalide');
        }
        
        // Récupérer infos location avec verrouillage pour éviter doublons
        $stmt = $db->prepare("
            SELECT lm.montant_total, lm.montant_paye, lm.reference, lm.nom_client, lm.prenom_client, lm.reste_payer
            FROM locations_materiels lm
            WHERE lm.id_location = ? AND lm.id_etablissement = ?
            FOR UPDATE
        ");
        $stmt->execute([$id_location, $id_etablissement]);
        $location = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$location) {
            throw new Exception('Location introuvable');
        }
        
        // Validation montant
        if ($paiement_aujourdhui > $location['reste_payer']) {
            throw new Exception("Montant trop élevé ! Reste à payer: " . number_format($location['reste_payer'], 0, ',', ' ') . " Ar");
        }
        
        // Calculer nouveau montant payé
        $nouveau_paye = $location['montant_paye'] + $paiement_aujourdhui;
        $nouveau_reste = $location['montant_total'] - $nouveau_paye;
        
        // Déterminer statut
        if ($nouveau_reste <= 0) {
            $statut = 'Payé';
        } elseif ($nouveau_paye > 0) {
            $statut = 'Avancé';
        } else {
            $statut = 'Impayé';
        }
        
        // ✅ Mise à jour location (montant_paye uniquement, reste_payer est calculé automatiquement)
        $db->prepare("
            UPDATE locations_materiels 
            SET montant_paye = ?, statut_paiement_detaille = ?, date_modification = NOW()
            WHERE id_location = ? AND id_etablissement = ?
        ")->execute([$nouveau_paye, $statut, $id_location, $id_etablissement]);
        
        // ✅ JOURNAL DIRECTION - Paiement partiel avec référence UNIQUE
        $client_complet = trim(($location['prenom_client'] ? $location['prenom_client'] . ' ' : '') . $location['nom_client']);
        $commentaire_paiement = sprintf(
            "Paiement partiel %s - Versement: %s Ar | Total payé: %s Ar | Reste: %s Ar",
            $location['reference'],
            number_format($paiement_aujourdhui, 0, ',', ' '),
            number_format($nouveau_paye, 0, ',', ' '),
            number_format($nouveau_reste, 0, ',', ' ')
        );
        
        $stmtJournal = $db->prepare("
            INSERT INTO journal_direction 
            (source, reference_id, type_operation, montant, beneficiaire, 
             commentaire, id_responsable, date_operation, id_etablissement, exercice)
            VALUES ('Location', ?, 'Entrée', ?, ?, ?, ?, CURDATE(), ?, YEAR(CURDATE()))
        ");
        $stmtJournal->execute([
            $id_location, 
            $paiement_aujourdhui, 
            $client_complet, 
            $commentaire_paiement,
            $id_responsable, 
            $id_etablissement
        ]);
        
        $db->commit();
        
        // Message de succès détaillé
        $msg_success = "✅ <strong>Paiement enregistré avec succès !</strong><br>";
        $msg_success .= "• Versement: <strong>" . number_format($paiement_aujourdhui, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "• Total payé: <strong>" . number_format($nouveau_paye, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "• Reste à payer: <strong class='text-" . ($nouveau_reste > 0 ? 'danger' : 'success') . "'>" . number_format($nouveau_reste, 0, ',', ' ') . " Ar</strong>";
        
        $_SESSION['flash']['success'][] = $msg_success;
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur: ' . $e->getMessage();
    }
}

// === CHANGER STATUT LOCATION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['changer_statut'])) {
    try {
        $db->beginTransaction();
        
        $id_location = (int)$_POST['id_location'];
        $nouveau_statut = $_POST['nouveau_statut'];
        $ref_materiel = $_POST['ref_materiel'];
        $nombre = (int)$_POST['nombre'];
        
        if ($nouveau_statut == 'Terminée') {
            $db->prepare("UPDATE materiels SET stock_disponible = stock_disponible + ? WHERE ref_materiel = ? AND id_etablissement = ?")
               ->execute([$nombre, $ref_materiel, $id_etablissement]);
        }
        
        $db->prepare("UPDATE locations_materiels SET statut_location = ?, date_modification = NOW() WHERE id_location = ? AND id_etablissement = ?")
           ->execute([$nouveau_statut, $id_location, $id_etablissement]);
        
        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Statut location mis à jour avec succès !";
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur mise à jour location';
    }
}

// === Flash messages ===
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
$materiels_disponibles = $db->query("
    SELECT ref_materiel, nom, montant_location, stock_disponible 
    FROM materiels 
    WHERE id_etablissement = $id_etablissement AND stock_disponible > 0 
    ORDER BY nom
")->fetchAll(PDO::FETCH_ASSOC);

$locations = $db->query("
    SELECT lm.*, m.nom as nom_materiel, m.montant_location
    FROM locations_materiels lm 
    JOIN materiels m ON lm.ref_materiel = m.ref_materiel
    WHERE lm.id_etablissement = $id_etablissement 
    ORDER BY lm.date_creation DESC
")->fetchAll(PDO::FETCH_ASSOC);

$total_ca = array_sum(array_column($locations, 'montant_total'));
$total_paye = array_sum(array_column($locations, 'montant_paye'));
$reste_global = $total_ca - $total_paye;

$locations_encours = 0;
$locations_impayees = 0;
foreach ($locations as $l) {
    if ($l['statut_location'] == 'En cours') $locations_encours++;
    $statut_paiement = $l['statut_paiement_detaille'] ?? $l['statut_paiement'] ?? 'Impayé';
    if ($statut_paiement == 'Impayé') $locations_impayees++;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Locations Matériels - <?= APP_NAME ?></title>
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
        
        .stat-ca .stat-icon { background: rgba(16, 185, 129, 0.12); color: var(--success); }
        .stat-paye .stat-icon { background: rgba(59, 130, 246, 0.12); color: var(--info); }
        .stat-reste .stat-icon { background: rgba(245, 158, 11, 0.12); color: var(--warning); }
        .stat-impaye .stat-icon { background: rgba(239, 68, 68, 0.12); color: var(--danger); }
        
        .stat-reste-alert { animation: pulseWarn 2s ease-in-out infinite; }
        @keyframes pulseWarn {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.02); }
        }
        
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
        
        .btn-warning {
            background: linear-gradient(135deg, var(--warning), #d97706);
            color: white; box-shadow: 0 2px 8px rgba(245,158,11,0.25);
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
            animation: badgePulse 2s ease-in-out infinite;
        }
        
        .badge-impaye {
            background: rgba(239, 68, 68, 0.12); 
            color: var(--danger); 
            border-color: rgba(239, 68, 68, 0.3);
        }
        
        @keyframes badgePulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }
        
        .bg-primary { background: var(--af-blue) !important; color: white; border-color: var(--af-blue); }
        .bg-success { background: var(--success) !important; color: white; border-color: var(--success); }
        .bg-danger { background: var(--danger) !important; color: white; border-color: var(--danger); }
        .bg-info { background: var(--info) !important; color: white; border-color: var(--info); }
        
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
        .stat-card:nth-child(4) { animation-delay: 0.2s; }
        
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
                    <i class="fas fa-handshake"></i>
                    Gestion des Locations
                </h1>
                <div class="page-meta">
                    <div class="page-meta-item">
                        <i class="fas fa-calendar-check text-primary"></i>
                        <?= count($locations) ?> locations
                    </div>
                    <div class="page-meta-item">
                        <i class="fas fa-clock text-warning"></i>
                        <?= $locations_encours ?> en cours
                    </div>
                    <div class="page-meta-item">
                        <i class="fas fa-exclamation-triangle text-danger"></i>
                        <?= $locations_impayees ?> impayées
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
                    <i class="fas fa-print"></i>
                    Imprimer
                </button>
                <a href="inventaire.php" class="btn btn-primary btn-sm">
                    <i class="fas fa-boxes"></i>
                    Inventaire
                </a>
            </div>
        </div>
    </div>

    <!-- Stats Ultra Compact -->
    <div class="stats-grid">
        <div class="stat-card stat-ca">
            <div class="stat-icon">
                <i class="fas fa-coins"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value">
                    <?= number_format($total_ca / 1000, 0) ?>k
                    <span style="font-size: 0.75rem; font-weight: 500;">Ar</span>
                </div>
                <div class="stat-label">Chiffre d'Affaires</div>
            </div>
        </div>

        <div class="stat-card stat-paye">
            <div class="stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value">
                    <?= number_format($total_paye / 1000, 0) ?>k
                    <span style="font-size: 0.75rem; font-weight: 500;">Ar</span>
                </div>
                <div class="stat-label">Montant Payé</div>
            </div>
        </div>

        <div class="stat-card stat-reste <?= $reste_global > 0 ? 'stat-reste-alert' : '' ?>">
            <div class="stat-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value" style="color: var(--warning);">
                    <?= number_format($reste_global / 1000, 0) ?>k
                    <span style="font-size: 0.75rem; font-weight: 500;">Ar</span>
                </div>
                <div class="stat-label">Reste à Payer</div>
            </div>
        </div>

        <div class="stat-card stat-impaye">
            <div class="stat-icon">
                <i class="fas fa-times-circle"></i>
            </div>
            <div class="stat-content">
                <div class="stat-value"><?= $locations_impayees ?></div>
                <div class="stat-label">Locations Impayées</div>
            </div>
        </div>
    </div>

    <!-- Formulaire Nouvelle Location -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-plus-circle text-success"></i>
                Nouvelle Location
            </h3>
        </div>
        <div class="card-body">
            <form method="POST" id="locationForm">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">
                            Matériel <span class="required">*</span>
                        </label>
                        <select name="ref_materiel" class="form-select" required id="materielSelect">
                            <option value="">Sélectionner...</option>
                            <?php foreach ($materiels_disponibles as $mat): ?>
                                <option value="<?= htmlspecialchars($mat['ref_materiel']) ?>" 
                                        data-prix="<?= $mat['montant_location'] ?>"
                                        data-stock="<?= $mat['stock_disponible'] ?>">
                                    <?= htmlspecialchars($mat['nom']) ?> 
                                    (<?= $mat['stock_disponible'] ?> dispo | <?= number_format($mat['montant_location'], 0, ',', ' ') ?> Ar/j)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Nom Client <span class="required">*</span>
                        </label>
                        <input type="text" name="nom_client" class="form-control" required placeholder="Nom du client">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Prénom Client</label>
                        <input type="text" name="prenom_client" class="form-control" placeholder="Prénom (optionnel)">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Contact</label>
                        <input type="tel" name="contact_client" class="form-control" placeholder="+261 XX XXX XXXX">
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Adresse Client</label>
                        <textarea name="adresse_client" class="form-control" rows="2" placeholder="Adresse complète du client"></textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Quantité <span class="required">*</span>
                        </label>
                        <input type="number" name="nombre" class="form-control" min="1" value="1" required id="quantiteInput">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Date Début <span class="required">*</span>
                        </label>
                        <input type="date" name="date_debut" class="form-control" value="<?= date('Y-m-d') ?>" required id="dateDebut">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Date Fin <span class="required">*</span>
                        </label>
                        <input type="date" name="date_fin" class="form-control" required id="dateFin">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Montant Total (Ar) <span class="required">*</span>
                        </label>
                        <input type="number" name="montant_total" class="form-control" min="0" step="1000" required id="montantTotal" readonly style="background: var(--gray-50); font-weight: 700; color: var(--success);">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Acompte Payé (Ar)</label>
                        <input type="number" name="montant_paye" class="form-control" min="0" step="1000" value="0" id="montantPaye">
                        <small class="text-muted d-block mt-1" id="resteInfo">Reste: 0 Ar</small>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Statut Paiement</label>
                        <select name="statut_paiement" class="form-select" id="statutPaiement">
                            <option value="Impayé">❌ Impayé</option>
                            <option value="Avancé">⏳ Avancé</option>
                            <option value="Payé">✅ Payé</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Statut Location</label>
                        <select name="statut_location" class="form-select">
                            <option value="En cours" selected>🔄 En cours</option>
                            <option value="Terminée">✅ Terminée</option>
                            <option value="Prolongée">⏳ Prolongée</option>
                            <option value="Impayée">❌ Impayée</option>
                        </select>
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Commentaire</label>
                        <textarea name="commentaire" class="form-control" rows="2" placeholder="Notes ou remarques sur la location"></textarea>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" name="creer_location" class="btn btn-success">
                        <i class="fas fa-check-circle"></i>
                        Créer la Location
                    </button>
                    <button type="reset" class="btn btn-outline-primary">
                        <i class="fas fa-redo"></i>
                        Réinitialiser
                    </button>
                    <a href="inventaire.php" class="btn btn-outline-primary">
                        <i class="fas fa-arrow-left"></i>
                        Retour Inventaire
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Liste des Locations -->
    <div class="card">
        <div class="card-header">
            <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
                <h3 class="card-title">
                    <i class="fas fa-list"></i>
                    Historique des Locations (<?= count($locations) ?>)
                </h3>
                <div class="d-flex gap-2">
                    <input type="search" id="searchTable" class="form-control" placeholder="Rechercher..." style="width: 250px; height: 36px;">
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table" id="locationsTable">
                    <thead>
                        <tr>
                            <th>Matériel</th>
                            <th>Client</th>
                            <th>Qté</th>
                            <th>Période</th>
                            <th>Total à Payer</th>
                            <th>Payé</th>
                            <th>Reste</th>
                            <th>Statut Paiement</th>
                            <th>Statut Location</th>
                            <th>Date</th>
                            <th style="min-width: 180px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($locations)): ?>
                            <tr>
                                <td colspan="12">
                                    <div class="empty-state">
                                        <i class="fas fa-inbox empty-icon"></i>
                                        <div style="font-size: 1.1rem; font-weight: 500; color: var(--gray-600);">
                                            Aucune location enregistrée
                                        </div>
                                        <small class="text-muted">Créez votre première location ci-dessus</small>
                                    </div>
                                </td>
                            </tr>
                        <?php else: foreach ($locations as $loc): ?>
                        <tr>
                            
                            <td>
                                <div style="font-weight: 700; margin-bottom: 0.125rem;">
                                    <?= htmlspecialchars($loc['nom_materiel']) ?>
                                </div>
                                <small class="text-muted">
                                    <?= number_format($loc['montant_location'], 0, ',', ' ') ?> Ar/j
                                </small>
                            </td>
                            <td>
                                <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                    <?= htmlspecialchars(trim(($loc['prenom_client'] ? $loc['prenom_client'] . ' ' : '') . $loc['nom_client'])) ?>
                                </div>
                                <?php if($loc['contact_client']): ?>
                                <small class="text-muted">
                                    <i class="fas fa-phone" style="font-size: 0.625rem;"></i>
                                    <?= htmlspecialchars($loc['contact_client']) ?>
                                </small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-primary"><?= $loc['nombre'] ?></span>
                            </td>
                            <td style="white-space: nowrap;">
                                <small>
                                    <strong><?= date('d/m', strtotime($loc['date_debut'])) ?></strong>
                                    <i class="fas fa-arrow-right" style="font-size: 0.625rem; margin: 0 0.25rem;"></i>
                                    <?= date('d/m/Y', strtotime($loc['date_fin'])) ?>
                                </small>
                            </td>
                            <td>
                                <strong class="text-success">
                                    <?= number_format($loc['montant_total'], 0, ',', ' ') ?> Ar
                                </strong>
                            </td>
                            <td>
                                <span class="badge bg-info">
                                    <?= number_format($loc['montant_paye'], 0, ',', ' ') ?> Ar
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $loc['reste_payer'] > 0 ? 'bg-danger' : 'bg-success' ?>">
                                    <?= number_format($loc['reste_payer'], 0, ',', ' ') ?> Ar
                                </span>
                            </td>
                            <td>
                                <?php $statut_paiement_detaille = $loc['statut_paiement_detaille'] ?? $loc['statut_paiement'] ?? 'Impayé'; ?>
                                <span class="badge <?= $statut_paiement_detaille == 'Payé' ? 'badge-paye' : ($statut_paiement_detaille == 'Avancé' ? 'badge-avance' : 'badge-impaye') ?>">
                                    <?php if($statut_paiement_detaille == 'Payé'): ?>
                                        <i class="fas fa-check-circle"></i>
                                    <?php elseif($statut_paiement_detaille == 'Avancé'): ?>
                                        <i class="fas fa-clock"></i>
                                    <?php else: ?>
                                        <i class="fas fa-times-circle"></i>
                                    <?php endif; ?>
                                    <?= $statut_paiement_detaille ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $loc['statut_location'] == 'En cours' ? 'bg-info' : ($loc['statut_location'] == 'Terminée' ? 'badge-paye' : 'badge-impaye') ?>">
                                    <?= htmlspecialchars($loc['statut_location']) ?>
                                </span>
                            </td>
                            <td style="white-space: nowrap;">
                                <div style="font-weight: 600; font-size: 0.8125rem;">
                                    <?= date('d/m/Y', strtotime($loc['date_creation'])) ?>
                                </div>
                                <small class="text-muted">
                                    <?= date('H:i', strtotime($loc['date_creation'])) ?>
                                </small>
                            </td>
                            <td>
                                <!-- Paiement partiel -->
                                <?php if($loc['reste_payer'] > 0): ?>
                                <form method="POST" style="display: flex; gap: 0.25rem; margin-bottom: 0.5rem;" onsubmit="return confirmPaiement(this, <?= $loc['reste_payer'] ?>)">
                                    <input type="hidden" name="id_location" value="<?= $loc['id_location'] ?>">
                                    <input type="number" name="paiement_aujourdhui" 
                                           class="form-control paiement-input" 
                                           placeholder="Montant"
                                           style="width: 90px; height: 30px; padding: 0.25rem 0.5rem; font-size: 0.75rem;" 
                                           data-reste="<?= $loc['reste_payer'] ?>"
                                           required>
                                    <button type="submit" name="enregistrer_paiement" class="btn btn-warning btn-sm" style="padding: 0.25rem 0.625rem; font-size: 0.75rem;">
                                        <i class="fas fa-coins"></i>
                                        Payer
                                    </button>
                                </form>
                                <small class="text-muted" style="display: block; font-size: 0.625rem;">
                                    Reste: <strong class="text-danger"><?= number_format($loc['reste_payer'], 0, ',', ' ') ?> Ar</strong>
                                </small>
                                <?php endif; ?>
                                
                                <!-- Changer statut -->
                                <form method="POST">
                                    <input type="hidden" name="id_location" value="<?= $loc['id_location'] ?>">
                                    <input type="hidden" name="ref_materiel" value="<?= $loc['ref_materiel'] ?>">
                                    <input type="hidden" name="nombre" value="<?= $loc['nombre'] ?>">
                                    <input type="hidden" name="changer_statut" value="1">
                                    <select name="nouveau_statut" 
                                            onchange="if(confirm('Changer le statut de cette location ?')) this.form.submit();" 
                                            class="form-select status-select">
                                        <option value="En cours" <?= $loc['statut_location']=='En cours'?'selected':''?>>
                                            🔄 En cours
                                        </option>
                                        <option value="Terminée" <?= $loc['statut_location']=='Terminée'?'selected':''?>>
                                            ✅ Terminée
                                        </option>
                                        <option value="Prolongée" <?= $loc['statut_location']=='Prolongée'?'selected':''?>>
                                            ⏳ Prolongée
                                        </option>
                                        <option value="Impayée" <?= $loc['statut_location']=='Impayée'?'selected':''?>>
                                            ❌ Impayée
                                        </option>
                                    </select>
                                </form>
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
    // === CALCUL AUTOMATIQUE MONTANT ===
    const materielSelect = document.getElementById('materielSelect');
    const quantiteInput = document.getElementById('quantiteInput');
    const dateDebut = document.getElementById('dateDebut');
    const dateFin = document.getElementById('dateFin');
    const montantTotal = document.getElementById('montantTotal');
    const montantPaye = document.getElementById('montantPaye');
    const resteInfo = document.getElementById('resteInfo');
    const statutPaiement = document.getElementById('statutPaiement');
    
    function calculerMontant() {
        const selectedOption = materielSelect?.selectedOptions[0];
        const prixJour = parseFloat(selectedOption?.dataset.prix || 0);
        const quantite = parseInt(quantiteInput?.value || 1);
        const debut = new Date(dateDebut?.value || Date.now());
        const fin = new Date(dateFin?.value || Date.now());
        
        // Calcul nombre de jours
        const millisecondes = fin - debut;
        const jours = Math.max(1, Math.ceil(millisecondes / (1000 * 60 * 60 * 24)));
        
        // Calcul montant total
        const total = prixJour * quantite * jours;
        const totalArrondi = Math.round(total / 1000) * 1000;
        
        if (montantTotal) {
            montantTotal.value = totalArrondi || 0;
            updateResteAPayer();
        }
    }
    
    function updateResteAPayer() {
        const total = parseFloat(montantTotal.value || 0);
        const paye = parseFloat(montantPaye.value || 0);
        const reste = total - paye;
        
        if (resteInfo) {
            resteInfo.textContent = `Reste: ${reste.toLocaleString('fr-FR')} Ar`;
            resteInfo.style.color = reste > 0 ? 'var(--danger)' : 'var(--success)';
            resteInfo.style.fontWeight = '600';
        }
        
        // Auto-update statut paiement
        if (statutPaiement) {
            if (paye >= total && total > 0) {
                statutPaiement.value = 'Payé';
            } else if (paye > 0) {
                statutPaiement.value = 'Avancé';
            } else {
                statutPaiement.value = 'Impayé';
            }
        }
    }
    
    // Event listeners
    materielSelect?.addEventListener('change', calculerMontant);
    quantiteInput?.addEventListener('input', calculerMontant);
    dateDebut?.addEventListener('change', calculerMontant);
    dateFin?.addEventListener('change', calculerMontant);
    montantPaye?.addEventListener('input', updateResteAPayer);
    
    // Calcul initial
    calculerMontant();
    
    // === RECHERCHE DANS TABLE ===
    const searchInput = document.getElementById('searchTable');
    const table = document.getElementById('locationsTable');
    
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
    
    // === VALIDATION STOCK ===
    const form = document.getElementById('locationForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const selectedOption = materielSelect?.selectedOptions[0];
            const stock = parseInt(selectedOption?.dataset.stock || 0);
            const quantite = parseInt(quantiteInput?.value || 0);
            
            if (quantite > stock) {
                e.preventDefault();
                alert(`❌ Stock insuffisant ! Disponible: ${stock}, Demandé: ${quantite}`);
                quantiteInput.focus();
                return false;
            }
            
            // Confirmation avant création
            if (!confirm(`Créer cette location de ${quantite} matériel(s) pour un montant de ${montantTotal.value} Ar ?`)) {
                e.preventDefault();
                return false;
            }
        });
    }
    
    // === ANIMATION STATS AU CHARGEMENT ===
    const animateValue = (element, start, end, duration) => {
        const startTime = performance.now();
        
        const animate = (currentTime) => {
            const elapsed = currentTime - startTime;
            const progress = Math.min(elapsed / duration, 1);
            const easeOutQuart = 1 - Math.pow(1 - progress, 4);
            const current = Math.floor(start + (end - start) * easeOutQuart);
            
            element.textContent = current + 'k';
            
            if (progress < 1) {
                requestAnimationFrame(animate);
            }
        };
        
        requestAnimationFrame(animate);
    };
    
    // Animer les valeurs des stats
    document.querySelectorAll('.stat-value').forEach(el => {
        const text = el.childNodes[0]?.textContent?.trim();
        if (text && text.includes('k')) {
            const value = parseInt(text.replace('k', ''));
            if (!isNaN(value) && value > 0) {
                el.childNodes[0].textContent = '0k';
                setTimeout(() => animateValue(el.childNodes[0], 0, value, 1200), 100);
            }
        }
    });
    
    // === AUTO-REFRESH (toutes les 5 minutes) ===
    let autoRefreshEnabled = false;
    const autoRefreshInterval = 300000; // 5 minutes
    
    if (autoRefreshEnabled) {
        setInterval(() => {
            console.log('Auto-refresh des données...');
            // window.location.reload();
        }, autoRefreshInterval);
    }
    
    // === CONFIRMATION CHANGEMENT STATUT ===
    document.querySelectorAll('.status-select').forEach(select => {
        const originalValue = select.value;
        
        select.addEventListener('change', function() {
            if (!confirm('Confirmer le changement de statut ?')) {
                this.value = originalValue;
                return false;
            }
        });
    });
});

// === FONCTION PRINT OPTIMISÉE ===
window.addEventListener('beforeprint', function() {
    document.querySelectorAll('.btn, .form-actions, .status-select').forEach(el => {
        el.style.display = 'none';
    });
});

window.addEventListener('afterprint', function() {
    document.querySelectorAll('.btn, .form-actions, .status-select').forEach(el => {
        el.style.display = '';
    });
});
</script>
</body>
</html>