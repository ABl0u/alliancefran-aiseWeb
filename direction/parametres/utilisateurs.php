<?php
require_once __DIR__ . '/../../config/init.php';

// Vérification accès Direction
if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== ROLE_DIRECTION) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$message = '';

// Handle activate/deactivate actions
if(isset($_POST['action']) && isset($_POST['user_id'])){
    $user_id = $_POST['user_id'];
    $action = $_POST['action'];
    
    if($action == 'activate'){
        $stmt = $pdo->prepare("UPDATE users SET status='active' WHERE id=?");
        $stmt->execute([$user_id]);
        $message = "Utilisateur activé avec succès.";
        $message_type = "success";
    } elseif($action == 'deactivate'){
        $stmt = $pdo->prepare("UPDATE users SET status='inactive' WHERE id=?");
        $stmt->execute([$user_id]);
        $message = "Utilisateur désactivé avec succès.";
        $message_type = "warning";
    } elseif($action == 'delete'){
        $stmt = $pdo->prepare("DELETE FROM users WHERE id=?");
        $stmt->execute([$user_id]);
        $message = "Utilisateur supprimé avec succès.";
        $message_type = "danger";
    }
}

// Fetch all users
$stmt = $pdo->query("SELECT * FROM users ORDER BY created_at DESC");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<?php include '../includes/header.php'; ?>

