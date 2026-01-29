<?php
/**
 * logistique/ajouter.php - Ajout Fournisseur Logistique
 * ✅ PAGE DÉDIÉE AJOUT (même design que modal)
 */
require_once __DIR__ . '/../../config/init.php';
if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Direction') {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_logistique = SessionManager::getUserId();
$exercice = date('Y');

// ✅ VÉRIFICATION RÔLE LOGISTIQUE
try {
    $stmt_role = $db->prepare("
        SELECT r.nom_role 
        FROM roles r 
        JOIN utilisateurs_roles ur ON r.id_role = ur.id_role 
        WHERE ur.id_user = ?
    ");
    $stmt_role->execute([$id_logistique]);
    $role_logistique = $stmt_role->fetchColumn();
    
    if ($role_logistique !== 'Logistique') {
        header('Location: ' . APP_URL . '/auth/login.php');
        exit;
    }
} catch (Exception $e) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

// ✅ AJOUT FOURNISSEUR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter_fournisseur'])) {
    try {
        $nom_fournisseur = trim($_POST['nom_fournisseur']);
        $contact = trim($_POST['contact']);
        $telephone = trim($_POST['telephone']);
        $email = trim($_POST['email']);
        $adresse = trim($_POST['adresse']);
        $type_activite = trim($_POST['type_activite']);
        
        $stmt = $db->prepare("
            INSERT INTO fournisseurs (
                nom_fournisseur, contact, telephone, email, adresse, type_activite,
                id_responsable, id_etablissement, exercice, date_ajout
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $nom_fournisseur, $contact, $telephone, $email, $adresse, $type_activite,
            $id_logistique, $id_etablissement, $exercice
        ]);
        
        $_SESSION['flash']['success'][] = 'Fournisseur "' . htmlspecialchars($nom_fournisseur) . '" ajouté avec succès.';
        header('Location: fournisseurs.php');
        exit;
    } catch (Exception $e) {
        $_SESSION['flash']['danger'][] = 'Erreur: ' . $e->getMessage();
    }
}

