<?php
/**
 * direction/personnel/creer.php - AJOUT PERSONNEL 100% ADAPTÉ
 * Alliance Française Madagascar
 */
require_once __DIR__ . '/../../config/init.php';

// Vérification accès Direction
if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== ROLE_DIRECTION) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Génération référence automatique
        $stmt = $db->prepare("SELECT COUNT(*) FROM personnel WHERE id_etablissement = ?");
        $stmt->execute([$id_etablissement]);
        $count = $stmt->fetchColumn() + 1;
        $ref_personnel = PREFIX_PERSONNEL . '-' . date('Y') . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);
        
        // Nettoyage et validation
        $nom = clean_string($_POST['nom']);
        $prenom = clean_string($_POST['prenom']);
        $contact = clean_string($_POST['contact']);
        $diplome = clean_string($_POST['diplome'] ?? '');
        $niveau_francais = clean_string($_POST['niveau_francais'] ?? '');
        $date_embauche = date_to_sql($_POST['date_embauche']);
        $salaire = floatval(str_replace([' ', ','], '', $_POST['salaire']));
        $email = clean_string($_POST['email'] ?? '');
        $poste = clean_string($_POST['poste']);
        $type_contrat = clean_string($_POST['type_contrat'] ?? '');
        
        // Insertion
        $stmt = $db->prepare("
            INSERT INTO personnel (
                ref_personnel, nom, prenom, contact, diplome, niveau_francais,
                date_embauche, salaire, email, poste, type_contrat,
                id_responsable, id_etablissement, date_creation, statut
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'Actif')
        ");
        
        $stmt->execute([
            $ref_personnel, $nom, $prenom, $contact, $diplome ?: null,
            $niveau_francais ?: null, $date_embauche, $salaire, $email ?: null,
            $poste, $type_contrat ?: null, SessionManager::getUserId(), $id_etablissement
        ]);
        
        set_flash_message('success', MSG_SUCCESS_CREATE . ' : ' . $prenom . ' ' . $nom);
        header('Location: liste.php');
        exit;
        
    } catch (PDOException $e) {
        $message = MSG_ERROR_CREATE . ' : ' . $e->getMessage();
        if (DEBUG_MODE) debug($e);
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter Personnel - <?= APP_NAME ?></title>
    <link href="<?= ASSETS_URL ?>/libs/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --af-blue: #1e3a8a;
            --af-red: #dc2626;
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #06b6d4;
            --bg: #f8fafc;
            --surface: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --text-muted: #64748b;
            --shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: var(--bg);
            color: var(--text);
            font-size: 0.875rem;
            line-height: 1.5;
        }
        
        .main-content {
            margin-left: 260px;
            margin-top: 70px;
            padding: 1.25rem;
        }
        
        /* Header */
        .page-header {
            background: linear-gradient(135deg, var(--af-blue), #1e40af);
            color: white;
            padding: 1.5rem 2rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 12px rgba(30, 58, 138, 0.2);
        }
        
        .page-header h1 {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0 0 0.5rem 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .page-header-subtitle {
            font-size: 0.875rem;
            opacity: 0.9;
            margin-bottom: 0.75rem;
        }
        
        .breadcrumb {
            display: flex;
            gap: 0.5rem;
            align-items: center;
            font-size: 0.8125rem;
            opacity: 0.95;
        }
        
        .breadcrumb a {
            color: white;
            text-decoration: none;
            transition: opacity 0.2s;
        }
        
        .breadcrumb a:hover {
            opacity: 0.8;
        }
        
        /* Info Box */
        .info-box {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.1) 0%, rgba(59, 130, 246, 0.05) 100%);
            border: 2px solid rgba(59, 130, 246, 0.2);
            border-radius: 10px;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: flex-start;
            gap: 1rem;
        }
        
        .info-box i {
            color: var(--info);
            font-size: 1.5rem;
            flex-shrink: 0;
        }
        
        .info-box-content {
            flex: 1;
            font-size: 0.8125rem;
        }
        
        .info-box-content strong {
            display: block;
            margin-bottom: 0.25rem;
            color: var(--text);
        }
        
        /* Card */
        .card {
            background: var(--surface);
            border-radius: 12px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            max-width: 1000px;
            margin: 0 auto;
        }
        
        /* Section */
        .form-section {
            padding: 1.5rem 2rem;
            border-bottom: 1px solid var(--border);
        }
        
        .form-section:last-child {
            border-bottom: none;
        }
        
        .section-title {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--af-blue);
            margin-bottom: 1.25rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid var(--af-blue);
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .section-title i {
            font-size: 1.25rem;
        }
        
        /* Form Grid */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.25rem;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        label {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--text);
            font-size: 0.8125rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        label .required {
            color: var(--danger);
            font-size: 1.1em;
        }
        
        .form-control, select {
            padding: 0.625rem 0.875rem;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 0.875rem;
            transition: all 0.2s ease;
            background: var(--surface);
            font-family: inherit;
        }
        
        .form-control:focus, select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }
        
        .form-control::placeholder {
            color: #cbd5e1;
        }
        
        /* Currency Input */
        .currency-input {
            position: relative;
        }
        
        .currency-input input {
            padding-left: 3.5rem;
        }
        
        .currency-symbol {
            position: absolute;
            left: 0.875rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-weight: 600;
            font-size: 0.875rem;
            pointer-events: none;
        }
        
        /* Form Actions */
        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            padding: 1.5rem 2rem;
            background: #fafbfc;
            border-top: 1px solid var(--border);
        }
        
        /* Buttons */
        .btn {
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
            justify-content: center;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--af-blue), #1e40af);
            color: white;
            box-shadow: 0 2px 8px rgba(30, 58, 138, 0.3);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(30, 58, 138, 0.4);
        }
        
        .btn-secondary {
            background: var(--surface);
            color: var(--af-blue);
            border: 2px solid var(--af-blue);
        }
        
        .btn-secondary:hover {
            background: var(--af-blue);
            color: white;
        }
        
        /* Alert */
        .alert {
            padding: 1rem 1.25rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            border-left: 4px solid;
            font-size: 0.875rem;
        }
        
        .alert i {
            font-size: 1.125rem;
            flex-shrink: 0;
        }
        
        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            border-left-color: var(--success);
            color: #065f46;
        }
        
        .alert-danger {
            background: rgba(239, 68, 68, 0.1);
            border-left-color: var(--danger);
            color: #991b1b;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 56px;
                padding: 1rem;
            }
            
            .page-header {
                padding: 1.25rem 1.5rem;
            }
            
            .page-header h1 {
                font-size: 1.25rem;
            }
            
            .form-section {
                padding: 1.25rem 1.5rem;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .form-actions {
                flex-direction: column;
                padding: 1.25rem 1.5rem;
            }
            
            .btn {
                width: 100%;
            }
        }
        
        /* Input Icons */
        .input-with-icon {
            position: relative;
        }
        
        .input-with-icon i {
            position: absolute;
            left: 0.875rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 0.875rem;
        }
        
        .input-with-icon input {
            padding-left: 2.5rem;
        }
        
        /* Select Enhancement */
        select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2364748b' d='M6 9L1 4h10z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.875rem center;
            padding-right: 2.5rem;
        }
    </style>
