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
$active_page = 'examens';

// === MISE À JOUR BDD + INDEXES ===
$sql_updates = [
    "ALTER TABLE inscriptions_examens ADD COLUMN date_modification TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP",
    "ALTER TABLE inscriptions_examens ADD COLUMN montant_paye DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Montant déjà payé'",
    "ALTER TABLE inscriptions_examens ADD COLUMN montant_restant DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Montant restant à payer'",
    "CREATE INDEX IF NOT EXISTS idx_insexamens_ref ON inscriptions_examens(reference)",
    "CREATE INDEX IF NOT EXISTS idx_insexamens_session ON inscriptions_examens(reference_session)"
];
foreach ($sql_updates as $sql) {
    try {
        $db->exec($sql);
    } catch (PDOException $e) {
        // Ignorer les erreurs si colonne existe déjà
    }
}

// === RECHERCHER ÉLÈVE EXISTANT ===
$eleve_trouve = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rechercher_eleve'])) {
    $nom_recherche = trim($_POST['nom_recherche'] ?? '');
    $prenom_recherche = trim($_POST['prenom_recherche'] ?? '');
    
    if (!empty($nom_recherche)) {
        // Chercher dans inscriptions_cours d'abord
        $stmt = $db->prepare("
            SELECT nom_client, prenom_client, contact, date_naissance, lieu_naissance, sexe, profession
            FROM inscriptions_cours 
            WHERE id_etablissement = ? AND nom_client LIKE ? AND (prenom_client LIKE ? OR ? = '')
            ORDER BY date_inscription DESC LIMIT 1
        ");
        $stmt->execute([$id_etablissement, '%' . $nom_recherche . '%', '%' . $prenom_recherche . '%', $prenom_recherche]);
        $eleve_trouve = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Si pas trouvé dans cours, chercher dans inscriptions_examens
        if (!$eleve_trouve) {
            $stmt = $db->prepare("
                SELECT nom_client, prenom_client, contact, date_naissance, lieu_naissance, sexe, profession
                FROM inscriptions_examens 
                WHERE id_etablissement = ? AND nom_client LIKE ? AND (prenom_client LIKE ? OR ? = '')
                ORDER BY date_inscription DESC LIMIT 1
            ");
            $stmt->execute([$id_etablissement, '%' . $nom_recherche . '%', '%' . $prenom_recherche . '%', $prenom_recherche]);
            $eleve_trouve = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }
}
function genererRefInscriptionExamen($db, $id_etablissement) {
    $prefix = 'INSEXAMEN-' . date('Y') . '-';
    $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(reference, '-', -1) AS UNSIGNED)), 0) + 1 as next_num FROM inscriptions_examens WHERE reference LIKE ? AND id_etablissement = ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$prefix . '%', $id_etablissement]);
    $next_num = $stmt->fetch(PDO::FETCH_ASSOC)['next_num'];
    return $prefix . str_pad($next_num, 4, '0', STR_PAD_LEFT);
}

// === CRÉER NOUVELLE INSCRIPTION EXAMEN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['creer_inscription'])) {
    try {
        $db->beginTransaction();
        
        $reference = genererRefInscriptionExamen($db, $id_etablissement);
        $reference_session = $_POST['reference_session'];
        $nom_eleve = trim($_POST['nom_eleve']);
        $prenom_eleve = trim($_POST['prenom_eleve']);
        $telephone = trim($_POST['telephone']);
        $email = trim($_POST['email'] ?? '');
        $date_naissance = $_POST['date_naissance'];
        $sexe = $_POST['sexe'];
        $lieu_naissance = trim($_POST['lieu_naissance'] ?? '');
        $profession = trim($_POST['profession'] ?? '');
        $membre_af = (int)$_POST['membre_af'];
        $montant = (int)$_POST['montant'];
        $categorie = $membre_af ? 'Adhérents' : 'Non adhérents';
        
        // Calcul des montants selon le statut de paiement (si présent dans le formulaire)
        $statut_paiement = $_POST['statut_paiement'] ?? 'Avancé'; // Défaut à 'Avancé' pour compatibilité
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
        
        // Niveau par défaut pour les examens
        $niveau = 'B1'; // Peut être modifié selon les besoins
        
        if (empty($nom_eleve) || empty($prenom_eleve) || empty($telephone) || empty($reference_session) || empty($date_naissance) || empty($sexe)) {
            throw new Exception('Champs obligatoires manquants');
        }
        
        // Insérer inscription
        $sql = "INSERT INTO inscriptions_examens (
            reference, reference_session, niveau, categorie, montant, montant_paye, montant_restant, statut_paiement,
            nom_client, prenom_client, profession, date_naissance, lieu_naissance, sexe, contact, date_inscription, exercice, id_etablissement, id_responsable
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $reference, $reference_session, $niveau, $categorie, $montant, $montant_paye, $montant_restant, $statut_paiement,
            $nom_eleve, $prenom_eleve, $profession, $date_naissance, $lieu_naissance, $sexe, $telephone, date('Y'), $id_etablissement, $id_responsable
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
        
        $db->prepare("UPDATE inscriptions_examens SET statut_paiement = ?, date_modification = NOW() WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$nouveau_statut, $id_inscription, $id_etablissement]);
        
        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Statut paiement mis à jour avec succès !";
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur mise à jour inscription';
    }
}

