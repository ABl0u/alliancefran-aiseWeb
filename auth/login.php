<?php
/**
 * auth/login.php - Page de connexion
 * Alliance Française Madagascar
 */

// Charger la configuration
require_once __DIR__ . '/../config/init.php';

// Si déjà connecté, rediriger vers le tableau de bord
if (is_logged_in()) {
    header('Location: ../index.php');
    exit;
}

$error = '';
$success = '';

// Traitement du formulaire de connexion
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $id_etablissement = intval($_POST['id_etablissement'] ?? 0);
    
    if (empty($email) || empty($password) || $id_etablissement === 0) {
        $error = 'Veuillez remplir tous les champs';
    } else {
        try {
            $db = Database::getInstance()->getConnection();
            
            // Rechercher l'utilisateur avec son établissement
            $sql = "SELECT u.*, e.nom as nom_etablissement, e.logo 
                    FROM utilisateurs u 
                    INNER JOIN etablissements e ON u.id_etablissement = e.id_etablissement 
                    WHERE u.email = :email 
                    AND u.id_etablissement = :id_etablissement 
                    AND u.statut = 'Actif'";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':email' => $email,
                ':id_etablissement' => $id_etablissement
            ]);
            
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['mot_de_passe'])) {
                // Connexion réussie - Initialiser la session
                // S'assurer que toutes les clés nécessaires sont présentes
                $session_data = [
                    'id_user' => $user['id_user'],
                    'nom' => $user['nom'],
                    'prenom' => $user['prenom'] ?? '',
                    'role' => $user['role'],
                    'photo' => $user['photo'] ?? '',
                    'email' => $user['email'] ?? '',
                    'id_etablissement' => $user['id_etablissement'],
                    'nom_etablissement' => $user['nom_etablissement'],
                    'logo' => $user['logo'] ?? ''
                ];
                
                init_session($session_data);
                
                // Debug temporaire (à supprimer après test)
                if (DEBUG_MODE) {
                    error_log("Session initialisée pour : " . $user['email']);
                    error_log("Role : " . $user['role']);
                    error_log("Session ID : " . session_id());
                }
                
                // Rediriger selon le rôle
                switch ($user['role']) {
                    case 'Direction':
                        header('Location: ../direction/index.php');
                        break;
                    case 'Coordinateur':
                        header('Location: ../coordinateur/index.php');
                        break;
                    case 'Accueil':
                        header('Location: ../accueil/index.php');
                        break;
                    default:
                        header('Location: ../index.php');
                }
                exit;
            } else {
                $error = 'Email, mot de passe ou établissement incorrect';
            }
        } catch (PDOException $e) {
            if (DEBUG_MODE) {
                $error = 'Erreur de connexion : ' . $e->getMessage();
            } else {
                $error = 'Erreur de connexion. Veuillez réessayer.';
            }
        }
    }
}

// Récupérer la liste des établissements
try {
    $db = Database::getInstance()->getConnection();
    $stmt = $db->query("SELECT id_etablissement, nom FROM etablissements ORDER BY nom");
    $etablissements = $stmt->fetchAll();
} catch (PDOException $e) {
    $etablissements = [];
    if (DEBUG_MODE) {
        $error = 'Erreur lors du chargement des établissements : ' . $e->getMessage();
    }
}

// Message de timeout
if (isset($_GET['timeout']) && $_GET['timeout'] == 1) {
    $error = 'Votre session a expiré. Veuillez vous reconnecter.';
}

// Message d'accès refusé
if (isset($_GET['access']) && $_GET['access'] == 'denied') {
    $error = 'Vous devez vous connecter pour accéder à cette page.';
}

