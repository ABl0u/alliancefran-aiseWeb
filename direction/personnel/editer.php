<?php
/**
 * direction/personnel/editer.php - MODIFIER PERSONNEL + PHOTO UPLOAD
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== ROLE_DIRECTION) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$message = '';
$photo_actuelle = null;

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    set_flash_message('danger', 'ID personnel invalide');
    header('Location: liste.php');
    exit;
}

$id_personnel = intval($_GET['id']);

// Récupérer données personnel
$stmt = $db->prepare("
    SELECT p.*, 
           COALESCE(CONCAT(u.prenom, ' ', u.nom), 'Non assigné') as responsable_nom
    FROM personnel p
    LEFT JOIN utilisateurs u ON p.id_responsable = u.id_user
    WHERE p.id_personnel = ? AND p.id_etablissement = ?
");
$stmt->execute([$id_personnel, $id_etablissement]);
$personnel = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$personnel) {
    set_flash_message('danger', 'Personnel non trouvé');
    header('Location: liste.php');
    exit;
}

$photo_actuelle = $personnel['photo'] ?? null;

// TRAITEMENT PHOTO + FORMULAIRE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // 1. TRAITER PHOTO
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = UPLOADS_PATH . 'photos/';
            
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $photo_file = $_FILES['photo'];
            $file_extension = strtolower(pathinfo($photo_file['name'], PATHINFO_EXTENSION));
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'];
            
            if (in_array($file_extension, $allowed_extensions) && $photo_file['size'] <= 10 * 1024 * 1024) {
                $photo_nom = 'pers_' . $id_personnel . '_' . time() . '.' . $file_extension;
                $photo_path = $upload_dir . $photo_nom;
                
                if (move_uploaded_file($photo_file['tmp_name'], $photo_path)) {
                    if ($photo_actuelle && file_exists(UPLOADS_PATH . 'photos/' . $photo_actuelle)) {
                        unlink(UPLOADS_PATH . 'photos/' . $photo_actuelle);
                    }
                    $photo_actuelle = $photo_nom;
                }
            }
        }

        // 2. TRAITER FORMULAIRE
        $nom = clean_string($_POST['nom']);
        $prenom = clean_string($_POST['prenom']);
        $contact = clean_string($_POST['contact']);
        $diplome = clean_string($_POST['diplome'] ?? '');
        $niveau_francais = clean_string($_POST['niveau_francais'] ?? '');
        $statut = clean_string($_POST['statut'] ?? '');
        $date_embauche = date_to_sql($_POST['date_embauche']);
        $salaire = floatval(str_replace(' ', '', $_POST['salaire']));
        $email = clean_string($_POST['email'] ?? '');
        $poste = clean_string($_POST['poste']);
        $type_contrat = clean_string($_POST['type_contrat'] ?? '');

        // 3. UPDATE
        $stmt = $db->prepare("
            UPDATE personnel SET
                nom = ?, prenom = ?, contact = ?, diplome = ?, niveau_francais = ?,
                date_embauche = ?, salaire = ?, email = ?, poste = ?, type_contrat = ?, statut=?,
                photo = ?
            WHERE id_personnel = ? AND id_etablissement = ?
        ");
        
        $stmt->execute([
            $nom, $prenom, $contact, $diplome ?: null, $niveau_francais ?: null,
            $date_embauche, $salaire, $email ?: null, $poste, $type_contrat ?: null, $statut ?: null,
            $photo_actuelle, $id_personnel, $id_etablissement
        ]);
        
        set_flash_message('success', 'Personnel modifié : ' . $prenom . ' ' . $nom);
        header('Location: fiche.php?id=' . $id_personnel);
        exit;
        
    } catch (PDOException $e) {
        $message = 'Erreur DB : ' . $e->getMessage();
        if (DEBUG_MODE) debug($e);
    } catch (Exception $e) {
        $message = 'Erreur : ' . $e->getMessage();
    }
}

function safe_html($value, $default = '') {
    return htmlspecialchars((string)($value ?? $default));
}

function safe_date($value) {
    if (!$value) return 'Non renseigné';
    $timestamp = strtotime($value);
    return $timestamp ? date('d/m/Y', $timestamp) : 'Date invalide';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier <?= safe_html($personnel['prenom']) . ' ' . safe_html($personnel['nom']) ?> - <?= APP_NAME ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {margin: 0; padding: 0; box-sizing: border-box;}
        
        :root {
            --primary: #2563eb;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --bg: #f1f5f9;
            --card: #ffffff;
            --text: #1e293b;
            --text-light: #64748b;
            --border: #e2e8f0;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            font-size: 14px;
            color: var(--text);
        }
        
        .main-content {
            margin-left: 260px;
            margin-top: 70px;
            padding: 1.5rem;
            max-width: 1200px;
        }
        
        /* Header Compact */
        .header {
            background: linear-gradient(135deg, var(--primary), #1e40af);
            border-radius: 12px;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            color: white;
        }
        
        .header h1 {
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
        }
        
        .header p {
            font-size: 0.875rem;
            opacity: 0.9;
        }
        
        .breadcrumb {
            display: flex;
            gap: 0.5rem;
            align-items: center;
            font-size: 0.8rem;
            margin-top: 0.75rem;
            opacity: 0.9;
        }
        
        .breadcrumb a {
            color: white;
            text-decoration: none;
        }
        
        .breadcrumb a:hover {
            text-decoration: underline;
        }
        
        /* Alert */
        .alert {
            background: white;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            border-left: 4px solid;
        }
        
        .alert-success {
            border-left-color: var(--success);
            color: var(--success);
        }
        
        .alert-danger {
            border-left-color: var(--danger);
            color: var(--danger);
        }
        
        /* Card */
        .card {
            background: var(--card);
            border-radius: 12px;
            border: 1px solid var(--border);
            overflow: hidden;
        }
        
        .info-box {
            background: #fef3c7;
            padding: 1rem;
            border-bottom: 1px solid var(--border);
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .info-box i {
            color: var(--warning);
        }
        
        /* Photo Section */
        .photo-section {
            padding: 1.5rem;
            border-bottom: 1px solid var(--border);
        }
        
        .section-title {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .section-title i {
            color: var(--primary);
        }
        
        .photo-container {
            display: grid;
            grid-template-columns: 150px 1fr;
            gap: 1.5rem;
            align-items: start;
        }
        
        .photo-preview {
            width: 150px;
            height: 150px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--primary), #1e40af);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .photo-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .photo-initials {
            color: white;
            font-size: 3rem;
            font-weight: 700;
        }
        
        .photo-upload {
            background: #f8fafc;
            border: 2px dashed var(--border);
            border-radius: 10px;
            padding: 1.5rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .photo-upload:hover {
            border-color: var(--primary);
            background: #f0f9ff;
        }
        
        .photo-upload.dragover {
            border-color: var(--primary);
            background: #dbeafe;
        }
        
        .photo-upload i {
            font-size: 2.5rem;
            color: #cbd5e1;
            margin-bottom: 0.75rem;
        }
        
        .photo-upload p {
            font-weight: 600;
            margin-bottom: 0.25rem;
        }
        
        .photo-upload small {
            color: var(--text-light);
            font-size: 0.8rem;
        }
        
        .photo-current {
            margin-top: 1rem;
            padding: 0.75rem;
            background: #d1fae5;
            border-radius: 8px;
            font-size: 0.8rem;
            color: #065f46;
            border-left: 3px solid var(--success);
        }
        
        /* Form */
        .form-section {
            padding: 1.5rem;
            border-bottom: 1px solid var(--border);
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.25rem;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        label {
            font-weight: 600;
            font-size: 0.875rem;
            margin-bottom: 0.5rem;
            color: var(--text);
        }
        
        .required {
            color: var(--danger);
            margin-left: 0.25rem;
        }
        
        .form-control, select {
            padding: 0.625rem 0.875rem;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 0.875rem;
            transition: border 0.2s;
        }
        
        .form-control:focus, select:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .currency-input {
            position: relative;
        }
        
        .currency-input input {
            padding-left: 2.5rem;
        }
        
        .currency-symbol {
            position: absolute;
            left: 0.875rem;
            top: 2.125rem;
            color: var(--text-light);
            font-weight: 600;
            font-size: 0.875rem;
        }
        
        /* Actions */
        .form-actions {
            padding: 1.5rem;
            background: #f8fafc;
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 0.625rem 1.25rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: #1e40af;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(37,99,235,0.3);
        }
        
        .btn-secondary {
            background: white;
            color: var(--text);
            border: 2px solid var(--border);
        }
        
        .btn-secondary:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        
        /* Preview Image */
        .preview-image {
            position: relative;
            width: 100%;
            height: 200px;
            border-radius: 10px;
            overflow: hidden;
        }
        
        .preview-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .preview-remove {
            position: absolute;
            top: 0.5rem;
            right: 0.5rem;
            background: var(--danger);
            color: white;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 0.875rem;
        }
        
        /* Mobile */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
            
            .photo-container {
                grid-template-columns: 1fr;
                text-align: center;
            }
            
            .photo-preview {
                margin: 0 auto;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <?php include INCLUDES_PATH . '/navbar.php'; ?>
    <?php include INCLUDES_PATH . '/sidebar.php'; ?>

    <div class="main-content">
        <?php if ($message): ?>
            <div class="alert alert-<?= strpos($message, 'Erreur') === 0 ? 'danger' : 'success' ?>">
                <i class="fas <?= strpos($message, 'Erreur') === 0 ? 'fa-exclamation-triangle' : 'fa-check-circle' ?>"></i>
                <span><?= safe_html($message) ?></span>
            </div>
        <?php endif; ?>

        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-user-edit"></i> Modifier Personnel</h1>
            <p><?= safe_html($personnel['prenom']) . ' ' . safe_html($personnel['nom']) ?> - <?= safe_html($personnel['poste']) ?></p>
            <div class="breadcrumb">
                <a href="../index.php"><i class="fas fa-home"></i> Dashboard</a>
                <span>/</span>
                <a href="liste.php">Personnel</a>
                <span>/</span>
                <span>Modifier</span>
            </div>
        </div>

        <div class="card">
            <!-- Info Box -->
            <div class="info-box">
                <i class="fas fa-info-circle"></i>
                <strong>Référence :</strong> <?= safe_html($personnel['ref_personnel']) ?> 
                <span style="color: var(--text-light);">| Créé le <?= safe_date($personnel['date_creation']) ?></span>
            </div>

            <form method="POST" id="personnelForm" enctype="multipart/form-data">
                <!-- Photo Section -->
                <div class="photo-section">
                    <h3 class="section-title"><i class="fas fa-camera"></i> Photo du Personnel</h3>
                    <div class="photo-container">
                        <div class="photo-preview">
                            <?php if ($photo_actuelle && file_exists(UPLOADS_PATH . 'photos/' . $photo_actuelle)): ?>
                                <img src="<?= UPLOADS_URL ?>photos/<?= htmlspecialchars($photo_actuelle) ?>" alt="Photo">
                            <?php else: ?>
                                <div class="photo-initials">
                                    <?= strtoupper(substr(safe_html($personnel['nom']), 0, 1)) ?>
                                    <?= strtoupper(substr(safe_html($personnel['prenom']), 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div>
                            <input type="file" name="photo" accept="image/*" style="display: none;" id="photoInput">
                            <div class="photo-upload" id="photoUpload" onclick="document.getElementById('photoInput').click()">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <p><?= $photo_actuelle ? 'Remplacer la photo' : 'Ajouter une photo' ?></p>
                                <small>Tous formats • Max 10Mo • Glissez-déposez</small>
                            </div>
                            
                            <div id="photoPreview" style="margin-top: 1rem; display: none;"></div>
                            
                            <?php if ($photo_actuelle): ?>
                                <div class="photo-current">
                                    <i class="fas fa-check-circle"></i>
                                    Photo actuelle : <?= safe_html(pathinfo($photo_actuelle, PATHINFO_FILENAME)) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Informations Personnelles -->
                <div class="form-section">
                    <h3 class="section-title"><i class="fas fa-user-circle"></i> Informations Personnelles</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Nom<span class="required">*</span></label>
                            <input type="text" name="nom" class="form-control" required value="<?= safe_html($personnel['nom']) ?>" maxlength="50">
                        </div>
                        <div class="form-group">
                            <label>Prénom<span class="required">*</span></label>
                            <input type="text" name="prenom" class="form-control" required value="<?= safe_html($personnel['prenom']) ?>" maxlength="50">
                        </div>
                        <div class="form-group">
                            <label>Contact<span class="required">*</span></label>
                            <input type="text" name="contact" class="form-control" required value="<?= safe_html($personnel['contact']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" class="form-control" value="<?= safe_html($personnel['email']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Diplôme</label>
                            <input type="text" name="diplome" class="form-control" value="<?= safe_html($personnel['diplome']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Niveau Français</label>
                            <select name="niveau_francais" class="form-control">
                                <option value="">Sélectionner...</option>
                                <?php 
                                $niveaux = ['A1'=>'A1 - Débutant', 'A2'=>'A2 - Élémentaire', 'B1'=>'B1 - Intermédiaire', 'B2'=>'B2 - Avancé', 'C1'=>'C1 - Autonome', 'C2'=>'C2 - Maîtrise', 'Natif'=>'Natif'];
                                foreach ($niveaux as $code => $label): ?>
                                    <option value="<?= $code ?>" <?= ($personnel['niveau_francais'] ?? '') === $code ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Informations Professionnelles -->
                <div class="form-section">
                    <h3 class="section-title"><i class="fas fa-briefcase"></i> Informations Professionnelles</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Poste<span class="required">*</span></label>
                            <input type="text" name="poste" class="form-control" required value="<?= safe_html($personnel['poste']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Type Contrat</label>
                            <select name="type_contrat" class="form-control">
                                <option value="">Sélectionner...</option>
                                <option value="CDI" <?= ($personnel['type_contrat'] ?? '') === 'CDI' ? 'selected' : '' ?>>CDI</option>
                                <option value="CDD" <?= ($personnel['type_contrat'] ?? '') === 'CDD' ? 'selected' : '' ?>>CDD</option>
                                <option value="Vacataire" <?= ($personnel['type_contrat'] ?? '') === 'Vacataire' ? 'selected' : '' ?>>Vacataire</option>
                                <option value="Freelance" <?= ($personnel['type_contrat'] ?? '') === 'Freelance' ? 'selected' : '' ?>>Freelance</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Date Embauche<span class="required">*</span></label>
                            <input type="date" name="date_embauche" class="form-control" required value="<?= htmlspecialchars($personnel['date_embauche'] ?? '') ?>" max="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="form-group currency-input">
                            <label>Salaire Mensuel<span class="required">*</span></label>
                            <span class="currency-symbol"><?= CURRENCY_SYMBOL ?></span>
                            <input type="text" name="salaire" class="form-control salaire-input" required value="<?= number_format($personnel['salaire'] ?? 0, 0, ',', ' ') ?>">
                        </div>
                        <div class="form-group">
                            <label>Statut</label>
                            <select name="statut" class="form-control">
                                <option value="">Sélectionner...</option>
                                <option value="Actif" <?= ($personnel['statut'] ?? '') === 'Actif' ? 'selected' : '' ?>>Actif</option>
                                <option value="Inactif" <?= ($personnel['statut'] ?? '') === 'Inactif' ? 'selected' : '' ?>>Inactif</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="form-actions">
                    <a href="liste.php" class="btn btn-secondary">
                        <i class="fas fa-list"></i> Liste
                    </a>
                    <a href="fiche.php?id=<?= $id_personnel ?>" class="btn btn-secondary">
                        <i class="fas fa-eye"></i> Voir Fiche
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Enregistrer
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const photoInput = document.getElementById('photoInput');
        const photoUpload = document.getElementById('photoUpload');
        const photoPreview = document.getElementById('photoPreview');
        
        // Drag & Drop
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            photoUpload.addEventListener(eventName, e => {
                e.preventDefault();
                e.stopPropagation();
            });
        });
        
        ['dragenter', 'dragover'].forEach(eventName => {
            photoUpload.addEventListener(eventName, () => photoUpload.classList.add('dragover'));
        });
        
        ['dragleave', 'drop'].forEach(eventName => {
            photoUpload.addEventListener(eventName, () => photoUpload.classList.remove('dragover'));
        });
        
        photoUpload.addEventListener('drop', e => {
            const file = e.dataTransfer.files[0];
            if (file && file.type.startsWith('image/') && file.size <= 10*1024*1024) {
                photoInput.files = e.dataTransfer.files;
                displayPreview(file);
            } else {
                alert('Image invalide (max 10Mo)');
            }
        });
        
        photoInput.addEventListener('change', e => {
            const file = e.target.files[0];
            if (file && file.type.startsWith('image/') && file.size <= 10*1024*1024) {
                displayPreview(file);
            } else {
                alert('Image invalide (max 10Mo)');
                photoInput.value = '';
            }
        });
        
        function displayPreview(file) {
            const reader = new FileReader();
            reader.onload = e => {
                photoPreview.style.display = 'block';
                photoPreview.innerHTML = `
                    <div class="preview-image">
                        <img src="${e.target.result}">
                        <div class="preview-remove" onclick="clearPreview()">✕</div>
                    </div>
                `;
            };
            reader.readAsDataURL(file);
        }
        
        function clearPreview() {
            photoInput.value = '';
            photoPreview.style.display = 'none';
            photoPreview.innerHTML = '';
        }
        
        // Format Salaire
        document.querySelector('.salaire-input')?.addEventListener('input', e => {
            let value = e.target.value.replace(/[^\d]/g, '');
            value = value.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
            e.target.value = value;
        });
        
        // Validation
        document.getElementById('personnelForm').addEventListener('submit', e => {
            const salaireInput = document.querySelector('[name="salaire"]');
            const salaireNet = parseFloat(salaireInput.value.replace(/[\s,]/g, ''));
            if (isNaN(salaireNet) || salaireNet <= 0) {
                e.preventDefault();
                alert('Salaire invalide');
                return false;
            }
        });
    </script>
</body>
</html>