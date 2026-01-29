<?php
require_once __DIR__ . '/../../config/init.php';

// Vérification de l'accès
if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Accueil') {
    header('Location: ../../auth/login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_responsable = SessionManager::getUserId();
$active_page = 'inscr_liste';

// === TRAITEMENTS POST ===

// === PAIEMENT COURS ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enregistrer_paiement'])) {
    try {
        $db->beginTransaction();

        $id_inscription = (int)$_POST['id_inscription'];
        $paiement_aujourdhui = (float)$_POST['paiement_aujourdhui'];

        $stmt = $db->prepare("
            SELECT ic.*, (ic.montant - ic.montant_paye) as montant_restant
            FROM inscriptions_cours ic
            WHERE ic.id_inscription = ? AND ic.id_etablissement = ?
            FOR UPDATE
        ");
        $stmt->execute([$id_inscription, $id_etablissement]);
        $inscription = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$inscription) {
            throw new Exception('Inscription introuvable');
        }

        $reste_payer = $inscription['montant_restant'];

        // Validation montant
        if ($paiement_aujourdhui > $reste_payer) {
            throw new Exception("Montant trop élevé ! Reste à payer: " . number_format($reste_payer, 0, ',', ' ') . " Ar");
        }

        // Calculer nouveau montant payé
        $nouveau_paye = $inscription['montant_paye'] + $paiement_aujourdhui;
        $nouveau_reste = $inscription['montant'] - $nouveau_paye;

        // Déterminer statut
        if ($nouveau_reste <= 0) {
            $statut = 'Payé';
        } elseif ($nouveau_paye > 0) {
            $statut = 'Avancé';
        } else {
            $statut = 'Avancé'; // Pour les nouvelles inscriptions non payées
        }

        // Mise à jour inscription
        $db->prepare("
            UPDATE inscriptions_cours
            SET montant_paye = ?, montant_restant = ?, statut_paiement = ?, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$nouveau_paye, $nouveau_reste, $statut, $id_inscription, $id_etablissement]);

        $db->commit();

        // Message de succès détaillé
        $client_complet = trim(($inscription['prenom_client'] ? $inscription['prenom_client'] . ' ' : '') . $inscription['nom_client']);
        $msg_success = "✅ <strong>Paiement enregistré avec succès !</strong><br>";
        $msg_success .= "Référence: <strong>{$inscription['reference']}</strong><br>";
        $msg_success .= "Client: <strong>{$client_complet}</strong><br>";
        $msg_success .= "Versement: <strong>" . number_format($paiement_aujourdhui, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Total payé: <strong>" . number_format($nouveau_paye, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Reste à payer: <strong>" . number_format($nouveau_reste, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Statut: <strong>{$statut}</strong>";

        $_SESSION['flash']['success'][] = $msg_success;

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors du paiement: ' . $e->getMessage();
    }
}

// === CHANGER STATUT COURS ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['changer_statut'])) {
    try {
        $db->beginTransaction();

        $id_inscription = (int)$_POST['id_inscription'];
        $nouveau_statut = $_POST['nouveau_statut'];

        $db->prepare("
            UPDATE inscriptions_cours
            SET statut_paiement = ?, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$nouveau_statut, $id_inscription, $id_etablissement]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Statut de paiement mis à jour avec succès !";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la mise à jour du statut';
    }
}

// === SUPPRIMER INSCRIPTION COURS ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_inscription'])) {
    try {
        $db->beginTransaction();

        $id_inscription = (int)$_POST['id_inscription'];

        $db->prepare("DELETE FROM inscriptions_cours WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$id_inscription, $id_etablissement]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription supprimée avec succès !";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la suppression';
    }
}

// === PAIEMENT EXAMEN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paiement_examen'])) {
    try {
        $db->beginTransaction();

        $id_inscription_examen = (int)$_POST['id_inscription_examen'];
        $paiement_aujourdhui = (float)$_POST['montant_paye'];

        $stmt = $db->prepare("
            SELECT ie.*, (ie.montant - ie.montant_paye) as montant_restant
            FROM inscriptions_examens ie
            WHERE ie.id_inscription = ? AND ie.id_etablissement = ?
            FOR UPDATE
        ");
        $stmt->execute([$id_inscription_examen, $id_etablissement]);
        $inscription = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$inscription) {
            throw new Exception('Inscription introuvable');
        }

        $reste_payer = $inscription['montant_restant'];

        // Validation montant
        if ($paiement_aujourdhui > $reste_payer) {
            throw new Exception("Montant trop élevé ! Reste à payer: " . number_format($reste_payer, 0, ',', ' ') . " Ar");
        }

        // Calculer nouveau montant payé
        $nouveau_paye = $inscription['montant_paye'] + $paiement_aujourdhui;
        $nouveau_reste = $inscription['montant'] - $nouveau_paye;

        // Déterminer statut
        if ($nouveau_reste <= 0) {
            $statut = 'Payé';
        } elseif ($nouveau_paye > 0) {
            $statut = 'Avancé';
        } else {
            $statut = 'Avancé';
        }

        // Mise à jour inscription
        $db->prepare("
            UPDATE inscriptions_examens
            SET montant_paye = ?, montant_restant = ?, statut_paiement = ?, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$nouveau_paye, $nouveau_reste, $statut, $id_inscription_examen, $id_etablissement]);

        $db->commit();

        // Message de succès détaillé
        $client_complet = trim(($inscription['prenom_eleve'] ? $inscription['prenom_eleve'] . ' ' : '') . $inscription['nom_eleve']);
        $msg_success = "✅ <strong>Paiement enregistré avec succès !</strong><br>";
        $msg_success .= "Référence: <strong>{$inscription['reference']}</strong><br>";
        $msg_success .= "Client: <strong>{$client_complet}</strong><br>";
        $msg_success .= "Versement: <strong>" . number_format($paiement_aujourdhui, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Total payé: <strong>" . number_format($nouveau_paye, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Reste à payer: <strong>" . number_format($nouveau_reste, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Statut: <strong>{$statut}</strong>";

        $_SESSION['flash']['success'][] = $msg_success;

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors du paiement: ' . $e->getMessage();
    }
}