// Flash messages
function show_flash_messages() {
    if (empty($_SESSION['flash'])) return;
    foreach ($_SESSION['flash'] as $type => $messages) {
        foreach ((array)$messages as $msg) {
            $cls = $type === 'success' ? 'alert-success'
                 : ($type === 'danger' ? 'alert-danger'
                 : ($type === 'warning' ? 'alert-warning' : 'alert-info'));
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
    <title>Ajouter Fournisseur - Logistique - <?= APP_NAME ?? 'Alliance Française' ?></title>
    <link href="<?= ASSETS_URL ?? '/assets' ?>/libs/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --af-blue: #1e3a8a;
            --af-red: #dc2626;
            --success: #059669;
            --warning: #f59e0b;
            --primary: #6366f1;
            --primary-hover: #4f46e5;
            --bg-main: #f8fafc;
            --surface: #ffffff;
            --text-primary: #0f172a;
            --text-secondary: #64748b;
            --text-muted: #94a3b8;
            --border-color: #e2e8f0;
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.08);
            --shadow-md: 0 4px 6px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 8px 15px rgba(0, 0, 0, 0.12);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: var(--bg-main);
            font-size: 14px;
            color: var(--text-primary);
            line-height: 1.5;
        }

        .main-content {
            margin-left: 260px;
            margin-top: 60px;
            padding: 1.25rem;
            min-height: calc(100vh - 60px);
        }

        .page-header {
            background: var(--surface);
            border-radius: 12px;
            padding: 1.25rem 1.5rem;
            box-shadow: var(--shadow-sm);
            margin-bottom: 1.25rem;
            border: 1px solid var(--border-color);
        }

        .page-title h1 {
            font-size: 1.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--af-blue), var(--af-red));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin: 0 0 0.25rem 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .page-subtitle {
            color: var(--text-secondary);
            font-size: 0.875rem;
            margin: 0;
        }

        .card {
            background: var(--surface);
            border-radius: 12px;
            padding: 2rem;
            box-shadow: var(--shadow-sm);
            margin-bottom: 1.25rem;
            border: 1px solid var(--border-color);
            max-width: 800px;
            margin-left: auto;
            margin-right: auto;
        }

        .card h2 {
            font-size: 1.3rem;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0 0 2rem 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            text-align: center;
        }

        .form-row {
            display: flex;
            gap: 1.5rem;
            flex-wrap: wrap;
            margin-bottom: 1.5rem;
        }

        .form-group {
            flex: 1;
            min-width: 280px;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            font-size: 0.875rem;
            color: var(--text-primary);
            text-transform: uppercase;
            letter-spacing: 0.025em;
        }

        .form-control {
            padding: 0.875rem 1rem;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 0.95rem;
            background: var(--surface);
            width: 100%;
            transition: all 0.3s ease;
            height: 48px;
            box-shadow: var(--shadow-sm);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15), var(--shadow-md);
            transform: translateY(-1px);
        }

        .form-control.textarea {
            height: auto;
            min-height: 100px;
            resize: vertical;
            padding: 1rem;
        }

        .input-group {
            display: flex;
            background: var(--surface);
            border: 2px solid var(--border-color);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s ease;
        }

        .input-group:focus-within {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15), var(--shadow-md);
        }

        .input-group-text {
            background: linear-gradient(135deg, #f8fafc, #f1f5f9);
            padding: 0.875rem 1.25rem;
            font-weight: 600;
            color: var(--text-secondary);
            border: none;
            display: flex;
            align-items: center;
        }

        .input-group .form-control {
            border: none;
            box-shadow: none;
            border-radius: 0;
            height: 48px;
        }

        .btn-group {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 2.5rem;
        }

        .btn {
            padding: 1rem 2.5rem;
            border-radius: 12px;
            font-weight: 700;
            border: none;
            cursor: pointer;
            font-size: 0.95rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            transition: all 0.3s ease;
            height: 52px;
            min-width: 160px;
            box-shadow: var(--shadow-md);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-hover));
            color: #fff;
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(99, 102, 241, 0.4);
        }

        .btn-secondary {
            background: linear-gradient(135deg, var(--text-secondary), #475569);
            color: #fff;
            box-shadow: 0 4px 15px rgba(100, 116, 139, 0.3);
        }

        .btn-secondary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(100, 116, 139, 0.4);
        }

        .alert {
            padding: 1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            font-size: 0.95rem;
            border: 1px solid;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .alert-success {
            background: rgba(5, 150, 105, 0.1);
            color: var(--success);
            border-color: rgba(5, 150, 105, 0.2);
        }

        .alert-danger {
            background: rgba(220, 38, 38, 0.1);
            color: var(--af-red);
            border-color: rgba(220, 38, 38, 0.2);
        }

        .required {
            color: var(--af-red);
        }

        .btn-close {
            width: 28px;
            height: 28px;
            opacity: 0.7;
            background: transparent;
            border: none;
            cursor: pointer;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .btn-close:hover {
            opacity: 1;
            background: rgba(255, 255, 255, 0.2);
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 56px;
                padding: 1rem;
            }
            
            .form-row {
                flex-direction: column;
                gap: 1rem;
            }
            
            .form-group {
                min-width: 100%;
            }
            
            .btn-group {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
<?php include INCLUDES_PATH . '/navbar.php'; ?>
<?php include INCLUDES_PATH . '/sidebar.php'; ?>

<div class="main-content">
    <?php show_flash_messages(); ?>

    <div class="page-header">
        <div class="page-title">
            <h1><i class="fas fa-plus-circle"></i>Ajouter Fournisseur</h1>
            <p class="page-subtitle">Logistique - Exercice <?= $exercice ?></p>
        </div>
    </div>

    <div class="card">
        <h2><i class="fas fa-user-plus"></i>Nouvel fournisseur</h2>
        
        <form method="POST">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Nom du fournisseur <span class="required">*</span></label>
                    <input type="text" name="nom_fournisseur" class="form-control" required 
                           placeholder="Ex: Papeterie ABC" maxlength="255">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Contact principal</label>
                    <input type="text" name="contact" class="form-control" 
                           placeholder="Ex: Jean Dupont">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Téléphone <span class="required">*</span></label>
                    <input type="tel" name="telephone" class="form-control" required 
                           placeholder="Ex: 06 12 34 56 78" pattern="[0-9\s+()-]{10,20}">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" 
                           placeholder="contact@fournisseur.com">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Adresse complète</label>
                <textarea name="adresse" class="form-control textarea" 
                          placeholder="123 Rue de la Papeterie, Ville, Code Postal"></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Type d'activité <span class="required">*</span></label>
                    <select name="type_activite" class="form-control" required>
                        <option value="">Sélectionner activité...</option>
                        <option value="Papeterie">📚 Papeterie</option>
                        <option value="Fournitures bureau">📋 Fournitures bureau</option>
                        <option value="Nettoyage">🧹 Nettoyage</option>
                        <option value="Entretien">🔧 Entretien</option>
                        <option value="Électricité">⚡ Électricité</option>
                        <option value="Plomberie">🚿 Plomberie</option>
                        <option value="Imprimerie">🖨️ Imprimerie</option>
                        <option value="Autres">📦 Autres</option>
                    </select>
                </div>
            </div>

            <input type="hidden" name="exercice" value="<?= $exercice ?>">

            <div class="btn-group">
                <a href="fournisseurs.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i>Retour liste
                </a>
                <button type="submit" name="ajouter_fournisseur" class="btn btn-primary">
                    <i class="fas fa-save"></i>Enregistrer fournisseur
                </button>
            </div>
        </form>
    </div>
</div>

<script src="<?= ASSETS_URL ?? '/assets' ?>/libs/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-format téléphone
    const telInput = document.querySelector('input[name="telephone"]');
    if (telInput) {
        telInput.addEventListener('input', function() {
            let value = this.value.replace(/\D/g, '');
            if (value.length >= 10) {
                value = value.substring(0, 10);
            }
            this.value = value.replace(/(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})/, '$1 $2 $3 $4 $5');
        });
    }

    // Focus premier champ
    document.querySelector('input[name="nom_fournisseur"]').focus();
});
</script>
</body>
</html>

