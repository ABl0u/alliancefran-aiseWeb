<?php
/**
 * logistique/maintenance.php - Suivi Réparations
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Direction') {
    header('Location: ' . APP_URL . '/auth/login.php'); exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();

// NOUVELLE MAINTENANCE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['declarer_maintenance'])) {
    $ref_materiel = $_POST['ref_materiel'];
    $description = $_POST['description'];
    $cout = $_POST['cout'] ?: 0;
    
    $sql = "INSERT INTO maintenance_materiels (ref_materiel, description, cout, id_responsable, id_etablissement) VALUES (?, ?, ?, ?, ?)";
    $db->prepare($sql)->execute([$ref_materiel, $description, $cout, SessionManager::getUserId(), $id_etablissement]);
    $_SESSION['flash']['success'][] = "✅ Maintenance déclarée !";
}

$materiels = $db->query("SELECT ref_materiel, nom FROM materiels WHERE id_etablissement = $id_etablissement")->fetchAll();
$maintenances = $db->query("
    SELECT mm.*, m.nom as materiel 
    FROM maintenance_materiels mm 
    JOIN materiels m ON mm.ref_materiel = m.ref_materiel 
    WHERE mm.id_etablissement = $id_etablissement 
    ORDER BY mm.date_creation DESC
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Maintenance Matériels</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>:root{--af-blue:#1e3a8a;--primary:#6366f1;--danger:#dc2626;--bg-main:#f8fafc;}
    .main-content{margin-left:260px;margin-top:70px;padding:1.25rem;}.status-badge{padding:.5rem 1rem;border-radius:25px;font-size:.8rem;font-weight:600;margin:.25rem;}
    .status-planifiee{background:#fff3cd;color:#856404;border:1px solid #ffeaa7;}.status-en-cours{background:#d1ecf1;color:#0c5460;border:1px solid #bee5eb;}.status-terminee{background:#d4edda;color:#155724;border:1px solid #c3e6cb;}</style>
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?><?php include INCLUDES_PATH . '/sidebar.php'; ?>
<?php if(!empty($_SESSION['flash'])): foreach($_SESSION['flash'] as $t => $m): echo "<div class=\"alert alert-".($t=='success'?'success':'danger')." mb-3\">".implode('<br>',(array)$m)."</div>"; endforeach; unset($_SESSION['flash']); endif;?>

<div class="main-content">
    <div class="row">
        <div class="col-md-4">
            <div class="card p-4 mb-4" style="background:#fff;border-radius:12px;box-shadow:0 2px 10px rgba(0,0,0,0.1);">
                <h5><i class="fas fa-tools text-danger"></i> Déclarer Maintenance</h5>
                <form method="POST">
                    <select name="ref_materiel" class="form-select mb-3" required>
                        <option value="">Matériel défectueux</option>
                        <?php foreach($materiels as $m):?><option value="<?=$m['ref_materiel']?>"><?=$m['nom']?></option><?php endforeach;?>
                    </select>
                    <textarea name="description" class="form-control mb-3" rows="3" placeholder="Décrire le problème..." required></textarea>
                    <input type="number" name="cout" class="form-control mb-3" placeholder="Coût estimé (Ar)" min="0">
                    <button name="declarer_maintenance" class="btn btn-danger w-100"><i class="fas fa-exclamation-triangle"></i> Déclarer</button>
                </form>
            </div>
        </div>
        <div class="col-md-8">
            <div class="card p-4" style="background:#fff;border-radius:12px;box-shadow:0 2px 10px rgba(0,0,0,0.1);">
                <h5><i class="fas fa-list"></i> Maintenances (<?=count($maintenances)?>)</h5>
                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th>Matériel</th><th>Problème</th><th>Coût</th><th>Date</th><th>Statut</th></tr></thead>
                        <tbody>
                            <?php foreach($maintenances as $m):?>
                            <tr>
                                <td><strong><?=$m['materiel']?></strong></td>
                                <td><?=substr($m['description'],0,50)?><?php if(strlen($m['description'])>50):?>...<?php endif;?></td>
                                <td><?=number_format($m['cout'],0,',',' ')?> Ar</td>
                                <td><?=date('d/m/Y',strtotime($m['date_creation']))?></td>
                                <td><span class="status-badge status-<?=strtolower($m['statut'])?>"><?=$m['statut']?></span></td>
                            </tr>
                            <?php endforeach;?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="text-center mt-4"><a href="inventaire.php" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Inventaire</a></div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
