<?php 


// ========================================================================
// auth/create_first_user.php - Créer le premier utilisateur administrateur
// ========================================================================
// Charger la configuration
require_once __DIR__ . '/../config/init.php';

// Ce script ne doit être exécuté qu'une seule fois
// Supprimer ou sécuriser ce fichier après la première utilisation

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db = Database::getInstance()->getConnection();
        
        // Vérifier si un établissement existe déjà
        $stmt = $db->query("SELECT COUNT(*) FROM etablissements");
        if ($stmt->fetchColumn() == 0) {
            // Créer l'établissement
            $sql = "INSERT INTO etablissements (nom, adresse, telephone, email) 
                    VALUES (:nom, :adresse, :telephone, :email)";
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':nom' => $_POST['nom_etablissement'],
                ':adresse' => $_POST['adresse_etablissement'],
                ':telephone' => $_POST['telephone_etablissement'],
                ':email' => $_POST['email_etablissement']
            ]);
            
            $id_etablissement = $db->lastInsertId();
        } else {
            $id_etablissement = $_POST['id_etablissement'];
        }
        
        // Vérifier si l'email existe déjà
        $stmt = $db->prepare("SELECT COUNT(*) FROM utilisateurs WHERE email = :email");
        $stmt->execute([':email' => $_POST['email']]);
        
        if ($stmt->fetchColumn() > 0) {
            $message = '<div class="alert alert-danger">Cet email existe déjà.</div>';
        } else {
            // Créer l'utilisateur Direction
            $sql = "INSERT INTO utilisateurs (nom,prenom, email, mot_de_passe, role, id_etablissement, contact, statut) 
                    VALUES (:nom, :prenom, :email, :password, :role, :id_etablissement, :contact, 'Actif')";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':nom' => $_POST['nom'],
                ':prenom' => $_POST['prenom'],
                ':email' => $_POST['email'],
                ':role' => $_POST['role'],
                ':password' => password_hash($_POST['password'], PASSWORD_DEFAULT),
                ':id_etablissement' => $id_etablissement,
                ':contact' => $_POST['contact']
            ]);
            
            $message = '<div class="alert alert-success">Utilisateur administrateur créé avec succès ! Vous pouvez maintenant vous connecter.</div>';
        }
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">Erreur : ' . $e->getMessage() . '</div>';
    }
}

// Récupérer les établissements existants
try {
    $db = Database::getInstance()->getConnection();
    $stmt = $db->query("SELECT * FROM etablissements ORDER BY nom");
    $etablissements = $stmt->fetchAll();
} catch (PDOException $e) {
    $etablissements = [];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Créer Premier Utilisateur - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, <?php echo COLOR_BLUE; ?> 0%, <?php echo COLOR_RED; ?> 100%);
            min-height: 100vh;
            padding: 50px 0;
        }
        .setup-container {
            max-width: 600px;
            margin: 0 auto;
        }
        .setup-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            padding: 40px;
        }
        .setup-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .setup-header h1 {
            color: <?php echo COLOR_BLUE; ?>;
            font-weight: 700;
        }
    </style>
</head>
<body>
    <div class="container setup-container">
        <div class="setup-card">
            <div class="setup-header">
                <h1><i class="fas fa-user-shield"></i> Configuration Initiale</h1>
                <p class="text-muted">Créer le premier utilisateur administrateur</p>
            </div>
            
            <?php echo $message; ?>
            
            <form method="POST" action="">
                <h5 class="mb-3"><i class="fas fa-building me-2"></i>Établissement</h5>
                
                <?php if (empty($etablissements)): ?>
                    <div class="mb-3">
                        <label class="form-label">Nom de l'établissement</label>
                        <input type="text" class="form-control" name="nom_etablissement" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Adresse</label>
                        <textarea class="form-control" name="adresse_etablissement" rows="2" required></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Téléphone</label>
                            <input type="text" class="form-control" name="telephone_etablissement" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email_etablissement" required>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="mb-3">
                        <label class="form-label">Choisir un établissement</label>
                        <select class="form-select" name="id_etablissement" required>
                            <?php foreach ($etablissements as $etab): ?>
                                <option value="<?php echo $etab['id_etablissement']; ?>">
                                    <?php echo htmlspecialchars($etab['nom']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                
                <hr class="my-4">
                
                <h5 class="mb-3"><i class="fas fa-user me-2"></i>Informations</h5>
                
                <div class="row">
                    <div class="col-md-12 mb-3">
                        <label class="form-label">Choisir un rôle</label>
                        <select class="form-select" name="role" required>
                            <option >Direction </option>
                            <option >Accueil </option>
                            <option >Coordinateur </option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Nom</label>
                        <input type="text" class="form-control" name="nom" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Prénom</label>
                        <input type="text" class="form-control" name="prenom">
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" name="email" required>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Contact</label>
                    <input type="text" class="form-control" name="contact" required>
                </div>
                
                <div class="mb-4">
                    <label class="form-label">Mot de passe</label>
                    <input type="password" class="form-control" name="password" minlength="6" required>
                    <small class="text-muted">Minimum 6 caractères</small>
                </div>
                
                <button type="submit" class="btn btn-primary w-100" style="background: <?php echo COLOR_BLUE; ?>; border: none;">
                    <i class="fas fa-check me-2"></i>Créer l'utilisateur
                </button>
            </form>
            
            <div class="text-center mt-4">
                <a href="login.php" class="text-decoration-none">
                    <i class="fas fa-arrow-left me-2"></i>Retour à la connexion
                </a>
            </div>
        </div>
    </div>
</body>
</html>

 ?>