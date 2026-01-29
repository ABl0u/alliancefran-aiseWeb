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
$active_page = 'activites';

// === MISE À JOUR BDD + INDEXES ===
$sql_updates = [
    "ALTER TABLE inscriptions_activites ADD COLUMN date_modification TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP",
    "ALTER TABLE inscriptions_activites ADD COLUMN montant_paye DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Montant déjà payé'",
    "ALTER TABLE inscriptions_activites ADD COLUMN montant_restant DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Montant restant à payer'",
    "CREATE INDEX IF NOT EXISTS idx_insactivites_ref ON inscriptions_activites(reference)",
    "CREATE INDEX IF NOT EXISTS idx_insactivites_session ON inscriptions_activites(reference_session)"
];
foreach ($sql_updates as $sql) {
    try {
        $db->exec($sql);
    } catch (PDOException $e) {
        // Ignorer les erreurs si colonne existe déjà
    }
}

// === GÉNÉRATION RÉFÉRENCE AUTO ===
function genererRefInscriptionActivite($db, $id_etablissement) {
    $prefix = 'INSACTIVITE-' . date('Y') . '-';
    $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(reference, '-', -1) AS UNSIGNED)), 0) + 1 as next_num FROM inscriptions_activites WHERE reference LIKE ? AND id_etablissement = ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$prefix . '%', $id_etablissement]);
    $next_num = $stmt->fetch(PDO::FETCH_ASSOC)['next_num'];
    return $prefix . str_pad($next_num, 4, '0', STR_PAD_LEFT);
}

// === CRÉER NOUVELLE INSCRIPTION ACTIVITE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['creer_inscription'])) {
    try {
        $db->beginTransaction();

        $reference = genererRefInscriptionActivite($db, $id_etablissement);
        $nom_activite = trim($_POST['nom_activite']);
        $periode = trim($_POST['periode']);
        $categorie = $_POST['categorie'];
        $montant = (float)$_POST['montant'];
        $statut_paiement = $_POST['statut_paiement'];
        $nom_client = trim($_POST['nom_client']);
        $prenom_client = trim($_POST['prenom_client']);
        $profession = trim($_POST['profession'] ?? '');
        $date_naissance = $_POST['date_naissance'];
        $sexe = $_POST['sexe'];
        $adresse = trim($_POST['adresse'] ?? '');
        $contact = trim($_POST['contact']);
        $lieu_naissance = trim($_POST['lieu_naissance'] ?? '');

        // Calcul des montants selon le statut de paiement
        $montant_paye = 0;
        $montant_restant = 0;

        if ($statut_paiement == 'Payé') {
            $montant_paye = $montant; // Tout est payé
            $montant_restant = 0;
        } elseif ($statut_paiement == 'Avancé') {
            $montant_paye = 0; // Rien n'est payé
            $montant_restant = $montant; // Tout reste à payer
        } elseif ($statut_paiement == 'Gratuit') {
            $montant_paye = 0; // Rien à payer
            $montant_restant = 0; // Rien à payer
        }

        if (empty($nom_activite) || empty($periode) || empty($categorie) || empty($statut_paiement) ||
            empty($nom_client) || empty($prenom_client) || empty($contact) || empty($date_naissance) || empty($sexe)) {
            throw new Exception('Champs obligatoires manquants');
        }

        // Insérer inscription
        $sql = "INSERT INTO inscriptions_activites (
            reference, nom_activite, periode, categorie, montant, montant_paye, montant_restant, statut_paiement,
            nom_client, prenom_client, profession, date_naissance, lieu_naissance, sexe, adresse, contact,
            date_inscription, exercice, id_etablissement, id_responsable
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)";

        $stmt = $db->prepare($sql);
        $stmt->execute([
            $reference, $nom_activite, $periode, $categorie, $montant, $montant_paye, $montant_restant, $statut_paiement,
            $nom_client, $prenom_client, $profession, $date_naissance, $lieu_naissance, $sexe, $adresse, $contact,
            date('Y'), $id_etablissement, $id_responsable
        ]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription créée avec succès ! Référence: <strong>$reference</strong>";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur: ' . $e->getMessage();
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

        // Si pas trouvé dans cours, chercher dans inscriptions_activites
        if (!$eleve_trouve) {
            $stmt = $db->prepare("
                SELECT nom_client, prenom_client, contact, date_naissance, lieu_naissance, sexe, profession
                FROM inscriptions_activites
                WHERE id_etablissement = ? AND nom_client LIKE ? AND (prenom_client LIKE ? OR ? = '')
                ORDER BY date_inscription DESC LIMIT 1
            ");
            $stmt->execute([$id_etablissement, '%' . $nom_recherche . '%', '%' . $prenom_recherche . '%', $prenom_recherche]);
            $eleve_trouve = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }
}

// === ENREGISTRER PAIEMENT PARTIEL ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paiement_activite'])) {
    try {
        $db->beginTransaction();

        $id_inscription_activite = (int)$_POST['id_inscription_activite'];
        $paiement_aujourdhui = (float)$_POST['montant_paye'];

        if ($paiement_aujourdhui <= 0) {
            throw new Exception('Montant paiement invalide');
        }

        // Récupérer infos inscription avec verrouillage pour éviter doublons
        $stmt = $db->prepare("
            SELECT ia.montant, ia.montant_paye, ia.montant_restant, ia.reference, ia.nom_client, ia.prenom_client, ia.statut_paiement
            FROM inscriptions_activites ia
            WHERE ia.id_inscription = ? AND ia.id_etablissement = ?
            FOR UPDATE
        ");
        $stmt->execute([$id_inscription_activite, $id_etablissement]);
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
            UPDATE inscriptions_activites
            SET montant_paye = ?, montant_restant = ?, statut_paiement = ?, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$nouveau_paye, $nouveau_reste, $statut, $id_inscription_activite, $id_etablissement]);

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

        $id_inscription_activite = (int)$_POST['id_inscription_activite'];

        $db->prepare("
            UPDATE inscriptions_activites
            SET statut_paiement = 'Boursier', montant_paye = 0, montant_restant = 0, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$id_inscription_activite, $id_etablissement]);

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

        $id_inscription_activite = (int)$_POST['id_inscription_activite'];

        $db->prepare("DELETE FROM inscriptions_activites WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$id_inscription_activite, $id_etablissement]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription supprimée avec succès !";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la suppression';
    }
}