// === ENREGISTRER PAIEMENT PARTIEL ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paiement_examen'])) {
    try {
        $db->beginTransaction();
        
        $id_inscription_examen = (int)$_POST['id_inscription_examen'];
        $paiement_aujourdhui = (float)$_POST['montant_paye'];
        
        if ($paiement_aujourdhui <= 0) {
            throw new Exception('Montant paiement invalide');
        }
        
        // Récupérer infos inscription avec verrouillage pour éviter doublons
        $stmt = $db->prepare("
            SELECT ie.montant, ie.montant_paye, ie.montant_restant, ie.reference, ie.nom_client, ie.prenom_client, ie.statut_paiement
            FROM inscriptions_examens ie
            WHERE ie.id_inscription = ? AND ie.id_etablissement = ?
            FOR UPDATE
        ");
        $stmt->execute([$id_inscription_examen, $id_etablissement]);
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
        $nouveau_paye = $inscription['montant_paye'] + $paiement_aujourdhui;
        $nouveau_reste = $inscription['montant'] - $nouveau_paye;
        
        // Déterminer statut
        if ($nouveau_reste <= 0) {
            $statut = 'Payé';
        } elseif ($nouveau_paye > 0) {
            $statut = 'Avancé';
        } else {
            $statut = 'Avancé'; // Pour les nouvelles inscriptions non payées
        }
        
        // Mise à jour inscription
        $db->prepare("
            UPDATE inscriptions_examens 
            SET montant_paye = ?, montant_restant = ?, statut_paiement = ?, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$nouveau_paye, $nouveau_reste, $statut, $id_inscription_examen, $id_etablissement]);
        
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

// === MARQUER COMME BOURSIER ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['statut_boursier'])) {
    try {
        $db->beginTransaction();
        
        $id_inscription_examen = (int)$_POST['id_inscription_examen'];
        
        $db->prepare("
            UPDATE inscriptions_examens 
            SET statut_paiement = 'Boursier', montant_paye = 0, montant_restant = 0, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$id_inscription_examen, $id_etablissement]);
        
        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Élève marqué comme boursier avec succès !";
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la mise à jour';
    }
}

