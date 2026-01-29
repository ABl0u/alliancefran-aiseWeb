<?php
/**
 * direction/personnel/fiche.php - Fiche Personnel Compact
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== ROLE_DIRECTION) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    set_flash_message('danger', 'ID invalide');
    header('Location: liste.php');
    exit;
}

$id_personnel = intval($_GET['id']);

$stmt = $db->prepare("
    SELECT 
        p.id_personnel, p.ref_personnel,
        COALESCE(p.nom, '') as nom,
        COALESCE(p.prenom, '') as prenom,
        COALESCE(p.contact, '') as contact, 
        COALESCE(p.diplome, '') as diplome,
        COALESCE(p.statut, '') as statut,
        COALESCE(p.niveau_francais, '') as niveau_francais, p.date_embauche,
        p.salaire, COALESCE(p.email, '') as email, COALESCE(p.poste, '') as poste,
        COALESCE(p.type_contrat, '') as type_contrat, p.id_responsable,
        p.id_etablissement, p.date_creation, COALESCE(p.photo, '') as photo,
        COALESCE(CONCAT(u.prenom, ' ', u.nom), 'Non assigné') as responsable_nom
    FROM personnel p
    LEFT JOIN utilisateurs u ON p.id_responsable = u.id_user
    WHERE p.id_personnel = ? AND p.id_etablissement = ?
");
$stmt->execute([$id_personnel, $id_etablissement]);
$personnel = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$personnel) {
    set_flash_message('danger', 'Personnel introuvable');
    header('Location: liste.php');
    exit;
}

function safe_html($value, $default = 'Non renseigné') {
    return htmlspecialchars((string)($value ?? $default));
}

function safe_date($value) {
    if (!$value) return 'Non renseigné';
    $timestamp = strtotime($value);
    return $timestamp ? date('d/m/Y', $timestamp) : 'Date invalide';
}

function safe_montant($value) {
    $value = floatval($value ?? 0);
    return $value ? number_format($value, 0, ',', ' ') . ' ' . CURRENCY_SYMBOL : '0 ' . CURRENCY_SYMBOL;
}

function has_photo($photo) {
    return $photo && file_exists(UPLOADS_PATH . 'photos/' . $photo);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiche <?= safe_html($personnel['prenom']) . ' ' . safe_html($personnel['nom']) ?> - <?= APP_NAME ?></title>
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
        
        /* Header */
        .header {
            background: linear-gradient(135deg, var(--primary), #1e40af);
            border-radius: 12px;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
        }
        
        .header h1 {
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .header p {
            font-size: 0.875rem;
            opacity: 0.9;
            margin-top: 0.25rem;
        }
        
        .header-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        /* Buttons */
        .btn {
            padding: 0.5rem 1rem;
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
            white-space: nowrap;
        }
        
        .btn-white {
            background: white;
            color: var(--primary);
        }
        
        .btn-white:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .btn-outline {
            background: transparent;
            color: white;
            border: 2px solid white;
        }
        
        .btn-outline:hover {
            background: white;
            color: var(--primary);
        }
        
        /* Profile Card */
        .profile-card {
            background: var(--card);
            border-radius: 12px;
            border: 1px solid var(--border);
            overflow: hidden;
            margin-bottom: 1.5rem;
        }
        
        .profile-header {
            padding: 1.5rem;
            display: flex;
            gap: 1.5rem;
            align-items: start;
            border-bottom: 1px solid var(--border);
        }
        
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--primary), #1e40af);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2.5rem;
            font-weight: 700;
            overflow: hidden;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            position: relative;
        }
        
        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .profile-avatar::after {
            content: '\f030';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            position: absolute;
            bottom: 8px;
            right: 8px;
            background: rgba(255,255,255,0.9);
            color: var(--primary);
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
        }
        
        .profile-info {
            flex: 1;
        }
        
        .profile-name {
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 0.5rem;
        }
        
        .profile-poste {
            font-size: 1.125rem;
            color: var(--primary);
            font-weight: 600;
            margin-bottom: 1rem;
        }
        
        .profile-badges {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }
        
        .badge {
            padding: 0.375rem 0.75rem;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
        }
        
        .badge-success {
            background: #d1fae5;
            color: #065f46;
        }
        
        .badge-danger {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .badge-info {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .profile-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 0.75rem;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text-light);
            font-size: 0.875rem;
        }
        
        .meta-item i {
            width: 16px;
            text-align: center;
        }
        
        /* Info Sections */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 1.5rem;
            padding: 1.5rem;
        }
        
        .info-section h3 {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid var(--border);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .info-section h3 i {
            color: var(--primary);
        }
        
        .info-list {
            display: flex;
            flex-direction: column;
            gap: 0.875rem;
        }
        
        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem;
            background: #f8fafc;
            border-radius: 8px;
            gap: 1rem;
        }
        
        .info-label {
            font-weight: 600;
            color: var(--text-light);
            font-size: 0.875rem;
            min-width: 140px;
        }
        
        .info-value {
            color: var(--text);
            text-align: right;
            font-weight: 500;
            font-size: 0.875rem;
        }
        
        .info-value strong {
            color: var(--primary);
        }
        
        .info-value em {
            color: var(--text-light);
        }
        
        /* Mobile */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .header-actions {
                width: 100%;
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
            
            .profile-header {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-avatar {
                width: 100px;
                height: 100px;
                font-size: 2rem;
                margin: 0 auto;
            }
            
            .profile-name {
                font-size: 1.5rem;
            }
            
            .profile-poste {
                font-size: 1rem;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
                padding: 1rem;
            }
            
            .info-item {
                flex-direction: column;
                align-items: flex-start;
                text-align: left;
            }
            
            .info-value {
                text-align: left;
            }
        }
    </style>
</head>
<body>
    <?php include INCLUDES_PATH . '/navbar.php'; ?>
    <?php include INCLUDES_PATH . '/sidebar.php'; ?>

    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <div>
                <h1><i class="fas fa-id-card"></i> Fiche Personnel</h1>
                <p><?= safe_html($personnel['prenom']) . ' ' . safe_html($personnel['nom']) ?></p>
            </div>
            <div class="header-actions">
                <a href="editer.php?id=<?= $id_personnel ?>" class="btn btn-white">
                    <i class="fas fa-edit"></i> Modifier
                </a>
                <a href="liste.php" class="btn btn-outline">
                    <i class="fas fa-arrow-left"></i> Retour
                </a>
            </div>
        </div>

        <!-- Profile Card -->
        <div class="profile-card">
            <div class="profile-header">
                <!-- Avatar -->
                <div class="profile-avatar">
                    <?php if (has_photo($personnel['photo'])): ?>
                        <img src="<?= UPLOADS_URL ?>photos/<?= htmlspecialchars($personnel['photo']) ?>" alt="Photo" loading="lazy">
                    <?php else: ?>
                        <?= strtoupper(substr(safe_html($personnel['nom']), 0, 1) . substr(safe_html($personnel['prenom']), 0, 1)) ?>
                    <?php endif; ?>
                </div>
                
                <!-- Info -->
                <div class="profile-info">
                    <div class="profile-name">
                        <?= safe_html($personnel['prenom']) . ' ' . safe_html($personnel['nom']) ?>
                    </div>
                    <div class="profile-poste"><?= safe_html($personnel['poste']) ?></div>
                    
                    <!-- Badges -->
                    <div class="profile-badges">
                        <?php if ($personnel['statut'] === "Actif"): ?>
                            <span class="badge badge-success">
                                <i class="fas fa-check-circle"></i> Actif
                            </span>
                        <?php else: ?>
                            <span class="badge badge-danger">
                                <i class="fas fa-times-circle"></i> <?= safe_html($personnel['statut']) ?>
                            </span>
                        <?php endif; ?>
                        
                        <span class="badge badge-info">
                            <i class="fas fa-tag"></i> <?= safe_html($personnel['ref_personnel']) ?>
                        </span>
                        
                        <?php if ($personnel['photo']): ?>
                            <span class="badge badge-info">
                                <i class="fas fa-camera"></i> Photo
                            </span>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Meta -->
                    <div class="profile-meta">
                        <div class="meta-item">
                            <i class="fas fa-calendar-check"></i>
                            <span>Embauché: <?= safe_date($personnel['date_embauche']) ?></span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-clock"></i>
                            <span>
                                <?php 
                                if ($personnel['date_embauche']) {
                                    $date1 = new DateTime($personnel['date_embauche']);
                                    $date2 = new DateTime();
                                    $interval = $date1->diff($date2);
                                    echo $interval->y . ' an(s) ' . $interval->m . ' mois';
                                } else {
                                    echo 'Non renseigné';
                                }
                                ?>
                            </span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-user-tie"></i>
                            <span>Par: <?= safe_html($personnel['responsable_nom']) ?></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Info Grid -->
            <div class="info-grid">
                <!-- Coordonnées -->
                <div class="info-section">
                    <h3><i class="fas fa-address-book"></i> Coordonnées</h3>
                    <div class="info-list">
                        <div class="info-item">
                            <span class="info-label">Contact</span>
                            <span class="info-value"><strong><?= safe_html($personnel['contact']) ?></strong></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Email</span>
                            <span class="info-value">
                                <?= $personnel['email'] ? safe_html($personnel['email']) : '<em>Non renseigné</em>' ?>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Diplôme</span>
                            <span class="info-value"><?= safe_html($personnel['diplome']) ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Niveau Français</span>
                            <span class="info-value">
                                <?php if ($personnel['niveau_francais']): ?>
                                    <span class="badge badge-info"><?= safe_html($personnel['niveau_francais']) ?></span>
                                <?php else: ?>
                                    <em>Non renseigné</em>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Professionnel -->
                <div class="info-section">
                    <h3><i class="fas fa-briefcase"></i> Informations Professionnelles</h3>
                    <div class="info-list">
                        <div class="info-item">
                            <span class="info-label">Poste</span>
                            <span class="info-value"><strong><?= safe_html($personnel['poste']) ?></strong></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Type Contrat</span>
                            <span class="info-value"><?= safe_html($personnel['type_contrat']) ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Date Embauche</span>
                            <span class="info-value"><?= safe_date($personnel['date_embauche']) ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Salaire Mensuel</span>
                            <span class="info-value"><strong><?= safe_montant($personnel['salaire']) ?></strong></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Créé le</span>
                            <span class="info-value"><?= safe_date($personnel['date_creation']) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>