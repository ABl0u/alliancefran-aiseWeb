<?php
/**
 * logistique/materiel_ajouter.php - Ajout Matériel Complet (Nouvelle BDD)
 */
require_once __DIR__ . '/../../config/init.php';

if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Direction') {
    header('Location: ' . APP_URL . '/auth/login.php'); exit;
}

$db = Database::getInstance()->getConnection();
$id_etablissement = SessionManager::getEtablissementId();
$id_responsable = SessionManager::getUserId();

// GÉNÉRATION RÉF AUTO
function genererRefMateriel($db, $id_etablissement) {
    $prefix = 'MAT-' . date('Y') . '-';
    $sql = "SELECT COUNT(*) as count FROM materiels WHERE ref_materiel LIKE ? AND id_etablissement = ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$prefix . '%', $id_etablissement]);
    return $prefix . str_pad($stmt->fetch(PDO::FETCH_ASSOC)['count'] + 1, 4, '0', STR_PAD_LEFT);
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $ref_materiel = genererRefMateriel($db, $id_etablissement);
        $nom = trim($_POST['nom']);
        $categorie = $_POST['categorie'];
        $marque = trim($_POST['marque']);
        $modele = trim($_POST['modele']);
        $numero_serie = trim($_POST['numero_serie']);
        $date_achat = $_POST['date_achat'];
        $prix_achat = (float)$_POST['prix_achat'];
        $garantie = $_POST['garantie'];
        $montant_location = (float)$_POST['montant_location'];
        $stock_total = (int)$_POST['stock_total'];
        $etat = $_POST['etat'];
        
        if (empty($nom) || empty($categorie)) throw new Exception('Nom et catégorie obligatoires');
        
        $sql = "INSERT INTO materiels (ref_materiel, nom, description, categorie, marque, modele, numero_serie, 
                date_achat, prix_achat, garantie, etat, montant_location, stock_total, stock_disponible, 
                id_responsable, id_etablissement) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $db->prepare($sql);
        $stmt->execute([$ref_materiel, $nom, $_POST['description'], $categorie, $marque, $modele, $numero_serie,
                       $date_achat, $prix_achat, $garantie, $etat, $montant_location, $stock_total, $stock_total,
                       $id_responsable, $id_etablissement]);
        
        $_SESSION['flash']['success'][] = "✅ Matériel '$nom' ajouté ! Réf: $ref_materiel";
        header('Location: inventaire.php'); exit;
    } catch (Exception $e) {
        $message = '<div class="alert alert-danger">❌ ' . htmlspecialchars($e->getMessage()) . '</div>';
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter Matériel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --secondary: #64748b;
            --success: #10b981;
            --danger: #ef4444;
            --bg: #f8fafc;
            --surface: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --text-muted: #64748b;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
        }
        
        .main-content {
            margin-left: 260px;
            margin-top: 70px;
            padding: 1.5rem;
        }
        
        .page-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            padding: 1.25rem 1.75rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.15);
        }
        
        .page-header h1 {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .page-header h1 i {
            font-size: 1.75rem;
        }
        
        .form-card {
            background: var(--surface);
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            border: 1px solid var(--border);
        }
        
        .form-section {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid var(--border);
        }
        
        .form-section:last-child {
            border-bottom: none;
        }
        
        .section-title {
            font-size: 0.875rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .section-title i {
            color: var(--primary);
        }
        
        .form-label {
            font-size: 0.8125rem;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 0.375rem;
            display: block;
        }
        
        .required {
            color: var(--danger);
            margin-left: 2px;
        }
        
        .form-control, .form-select {
            padding: 0.5rem 0.75rem;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-size: 0.875rem;
            background: var(--surface);
            transition: all 0.2s;
            height: auto;
        }
        
        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }
        
        .form-control::placeholder {
            color: #cbd5e1;
            font-size: 0.8125rem;
        }
        
        .input-icon {
            position: relative;
        }
        
        .input-icon i {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 0.875rem;
        }
        
        .input-icon .form-control {
            padding-left: 2.25rem;
        }
        
        .row {
            margin-left: -0.5rem;
            margin-right: -0.5rem;
        }
        
        .row > * {
            padding-left: 0.5rem;
            padding-right: 0.5rem;
        }
        
        .mb-3 {
            margin-bottom: 0.875rem;
        }
        
        .btn {
            padding: 0.625rem 1.25rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.875rem;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            box-shadow: 0 2px 8px rgba(79, 70, 229, 0.25);
        }
        
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.35);
        }
        
        .btn-secondary {
            background: var(--surface);
            color: var(--text);
            border: 1.5px solid var(--border);
        }
        
        .btn-secondary:hover {
            background: var(--bg);
            border-color: var(--secondary);
        }
        
        .form-actions {
            padding: 1.25rem 1.5rem;
            background: #fafbfc;
            border-top: 1px solid var(--border);
            border-radius: 0 0 12px 12px;
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
        }
        
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.625rem;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            background: #f1f5f9;
            color: var(--text-muted);
        }
        
        .alert {
            padding: 0.875rem 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-size: 0.875rem;
            border: none;
        }
        
        .alert-danger {
            background: #fef2f2;
            color: #991b1b;
            border-left: 3px solid var(--danger);
        }
        
        textarea.form-control {
            resize: vertical;
            min-height: 80px;
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                margin-top: 60px;
                padding: 1rem;
            }
            
            .page-header {
                padding: 1rem 1.25rem;
            }
            
            .page-header h1 {
                font-size: 1.25rem;
            }
            
            .form-section {
                padding: 1rem 1.25rem;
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
    <div class="page-header">
        <h1><i class="fas fa-box-open"></i> Nouveau Matériel</h1>
    </div>
    
    <?php if ($message): echo $message; endif; ?>
    
    <form method="POST">
        <div class="form-card">
            <!-- Informations Générales -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-info-circle"></i>
                    Informations Générales
                </div>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Référence Automatique</label>
                        <div class="input-icon">
                            <i class="fas fa-hashtag"></i>
                            <input type="text" class="form-control" value="<?= genererRefMateriel($db, $id_etablissement) ?>" readonly>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Catégorie <span class="required">*</span></label>
                        <select name="categorie" class="form-select" required>
                            <option value="">Sélectionner...</option>
                            <option value="Informatique">Informatique</option>
                            <option value="Audiovisuel">Audiovisuel</option>
                            <option value="Mobilier">Mobilier</option>
                            <option value="Bureau">Bureau</option>
                            <option value="Autres">Autres</option>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">État</label>
                        <select name="etat" class="form-select">
                            <option value="Neuf">Neuf</option>
                            <option value="Bon" selected>Bon</option>
                            <option value="Usé">Usé</option>
                            <option value="HS">Hors Service</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Nom du Matériel <span class="required">*</span></label>
                        <input type="text" name="nom" class="form-control" required placeholder="Ex: Projecteur Epson EB-X41">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Marque</label>
                        <input type="text" name="marque" class="form-control" placeholder="Ex: Epson">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Modèle</label>
                        <input type="text" name="modele" class="form-control" placeholder="Ex: EB-X41">
                    </div>
                </div>
            </div>
            
            <!-- Identification -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-barcode"></i>
                    Identification & Traçabilité
                </div>
                <div class="row">
                    <div class="col-md-12 mb-3">
                        <label class="form-label">Numéro de Série</label>
                        <div class="input-icon">
                            <i class="fas fa-barcode"></i>
                            <input type="text" name="numero_serie" class="form-control" placeholder="Numéro unique du fabricant">
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Informations Financières -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-money-bill-wave"></i>
                    Informations Financières
                </div>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Date d'Achat</label>
                        <input type="date" name="date_achat" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Prix d'Achat (Ar)</label>
                        <input type="number" name="prix_achat" class="form-control" min="0" step="1000" placeholder="0">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Fin de Garantie</label>
                        <input type="date" name="garantie" class="form-control">
                    </div>
                </div>
            </div>
            
            <!-- Gestion Stock & Location -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-warehouse"></i>
                    Stock & Location
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Quantité en Stock</label>
                        <input type="number" name="stock_total" class="form-control" min="1" value="1">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Tarif Location (Ar/jour)</label>
                        <input type="number" name="montant_location" class="form-control" min="0" step="1000" value="0" placeholder="0">
                    </div>
                </div>
            </div>
            
            <!-- Description -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-align-left"></i>
                    Description & Notes
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Caractéristiques techniques, état détaillé, remarques..."></textarea>
                </div>
            </div>
            
            <!-- Actions -->
            <div class="form-actions">
                <a href="inventaire.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Annuler
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Enregistrer
                </button>
            </div>
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>