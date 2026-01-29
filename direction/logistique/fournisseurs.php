<?php
/**
 * logistique/fournisseurs.php - Gestion Fournisseurs
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Direction') {
    header('Location: ' . APP_URL . '/auth/login.php'); exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();

// AJOUT FOURNISSEUR
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = $_POST['nom'];
     $service = $_POST['service'];
    $contact = $_POST['contact'];
    $telephone = $_POST['telephone'];
    $email = $_POST['email'];
    $adresse = $_POST['adresse'];
    
    $sql = "INSERT INTO fournisseurs (nom, service, contact, telephone, email, adresse, id_etablissement) VALUES (?, ?, ?, ?, ?, ?, ?)";
    $db->prepare($sql)->execute([$nom, $service, $contact, $telephone, $email, $adresse, $id_etablissement]);
    $_SESSION['flash']['success'][] = "✅ Fournisseur ajouté !";
}

$fournisseurs = $db->query("SELECT * FROM fournisseurs WHERE id_etablissement = $id_etablissement ORDER BY nom")->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fournisseurs</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>:root{--af-blue:#1e3a8a;--primary:#6366f1;}.main-content{margin-left:260px;margin-top:70px;padding:1.25rem;}.supplier-card{background:#fff;border-radius:12px;padding:1.5rem;margin-bottom:1rem;box-shadow:0 2px 10px rgba(0,0,0,0.08);transition:box-shadow .3s;}.supplier-card:hover{box-shadow:0 5px 20px rgba(0,0,0,0.15);}</style>
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?><?php include INCLUDES_PATH . '/sidebar.php'; ?>
<?php if(!empty($_SESSION['flash'])): foreach($_SESSION['flash'] as $t => $m): echo "<div class=\"alert alert-success mb-3\">".implode('<br>',(array)$m)."</div>"; endforeach; unset($_SESSION['flash']); endif;?>

<div class="main-content">
    <div class="row">
        <div class="col-md-4">
            <div class="card p-4" style="background:#fff;border-radius:16px;box-shadow:0 10px 30px rgba(0,0,0,0.1);">
                <h5><i class="fas fa-plus text-primary"></i> Fournisseur/Prestataire</h5>
                <form method="POST">
                    <input type="text" name="nom" class="form-control mb-3" placeholder="Nom fournisseur" required>
                    <textarea name="service" class="form-control mb-3" rows="2" placeholder="Service"></textarea>
                    <input type="text" name="contact" class="form-control mb-3" placeholder="Contact">
                    <input type="tel" name="telephone" class="form-control mb-3" placeholder="Téléphone">
                    <input type="email" name="email" class="form-control mb-3" placeholder="Email">
                    <textarea name="adresse" class="form-control mb-3" rows="2" placeholder="Adresse"></textarea>
                    <button class="btn btn-primary w-100"><i class="fas fa-save"></i> Ajouter</button>
                </form>
            </div>
        </div>
        <div class="col-md-8">
            <h5><i class="fas fa-list"></i> Fournisseurs (<?=count($fournisseurs)?>)</h5>
            <div class="row">
                <?php foreach($fournisseurs as $f):?>
                <div class="col-md-6">
                    <div class="supplier-card">
                        <h6><i class="fas fa-building text-primary"></i> <?=$f['nom']?></h6>
                        <small class="text-muted"><?=$f['service']?></small>
                        <?php if($f['contact']):?><p><i class="fas fa-user"></i> <?=$f['contact']?></p><?php endif;?>
                        <?php if($f['telephone']):?><p><i class="fas fa-phone"></i> <?=$f['telephone']?></p><?php endif;?>
                        <?php if($f['email']):?><p><i class="fas fa-envelope"></i> <?=$f['email']?></p><?php endif;?>
                        <small class="text-muted"><?=$f['adresse']?></small>
                    </div>
                </div>
                <?php endforeach;?>
            </div>
        </div>
    </div>
    <div class="text-center mt-4"><a href="inventaire.php" class="btn btn-primary"><i class="fas fa-arrow-left"></i> Inventaire</a></div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