</head>
<body>
    <?php include INCLUDES_PATH . '/navbar.php'; ?>
    <?php include INCLUDES_PATH . '/sidebar.php'; ?>

    <div class="main-content">
        <?php if ($message): ?>
            <div class="alert alert-<?= strpos($message, MSG_ERROR_CREATE) === 0 ? 'danger' : 'success' ?>">
                <i class="fas <?= strpos($message, MSG_ERROR_CREATE) === 0 ? 'fa-exclamation-triangle' : 'fa-check-circle' ?>"></i>
                <div><?= htmlspecialchars($message) ?></div>
            </div>
        <?php endif; ?>

        <!-- HEADER -->
        <div class="page-header">
            <h1>
                <i class="fas fa-user-plus"></i>
                Ajouter Nouveau Personnel
            </h1>
            <div class="page-header-subtitle">
                Enregistrer un nouveau membre pour <?= SessionManager::getEtablissementName() ?>
            </div>
            <div class="breadcrumb">
                <a href="../index.php"><i class="fas fa-home"></i> Dashboard</a>
                <span>/</span>
                <a href="liste.php"><i class="fas fa-users"></i> Personnel</a>
                <span>/</span>
                <span>Ajouter</span>
            </div>
        </div>

        <!-- INFO BOX -->
        <div class="info-box">
            <i class="fas fa-info-circle"></i>
            <div class="info-box-content">
                <strong>Information importante</strong>
                La référence sera générée automatiquement avec le préfixe <?= PREFIX_PERSONNEL ?>. 
                Les champs marqués d'un astérisque (*) sont obligatoires. 
                Le salaire doit être exprimé en <?= CURRENCY_SYMBOL ?>.
            </div>
        </div>

        <!-- FORMULAIRE -->
        <div class="card">
            <form method="POST" id="personnelForm">
                <!-- Section 1: Informations personnelles -->
                <div class="form-section">
                    <h3 class="section-title">
                        <i class="fas fa-user-circle"></i>
                        Informations Personnelles
                    </h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Nom <span class="required">*</span></label>
                            <input type="text" name="nom" class="form-control" required 
                                   placeholder="RAKOTO" maxlength="50">
                        </div>
                        
                        <div class="form-group">
                            <label>Prénom <span class="required">*</span></label>
                            <input type="text" name="prenom" class="form-control" required 
                                   placeholder="Jean" maxlength="50">
                        </div>
                        
                        <div class="form-group">
                            <label>Contact <span class="required">*</span></label>
                            <div class="input-with-icon">
                                <i class="fas fa-phone"></i>
                                <input type="text" name="contact" class="form-control" required 
                                       placeholder="034 12 345 67">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Email</label>
                            <div class="input-with-icon">
                                <i class="fas fa-envelope"></i>
                                <input type="email" name="email" class="form-control" 
                                       placeholder="jean.rakoto@af.mg">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Diplôme</label>
                            <input type="text" name="diplome" class="form-control" 
                                   placeholder="Ex: Master Didactique FLE">
                        </div>
                        
                        <div class="form-group">
                            <label>Niveau Français</label>
                            <select name="niveau_francais" class="form-control">
                                <option value="">Sélectionner un niveau...</option>
                                <?php foreach (NIVEAUX_FRANCAIS as $code => $label): ?>
                                    <option value="<?= $code ?>"><?= $label ?></option>
                                <?php endforeach; ?>
                                <option value="Natif">Natif</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Informations professionnelles -->
                <div class="form-section">
                    <h3 class="section-title">
                        <i class="fas fa-briefcase"></i>
                        Informations Professionnelles
                    </h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Poste <span class="required">*</span></label>
                            <input type="text" name="poste" class="form-control" required 
                                   placeholder="Professeur FLE / Administrateur">
                        </div>
                        
                        <div class="form-group">
                            <label>Type de Contrat</label>
                            <select name="type_contrat" class="form-control">
                                <option value="">Sélectionner un type...</option>
                                <option value="CDI">CDI - Contrat à Durée Indéterminée</option>
                                <option value="CDD">CDD - Contrat à Durée Déterminée</option>
                                <option value="Vacataire">Vacataire</option>
                                <option value="Freelance">Freelance</option>
                                <option value="Stage">Stage</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Date d'Embauche <span class="required">*</span></label>
                            <input type="date" name="date_embauche" class="form-control" required 
                                   max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
                        </div>
                        
                        <div class="form-group currency-input">
                            <label>Salaire Mensuel <span class="required">*</span></label>
                            <span class="currency-symbol"><?= CURRENCY_SYMBOL ?></span>
                            <input type="text" name="salaire" class="form-control salaire-input" required 
                                   placeholder="1 500 000">
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="form-actions">
                    <a href="liste.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i>
                        Retour à la liste
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        Enregistrer Personnel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Validation du formulaire
        document.getElementById('personnelForm').addEventListener('submit', function(e) {
            const salaireInput = document.querySelector('[name="salaire"]');
            const contact = document.querySelector('[name="contact"]').value;
            
            // Nettoyer le salaire pour la validation
            let salaireNet = parseFloat(salaireInput.value.replace(/[\s,]/g, ''));
            
            if (isNaN(salaireNet) || salaireNet <= 0) {
                e.preventDefault();
                alert('⚠️ Le salaire est invalide. Il doit être supérieur à 0 <?= CURRENCY_SYMBOL ?>.');
                salaireInput.focus();
                return false;
            }
            
            // Validation contact (basique)
            if (contact.length < 9) {
                e.preventDefault();
                alert('⚠️ Le numéro de contact semble invalide.');
                document.querySelector('[name="contact"]').focus();
                return false;
            }
            
            // Mettre le salaire nettoyé pour PHP
            salaireInput.value = salaireNet;
        });

        // Format monétaire en temps réel
        document.querySelector('.salaire-input').addEventListener('input', function(e) {
            let value = e.target.value.replace(/[^\d]/g, ''); // Garder que les chiffres
            
            // Ajouter des espaces tous les 3 chiffres
            value = value.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
            
            e.target.value = value;
        });

        // Sélectionner tout au focus
        document.querySelector('.salaire-input').addEventListener('focus', function() {
            this.select();
        });

        // Mettre en majuscules le nom
        document.querySelector('[name="nom"]').addEventListener('input', function(e) {
            e.target.value = e.target.value.toUpperCase();
        });

        // Capitaliser le prénom
        document.querySelector('[name="prenom"]').addEventListener('blur', function(e) {
            let value = e.target.value.trim();
            if (value) {
                e.target.value = value.charAt(0).toUpperCase() + value.slice(1).toLowerCase();
            }
        });

        // Formater le contact
        document.querySelector('[name="contact"]').addEventListener('input', function(e) {
            let value = e.target.value.replace(/[^\d]/g, '');
            
            // Format: 034 12 345 67
            if (value.length > 3 && value.length <= 5) {
                value = value.slice(0, 3) + ' ' + value.slice(3);
            } else if (value.length > 5 && value.length <= 8) {
                value = value.slice(0, 3) + ' ' + value.slice(3, 5) + ' ' + value.slice(5);
            } else if (value.length > 8) {
                value = value.slice(0, 3) + ' ' + value.slice(3, 5) + ' ' + value.slice(5, 8) + ' ' + value.slice(8, 10);
            }
            
            e.target.value = value;
        });
    </script>
</body>
</html>