// === DONNÉES ===
$inscriptions = $db->query("
    SELECT ia.*,
           (ia.montant - ia.montant_paye) as montant_restant_calcule,
           ia.reference as reference_inscription,
           ia.nom_client as nom_eleve,
           ia.prenom_client as prenom_eleve,
           ia.contact as telephone,
           ia.montant,
           ia.id_inscription as id_inscription_activite
    FROM inscriptions_activites ia
    WHERE ia.id_etablissement = $id_etablissement
    ORDER BY ia.date_inscription DESC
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
    <title>Inscriptions Activités - Alliance Française</title>

    <!-- CSS intégré pour éviter les conflits -->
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

        /* Stats Grid */
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem; margin-bottom: 1.25rem;
        }

        .stat-card {
            background: var(--af-white); border-radius: var(--radius);
            padding: 1.25rem; box-shadow: var(--shadow-sm);
            border: 1px solid var(--gray-200); transition: var(--transition);
            animation: fadeInUp 0.4s ease-out backwards;
        }

        .stat-card:hover { transform: translateY(-2px); box-shadow: var(--shadow); }

        .stat-icon {
            width: 48px; height: 48px; border-radius: var(--radius);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.25rem; margin-bottom: 0.75rem;
        }

        .stat-encours .stat-icon { background: linear-gradient(135deg, var(--info), #60a5fa); color: white; }
        .stat-realise .stat-icon { background: linear-gradient(135deg, var(--success), #34d399); color: white; }
        .stat-avance .stat-icon { background: linear-gradient(135deg, var(--warning), #fbbf24); color: white; }
        .stat-boursier .stat-icon { background: linear-gradient(135deg, #8b5cf6, #a78bfa); color: white; }

        .stat-content { display: flex; flex-direction: column; gap: 0.25rem; }

        .stat-value {
            font-size: 1.75rem; font-weight: 800; color: var(--dark);
            line-height: 1;
        }

        .stat-label {
            font-size: 0.8125rem; color: var(--gray-600);
            font-weight: 600; text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        /* Cards */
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

        /* Form */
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

        /* Buttons */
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

        /* Empty state */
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
        }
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
                    <i class="fas fa-palette"></i>
                    Inscriptions Activités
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
                        <i class="fas fa-palette text-info"></i>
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
                    Liste Activités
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
                <i class="fas fa-palette"></i>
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
                        <strong><?= htmlspecialchars($eleve_trouve['prenom_client'] ?? '') . ' ' . htmlspecialchars($eleve_trouve['nom_client'] ?? '') ?></strong>
                        <?php if (!empty($eleve_trouve['date_naissance'])): ?>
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

    <!-- Formulaire Nouvelle Inscription Activité -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-plus-circle text-success"></i>
                Nouvelle Inscription Activité
            </h3>
        </div>
        <div class="card-body">
            <form method="POST" id="inscriptionForm">
                <div class="form-grid">
                    <!-- Informations de l'activité -->
                    <div class="form-group">
                        <label class="form-label">
                            Nom de Formation <span class="required">*</span>
                        </label>
                        <input type="text" name="nom_activite" class="form-control" required
                               placeholder="Ex: Atelier Cuisine Française">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Période <span class="required">*</span>
                        </label>
                        <input type="text" name="periode" class="form-control" required
                               placeholder="Ex: Janvier-Février 2024">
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
                        <input type="number" name="montant" id="montant" class="form-control" required
                               placeholder="Ex: 15000" min="0" step="100">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Statut Paiement <span class="required">*</span>
                        </label>
                        <select name="statut_paiement" id="statut_paiement" class="form-select" required>
                            <option value="">-- Choisir --</option>
                            <option value="Payé">Payé</option>
                            <option value="Avancé" selected>Avancé</option>
                            <option value="Gratuit">Gratuit</option>
                        </select>
                    </div>

                    <!-- Informations du client -->
                    <div class="form-group">
                        <label class="form-label">
                            Nom du Client <span class="required">*</span>
                        </label>
                        <input type="text" name="nom_client" class="form-control" required
                               placeholder="Nom complet du client"
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['nom_client'] ?? '') : '' ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Prénom du Client <span class="required">*</span>
                        </label>
                        <input type="text" name="prenom_client" class="form-control" required
                               placeholder="Prénom du client"
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['prenom_client'] ?? '') : '' ?>">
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
                            Date de Naissance <span class="required">*</span>
                        </label>
                        <input type="date" name="date_naissance" class="form-control" required
                               value="<?= $eleve_trouve && !empty($eleve_trouve['date_naissance']) ? $eleve_trouve['date_naissance'] : '' ?>">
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
                            Adresse
                        </label>
                        <input type="text" name="adresse" class="form-control"
                               placeholder="Adresse complète"
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['adresse'] ?? '') : '' ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Contact <span class="required">*</span>
                        </label>
                        <input type="tel" name="contact" class="form-control" required
                               placeholder="Ex: 034 12 345 67"
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['contact'] ?? '') : '' ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Lieu de Naissance
                        </label>
                        <input type="text" name="lieu_naissance" class="form-control"
                               placeholder="Ex: Antananarivo"
                               value="<?= $eleve_trouve ? htmlspecialchars($eleve_trouve['lieu_naissance'] ?? '') : '' ?>">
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

    <!-- Liste des Inscriptions Activités -->
    <div class="card">
        <div class="card-header">
            <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
                <h3 class="card-title">
                    <i class="fas fa-list"></i>
                    Historique des Inscriptions Activités (<?= $total_inscriptions ?>)
                </h3>
                <div class="d-flex gap-2">
                    <input type="search" id="searchTable" class="form-control" placeholder="Rechercher..." style="width: 250px; height: 36px;">
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table" id="activitesTable">
                    <thead>
                        <tr>
                            <th>Référence</th>
                            <th>Client</th>
                            <th>Formation</th>
                            <th>Montant</th>
                            <th>Statut</th>
                            <th>Date</th>
                            <th style="min-width: 120px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($inscriptions)): ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <i class="fas fa-palette empty-icon"></i>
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
                                    <?php if (!empty($i['profession'])): ?>
                                        <br><i class="fas fa-briefcase"></i> <?= htmlspecialchars($i['profession']) ?>
                                    <?php endif; ?>
                                </small>
                            </td>
                            <td>
                                <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                    <?= htmlspecialchars($i['nom_activite'] ?? '') ?>
                                </div>
                                <small class="text-muted">
                                    <?= htmlspecialchars($i['periode'] ?? '') ?>
                                    <br><span class="badge bg-info"><?= htmlspecialchars($i['categorie'] ?? '') ?></span>
                                </small>
                            </td>
                            <td>
                                <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                    <?= number_format($i['montant'] ?? 0, 0, ',', ' ') ?> Ar
                                </div>
                                <?php if (($i['montant_paye'] ?? 0) > 0): ?>
                                    <small class="text-success">
                                        Payé: <?= number_format($i['montant_paye'] ?? 0, 0, ',', ' ') ?> Ar
                                    </small>
                                    <?php if (($i['montant_restant_calcule'] ?? 0) > 0): ?>
                                        <br><small class="text-warning">
                                            Reste: <?= number_format($i['montant_restant_calcule'] ?? 0, 0, ',', ' ') ?> Ar
                                        </small>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?php
                                    if ($i['statut_paiement'] == 'Payé') echo 'bg-success';
                                    elseif ($i['statut_paiement'] == 'Avancé') echo 'bg-warning';
                                    elseif ($i['statut_paiement'] == 'Boursier') echo 'bg-info';
                                    elseif ($i['statut_paiement'] == 'Gratuit') echo 'bg-secondary';
                                    else echo 'bg-danger';
                                ?>">
                                    <?php
                                    if ($i['statut_paiement'] == 'Payé') echo '✅ Payé';
                                    elseif ($i['statut_paiement'] == 'Avancé') echo '⏳ Avancé';
                                    elseif ($i['statut_paiement'] == 'Boursier') echo '🎨 Boursier';
                                    elseif ($i['statut_paiement'] == 'Gratuit') echo '🎁 Gratuit';
                                    else echo '❌ Non payé';
                                    ?>
                                </span>
                            </td>
                            <td style="white-space: nowrap;">
                                <div style="font-weight: 600; font-size: 0.8125rem;">
                                    <?= date('d/m/Y', strtotime($i['date_inscription'] ?? 'now')) ?>
                                </div>
                                <small class="text-muted">
                                    <?= date('H:i', strtotime($i['date_inscription'] ?? 'now')) ?>
                                </small>
                            </td>
                            <td>
                                <div class="d-flex gap-1 flex-wrap">
                                    <!-- Formulaire de paiement inline -->
                                    <?php if ($i['statut_paiement'] != 'Payé' && $i['statut_paiement'] != 'Boursier' && $i['statut_paiement'] != 'Gratuit'): ?>
                                        <form method="POST" class="d-inline-block" style="min-width: 200px;">
                                            <input type="hidden" name="id_inscription_activite" value="<?= $i['id_inscription_activite'] ?? '' ?>">
                                            <input type="hidden" name="paiement_activite" value="1">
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
                                        <a href="documents/recu.php?type=activite&id=<?= $i['id_inscription_activite'] ?? '' ?>"
                                           class="btn btn-outline-primary btn-sm" title="Reçu">
                                            <i class="fas fa-receipt"></i>
                                        </a>
                                        <?php if ($i['statut_paiement'] != 'Boursier'): ?>
                                            <form method="POST" class="d-inline-block">
                                                <input type="hidden" name="id_inscription_activite" value="<?= $i['id_inscription_activite'] ?? '' ?>">
                                                <input type="hidden" name="statut_boursier" value="1">
                                                <button type="submit" class="btn btn-outline-info btn-sm"
                                                        title="Marquer comme boursier"
                                                        onclick="return confirm('Marquer cet élève comme boursier ?')">
                                                    <i class="fas fa-palette"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" class="d-inline-block">
                                            <input type="hidden" name="id_inscription_activite" value="<?= $i['id_inscription_activite'] ?? '' ?>">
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

<script src="<?= ASSETS_URL ?>/libs/jquery.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // === RECHERCHE DANS TABLE ===
    const searchInput = document.getElementById('searchTable');
    const table = document.getElementById('activitesTable');

    if (searchInput && table) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = table.querySelectorAll('tbody tr');

            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
    // === GESTION STATUT PAIEMENT ===
    const statutSelect = document.getElementById('statut_paiement');
    const montantInput = document.getElementById('montant');

    if (statutSelect && montantInput) {
        statutSelect.addEventListener('change', function() {
            if (this.value === 'Gratuit') {
                montantInput.value = '0';
                montantInput.disabled = true;
                montantInput.style.backgroundColor = '#f8f9fa';
            } else {
                montantInput.disabled = false;
                montantInput.style.backgroundColor = '';
                if (montantInput.value === '0') {
                    montantInput.value = '';
                }
            }
        });

        // Vérification initiale
        if (statutSelect.value === 'Gratuit') {
            montantInput.value = '0';
            montantInput.disabled = true;
            montantInput.style.backgroundColor = '#f8f9fa';
        }
    }

    // === VALIDATION FORMULAIRE INSCRIPTION ===
    const inscriptionForm = document.getElementById('inscriptionForm');
    if (inscriptionForm) {
        inscriptionForm.addEventListener('submit', function(e) {
            const nomFormation = inscriptionForm.nom_activite.value.trim();
            const periode = inscriptionForm.periode.value.trim();
            const categorie = inscriptionForm.categorie.value;
            const montant = inscriptionForm.montant.value;
            const statutPaiement = inscriptionForm.statut_paiement.value;
            const nomClient = inscriptionForm.nom_client.value.trim();
            const prenomClient = inscriptionForm.prenom_client.value.trim();
            const contact = inscriptionForm.contact.value.trim();
            const dateNaissance = inscriptionForm.date_naissance.value;
            const sexe = inscriptionForm.sexe.value;

            if (!nomFormation || !periode || !categorie || !montant || !statutPaiement ||
                !nomClient || !prenomClient || !contact || !dateNaissance || !sexe) {
                e.preventDefault();
                alert('❌ Veuillez remplir tous les champs obligatoires');
                return false;
            }

            if (parseFloat(montant) < 0 || (parseFloat(montant) === 0 && statutPaiement !== 'Gratuit')) {
                e.preventDefault();
                alert('❌ Le montant doit être supérieur ou égal à 0 (0 uniquement pour Gratuit)');
                return false;
            }

            if (!confirm(`Créer l'inscription pour "${prenomClient} ${nomClient}" ?`)) {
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