<style>
    :root {
        --gradient-primary: linear-gradient(135deg, #ff6b35 0%, #f7931e 100%);
        --gradient-success: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        --gradient-danger: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
        --shadow-soft: 0 4px 15px rgba(0, 0, 0, 0.08);
        --shadow-hover: 0 8px 20px rgba(0, 0, 0, 0.12);
    }

    body {
        background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
        min-height: 100vh;
    }

    .page-header {
        background: white;
        border-radius: 15px;
        padding: 20px 25px;
        margin-bottom: 25px;
        box-shadow: var(--shadow-soft);
        display: flex;
        justify-content: space-between;
        align-items: center;
        animation: fadeInDown 0.6s ease-out;
    }

    .page-header h3 {
        font-weight: 700;
        color: #2d3748;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 1.4rem;
    }

    .page-header .icon-wrapper {
        width: 40px;
        height: 40px;
        background: var(--gradient-primary);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 1.1rem;
    }

    .btn-add {
        background: var(--gradient-primary);
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 10px;
        font-weight: 600;
        font-size: 0.9rem;
        transition: all 0.3s ease;
        box-shadow: 0 4px 12px rgba(255, 107, 53, 0.3);
    }

    .btn-add:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 18px rgba(255, 107, 53, 0.4);
        color: white;
    }

    .users-card {
        background: white;
        border-radius: 15px;
        padding: 25px;
        box-shadow: var(--shadow-soft);
        animation: fadeInUp 0.6s ease-out;
    }

    .alert {
        border-radius: 10px;
        border: none;
        padding: 12px 18px;
        font-size: 0.9rem;
        margin-bottom: 20px;
        animation: slideDown 0.5s ease-out;
    }

    .alert-success {
        background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
        color: #155724;
        border-left: 4px solid #28a745;
    }

    .alert-warning {
        background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
        color: #856404;
        border-left: 4px solid #ffc107;
    }

    .alert-danger {
        background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
        color: #721c24;
        border-left: 4px solid #dc3545;
    }

    .table-responsive {
        border-radius: 10px;
        overflow: hidden;
    }

    .table {
        margin-bottom: 0;
    }

    .table thead th {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        color: #2d3748;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.75rem;
        letter-spacing: 0.5px;
        border: none;
        padding: 15px 12px;
    }

    .table tbody td {
        padding: 15px 12px;
        vertical-align: middle;
        color: #4b5563;
        font-size: 0.9rem;
        border-bottom: 1px solid #f3f4f6;
    }

    .table tbody tr {
        transition: all 0.3s ease;
    }

    .table tbody tr:hover {
        background: #f9fafb;
        transform: scale(1.01);
    }

    .badge {
        padding: 6px 12px;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.75rem;
        letter-spacing: 0.3px;
    }

    .badge-success {
        background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        color: white;
    }

    .badge-danger {
        background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
        color: white;
    }

    .badge-primary {
        background: var(--gradient-primary);
        color: white;
    }

    .badge-secondary {
        background: linear-gradient(135deg, #6c757d 0%, #5a6268 100%);
        color: white;
    }

    .btn-action {
        padding: 6px 12px;
        border-radius: 8px;
        border: none;
        font-size: 0.8rem;
        font-weight: 600;
        transition: all 0.3s ease;
        margin: 0 3px;
    }

    .btn-success {
        background: var(--gradient-success);
        color: white;
    }

    .btn-success:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(17, 153, 142, 0.3);
    }

    .btn-warning {
        background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        color: white;
    }

    .btn-warning:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(240, 147, 251, 0.3);
    }

    .btn-danger {
        background: var(--gradient-danger);
        color: white;
    }

    .btn-danger:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(250, 112, 154, 0.3);
    }

    /* Avatar Styles */
    .user-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        position: relative;
        border: 2px solid #e5e7eb;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    }

    .user-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .user-avatar-initials {
        background: var(--gradient-primary);
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: 700;
        font-size: 1rem;
        text-transform: uppercase;
    }

    @keyframes fadeInDown {
        from {
            opacity: 0;
            transform: translateY(-20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes slideDown {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @media (max-width: 768px) {
        .page-header {
            flex-direction: column;
            gap: 15px;
            text-align: center;
        }

        .page-header h3 {
            font-size: 1.2rem;
        }

        .table {
            font-size: 0.85rem;
        }

        .btn-action {
            padding: 5px 10px;
            font-size: 0.75rem;
        }
    }
</style>

<?php include '../includes/navbar.php'; ?>
<div class="d-flex">
    <?php include '../includes/sidebar.php'; ?>

    <div class="flex-grow-1 p-4">

        <!-- Header -->
        <div class="page-header">
            <h3>
                <div class="icon-wrapper">
                    <i class="fas fa-users"></i>
                </div>
                Gestion des Utilisateurs
            </h3>
            <a href="add_user.php" class="btn-add">
                <i class="fas fa-plus me-2"></i>
                Ajouter un utilisateur
            </a>
        </div>

        <!-- Alert Messages -->
        <?php if(isset($message)): ?>
            <div class="alert alert-<?= $message_type ?>" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?= $message ?>
            </div>
        <?php endif; ?>

        <!-- Users Table -->
        <div class="users-card">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Avatar</th>
                            <th>Nom</th>
                            <th>Email</th>
                            <th>Rôle</th>
                            <th>Statut</th>
                            <th>Tentatives</th>
                            <th>Date création</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($users as $user): 
                            // Vérifier si une photo de profil existe
                            $profile_photo = null;
                            if(!empty($user['photo'])) {
                                $photo_path = '../uploads/profiles/' . $user['photo'];
                                if(file_exists($photo_path)) {
                                    $profile_photo = $photo_path;
                                }
                            }
                            
                            // Générer les initiales
                            $initials = strtoupper(substr($user['full_name'], 0, 1));
                            $name_parts = explode(' ', $user['full_name']);
                            if(count($name_parts) > 1) {
                                $initials = strtoupper(substr($name_parts[0], 0, 1) . substr($name_parts[1], 0, 1));
                            }
                        ?>
                            <tr>
                                <td>
                                    <div class="user-avatar">
                                        <?php if($profile_photo): ?>
                                            <img src="<?= htmlspecialchars($profile_photo) ?>" 
                                                 alt="<?= htmlspecialchars($user['full_name']) ?>"
                                                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                            <div class="user-avatar-initials" style="display:none;">
                                                <?= $initials ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="user-avatar-initials">
                                                <?= $initials ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($user['full_name']) ?></strong>
                                </td>
                                <td><?= htmlspecialchars($user['email']) ?></td>
                                <td>
                                    <?php if($user['role'] == 'admin'): ?>
                                        <span class="badge badge-primary">
                                            <i class="fas fa-crown me-1"></i> Admin
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">
                                            <i class="fas fa-user me-1"></i> Utilisateur
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if($user['status'] == 'active'): ?>
                                        <span class="badge badge-success">
                                            <i class="fas fa-check-circle me-1"></i> Actif
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">
                                            <i class="fas fa-times-circle me-1"></i> Inactif
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $user['login_attempts'] >= 3 ? 'badge-danger' : 'badge-secondary' ?>">
                                        <?= $user['login_attempts'] ?> / 5
                                    </span>
                                </td>
                                <td><?= date('d/m/Y H:i', strtotime($user['created_at'])) ?></td>
                                <td>
                                    <?php if($user['status'] == 'active'): ?>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Voulez-vous vraiment désactiver cet utilisateur ?');">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <input type="hidden" name="action" value="deactivate">
                                            <button type="submit" class="btn-action btn-warning" title="Désactiver">
                                                <i class="fas fa-ban"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <input type="hidden" name="action" value="activate">
                                            <button type="submit" class="btn-action btn-success" title="Activer">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    
                                    <?php if($_SESSION['user_id'] != $user['id']): ?>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('ATTENTION : Cette action est irréversible ! Voulez-vous vraiment supprimer cet utilisateur ?');">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <button type="submit" class="btn-action btn-danger" title="Supprimer">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<script>
    // Auto-hide alert after 5 seconds
    const alert = document.querySelector('.alert');
    if(alert) {
        setTimeout(() => {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        }, 5000);
    }
</script>

<?php include '../includes/footer.php'; ?>