// === SUPPRIMER INSCRIPTION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_inscription'])) {
    try {
        $db->beginTransaction();
        
        $id_inscription_examen = (int)$_POST['id_inscription_examen'];
        
        $db->prepare("DELETE FROM inscriptions_examens WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$id_inscription_examen, $id_etablissement]);
        
        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription supprimée avec succès !";
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la suppression';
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
    SELECT ie.*, s.titre as titre_session, s.periode,
           (ie.montant - ie.montant_paye) as montant_restant_calcule,
           ie.reference as reference_inscription,
           ie.nom_client as nom_eleve,
           ie.prenom_client as prenom_eleve,
           ie.contact as telephone,
           ie.montant as montant_total,
           ie.id_inscription as id_inscription_examen
    FROM inscriptions_examens ie 
    JOIN sessions s ON ie.reference_session = s.reference
    WHERE ie.id_etablissement = $id_etablissement 
    ORDER BY ie.date_inscription DESC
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
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Examens - <?= APP_NAME ?></title>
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
        
        .stat-encours .stat-icon { background: rgba(59, 130, 246, 0.12); color: var(--info); }
        .stat-realise .stat-icon { background: rgba(16, 185, 129, 0.12); color: var(--success); }
        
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
        
        .badge-encours {
            background: rgba(59, 130, 246, 0.12); 
            color: var(--info); 
            border-color: rgba(59, 130, 246, 0.3);
        }
        
        .badge-realise {
            background: rgba(16, 185, 129, 0.12); 
            color: var(--success); 
            border-color: rgba(16, 185, 129, 0.3);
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
                    <i class="fas fa-clipboard-check"></i>
                    Inscriptions Examens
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
                    Liste Examens
                </a>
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

        <div class="stat-card stat-boursier">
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

    <!-- Recherche Élève Existante -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-search text-info"></i>
                Rechercher un Élève Existant
            </h3>
        </div>
        <div class="card-body">
            <form method="POST" class="d-flex gap-2 align-items-end">
                <div class="form-group flex-fill">
                    <label class="form-label">Nom</label>
                    <input type="text" name="nom_recherche" class="form-control" placeholder="Nom de l'élève" required>
                </div>
                <div class="form-group flex-fill">
                    <label class="form-label">Prénom (optionnel)</label>
                    <input type="text" name="prenom_recherche" class="form-control" placeholder="Prénom de l'élève">
                </div>
                <button type="submit" name="rechercher_eleve" class="btn btn-info">
                    <i class="fas fa-search"></i>
                    Rechercher
                </button>
            </form>
            
            <?php if ($eleve_trouve): ?>
                <div class="alert alert-success mt-3">
                    <h6><i class="fas fa-check-circle"></i> Élève trouvé !</h6>
                    <p class="mb-2">
                        <strong><?= htmlspecialchars($eleve_trouve['prenom_client'] . ' ' . $eleve_trouve['nom_client']) ?></strong>
                        <?php if ($eleve_trouve['date_naissance']): ?>
                            (Né(e) le <?= date('d/m/Y', strtotime($eleve_trouve['date_naissance'])) ?>)
                        <?php endif; ?>
                    </p>
                    <small class="text-muted">Les informations seront pré-remplies dans le formulaire ci-dessous.</small>
                </div>
            <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rechercher_eleve'])): ?>
                <div class="alert alert-warning mt-3">
                    <i class="fas fa-exclamation-triangle"></i> Aucun élève trouvé avec ces critères.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Formulaire Nouvelle Inscription Examen -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-plus-circle text-success"></i>
                Nouvelle Inscription Examen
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
                            <option value="">-- Choisir une session --</option>
                            <?php foreach ($sessions as $session): ?>
                                <option value="<?= $session['reference'] ?>" 
                                        <?= ($derniere_session && $derniere_session['reference'] == $session['reference']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($session['titre']) ?> - <?= htmlspecialchars($session['periode']) ?> 
                                    (<?= htmlspecialchars($session['nom'] . ' ' . $session['prenom']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Nom de l'Élève <span class="required">*</span>
                        </label>
                        <input type="text" name="nom_eleve" class="form-control" required 
                               placeholder="Nom complet de l'élève" 
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['nom_client']) : '' ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Prénom de l'Élève <span class="required">*</span>
                        </label>
                        <input type="text" name="prenom_eleve" class="form-control" required 
                               placeholder="Prénom de l'élève"
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['prenom_client']) : '' ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Téléphone <span class="required">*</span>
                        </label>
                        <input type="tel" name="telephone" class="form-control" required 
                               placeholder="Ex: 034 12 345 67"
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['contact']) : '' ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Email
                        </label>
                        <input type="email" name="email" class="form-control" placeholder="email@exemple.com">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Date de Naissance <span class="required">*</span>
                        </label>
                        <input type="date" name="date_naissance" class="form-control" required
                               value="<?= $eleve_trouve && $eleve_trouve['date_naissance'] ? $eleve_trouve['date_naissance'] : '' ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Sexe <span class="required">*</span>
                        </label>
                        <select name="sexe" class="form-select" required>
                            <option value="">-- Choisir --</option>
                            <option value="M" <?= $eleve_trouve && $eleve_trouve['sexe'] == 'M' ? 'selected' : '' ?>>Masculin</option>
                            <option value="F" <?= $eleve_trouve && $eleve_trouve['sexe'] == 'F' ? 'selected' : '' ?>>Féminin</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Lieu de Naissance
                        </label>
                        <input type="text" name="lieu_naissance" class="form-control" 
                               placeholder="Ex: Antananarivo"
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['lieu_naissance'] ?? '') : '' ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Profession
                        </label>
                        <input type="text" name="profession" class="form-control" 
                               placeholder="Ex: Étudiant, Enseignant..."
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['profession'] ?? '') : '' ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Membre Alliance Française ?
                        </label>
                        <select name="membre_af" class="form-select">
                            <option value="1" selected>Oui (+10,000 Ar)</option>
                            <option value="0">Non (+20,000 Ar)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Statut Paiement <span class="required">*</span>
                        </label>
                        <select name="statut_paiement" class="form-select" required>
                            <option value="">-- Choisir --</option>
                            <option value="Payé">Payé</option>
                            <option value="Avancé" selected>Avancé</option>
                            <option value="Gratuit">Gratuit</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Montant <span class="required">*</span>
                        </label>
                        <input type="number" name="montant" id="montant" class="form-control" 
                               placeholder="Montant en Ariary" min="0" step="1000" required
                               value="<?= $membre_af ? 10000 : 20000 ?>">
                        <small class="form-text text-muted">Montant en Ariary (Ar)</small>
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

    <!-- Liste des Inscriptions Examens -->
    <div class="card">
        <div class="card-header">
            <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
                <h3 class="card-title">
                    <i class="fas fa-list"></i>
                    Inscriptions Examens (<?= count($inscriptions) ?>)
                </h3>
                <div class="d-flex gap-2">
                    <input type="search" id="searchTable" class="form-control" placeholder="Rechercher..." style="width: 250px; height: 36px;">
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table" id="examensTable">
                    <thead>
                        <tr>
                            <th>Référence</th>
                            <th>Élève</th>
                            <th>Session</th>
                            <th>Montant</th>
                            <th>Statut Paiement</th>
                            <th>Date Inscription</th>
                            <th style="min-width: 150px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($inscriptions)): ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <i class="fas fa-users empty-icon"></i>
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
                                <code><?= htmlspecialchars($i['reference_inscription'] ?? '') ?></code>
                            </td>
                            <td>
                                <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                    <?= htmlspecialchars(($i['nom_eleve'] ?? '') . ' ' . ($i['prenom_eleve'] ?? '')) ?>
                                </div>
                                <small class="text-muted">
                                    <i class="fas fa-phone"></i> <?= htmlspecialchars($i['telephone'] ?? '') ?>
                                    <?php if (!empty($i['email'])): ?>
                                        <br><i class="fas fa-envelope"></i> <?= htmlspecialchars($i['email']) ?>
                                    <?php endif; ?>
                                </small>
                            </td>
                            <td>
                                <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                    <?= htmlspecialchars($i['titre_session'] ?? '') ?>
                                </div>
                                <small class="text-muted">
                                    <?= htmlspecialchars($i['periode'] ?? '') ?>
                                </small>
                            </td>
                            <td>
                                <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                    <?= number_format($i['montant_total'], 0, ',', ' ') ?> Ar
                                </div>
                                <?php if ($i['montant_paye'] > 0): ?>
                                    <small class="text-success">
                                        Payé: <?= number_format($i['montant_paye'], 0, ',', ' ') ?> Ar
                                    </small>
                                    <?php if ($i['montant_restant_calcule'] > 0): ?>
                                        <br><small class="text-warning">
                                            Reste: <?= number_format($i['montant_restant_calcule'], 0, ',', ' ') ?> Ar
                                        </small>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?php
                                    if ($i['statut_paiement'] == 'Payé') echo 'bg-success';
                                    elseif ($i['statut_paiement'] == 'Avancé') echo 'bg-warning';
                                    elseif ($i['statut_paiement'] == 'Boursier') echo 'bg-info';
                                    else echo 'bg-danger';
                                ?>">
                                    <?php
                                    if ($i['statut_paiement'] == 'Payé') echo '✅ Payé';
                                    elseif ($i['statut_paiement'] == 'Avancé') echo '⏳ Avancé';
                                    elseif ($i['statut_paiement'] == 'Boursier') echo '🎓 Boursier';
                                    else echo '❌ Non payé';
                                    ?>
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
                                    <!-- Formulaire de paiement inline -->
                                    <?php if ($i['statut_paiement'] != 'Payé' && $i['statut_paiement'] != 'Boursier'): ?>
                                        <form method="POST" class="d-inline-block" style="min-width: 200px;">
                                            <input type="hidden" name="id_inscription_examen" value="<?= $i['id_inscription_examen'] ?? '' ?>">
                                            <input type="hidden" name="paiement_examen" value="1">
                                            <div class="input-group input-group-sm">
                                                <input type="number" name="montant_paye" class="form-control" 
                                                       placeholder="Montant" min="0" max="<?= max(0, $i['montant_restant_calcule'] ?? 0) ?>" required
                                                       style="width: 100px;">
                                                <span class="input-group-text">Ar</span>
                                                <button type="submit" class="btn btn-success btn-sm">
                                                    <i class="fas fa-plus"></i>
                                                </button>
                                            </div>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Actions supplémentaires -->
                                    <div class="btn-group btn-group-sm">
                                        <a href="documents/recu.php?type=examen&id=<?= $i['id_inscription_examen'] ?? '' ?>" 
                                           class="btn btn-outline-primary btn-sm" title="Reçu">
                                            <i class="fas fa-receipt"></i>
                                        </a>
                                        <?php if ($i['statut_paiement'] != 'Boursier'): ?>
                                            <form method="POST" class="d-inline-block">
                                                <input type="hidden" name="id_inscription_examen" value="<?= $i['id_inscription_examen'] ?? '' ?>">
                                                <input type="hidden" name="statut_boursier" value="1">
                                                <button type="submit" class="btn btn-outline-info btn-sm" 
                                                        title="Marquer comme boursier"
                                                        onclick="return confirm('Marquer cet élève comme boursier ?')">
                                                    <i class="fas fa-graduation-cap"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" class="d-inline-block">
                                            <input type="hidden" name="id_inscription_examen" value="<?= $i['id_inscription_examen'] ?? '' ?>">
                                            <input type="hidden" name="supprimer_inscription" value="1">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" 
                                                    title="Supprimer"
                                                    onclick="return confirm('Supprimer cette inscription ?')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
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
    const table = document.getElementById('examensTable');
    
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
    
    // === MISE À JOUR MONTANT ===
    const membreSelect = document.querySelector('select[name="membre_af"]');
    const montantInput = document.getElementById('montant');
    
    function updateMontant() {
        if (membreSelect && montantInput) {
            const isMembre = membreSelect.value === '1';
            montantInput.value = isMembre ? '10000' : '20000';
        }
    }
    
    if (membreSelect) {
        membreSelect.addEventListener('change', updateMontant);
        updateMontant(); // Initial call
    }
    
    // === VALIDATION FORMULAIRE INSCRIPTION ===
    const inscriptionForm = document.getElementById('inscriptionForm');
    if (inscriptionForm) {
        inscriptionForm.addEventListener('submit', function(e) {
            const nom = inscriptionForm.nom_eleve.value.trim();
            const prenom = inscriptionForm.prenom_eleve.value.trim();
            const telephone = inscriptionForm.telephone.value.trim();
            const session = inscriptionForm.reference_session.value;
            const dateNaissance = inscriptionForm.date_naissance.value;
            const sexe = inscriptionForm.sexe.value;
            
            if (!nom || !prenom || !telephone || !session || !dateNaissance || !sexe) {
                e.preventDefault();
                alert('❌ Veuillez remplir tous les champs obligatoires (nom, prénom, téléphone, session, date de naissance, sexe)');
                return false;
            }
            
            if (!confirm(`Créer l'inscription pour "${prenom} ${nom}" ?`)) {
                e.preventDefault();
                return false;
            }
        });
    }
    
    // === CONFIRMATION PAIEMENTS ===
    document.querySelectorAll('form input[name="montant_paye"]').forEach(input => {
        const form = input.closest('form');
        if (form) {
            form.addEventListener('submit', function(e) {
                const montant = input.value;
                if (!montant || montant <= 0) {
                    e.preventDefault();
                    alert('❌ Veuillez saisir un montant valide');
                    return false;
                }
                
                if (!confirm(`Confirmer le paiement de ${montant} Ar ?`)) {
                    e.preventDefault();
                    return false;
                }
            });
        }
    });
});
</script>
</body>
</html>