// Message de rôle invalide
if (isset($_GET['error']) && $_GET['error'] == 'role_invalide') {
    $error = 'Rôle utilisateur invalide. Veuillez contacter l\'administrateur.';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --af-blue: <?php echo COLOR_BLUE; ?>;
            --af-red: <?php echo COLOR_RED; ?>;
            --af-white: <?php echo COLOR_WHITE; ?>;
        }
        
        body {
            background: linear-gradient(135deg, var(--af-blue) 0%, var(--af-red) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding: 20px;
        }
        
        .login-container {
            max-width: 450px;
            width: 100%;
        }
        
        .login-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
        }
        
        .login-header {
            background: var(--af-blue);
            color: white;
            padding: 40px 30px;
            text-align: center;
        }
        
        .login-header h1 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .login-header p {
            opacity: 0.9;
            margin: 0;
        }
        
        .login-body {
            padding: 40px 30px;
        }
        
        .form-label {
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
        }
        
        .form-control, .form-select {
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            padding: 12px 15px;
            font-size: 15px;
            transition: all 0.3s;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--af-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 61, 165, 0.15);
        }
        
        .input-group-text {
            background: transparent;
            border: 2px solid #e0e0e0;
            border-right: none;
            border-radius: 10px 0 0 10px;
        }
        
        .input-group .form-control {
            border-left: none;
            border-radius: 0 10px 10px 0;
        }
        
        .btn-login {
            background: var(--af-blue);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 14px;
            font-size: 16px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s;
        }
        
        .btn-login:hover {
            background: var(--af-red);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(237, 41, 57, 0.3);
        }
        
        .alert {
            border-radius: 10px;
            border: none;
        }
        
        .footer-text {
            text-align: center;
            color: white;
            margin-top: 20px;
            font-size: 14px;
        }
        
        .tricolor-bar {
            height: 5px;
            background: linear-gradient(to right, var(--af-blue) 33%, white 33%, white 66%, var(--af-red) 66%);
        }
        
        .logo-placeholder {
            width: 80px;
            height: 80px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 32px;
            color: var(--af-blue);
            /*background: af-red !important;*/
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #6c757d;
            z-index: 10;
        }
        
        .password-wrapper {
            position: relative;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="tricolor-bar"></div>
            <div class="login-header">
                <div class="logo-placeholder">
                    <img 
                        src="<?= ASSETS_URL ?>/images/logos/logo.png"
                        alt="Logo <?= APP_NAME ?>"
                        height="80" style="border-radius: 50px;"
                     >
                    
                </div>
                <h1>Alliance Française</h1>
                <p>Madagascar</p>
            </div>
            
            <div class="login-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert alert-success" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <div class="mb-3">
                        <label for="id_etablissement" class="form-label">
                            <i class="fas fa-building me-2"></i>Établissement
                        </label>
                        <select class="form-select" id="id_etablissement" name="id_etablissement" required>
                            <option value="">Choisir un établissement</option>
                            <?php foreach ($etablissements as $etab): ?>
                                <option value="<?php echo $etab['id_etablissement']; ?>" 
                                        <?php echo (isset($_POST['id_etablissement']) && $_POST['id_etablissement'] == $etab['id_etablissement']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($etab['nom']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="email" class="form-label">
                            <i class="fas fa-envelope me-2"></i>Email
                        </label>
                        <div class="input-group">
                            <span class="input-group-text">
                                <i class="fas fa-user"></i>
                            </span>
                            <input type="email" class="form-control" id="email" name="email" 
                                   placeholder="votre.email@exemple.com" required 
                                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="password" class="form-label">
                            <i class="fas fa-lock me-2"></i>Mot de passe
                        </label>
                        <div class="password-wrapper">
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="fas fa-key"></i>
                                </span>
                                <input type="password" class="form-control" id="password" name="password" 
                                       placeholder="••••••••" required>
                            </div>
                            <i class="fas fa-eye password-toggle" id="togglePassword"></i>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-login">
                        <i class="fas fa-sign-in-alt me-2"></i>Se connecter
                    </button>
                </form>
            </div>
        </div>
        
        <div class="footer-text">
            <p>&copy; <?php echo date('Y'); ?> Alliance Française Madagascar. Tous droits réservés.</p>
            <p>Version <?php echo APP_VERSION; ?></p>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        
        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
        
        // Auto-dismiss alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>