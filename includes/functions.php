<?php
/**
 * Enregistrement automatique dans journal_direction
 */
function journal_direction_enregistrer($db, $id_etablissement, $id_responsable, $source, $reference_id, $type_operation, $montant, $beneficiaire = '', $commentaire = '') {
    try {
        $exercice = date('Y');
        
        $stmt = $db->prepare("
            INSERT INTO journal_direction (
                source, reference_id, type_operation, montant, beneficiaire, commentaire,
                id_responsable, date_operation, id_etablissement, exercice
            ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)
        ");
        $stmt->execute([
            $source,
            $reference_id,
            $type_operation,
            $montant,
            $beneficiaire,
            $commentaire,
            $id_responsable,
            $id_etablissement,
            $exercice
        ]);
        return true;
    } catch (Throwable $e) {
        error_log("Erreur journal_direction: " . $e->getMessage());
        return false;
    }
}
?>

