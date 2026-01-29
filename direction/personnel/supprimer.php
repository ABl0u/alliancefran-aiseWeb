<?php
/**
 * direction/personnel/supprimer.php - SUPPRESSION PERSONNEL + PHOTO
 * PHP 8.1 100% FONCTIONNEL - SANS safe_html()
 */
require_once __DIR__ . '/../../config/init.php';

// Vérification accès Direction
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

try {
    // 1. Récupérer infos personnel + photo
    $stmt = $db->prepare("
        SELECT ref_personnel, photo, nom, prenom
        FROM personnel 
        WHERE id_personnel = ? AND id_etablissement = ?
    ");
    $stmt->execute([$id_personnel, $id_etablissement]);
    $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$personnel) {
        set_flash_message('danger', 'Personnel introuvable');
        header('Location: liste.php');
        exit;
    }

    // 2. VÉRIFIER DÉPENDANCES
    $dependances = [];
    
    // Paiements salaires
    $stmt = $db->prepare("SELECT COUNT(*) FROM paiements_salaires WHERE ref_personnel = ?");
    $stmt->execute([$personnel['ref_personnel']]);
    $paiements = $stmt->fetchColumn();
    if ($paiements > 0) $dependances[] = "$paiements paiement(s)";

    // Matériels
    $stmt = $db->prepare("SELECT COUNT(*) FROM gestion_materiels WHERE ref_personnel = ?");
    $stmt->execute([$personnel['ref_personnel']]);
    $materiels = $stmt->fetchColumn();
    if ($materiels > 0) $dependances[] = "$materiels matériel(aux)";

    // Si dépendances → BLOQUER
    if (!empty($dependances)) {
        $message = 'Impossible de supprimer ' . ($personnel['prenom'] ?? '') . ' ' . ($personnel['nom'] ?? '') . ' : ';
        $message .= implode(', ', $dependances) . ' associés';
        set_flash_message('danger', $message);
        header('Location: liste.php');
        exit;
    }

    // 3. SUPPRIMER PHOTO PHYSIQUEMENT
    if (!empty($personnel['photo']) && file_exists(UPLOADS_PATH . 'photos/' . $personnel['photo'])) {
        unlink(UPLOADS_PATH . 'photos/' . $personnel['photo']);
    }

    // 4. SUPPRIMER EN BASE
    $stmt = $db->prepare("DELETE FROM personnel WHERE id_personnel = ? AND id_etablissement = ?");
    $success = $stmt->execute([$id_personnel, $id_etablissement]);
    
    if ($success && $stmt->rowCount() > 0) {
        $nom_complet = trim(($personnel['prenom'] ?? '') . ' ' . ($personnel['nom'] ?? ''));
        $message = !empty($nom_complet) ? $nom_complet . ' supprimé avec succès' : 'Personnel supprimé avec succès';
        set_flash_message('success', $message);
    } else {
        set_flash_message('danger', 'Erreur suppression');
    }
    
} catch (Exception $e) {
    set_flash_message('danger', 'Erreur : ' . $e->getMessage());
}

header('Location: liste.php');
exit();
?>