// === MARQUER COMME BOURSIER EXAMEN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['statut_boursier'])) {
    try {
        $db->beginTransaction();

        $id_inscription_examen = (int)$_POST['id_inscription_examen'];

        $db->prepare("
            UPDATE inscriptions_examens
            SET statut_paiement = 'Boursier', montant_paye = 0, montant_restant = 0, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$id_inscription_examen, $id_etablissement]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Élève marqué comme boursier avec succès !";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la mise à jour';
    }
}

// === SUPPRIMER INSCRIPTION EXAMEN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_inscription']) && isset($_POST['id_inscription_examen'])) {
    try {
        $db->beginTransaction();

        $id_inscription_examen = (int)$_POST['id_inscription_examen'];

        $db->prepare("DELETE FROM inscriptions_examens WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$id_inscription_examen, $id_etablissement]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription supprimée avec succès !";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la suppression';
    }
}

// === PAIEMENT FORMATION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enregistrer_paiement']) && isset($_POST['id_inscription'])) {
    try {
        $db->beginTransaction();

        $id_inscription = (int)$_POST['id_inscription'];
        $paiement_aujourdhui = (float)$_POST['paiement_aujourdhui'];

        $stmt = $db->prepare("
            SELECT ifo.*, (ifo.montant - ifo.montant_paye) as montant_restant
            FROM inscriptions_formations ifo
            WHERE ifo.id_inscription = ? AND ifo.id_etablissement = ?
            FOR UPDATE
        ");
        $stmt->execute([$id_inscription, $id_etablissement]);
        $inscription = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$inscription) {
            throw new Exception('Inscription introuvable');
        }

        $reste_payer = $inscription['montant_restant'];

        // Validation montant
        if ($paiement_aujourdhui > $reste_payer) {
            throw new Exception("Montant trop élevé ! Reste à payer: " . number_format($reste_payer, 0, ',', ' ') . " Ar");
        }

        // Calculer nouveau montant payé
        $nouveau_paye = $inscription['montant_paye'] + $paiement_aujourdhui;
        $nouveau_reste = $inscription['montant'] - $nouveau_paye;

        // Déterminer statut
        if ($nouveau_reste <= 0) {
            $statut = 'Payé';
        } elseif ($nouveau_paye > 0) {
            $statut = 'Avancé';
        } else {
            $statut = 'Avancé';
        }

        // Mise à jour inscription
        $db->prepare("
            UPDATE inscriptions_formations
            SET montant_paye = ?, montant_restant = ?, statut_paiement = ?, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$nouveau_paye, $nouveau_reste, $statut, $id_inscription, $id_etablissement]);

        $db->commit();

        // Message de succès détaillé
        $client_complet = trim(($inscription['prenom_client'] ? $inscription['prenom_client'] . ' ' : '') . $inscription['nom_client']);
        $msg_success = "✅ <strong>Paiement enregistré avec succès !</strong><br>";
        $msg_success .= "Référence: <strong>{$inscription['reference']}</strong><br>";
        $msg_success .= "Client: <strong>{$client_complet}</strong><br>";
        $msg_success .= "Versement: <strong>" . number_format($paiement_aujourdhui, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Total payé: <strong>" . number_format($nouveau_paye, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Reste à payer: <strong>" . number_format($nouveau_reste, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Statut: <strong>{$statut}</strong>";

        $_SESSION['flash']['success'][] = $msg_success;

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors du paiement: ' . $e->getMessage();
    }
}

// === SUPPRIMER INSCRIPTION FORMATION ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_inscription']) && !isset($_POST['id_inscription_examen']) && !isset($_POST['id_inscription_activite'])) {
    try {
        $db->beginTransaction();

        $id_inscription = (int)$_POST['id_inscription'];

        $db->prepare("DELETE FROM inscriptions_formations WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$id_inscription, $id_etablissement]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription supprimée avec succès !";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la suppression';
    }
}

// === PAIEMENT ACTIVITE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paiement_activite'])) {
    try {
        $db->beginTransaction();

        $id_inscription_activite = (int)$_POST['id_inscription_activite'];
        $paiement_aujourdhui = (float)$_POST['montant_paye'];

        $stmt = $db->prepare("
            SELECT ia.*, (ia.montant - ia.montant_paye) as montant_restant
            FROM inscriptions_activites ia
            WHERE ia.id_inscription = ? AND ia.id_etablissement = ?
            FOR UPDATE
        ");
        $stmt->execute([$id_inscription_activite, $id_etablissement]);
        $inscription = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$inscription) {
            throw new Exception('Inscription introuvable');
        }

        $reste_payer = $inscription['montant_restant'];

        // Validation montant
        if ($paiement_aujourdhui > $reste_payer) {
            throw new Exception("Montant trop élevé ! Reste à payer: " . number_format($reste_payer, 0, ',', ' ') . " Ar");
        }

        // Calculer nouveau montant payé
        $nouveau_paye = $inscription['montant_paye'] + $paiement_aujourdhui;
        $nouveau_reste = $inscription['montant'] - $nouveau_paye;

        // Déterminer statut
        if ($nouveau_reste <= 0) {
            $statut = 'Payé';
        } elseif ($nouveau_paye > 0) {
            $statut = 'Avancé';
        } else {
            $statut = 'Avancé';
        }

        // Mise à jour inscription
        $db->prepare("
            UPDATE inscriptions_activites
            SET montant_paye = ?, montant_restant = ?, statut_paiement = ?, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$nouveau_paye, $nouveau_reste, $statut, $id_inscription_activite, $id_etablissement]);

        $db->commit();

        // Message de succès détaillé
        $client_complet = trim(($inscription['prenom_client'] ? $inscription['prenom_client'] . ' ' : '') . $inscription['nom_client']);
        $msg_success = "✅ <strong>Paiement enregistré avec succès !</strong><br>";
        $msg_success .= "Référence: <strong>{$inscription['reference']}</strong><br>";
        $msg_success .= "Client: <strong>{$client_complet}</strong><br>";
        $msg_success .= "Versement: <strong>" . number_format($paiement_aujourdhui, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Total payé: <strong>" . number_format($nouveau_paye, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Reste à payer: <strong>" . number_format($nouveau_reste, 0, ',', ' ') . " Ar</strong><br>";
        $msg_success .= "Statut: <strong>{$statut}</strong>";

        $_SESSION['flash']['success'][] = $msg_success;

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors du paiement: ' . $e->getMessage();
    }
}

// === MARQUER COMME BOURSIER ACTIVITE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['statut_boursier']) && isset($_POST['id_inscription_activite'])) {
    try {
        $db->beginTransaction();

        $id_inscription_activite = (int)$_POST['id_inscription_activite'];

        $db->prepare("
            UPDATE inscriptions_activites
            SET statut_paiement = 'Boursier', montant_paye = 0, montant_restant = 0, date_modification = NOW()
            WHERE id_inscription = ? AND id_etablissement = ?
        ")->execute([$id_inscription_activite, $id_etablissement]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Élève marqué comme boursier avec succès !";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la mise à jour';
    }
}

// === SUPPRIMER INSCRIPTION ACTIVITE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_inscription']) && isset($_POST['id_inscription_activite'])) {
    try {
        $db->beginTransaction();

        $id_inscription_activite = (int)$_POST['id_inscription_activite'];

        $db->prepare("DELETE FROM inscriptions_activites WHERE id_inscription = ? AND id_etablissement = ?")
           ->execute([$id_inscription_activite, $id_etablissement]);

        $db->commit();
        $_SESSION['flash']['success'][] = "✅ Inscription supprimée avec succès !";

    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash']['danger'][] = '❌ Erreur lors de la suppression';
    }
}

// === DONNÉES INSCRIPTIONS COURS ===
$inscriptions_cours = $db->query("
    SELECT ic.*,
           (ic.montant - ic.montant_paye) as montant_restant_calcule,
           ic.reference as reference_inscription,
           ic.nom_client as nom_eleve,
           ic.prenom_client as prenom_eleve,
           ic.contact as telephone,
           ic.montant,
           ic.id_inscription as id_inscription_cours,
           s.titre as titre_session,
           s.periode
    FROM inscriptions_cours ic
    LEFT JOIN sessions s ON ic.reference_session = s.reference
    WHERE ic.id_etablissement = $id_etablissement
    ORDER BY ic.date_inscription DESC
")->fetchAll(PDO::FETCH_ASSOC);

$total_inscriptions_cours = count($inscriptions_cours);
$inscriptions_cours_payees = 0;
$inscriptions_cours_avancees = 0;
$inscriptions_cours_boursiers = 0;
foreach ($inscriptions_cours as $i) {
    if ($i['statut_paiement'] == 'Payé') $inscriptions_cours_payees++;
    if ($i['statut_paiement'] == 'Avancé') $inscriptions_cours_avancees++;
    if ($i['statut_paiement'] == 'Boursier') $inscriptions_cours_boursiers++;
}

// === DONNÉES INSCRIPTIONS EXAMENS ===
$inscriptions_examens = $db->query("
    SELECT ie.*,
           (ie.montant - ie.montant_paye) as montant_restant_calcule,
           ie.reference as reference_inscription,
           ie.nom_client as nom_eleve,
           ie.prenom_client as prenom_eleve,
           ie.contact as telephone,
           ie.montant as montant_total,
           ie.id_inscription as id_inscription_examen,
           s.titre as titre_session,
           s.periode
    FROM inscriptions_examens ie
    LEFT JOIN sessions s ON ie.reference_session = s.reference
    WHERE ie.id_etablissement = $id_etablissement
    ORDER BY ie.date_inscription DESC
")->fetchAll(PDO::FETCH_ASSOC);

$total_inscriptions_examens = count($inscriptions_examens);
$inscriptions_examens_payees = 0;
$inscriptions_examens_avancees = 0;
$inscriptions_examens_boursiers = 0;
foreach ($inscriptions_examens as $i) {
    if ($i['statut_paiement'] == 'Payé') $inscriptions_examens_payees++;
    if ($i['statut_paiement'] == 'Avancé') $inscriptions_examens_avancees++;
    if ($i['statut_paiement'] == 'Boursier') $inscriptions_examens_boursiers++;
}

// === DONNÉES INSCRIPTIONS FORMATIONS ===
$inscriptions_formations = $db->query("
    SELECT ifo.*,
           (ifo.montant - ifo.montant_paye) as montant_restant_calcule,
           ifo.reference as reference_inscription,
           ifo.nom_client,
           ifo.prenom_client,
           ifo.contact,
           ifo.montant,
           ifo.id_inscription as id_inscription_formation
    FROM inscriptions_formations ifo
    WHERE ifo.id_etablissement = $id_etablissement
    ORDER BY ifo.date_inscription DESC
")->fetchAll(PDO::FETCH_ASSOC);

$total_inscriptions_formations = count($inscriptions_formations);
$inscriptions_formations_payees = 0;
$inscriptions_formations_avancees = 0;
foreach ($inscriptions_formations as $i) {
    if ($i['statut_paiement'] == 'Payé') $inscriptions_formations_payees++;
    if ($i['statut_paiement'] == 'Avancé') $inscriptions_formations_avancees++;
}

// === DONNÉES INSCRIPTIONS ACTIVITES ===
$inscriptions_activites = $db->query("
    SELECT ia.*,
           (ia.montant - ia.montant_paye) as montant_restant_calcule,
           ia.reference as reference_inscription,
           ia.nom_client as nom_eleve,
           ia.prenom_client as prenom_eleve,
           ia.contact as telephone,
           ia.montant,
           ia.id_inscription as id_inscription_activite
    FROM inscriptions_activites ia
    WHERE ia.id_etablissement = $id_etablissement
    ORDER BY ia.date_inscription DESC
")->fetchAll(PDO::FETCH_ASSOC);

$total_inscriptions_activites = count($inscriptions_activites);
$inscriptions_activites_payees = 0;
$inscriptions_activites_avancees = 0;
$inscriptions_activites_boursiers = 0;
$inscriptions_activites_gratuits = 0;
foreach ($inscriptions_activites as $i) {
    if ($i['statut_paiement'] == 'Payé') $inscriptions_activites_payees++;
    if ($i['statut_paiement'] == 'Avancé') $inscriptions_activites_avancees++;
    if ($i['statut_paiement'] == 'Boursier') $inscriptions_activites_boursiers++;
    if ($i['statut_paiement'] == 'Gratuit') $inscriptions_activites_gratuits++;
}

// === FONCTIONS UTILITAIRES ===
function show_flash_messages() {
    if (!isset($_SESSION['flash'])) return;

    foreach ($_SESSION['flash'] as $type => $messages) {
        foreach ((array)$messages as $msg) {
            $cls = $type === 'success' ? 'alert-success' : 'alert-danger';
            echo "<div class=\"alert $cls alert-dismissible fade show\" role=\"alert\" style=\"border-radius: 10px; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.08);\">"
               . $msg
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
    <title>Historiques des Inscriptions - Alliance Française</title>

    <!-- CSS intégré pour éviter les conflits -->
    <style>
        :root {
            --af-blue: #003DA5; --af-red: #ED2939; --af-white: #FFFFFF;
            --gray-50: #f8fafc; --gray-100: #f1f5f9; --gray-200: #e2e8f0; --gray-300: #cbd5e1;
            --gray-400: #94a3b8; --gray-500: #64748b; --gray-600: #475569; --gray-700: #334155;
            --gray-800: #1e293b; --gray-900: #0f172a;
        }

        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: var(--gray-50); color: var(--gray-800); }
        .navbar { background: linear-gradient(135deg, var(--af-blue), var(--af-red)); box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .page-title { color: var(--af-blue); font-weight: 700; margin-bottom: 0.5rem; }
        .card { border: none; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); margin-bottom: 2rem; }
        .card-header { background: linear-gradient(135deg, var(--gray-100), var(--gray-200)); border-bottom: 1px solid var(--gray-300); border-radius: 12px 12px 0 0 !important; padding: 1.25rem 1.5rem; }
        .card-title { color: var(--gray-800); font-weight: 600; margin: 0; }
        .table { margin-bottom: 0; }
        .table thead th { background-color: var(--gray-100); border-bottom: 2px solid var(--gray-300); color: var(--gray-700); font-weight: 600; padding: 1rem; }
        .table tbody td { padding: 1rem; vertical-align: middle; border-bottom: 1px solid var(--gray-200); }
        .badge { font-size: 0.75rem; padding: 0.375rem 0.75rem; border-radius: 20px; }
        .btn { border-radius: 8px; font-weight: 500; transition: all 0.2s ease; }
        .btn-sm { padding: 0.375rem 0.75rem; font-size: 0.75rem; }
        .form-control { border-radius: 8px; border: 1px solid var(--gray-300); padding: 0.5rem 0.75rem; }
        .form-control:focus { border-color: var(--af-blue); box-shadow: 0 0 0 0.2rem rgba(0, 61, 165, 0.25); }
        .empty-state { text-align: center; padding: 3rem 1rem; color: var(--gray-500); }
        .empty-icon { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem; }
        .stat-card { background: white; border-radius: 12px; padding: 1.5rem; box-shadow: 0 4px 20px rgba(0,0,0,0.08); display: flex; align-items: center; gap: 1rem; }
        .stat-icon { width: 50px; height: 50px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; }
        .stat-encours .stat-icon { background: linear-gradient(135deg, #3b82f6, #1d4ed8); color: white; }
        .stat-realise .stat-icon { background: linear-gradient(135deg, #10b981, #059669); color: white; }
        .stat-avance .stat-icon { background: linear-gradient(135deg, #f59e0b, #d97706); color: white; }
        .stat-value { font-size: 2rem; font-weight: 700; color: var(--gray-800); }
        .stat-label { font-size: 0.875rem; color: var(--gray-600); font-weight: 500; }
        .badge-paye { background: linear-gradient(135deg, #10b981, #059669); color: white; }
        .badge-avance { background: linear-gradient(135deg, #f59e0b, #d97706); color: white; }
        .badge-boursier { background: linear-gradient(135deg, #3b82f6, #1d4ed8); color: white; }

        .main-content {
            margin-left: 260px; margin-top: 70px; padding: 1.25rem;
            min-height: calc(100vh - 70px); max-width: 1800px;
        }
    </style>

    <!-- Bootstrap CSS -->
    <link href="<?= ASSETS_URL ?>/libs/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <?php include INCLUDES_PATH . '/navbar.php'; ?>
    <?php include INCLUDES_PATH . '/sidebar.php'; ?>

    <div class="main-content">
        <div class="row">
            <div class="col-12">
                <?php show_flash_messages(); ?>

                <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
                    <div>
                        <h1 class="page-title">
                            <i class="fas fa-list"></i>
                            Historiques des Inscriptions
                        </h1>
                        <div class="page-meta">
                            <div class="page-meta-item">
                                <i class="fas fa-book text-primary"></i>
                                <?= $total_inscriptions_cours ?> cours
                            </div>
                            <div class="page-meta-item">
                                <i class="fas fa-graduation-cap text-info"></i>
                                <?= $total_inscriptions_examens ?> examens
                            </div>
                            <div class="page-meta-item">
                                <i class="fas fa-chalkboard-teacher text-warning"></i>
                                <?= $total_inscriptions_formations ?> formations
                            </div>
                            <div class="page-meta-item">
                                <i class="fas fa-palette text-success"></i>
                                <?= $total_inscriptions_activites ?> activités
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Historique des Inscriptions Cours -->
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
                            <h3 class="card-title">
                                <i class="fas fa-book"></i>
                                Historique des Inscriptions Cours (<?= $total_inscriptions_cours ?>)
                            </h3>
                            <div class="d-flex gap-2">
                                <input type="search" id="searchCours" class="form-control" placeholder="Rechercher..." style="width: 250px; height: 36px;">
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table" id="coursTable">
                                <thead>
                                    <tr>
                                        <th>Référence</th>
                                        <th>Client</th>
                                        <th>Niveau</th>
                                        <th>Session</th>
                                        <th>Montant Total</th>
                                        <th>Montant à Payer</th>
                                        <th>Statut Paiement</th>
                                        <th>Date Inscription</th>
                                        <th style="min-width: 120px;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($inscriptions_cours)): ?>
                                        <tr>
                                            <td colspan="9">
                                                <div class="empty-state">
                                                    <i class="fas fa-user-graduate empty-icon"></i>
                                                    <div style="font-size: 1.1rem; font-weight: 500; color: var(--gray-600);">
                                                        Aucune inscription enregistrée
                                                    </div>
                                                    <small class="text-muted">Créez votre première inscription ci-dessus</small>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: foreach ($inscriptions_cours as $i): ?>
                                    <tr>
                                        <td>
                                            <code><?= htmlspecialchars($i['reference']) ?></code>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                                <?= htmlspecialchars(trim(($i['prenom_client'] ? $i['prenom_client'] . ' ' : '') . $i['nom_client'])) ?>
                                            </div>
                                            <?php if($i['contact']): ?>
                                            <small class="text-muted">
                                                <i class="fas fa-phone" style="font-size: 0.625rem;"></i>
                                                <?= htmlspecialchars($i['contact']) ?>
                                            </small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary">
                                                <?= htmlspecialchars($i['niveau']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="font-weight: 500; margin-bottom: 0.125rem;">
                                                <?= htmlspecialchars($i['titre_session']) ?>
                                            </div>
                                            <small class="text-muted">
                                                <?= htmlspecialchars($i['periode']) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <strong class="text-success">
                                                <?= number_format($i['montant'], 0, ',', ' ') ?> Ar
                                            </strong>
                                        </td>
                                        <td>
                                            <strong class="text-warning">
                                                <?php 
                                                $montant_restant = $i['montant_restant_calcule'];
                                                $montant_a_payer = 0;
                                                if ($i['statut_paiement'] == 'Avancé') {
                                                    $montant_a_payer = $montant_restant;
                                                }
                                                echo number_format($montant_a_payer, 0, ',', ' ') . ' Ar';
                                                ?>
                                            </strong>
                                        </td>
                                        <td>
                                            <?php $statut_paiement = $i['statut_paiement']; ?>
                                            <span class="badge <?= $statut_paiement == 'Payé' ? 'badge-paye' : ($statut_paiement == 'Avancé' ? 'badge-avance' : 'badge-boursier') ?>">
                                                <?php if($statut_paiement == 'Payé'): ?>
                                                    <i class="fas fa-check-circle"></i>
                                                <?php elseif($statut_paiement == 'Avancé'): ?>
                                                    <i class="fas fa-clock"></i>
                                                <?php else: ?>
                                                    <i class="fas fa-graduation-cap"></i>
                                                <?php endif; ?>
                                                <?= htmlspecialchars($statut_paiement) ?>
                                            </span>
                                        </td>
                                        <td style="white-space: nowrap;">
                                            <div style="font-weight: 600; font-size: 0.8125rem;">
                                                <?= date('d/m/Y', strtotime($i['date_inscription'])) ?>
                                            </div>
                                            <small class="text-muted">
                                                <?= date('H:i', strtotime($i['date_inscription'])) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-1 flex-wrap">
                                                <?php if ($i['statut_paiement'] == 'Avancé'): ?>
                                                <!-- Enregistrer paiement partiel -->
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="id_inscription" value="<?= $i['id_inscription'] ?>">
                                                    <?php $montant_restant = $i['montant_restant_calcule']; ?>
                                                    <input type="number" name="paiement_aujourdhui" 
                                                           class="form-control" 
                                                           placeholder="Montant"
                                                           style="width: 80px; height: 30px; padding: 0.25rem 0.5rem; font-size: 0.75rem; display: inline-block;" 
                                                           min="1" max="<?= max(1, $montant_restant) ?>" step="1"
                                                           required>
                                                    <button type="submit" name="enregistrer_paiement" class="btn btn-warning btn-sm" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
                                                        <i class="fas fa-coins"></i>
                                                        Payer
                                                    </button>
                                                </form>
                                                <small class="text-muted" style="display: block; font-size: 0.625rem;">
                                                    Reste: <strong class="text-danger"><?= number_format($montant_restant, 0, ',', ' ') ?> Ar</strong>
                                                </small>
                                                <?php endif; ?>
                                                
                                                <!-- Changer statut paiement -->
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="id_inscription" value="<?= $i['id_inscription'] ?>">
                                                    <input type="hidden" name="changer_statut" value="1">
                                                    <select name="nouveau_statut" 
                                                            onchange="if(confirm('Changer le statut de paiement ?')) this.form.submit();" 
                                                            class="form-select status-select">
                                                        <option value="Payé" <?= $i['statut_paiement']=='Payé'?'selected':''?>>
                                                            ✅ Payé
                                                        </option>
                                                        <option value="Avancé" <?= $i['statut_paiement']=='Avancé'?'selected':''?>>
                                                            ⏳ Avancé
                                                        </option>
                                                        <option value="Boursier" <?= $i['statut_paiement']=='Boursier'?'selected':''?>>
                                                            🎓 Boursier
                                                        </option>
                                                    </select>
                                                </form>
                                                
                                                <!-- Supprimer inscription -->
                                                <form method="POST" style="display: inline;" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette inscription ? Cette action est irréversible.');">
                                                    <input type="hidden" name="id_inscription" value="<?= $i['id_inscription'] ?>">
                                                    <button type="submit" name="supprimer_inscription" class="btn btn-danger btn-sm" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
                                                        <i class="fas fa-trash"></i>
                                                        Suppr
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Inscriptions Examens -->
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
                            <h3 class="card-title">
                                <i class="fas fa-graduation-cap"></i>
                                Inscriptions Examens (<?= $total_inscriptions_examens ?>)
                            </h3>
                            <div class="d-flex gap-2">
                                <input type="search" id="searchExamens" class="form-control" placeholder="Rechercher..." style="width: 250px; height: 36px;">
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table" id="examensTable">
                                <thead>
                                    <tr>
                                        <th>Référence</th>
                                        <th>Élève</th>
                                        <th>Session</th>
                                        <th>Montant</th>
                                        <th>Statut Paiement</th>
                                        <th>Date Inscription</th>
                                        <th style="min-width: 150px;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($inscriptions_examens)): ?>
                                        <tr>
                                            <td colspan="7">
                                                <div class="empty-state">
                                                    <i class="fas fa-users empty-icon"></i>
                                                    <div style="font-size: 1.1rem; font-weight: 500; color: var(--gray-600);">
                                                        Aucune inscription enregistrée
                                                    </div>
                                                    <small class="text-muted">Créez votre première inscription ci-dessus</small>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: foreach ($inscriptions_examens as $i): ?>
                                    <tr>
                                        <td>
                                            <code><?= htmlspecialchars($i['reference_inscription'] ?? '') ?></code>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                                <?= htmlspecialchars(($i['nom_eleve'] ?? '') . ' ' . ($i['prenom_eleve'] ?? '')) ?>
                                            </div>
                                            <small class="text-muted">
                                                <i class="fas fa-phone"></i> <?= htmlspecialchars($i['telephone'] ?? '') ?>
                                                <?php if (!empty($i['email'])): ?>
                                                    <br><i class="fas fa-envelope"></i> <?= htmlspecialchars($i['email']) ?>
                                                <?php endif; ?>
                                            </small>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                                <?= htmlspecialchars($i['titre_session'] ?? '') ?>
                                            </div>
                                            <small class="text-muted">
                                                <?= htmlspecialchars($i['periode'] ?? '') ?>
                                            </small>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                                <?= number_format($i['montant_total'], 0, ',', ' ') ?> Ar
                                            </div>
                                            <?php if ($i['montant_paye'] > 0): ?>
                                                <small class="text-success">
                                                    Payé: <?= number_format($i['montant_paye'], 0, ',', ' ') ?> Ar
                                                </small>
                                                <?php if ($i['montant_restant_calcule'] > 0): ?>
                                                    <br><small class="text-warning">
                                                        Reste: <?= number_format($i['montant_restant_calcule'], 0, ',', ' ') ?> Ar
                                                    </small>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php
                                                if ($i['statut_paiement'] == 'Payé') echo 'bg-success';
                                                elseif ($i['statut_paiement'] == 'Avancé') echo 'bg-warning';
                                                elseif ($i['statut_paiement'] == 'Boursier') echo 'bg-info';
                                                else echo 'bg-danger';
                                            ?>">
                                                <?php
                                                if ($i['statut_paiement'] == 'Payé') echo '✅ Payé';
                                                elseif ($i['statut_paiement'] == 'Avancé') echo '⏳ Avancé';
                                                elseif ($i['statut_paiement'] == 'Boursier') echo '🎓 Boursier';
                                                else echo '❌ Non payé';
                                                ?>
                                            </span>
                                        </td>
                                        <td style="white-space: nowrap;">
                                            <div style="font-weight: 600; font-size: 0.8125rem;">
                                                <?= date('d/m/Y', strtotime($i['date_inscription'])) ?>
                                            </div>
                                            <small class="text-muted">
                                                <?= date('H:i', strtotime($i['date_inscription'])) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-1 flex-wrap">
                                                <!-- Formulaire de paiement inline -->
                                                <?php if ($i['statut_paiement'] != 'Payé' && $i['statut_paiement'] != 'Boursier'): ?>
                                                    <form method="POST" class="d-inline-block" style="min-width: 200px;">
                                                        <input type="hidden" name="id_inscription_examen" value="<?= $i['id_inscription_examen'] ?? '' ?>">
                                                        <input type="hidden" name="paiement_examen" value="1">
                                                        <div class="input-group input-group-sm">
                                                            <input type="number" name="montant_paye" class="form-control" 
                                                                   placeholder="Montant" min="0" max="<?= max(0, $i['montant_restant_calcule'] ?? 0) ?>" required
                                                                   style="width: 100px;">
                                                            <span class="input-group-text">Ar</span>
                                                            <button type="submit" class="btn btn-success btn-sm">
                                                                <i class="fas fa-plus"></i>
                                                            </button>
                                                        </div>
                                                    </form>
                                                <?php endif; ?>

                                                <!-- Actions supplémentaires -->
                                                <div class="btn-group btn-group-sm">
                                                    <a href="documents/recu.php?type=examen&id=<?= $i['id_inscription_examen'] ?? '' ?>" 
                                                       class="btn btn-outline-primary btn-sm" title="Reçu">
                                                        <i class="fas fa-receipt"></i>
                                                    </a>
                                                    <?php if ($i['statut_paiement'] != 'Boursier'): ?>
                                                        <form method="POST" class="d-inline-block">
                                                            <input type="hidden" name="id_inscription_examen" value="<?= $i['id_inscription_examen'] ?? '' ?>">
                                                            <input type="hidden" name="statut_boursier" value="1">
                                                            <button type="submit" class="btn btn-outline-info btn-sm" 
                                                                    title="Marquer comme boursier"
                                                                    onclick="return confirm('Marquer cet élève comme boursier ?')">
                                                                <i class="fas fa-graduation-cap"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <form method="POST" class="d-inline-block">
                                                        <input type="hidden" name="id_inscription_examen" value="<?= $i['id_inscription_examen'] ?? '' ?>">
                                                        <input type="hidden" name="supprimer_inscription" value="1">
                                                        <button type="submit" class="btn btn-outline-danger btn-sm" 
                                                                title="Supprimer"
                                                                onclick="return confirm('Supprimer cette inscription ?')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Inscriptions Formations -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-chalkboard-teacher"></i>
                            Inscriptions Formations (<?= $total_inscriptions_formations ?>)
                        </h3>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>Référence</th>
                                        <th>Formation</th>
                                        <th>Période</th>
                                        <th>Client</th>
                                        <th>Montant Total</th>
                                        <th>Montant Restant</th>
                                        <th>Statut</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($inscriptions_formations)): ?>
                                        <tr>
                                            <td colspan="9" class="text-center text-muted">
                                                <i class="fas fa-info-circle"></i> Aucune inscription trouvée
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($inscriptions_formations as $inscription): ?>
                                            <tr>
                                                <td><strong><?= htmlspecialchars($inscription['reference']) ?></strong></td>
                                                <td><?= htmlspecialchars($inscription['nom_formation']) ?></td>
                                                <td><?= htmlspecialchars($inscription['periode']) ?></td>
                                                <td>
                                                    <?= htmlspecialchars($inscription['nom_client']) ?>
                                                    <?php if ($inscription['prenom_client']): ?>
                                                        <?= htmlspecialchars($inscription['prenom_client']) ?>
                                                    <?php endif; ?>
                                                </td>
                                                <td><strong><?= number_format($inscription['montant'], 0, ',', ' ') ?> Ar</strong></td>
                                                <td>
                                                    <strong class="<?= $inscription['statut_paiement'] === 'Payé' ? 'text-success' : 'text-warning' ?>">
                                                        <?= number_format($inscription['montant_restant_calcule'] ?? $inscription['montant'], 0, ',', ' ') ?> Ar
                                                    </strong>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?= $inscription['statut_paiement'] === 'Payé' ? 'success' : 'warning' ?>">
                                                        <?= $inscription['statut_paiement'] ?>
                                                    </span>
                                                </td>
                                                <td><?= date('d/m/Y', strtotime($inscription['date_inscription'])) ?></td>
                                                <td>
                                                    <div class="d-flex gap-1 flex-wrap">
                                                        <?php if ($inscription['statut_paiement'] == 'Avancé'): ?>
                                                        <!-- Enregistrer paiement partiel -->
                                                        <form method="POST" style="display: inline;">
                                                            <input type="hidden" name="id_inscription" value="<?= $inscription['id_inscription'] ?>">
                                                            <input type="number" name="paiement_aujourdhui" 
                                                                   class="form-control" 
                                                                   placeholder="Montant"
                                                                   style="width: 80px; height: 30px; padding: 0.25rem 0.5rem; font-size: 0.75rem; display: inline-block;" 
                                                                   min="1" max="<?= max(1, $inscription['montant_restant_calcule']) ?>" step="1"
                                                                   required>
                                                            <button type="submit" name="enregistrer_paiement" class="btn btn-warning btn-sm" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
                                                                <i class="fas fa-coins"></i>
                                                                Payer
                                                            </button>
                                                        </form>
                                                        <small class="text-muted" style="display: block; font-size: 0.625rem;">
                                                            Reste: <strong class="text-danger"><?= number_format($inscription['montant_restant_calcule'], 0, ',', ' ') ?> Ar</strong>
                                                        </small>
                                                        <?php endif; ?>
                                                        
                                                        <!-- Supprimer inscription -->
                                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette inscription ? Cette action est irréversible.');">
                                                            <input type="hidden" name="id_inscription" value="<?= $inscription['id_inscription'] ?>">
                                                            <button type="submit" name="supprimer_inscription" class="btn btn-danger btn-sm" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
                                                                <i class="fas fa-trash"></i>
                                                                Suppr
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Historique des Inscriptions Activités -->
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 1rem;">
                            <h3 class="card-title">
                                <i class="fas fa-palette"></i>
                                Historique des Inscriptions Activités (<?= $total_inscriptions_activites ?>)
                            </h3>
                            <div class="d-flex gap-2">
                                <input type="search" id="searchActivites" class="form-control" placeholder="Rechercher..." style="width: 250px; height: 36px;">
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table" id="activitesTable">
                                <thead>
                                    <tr>
                                        <th>Référence</th>
                                        <th>Client</th>
                                        <th>Activité</th>
                                        <th>Montant</th>
                                        <th>Statut Paiement</th>
                                        <th>Date Inscription</th>
                                        <th style="min-width: 120px;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($inscriptions_activites)): ?>
                                        <tr>
                                            <td colspan="7">
                                                <div class="empty-state">
                                                    <i class="fas fa-palette empty-icon"></i>
                                                    <div style="font-size: 1.1rem; font-weight: 500; color: var(--gray-600);">
                                                        Aucune inscription enregistrée
                                                    </div>
                                                    <small class="text-muted">Créez votre première inscription ci-dessus</small>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: foreach ($inscriptions_activites as $i): ?>
                                    <tr>
                                        <td>
                                            <code><?= htmlspecialchars($i['reference']) ?></code>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                                <?= htmlspecialchars(trim(($i['prenom_client'] ? $i['prenom_client'] . ' ' : '') . $i['nom_client'])) ?>
                                            </div>
                                            <?php if($i['contact']): ?>
                                            <small class="text-muted">
                                                <i class="fas fa-phone" style="font-size: 0.625rem;"></i>
                                                <?= htmlspecialchars($i['contact']) ?>
                                            </small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="font-weight: 500; margin-bottom: 0.125rem;">
                                                <?= htmlspecialchars($i['nom_activite']) ?>
                                            </div>
                                            <small class="text-muted">
                                                <?= htmlspecialchars($i['periode']) ?> - <?= htmlspecialchars($i['categorie']) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600; margin-bottom: 0.125rem;">
                                                <?= number_format($i['montant'], 0, ',', ' ') ?> Ar
                                            </div>
                                            <?php if ($i['montant_paye'] > 0): ?>
                                                <small class="text-success">
                                                    Payé: <?= number_format($i['montant_paye'], 0, ',', ' ') ?> Ar
                                                </small>
                                                <?php if ($i['montant_restant_calcule'] > 0): ?>
                                                    <br><small class="text-warning">
                                                        Reste: <?= number_format($i['montant_restant_calcule'], 0, ',', ' ') ?> Ar
                                                    </small>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php
                                                if ($i['statut_paiement'] == 'Payé') echo 'bg-success';
                                                elseif ($i['statut_paiement'] == 'Avancé') echo 'bg-warning';
                                                elseif ($i['statut_paiement'] == 'Boursier') echo 'bg-info';
                                                elseif ($i['statut_paiement'] == 'Gratuit') echo 'bg-secondary';
                                                else echo 'bg-danger';
                                            ?>">
                                                <?php
                                                if ($i['statut_paiement'] == 'Payé') echo '✅ Payé';
                                                elseif ($i['statut_paiement'] == 'Avancé') echo '⏳ Avancé';
                                                elseif ($i['statut_paiement'] == 'Boursier') echo '🎨 Boursier';
                                                elseif ($i['statut_paiement'] == 'Gratuit') echo '🎁 Gratuit';
                                                else echo '❌ Non payé';
                                                ?>
                                            </span>
                                        </td>
                                        <td style="white-space: nowrap;">
                                            <div style="font-weight: 600; font-size: 0.8125rem;">
                                                <?= date('d/m/Y', strtotime($i['date_inscription'])) ?>
                                            </div>
                                            <small class="text-muted">
                                                <?= date('H:i', strtotime($i['date_inscription'])) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-1 flex-wrap">
                                                <!-- Formulaire de paiement inline -->
                                                <?php if ($i['statut_paiement'] != 'Payé' && $i['statut_paiement'] != 'Boursier' && $i['statut_paiement'] != 'Gratuit'): ?>
                                                    <form method="POST" class="d-inline-block" style="min-width: 200px;">
                                                        <input type="hidden" name="id_inscription_activite" value="<?= $i['id_inscription_activite'] ?? '' ?>">
                                                        <input type="hidden" name="paiement_activite" value="1">
                                                        <div class="input-group input-group-sm">
                                                            <input type="number" name="montant_paye" class="form-control" 
                                                                   placeholder="Montant" min="0" max="<?= max(0, $i['montant_restant_calcule'] ?? 0) ?>" required
                                                                   style="width: 100px;">
                                                            <span class="input-group-text">Ar</span>
                                                            <button type="submit" class="btn btn-success btn-sm">
                                                                <i class="fas fa-plus"></i>
                                                            </button>
                                                        </div>
                                                    </form>
                                                <?php endif; ?>

                                                <!-- Actions supplémentaires -->
                                                <div class="btn-group btn-group-sm">
                                                    <a href="documents/recu.php?type=activite&id=<?= $i['id_inscription_activite'] ?? '' ?>" 
                                                       class="btn btn-outline-primary btn-sm" title="Reçu">
                                                        <i class="fas fa-receipt"></i>
                                                    </a>
                                                    <?php if ($i['statut_paiement'] != 'Boursier' && $i['statut_paiement'] != 'Gratuit'): ?>
                                                        <form method="POST" class="d-inline-block">
                                                            <input type="hidden" name="id_inscription_activite" value="<?= $i['id_inscription_activite'] ?? '' ?>">
                                                            <input type="hidden" name="statut_boursier" value="1">
                                                            <button type="submit" class="btn btn-outline-info btn-sm" 
                                                                    title="Marquer comme boursier"
                                                                    onclick="return confirm('Marquer cet élève comme boursier ?')">
                                                                <i class="fas fa-graduation-cap"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <form method="POST" class="d-inline-block">
                                                        <input type="hidden" name="id_inscription_activite" value="<?= $i['id_inscription_activite'] ?? '' ?>">
                                                        <input type="hidden" name="supprimer_inscription" value="1">
                                                        <button type="submit" class="btn btn-outline-danger btn-sm" 
                                                                title="Supprimer"
                                                                onclick="return confirm('Supprimer cette inscription ?')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="<?= ASSETS_URL ?>/libs/jquery.min.js"></script>
    <script src="<?= ASSETS_URL ?>/libs/bootstrap.bundle.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // === RECHERCHE DANS TABLES ===
        const searchCours = document.getElementById('searchCours');
        const coursTable = document.getElementById('coursTable');

        if (searchCours && coursTable) {
            searchCours.addEventListener('input', function() {
                const searchTerm = this.value.toLowerCase();
                const rows = coursTable.querySelectorAll('tbody tr');

                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(searchTerm) ? '' : 'none';
                });
            });
        }

        const searchExamens = document.getElementById('searchExamens');
        const examensTable = document.getElementById('examensTable');

        if (searchExamens && examensTable) {
            searchExamens.addEventListener('input', function() {
                const searchTerm = this.value.toLowerCase();
                const rows = examensTable.querySelectorAll('tbody tr');

                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(searchTerm) ? '' : 'none';
                });
            });
        }

        const searchActivites = document.getElementById('searchActivites');
        const activitesTable = document.getElementById('activitesTable');

        if (searchActivites && activitesTable) {
            searchActivites.addEventListener('input', function() {
                const searchTerm = this.value.toLowerCase();
                const rows = activitesTable.querySelectorAll('tbody tr');

                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(searchTerm) ? '' : 'none';
                });
            });
        }
    });
    </script>

    </div>

    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
