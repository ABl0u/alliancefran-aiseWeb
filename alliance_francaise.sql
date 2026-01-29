-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Hôte : 127.0.0.1
-- Généré le : sam. 13 déc. 2025 à 19:43
-- Version du serveur : 10.4.32-MariaDB
-- Version de PHP : 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `alliance_francaise`
--

-- --------------------------------------------------------

--
-- Structure de la table `achats`
--

CREATE TABLE `achats` (
  `id_achat` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `nom_achat` varchar(200) NOT NULL,
  `prix_unitaire` decimal(10,2) NOT NULL,
  `quantite` int(11) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `date_achat` date NOT NULL,
  `fournisseur` varchar(200) DEFAULT NULL,
  `reference_facture` varchar(100) DEFAULT NULL,
  `date_enregistrement` timestamp NOT NULL DEFAULT current_timestamp(),
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `exercice` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `achats`
--

INSERT INTO `achats` (`id_achat`, `reference`, `nom_achat`, `prix_unitaire`, `quantite`, `montant`, `date_achat`, `fournisseur`, `reference_facture`, `date_enregistrement`, `id_responsable`, `id_etablissement`, `exercice`) VALUES
(4, 'facture02', 'Ordinateur', 450.00, 1, 450.00, '2025-12-13', 'Computeur Tech Morondava', 'fact0123', '2025-12-13 14:17:07', 1, 1, '2025');

-- --------------------------------------------------------

--
-- Structure de la table `attributions_employes`
--

CREATE TABLE `attributions_employes` (
  `id_attribution` int(11) NOT NULL,
  `ref_materiel` varchar(50) NOT NULL,
  `ref_personnel` varchar(50) NOT NULL,
  `nombre` int(11) NOT NULL DEFAULT 1,
  `date_attribution` date NOT NULL,
  `date_retour_prevu` date DEFAULT NULL,
  `statut` enum('Actif','Retourné','Perdu') DEFAULT 'Actif',
  `commentaire` text DEFAULT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `attributions_employes`
--

INSERT INTO `attributions_employes` (`id_attribution`, `ref_materiel`, `ref_personnel`, `nombre`, `date_attribution`, `date_retour_prevu`, `statut`, `commentaire`, `id_responsable`, `id_etablissement`, `date_creation`) VALUES
(1, 'MAT-2025-0001', 'PER-2025-0001', 1, '2025-12-13', '2028-03-31', 'Actif', NULL, 1, 1, '2025-12-13 16:25:38');

-- --------------------------------------------------------

--
-- Structure de la table `cours`
--

CREATE TABLE `cours` (
  `id_cours` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `titre` varchar(200) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `reference_session` varchar(50) NOT NULL,
  `duree` int(11) NOT NULL COMMENT 'Durée en heures',
  `exercice` year(4) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `statut` enum('Encours','Réalisé') DEFAULT 'Encours',
  `date_saisie` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `entrees_argent`
--

CREATE TABLE `entrees_argent` (
  `id_entree` int(11) NOT NULL,
  `type` varchar(100) NOT NULL COMMENT 'Amende livre, Autres',
  `montant` decimal(10,2) NOT NULL,
  `commentaire` text DEFAULT NULL,
  `date_operation` timestamp NOT NULL DEFAULT current_timestamp(),
  `id_etablissement` int(11) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `exercice` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `etablissements`
--

CREATE TABLE `etablissements` (
  `id_etablissement` int(11) NOT NULL,
  `nom` varchar(200) NOT NULL,
  `adresse` text DEFAULT NULL,
  `telephone` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `etablissements`
--

INSERT INTO `etablissements` (`id_etablissement`, `nom`, `adresse`, `telephone`, `email`, `logo`, `date_creation`) VALUES
(1, 'Alliance Française Morondava', 'Morondava, Menabe', '0345999151', 'afmorondava@gmail.com', 'afm.png', '2025-12-12 12:34:34'),
(2, 'Alliance Fançaise Antananarivo', 'Antananarivo, Madagascar', '0203698754', 'aftananarivo@gmail.com', 'AFT.png', '2025-12-13 17:56:43');

-- --------------------------------------------------------

--
-- Structure de la table `examens`
--

CREATE TABLE `examens` (
  `id_examen` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `titre` varchar(200) NOT NULL,
  `session_periode` varchar(100) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `date_saisie` timestamp NOT NULL DEFAULT current_timestamp(),
  `statut` enum('Encours','Réalisé') DEFAULT 'Encours',
  `exercice` year(4) NOT NULL,
  `id_etablissement` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `exercices`
--

CREATE TABLE `exercices` (
  `id_exercice` int(11) NOT NULL,
  `annee` year(4) NOT NULL,
  `statut` enum('Ouvert','Cloturé') DEFAULT 'Ouvert',
  `date_ouverture` date NOT NULL,
  `date_cloture` date DEFAULT NULL,
  `id_etablissement` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `fournisseurs`
--

CREATE TABLE `fournisseurs` (
  `id_fournisseur` int(11) NOT NULL,
  `nom` varchar(200) NOT NULL,
  `service` varchar(255) DEFAULT NULL,
  `contact` varchar(150) DEFAULT NULL,
  `telephone` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `adresse` text DEFAULT NULL,
  `id_etablissement` int(11) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `fournisseurs`
--

INSERT INTO `fournisseurs` (`id_fournisseur`, `nom`, `service`, `contact`, `telephone`, `email`, `adresse`, `id_etablissement`, `date_creation`) VALUES
(1, 'Francis Rafanomezantsoa', 'Formateur en tech et service informatique', '0344208207', '0383338221', 'francis.menabe05@gmail.com', 'Sans-Fil', 1, '2025-12-13 16:42:40'),
(2, 'Mr Hugues', 'DJ / Animateur', '0324279962', '0324279962', '', 'Andakabe', 1, '2025-12-13 16:49:14');

-- --------------------------------------------------------

--
-- Structure de la table `historique_materiels`
--

CREATE TABLE `historique_materiels` (
  `id_historique` int(11) NOT NULL,
  `ref_materiel` varchar(50) NOT NULL,
  `type_action` enum('Ajout','Attribution','Retour','Location','Prolongation','Maintenance','Suppression') NOT NULL,
  `destinataire` varchar(200) DEFAULT NULL COMMENT 'Nom employé/client',
  `nombre` int(11) DEFAULT 1,
  `details` text DEFAULT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `date_action` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `historique_materiels`
--

INSERT INTO `historique_materiels` (`id_historique`, `ref_materiel`, `type_action`, `destinataire`, `nombre`, `details`, `id_responsable`, `id_etablissement`, `date_action`) VALUES
(1, 'MAT-2025-0002', 'Location', 'ECAM', 1, 'Location LOC-2025-0002', 1, 1, '2025-12-13 17:45:36'),
(2, 'MAT-2025-0002', 'Location', 'Rafanomezantsoa', 1, 'Location LOC-2025-0003', 1, 1, '2025-12-13 17:46:56');

-- --------------------------------------------------------

--
-- Structure de la table `imprevus`
--

CREATE TABLE `imprevus` (
  `id_imprevu` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `motif` text NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `date_operation` timestamp NOT NULL DEFAULT current_timestamp(),
  `commentaire` text DEFAULT NULL,
  `id_etablissement` int(11) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `exercice` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `imprevus`
--

INSERT INTO `imprevus` (`id_imprevu`, `reference`, `motif`, `montant`, `date_operation`, `commentaire`, `id_etablissement`, `id_responsable`, `exercice`) VALUES
(2, 'ORG01', 'Abonnement connexion', 300.00, '2025-12-12 21:00:00', 'Abonnement forfait connexion orange pour formation tech', 1, 1, '2025');

-- --------------------------------------------------------

--
-- Structure de la table `inscriptions_activites`
--

CREATE TABLE `inscriptions_activites` (
  `id_inscription` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `nom_activite` varchar(200) NOT NULL,
  `periode` varchar(100) NOT NULL,
  `categorie` enum('Adhérents','Non adhérents') NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `statut_paiement` enum('Payé','Avancé','Gratuit') NOT NULL,
  `nom_client` varchar(150) NOT NULL,
  `prenom_client` varchar(150) DEFAULT NULL,
  `profession` varchar(100) DEFAULT NULL,
  `date_naissance` date NOT NULL,
  `lieu_naissance` varchar(100) DEFAULT NULL,
  `sexe` enum('M','F') NOT NULL,
  `adresse` text DEFAULT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `date_inscription` timestamp NOT NULL DEFAULT current_timestamp(),
  `exercice` year(4) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `inscriptions_cours`
--

CREATE TABLE `inscriptions_cours` (
  `id_inscription` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `reference_session` varchar(50) NOT NULL,
  `niveau` enum('A1','A2','B1','B2','C1','C2') NOT NULL,
  `categorie` enum('Adhérents','Non adhérents') NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `statut_paiement` enum('Payé','Avancé','Boursier') NOT NULL,
  `nom_client` varchar(150) NOT NULL,
  `prenom_client` varchar(150) DEFAULT NULL,
  `profession` varchar(100) DEFAULT NULL,
  `date_naissance` date NOT NULL,
  `lieu_naissance` varchar(100) DEFAULT NULL,
  `sexe` enum('M','F') NOT NULL,
  `adresse` text DEFAULT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `date_inscription` timestamp NOT NULL DEFAULT current_timestamp(),
  `exercice` year(4) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_salle` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `inscriptions_examens`
--

CREATE TABLE `inscriptions_examens` (
  `id_inscription` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `reference_session` varchar(50) NOT NULL,
  `niveau` enum('A1','A2','B1','B2','C1','C2') NOT NULL,
  `categorie` enum('Adhérents','Non adhérents') NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `statut_paiement` enum('Payé','Avancé','Boursier') NOT NULL,
  `nom_client` varchar(150) NOT NULL,
  `prenom_client` varchar(150) DEFAULT NULL,
  `profession` varchar(100) DEFAULT NULL,
  `date_naissance` date NOT NULL,
  `lieu_naissance` varchar(100) DEFAULT NULL,
  `sexe` enum('M','F') NOT NULL,
  `adresse` text DEFAULT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `date_inscription` timestamp NOT NULL DEFAULT current_timestamp(),
  `exercice` year(4) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_salle` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `inscriptions_formations`
--

CREATE TABLE `inscriptions_formations` (
  `id_inscription` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `nom_formation` varchar(200) NOT NULL,
  `periode` varchar(100) NOT NULL,
  `categorie` enum('Adhérents','Non adhérents') NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `statut_paiement` enum('Payé','Avancé') NOT NULL,
  `nom_client` varchar(150) NOT NULL,
  `prenom_client` varchar(150) DEFAULT NULL,
  `profession` varchar(100) DEFAULT NULL,
  `date_naissance` date NOT NULL,
  `lieu_naissance` varchar(100) DEFAULT NULL,
  `sexe` enum('M','F') NOT NULL,
  `adresse` text DEFAULT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `date_inscription` timestamp NOT NULL DEFAULT current_timestamp(),
  `exercice` year(4) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `journal_caisse_accueil`
--

CREATE TABLE `journal_caisse_accueil` (
  `id_journal` int(11) NOT NULL,
  `source` enum('Cours','Examen','Formation','Activité','Vente','Location','Entrée','Sortie') NOT NULL,
  `reference_id` varchar(50) NOT NULL,
  `type_operation` enum('Entrée','Sortie') NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `client_nom` varchar(150) DEFAULT NULL,
  `commentaire` text DEFAULT NULL,
  `id_responsable` int(11) NOT NULL,
  `date_operation` timestamp NOT NULL DEFAULT current_timestamp(),
  `id_etablissement` int(11) NOT NULL,
  `exercice` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `journal_direction`
--

CREATE TABLE `journal_direction` (
  `id_journal` int(11) NOT NULL,
  `source` enum('Transfert Accueil','Achat','Prestation','Salaire','Vacation','Imprévu') NOT NULL,
  `reference_id` varchar(50) NOT NULL,
  `type_operation` enum('Entrée','Sortie') NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `beneficiaire` varchar(150) DEFAULT NULL,
  `commentaire` text DEFAULT NULL,
  `id_responsable` int(11) NOT NULL,
  `date_operation` timestamp NOT NULL DEFAULT current_timestamp(),
  `id_etablissement` int(11) NOT NULL,
  `exercice` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `journal_direction`
--

INSERT INTO `journal_direction` (`id_journal`, `source`, `reference_id`, `type_operation`, `montant`, `beneficiaire`, `commentaire`, `id_responsable`, `date_operation`, `id_etablissement`, `exercice`) VALUES
(5, 'Achat', '4', 'Sortie', 450.00, 'Computeur Tech Morondava', 'Achat: Ordinateur (REF: facture02, Qté: 1, PU: 450 FCFA)', 1, '2025-12-13 14:17:07', 1, '2025'),
(6, 'Imprévu', '2', 'Sortie', 300.00, 'Abonnement connexion', 'Imprévu: Abonnement connexion (REF: ORG01)', 1, '2025-12-13 14:20:09', 1, '2025'),
(7, 'Prestation', '2', 'Sortie', 1.00, 'N\'Info Consulting (Francis)', 'Prestation: Migration des système en win11 et reparation des tablettes (Prestataire: N\'Info Consulting (Francis), REF: SENS/01/11/07/2025)', 1, '2025-12-13 14:25:02', 1, '2025'),
(8, 'Salaire', '2', 'Sortie', 650.00, 'Francis Rafanomezantsoa', 'Salaire: Francis Rafanomezantsoa (REF: PER-2025-0001)', 1, '2025-12-13 14:34:51', 1, '2025');

-- --------------------------------------------------------

--
-- Structure de la table `locations`
--

CREATE TABLE `locations` (
  `id_location` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `nom_materiel` varchar(200) NOT NULL,
  `nom_client` varchar(150) NOT NULL,
  `periode_debut` date NOT NULL,
  `periode_fin` date NOT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `adresse` text DEFAULT NULL,
  `montant` decimal(10,2) NOT NULL,
  `statut_paiement` enum('Payé','Avancé','Impayé') NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `date_operation` timestamp NOT NULL DEFAULT current_timestamp(),
  `exercice` year(4) NOT NULL,
  `id_etablissement` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `locations_materiels`
--

CREATE TABLE `locations_materiels` (
  `id_location` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL COMMENT 'LOC-2025-0001',
  `ref_materiel` varchar(50) NOT NULL,
  `nom_client` varchar(200) NOT NULL,
  `prenom_client` varchar(150) DEFAULT NULL,
  `contact_client` varchar(20) DEFAULT NULL,
  `adresse_client` text DEFAULT NULL,
  `nombre` int(11) NOT NULL DEFAULT 1,
  `date_debut` date NOT NULL,
  `date_fin` date NOT NULL,
  `montant_total` decimal(10,2) NOT NULL,
  `statut_paiement` enum('Payé','Avancé','Impayé') DEFAULT 'Impayé',
  `statut_location` enum('En cours','Terminée','Prolongée','Impayée') DEFAULT 'En cours',
  `commentaire` text DEFAULT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `locations_materiels`
--

INSERT INTO `locations_materiels` (`id_location`, `reference`, `ref_materiel`, `nom_client`, `prenom_client`, `contact_client`, `adresse_client`, `nombre`, `date_debut`, `date_fin`, `montant_total`, `statut_paiement`, `statut_location`, `commentaire`, `id_responsable`, `id_etablissement`, `date_creation`) VALUES
(1, 'LOC-2025-0001', 'MAT-2025-0001', 'MAHARANTO George', NULL, NULL, NULL, 1, '2025-12-14', '2025-12-15', 50000.00, 'Payé', 'Terminée', NULL, 1, 1, '2025-12-13 16:08:26'),
(2, 'LOC-2025-0002', 'MAT-2025-0002', 'ECAM', 'Xavier', '0344589789', 'Morondava centre', 1, '2025-12-10', '2025-12-12', 100000.00, 'Payé', 'Terminée', 'Rendre le 12 matin', 1, 1, '2025-12-13 17:45:36'),
(3, 'LOC-2025-0003', 'MAT-2025-0002', 'Rafanomezantsoa', 'Francis', '+261344208207', 'Sans-Fil', 1, '2025-12-15', '2025-12-19', 200000.00, 'Payé', 'En cours', 'Formation en salle', 1, 1, '2025-12-13 17:46:56');

-- --------------------------------------------------------

--
-- Structure de la table `logs_activites`
--

CREATE TABLE `logs_activites` (
  `id_log` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `activite` varchar(255) NOT NULL,
  `ip_address` varchar(50) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `date_activite` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `logs_activites`
--

INSERT INTO `logs_activites` (`id_log`, `id_user`, `activite`, `ip_address`, `user_agent`, `date_activite`) VALUES
(1, 1, 'Connexion réussie', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', '2025-12-12 13:06:45'),
(2, 1, 'Connexion réussie', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', '2025-12-12 13:14:36');

-- --------------------------------------------------------

--
-- Structure de la table `maintenance_materiels`
--

CREATE TABLE `maintenance_materiels` (
  `id_maintenance` int(11) NOT NULL,
  `ref_materiel` varchar(50) NOT NULL,
  `description` text NOT NULL,
  `id_fournisseur` int(11) DEFAULT NULL,
  `cout` decimal(10,2) DEFAULT 0.00,
  `date_intervention` date DEFAULT NULL,
  `technicien` varchar(150) DEFAULT NULL,
  `statut` enum('Planifiée','En cours','Terminée') DEFAULT 'Planifiée',
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `materiels`
--

CREATE TABLE `materiels` (
  `id_materiel` int(11) NOT NULL,
  `ref_materiel` varchar(50) NOT NULL COMMENT 'MAT-2025-0001',
  `nom` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `categorie` enum('Informatique','Audiovisuel','Mobilier','Bureau','Autres') NOT NULL,
  `marque` varchar(100) DEFAULT NULL,
  `modele` varchar(100) DEFAULT NULL,
  `numero_serie` varchar(100) DEFAULT NULL,
  `date_achat` date DEFAULT NULL,
  `prix_achat` decimal(10,2) DEFAULT 0.00,
  `garantie` date DEFAULT NULL,
  `etat` enum('Neuf','Bon','Usé','HS') DEFAULT 'Neuf',
  `montant_location` decimal(10,2) DEFAULT 0.00 COMMENT 'Prix/jour location Ar',
  `stock_total` int(11) DEFAULT 1,
  `stock_disponible` int(11) DEFAULT 1,
  `photo` varchar(255) DEFAULT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `materiels`
--

INSERT INTO `materiels` (`id_materiel`, `ref_materiel`, `nom`, `description`, `categorie`, `marque`, `modele`, `numero_serie`, `date_achat`, `prix_achat`, `garantie`, `etat`, `montant_location`, `stock_total`, `stock_disponible`, `photo`, `id_responsable`, `id_etablissement`, `date_creation`) VALUES
(1, 'MAT-2025-0001', 'Ordinateur', 'Batterie sur secteur', 'Informatique', 'Lenovo', 'BL2016', 'SN1467895', '2025-04-08', 450000.00, '2025-09-12', 'Bon', 0.00, 1, 0, NULL, 1, 1, '2025-12-13 16:06:44'),
(2, 'MAT-2025-0002', 'Projecteur Espon', 'Projecteur complet avec son', 'Audiovisuel', 'Epson', 'BL2016478', 'SN14678954789', '2025-09-10', 2000000.00, '2025-12-13', 'Bon', 50000.00, 3, 2, NULL, 1, 1, '2025-12-13 17:32:55'),
(3, 'MAT-2025-0003', 'Sallon', 'Sallon d\'accueil à 3places et 1place en 2', 'Mobilier', 'Palissandre', '3/2 places', 'Facture025', '2025-10-03', 800000.00, '2025-10-31', 'Neuf', 0.00, 1, 1, NULL, 1, 1, '2025-12-13 17:36:47');

-- --------------------------------------------------------

--
-- Structure de la table `paiements_salaires`
--

CREATE TABLE `paiements_salaires` (
  `id_paiement` int(11) NOT NULL,
  `ref_personnel` varchar(50) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `statut_paiement` enum('Avancé','Totalité','Prime') NOT NULL,
  `date_operation` timestamp NOT NULL DEFAULT current_timestamp(),
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `exercice` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `paiements_salaires`
--

INSERT INTO `paiements_salaires` (`id_paiement`, `ref_personnel`, `montant`, `statut_paiement`, `date_operation`, `id_responsable`, `id_etablissement`, `exercice`) VALUES
(2, 'PER-2025-0001', 650.00, '', '2025-12-12 21:00:00', 1, 1, '2025');

-- --------------------------------------------------------

--
-- Structure de la table `personnel`
--

CREATE TABLE `personnel` (
  `id_personnel` int(11) NOT NULL,
  `ref_personnel` varchar(50) NOT NULL,
  `nom` varchar(150) NOT NULL,
  `prenom` varchar(150) DEFAULT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `diplome` varchar(200) DEFAULT NULL,
  `niveau_francais` varchar(50) DEFAULT NULL,
  `date_embauche` date NOT NULL,
  `salaire` decimal(10,2) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `poste` varchar(100) NOT NULL,
  `type_contrat` varchar(100) DEFAULT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `statut` varchar(50) NOT NULL,
  `photo` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `personnel`
--

INSERT INTO `personnel` (`id_personnel`, `ref_personnel`, `nom`, `prenom`, `contact`, `diplome`, `niveau_francais`, `date_embauche`, `salaire`, `email`, `poste`, `type_contrat`, `id_responsable`, `id_etablissement`, `date_creation`, `statut`, `photo`) VALUES
(1, 'PER-2025-0001', 'Rafanomezantsoa', 'Francis', '0344208207', 'Licence en Informatique', 'B2', '2025-12-13', 650000.00, 'francis.menabe05@gmail.com', 'Logisticien et Technicien informatique', 'CDI', 1, 1, '2025-12-13 07:58:06', 'Actif', NULL);

-- --------------------------------------------------------

--
-- Structure de la table `prestations`
--

CREATE TABLE `prestations` (
  `id_prestation` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `nom_prestataire` varchar(200) NOT NULL,
  `prestation` text NOT NULL,
  `date_prestation` date NOT NULL,
  `motif` text DEFAULT NULL,
  `montant` decimal(10,2) NOT NULL,
  `ref_facture` varchar(100) DEFAULT NULL,
  `date_paiement` date DEFAULT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `exercice` year(4) NOT NULL,
  `date_enregistrement` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `prestations`
--

INSERT INTO `prestations` (`id_prestation`, `reference`, `nom_prestataire`, `prestation`, `date_prestation`, `motif`, `montant`, `ref_facture`, `date_paiement`, `id_responsable`, `id_etablissement`, `exercice`, `date_enregistrement`) VALUES
(2, 'SENS/01/11/07/2025', 'N\'Info Consulting (Francis)', 'Migration des système en win11 et reparation des tablettes', '2025-12-09', 'WIndows 10 expiré', 1.00, 'FACT_10/10/2025_NIC', '2025-12-13', 1, 1, '2025', '2025-12-13 14:25:02');

-- --------------------------------------------------------

--
-- Structure de la table `professeurs`
--

CREATE TABLE `professeurs` (
  `id_prof` int(11) NOT NULL,
  `nom` varchar(150) NOT NULL,
  `prenom` varchar(150) DEFAULT NULL,
  `categorie` varchar(100) DEFAULT NULL,
  `niveau` varchar(50) DEFAULT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `statut` enum('Actif','Inactif') DEFAULT 'Actif',
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `rapports_materiels`
--

CREATE TABLE `rapports_materiels` (
  `id_rapport` int(11) NOT NULL,
  `mois_annee` varchar(7) NOT NULL COMMENT '2025-12',
  `total_materiels` int(11) DEFAULT NULL,
  `total_attributions` int(11) DEFAULT NULL,
  `total_locations` int(11) DEFAULT NULL,
  `chiffre_affaires` decimal(12,2) DEFAULT NULL,
  `materiels_hs` int(11) DEFAULT NULL,
  `id_etablissement` int(11) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `salles`
--

CREATE TABLE `salles` (
  `id_salle` int(11) NOT NULL,
  `type` enum('Cours','Examen') NOT NULL,
  `reference_activite` varchar(50) NOT NULL COMMENT 'reference_cours ou reference_examen',
  `nom_salle` varchar(100) NOT NULL,
  `id_prof` int(11) DEFAULT NULL,
  `periode` varchar(100) NOT NULL,
  `date_activite` date DEFAULT NULL,
  `exercice` year(4) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `sessions`
--

CREATE TABLE `sessions` (
  `id_session` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `titre` enum('Delf Prim','Delf Junior','Delf & Dalf Tout Public') NOT NULL,
  `periode` varchar(100) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `exercice` year(4) NOT NULL,
  `date_saisie` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `sorties_argent_accueil`
--

CREATE TABLE `sorties_argent_accueil` (
  `id_sortie` int(11) NOT NULL,
  `type` enum('Transfert Direction','Achat','Autre') NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `date_operation` timestamp NOT NULL DEFAULT current_timestamp(),
  `commentaire` text DEFAULT NULL,
  `id_etablissement` int(11) NOT NULL,
  `exercice` year(4) NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `statut_validation` enum('En attente','Validé') DEFAULT 'En attente'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `utilisateurs`
--

CREATE TABLE `utilisateurs` (
  `id_user` int(11) NOT NULL,
  `nom` varchar(150) NOT NULL,
  `prenom` varchar(150) DEFAULT NULL,
  `id_etablissement` int(11) NOT NULL,
  `role` enum('Direction','Accueil','Coordinateur') NOT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `mot_de_passe` varchar(255) NOT NULL,
  `statut` enum('Actif','Inactif') DEFAULT 'Actif',
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `utilisateurs`
--

INSERT INTO `utilisateurs` (`id_user`, `nom`, `prenom`, `id_etablissement`, `role`, `photo`, `contact`, `email`, `mot_de_passe`, `statut`, `date_creation`) VALUES
(1, 'Rafanomezantsoa', 'Francis', 1, 'Direction', NULL, '0344208207', 'francis.menabe05@gmail.com', '$2y$10$yo.hzp3ZjcS9gMTUeADZU.By5zl5HQJKN/29c2JE0wC9ymp3hNyQO', 'Actif', '2025-12-12 13:06:14'),
(7, 'LANTO', 'Julien', 2, 'Direction', NULL, '0205689789', 'aftana@gmail.com', '$2y$10$JKsV4YhKNfFBt2UJ8J18PeAZArjCzoGE3xgTDW2Bvw8kshEFYiUYa', 'Actif', '2025-12-13 17:59:00'),
(8, 'Evelyne ', 'Vesay', 1, 'Accueil', NULL, '0346923145', 'eveliherisoa@yahoo.fr', '$2y$10$9jVr2YBzcflF03/rUvJIPuRwf6WNJpVKS2qKkFZkVCUhv1W9LX8Fe', 'Actif', '2025-12-13 18:12:15'),
(9, 'Hanitra', 'R.', 1, 'Coordinateur', NULL, '03645897', 'hanitra@gmail.com', '$2y$10$wxrBic3o.0iA0eqdhD4SXu4KQZH5RRk6i7GKfhUcnvFRHpd4qPytO', 'Actif', '2025-12-13 18:20:14');

-- --------------------------------------------------------

--
-- Structure de la table `vacations`
--

CREATE TABLE `vacations` (
  `id_vacation` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `id_prof` int(11) NOT NULL,
  `reference_session` varchar(50) NOT NULL,
  `heures` decimal(10,2) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `statut_paiement` enum('Avancé','Totalité') NOT NULL,
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `exercice` year(4) NOT NULL,
  `date_operation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `ventes`
--

CREATE TABLE `ventes` (
  `id_vente` int(11) NOT NULL,
  `reference` varchar(50) NOT NULL,
  `nom_produit` varchar(200) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `quantite` int(11) NOT NULL,
  `nom_client` varchar(150) DEFAULT NULL,
  `contact` varchar(50) DEFAULT NULL,
  `date_achat` timestamp NOT NULL DEFAULT current_timestamp(),
  `id_responsable` int(11) NOT NULL,
  `id_etablissement` int(11) NOT NULL,
  `exercice` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `achats`
--
ALTER TABLE `achats`
  ADD PRIMARY KEY (`id_achat`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `attributions_employes`
--
ALTER TABLE `attributions_employes`
  ADD PRIMARY KEY (`id_attribution`),
  ADD KEY `ref_materiel` (`ref_materiel`),
  ADD KEY `ref_personnel` (`ref_personnel`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `cours`
--
ALTER TABLE `cours`
  ADD PRIMARY KEY (`id_cours`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `reference_session` (`reference_session`),
  ADD KEY `idx_cours_exercice` (`exercice`);

--
-- Index pour la table `entrees_argent`
--
ALTER TABLE `entrees_argent`
  ADD PRIMARY KEY (`id_entree`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_responsable` (`id_responsable`);

--
-- Index pour la table `etablissements`
--
ALTER TABLE `etablissements`
  ADD PRIMARY KEY (`id_etablissement`);

--
-- Index pour la table `examens`
--
ALTER TABLE `examens`
  ADD PRIMARY KEY (`id_examen`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `idx_examens_exercice` (`exercice`);

--
-- Index pour la table `exercices`
--
ALTER TABLE `exercices`
  ADD PRIMARY KEY (`id_exercice`),
  ADD UNIQUE KEY `annee` (`annee`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `fournisseurs`
--
ALTER TABLE `fournisseurs`
  ADD PRIMARY KEY (`id_fournisseur`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `historique_materiels`
--
ALTER TABLE `historique_materiels`
  ADD PRIMARY KEY (`id_historique`),
  ADD KEY `ref_materiel` (`ref_materiel`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `idx_action_date` (`type_action`,`date_action`);

--
-- Index pour la table `imprevus`
--
ALTER TABLE `imprevus`
  ADD PRIMARY KEY (`id_imprevu`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_responsable` (`id_responsable`);

--
-- Index pour la table `inscriptions_activites`
--
ALTER TABLE `inscriptions_activites`
  ADD PRIMARY KEY (`id_inscription`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_responsable` (`id_responsable`);

--
-- Index pour la table `inscriptions_cours`
--
ALTER TABLE `inscriptions_cours`
  ADD PRIMARY KEY (`id_inscription`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_salle` (`id_salle`),
  ADD KEY `idx_inscriptions_cours_session` (`reference_session`);

--
-- Index pour la table `inscriptions_examens`
--
ALTER TABLE `inscriptions_examens`
  ADD PRIMARY KEY (`id_inscription`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_salle` (`id_salle`),
  ADD KEY `idx_inscriptions_examens_session` (`reference_session`);

--
-- Index pour la table `inscriptions_formations`
--
ALTER TABLE `inscriptions_formations`
  ADD PRIMARY KEY (`id_inscription`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_responsable` (`id_responsable`);

--
-- Index pour la table `journal_caisse_accueil`
--
ALTER TABLE `journal_caisse_accueil`
  ADD PRIMARY KEY (`id_journal`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `idx_journal_accueil_date` (`date_operation`);

--
-- Index pour la table `journal_direction`
--
ALTER TABLE `journal_direction`
  ADD PRIMARY KEY (`id_journal`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `idx_journal_direction_date` (`date_operation`);

--
-- Index pour la table `locations`
--
ALTER TABLE `locations`
  ADD PRIMARY KEY (`id_location`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `locations_materiels`
--
ALTER TABLE `locations_materiels`
  ADD PRIMARY KEY (`id_location`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `ref_materiel` (`ref_materiel`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `idx_statut` (`statut_location`),
  ADD KEY `idx_dates` (`date_debut`,`date_fin`);

--
-- Index pour la table `logs_activites`
--
ALTER TABLE `logs_activites`
  ADD PRIMARY KEY (`id_log`),
  ADD KEY `id_user` (`id_user`);

--
-- Index pour la table `maintenance_materiels`
--
ALTER TABLE `maintenance_materiels`
  ADD PRIMARY KEY (`id_maintenance`),
  ADD KEY `ref_materiel` (`ref_materiel`),
  ADD KEY `id_fournisseur` (`id_fournisseur`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `materiels`
--
ALTER TABLE `materiels`
  ADD PRIMARY KEY (`id_materiel`),
  ADD UNIQUE KEY `ref_materiel` (`ref_materiel`),
  ADD UNIQUE KEY `numero_serie` (`numero_serie`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `idx_categorie` (`categorie`),
  ADD KEY `idx_etat` (`etat`);

--
-- Index pour la table `paiements_salaires`
--
ALTER TABLE `paiements_salaires`
  ADD PRIMARY KEY (`id_paiement`),
  ADD KEY `ref_personnel` (`ref_personnel`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `personnel`
--
ALTER TABLE `personnel`
  ADD PRIMARY KEY (`id_personnel`),
  ADD UNIQUE KEY `ref_personnel` (`ref_personnel`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `prestations`
--
ALTER TABLE `prestations`
  ADD PRIMARY KEY (`id_prestation`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `professeurs`
--
ALTER TABLE `professeurs`
  ADD PRIMARY KEY (`id_prof`);

--
-- Index pour la table `rapports_materiels`
--
ALTER TABLE `rapports_materiels`
  ADD PRIMARY KEY (`id_rapport`),
  ADD UNIQUE KEY `unique_mois_etablissement` (`mois_annee`,`id_etablissement`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `salles`
--
ALTER TABLE `salles`
  ADD PRIMARY KEY (`id_salle`),
  ADD KEY `id_prof` (`id_prof`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id_session`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_user` (`id_user`),
  ADD KEY `idx_session_exercice` (`exercice`);

--
-- Index pour la table `sorties_argent_accueil`
--
ALTER TABLE `sorties_argent_accueil`
  ADD PRIMARY KEY (`id_sortie`),
  ADD KEY `id_etablissement` (`id_etablissement`),
  ADD KEY `id_responsable` (`id_responsable`);

--
-- Index pour la table `utilisateurs`
--
ALTER TABLE `utilisateurs`
  ADD PRIMARY KEY (`id_user`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `vacations`
--
ALTER TABLE `vacations`
  ADD PRIMARY KEY (`id_vacation`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_prof` (`id_prof`),
  ADD KEY `reference_session` (`reference_session`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- Index pour la table `ventes`
--
ALTER TABLE `ventes`
  ADD PRIMARY KEY (`id_vente`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `id_responsable` (`id_responsable`),
  ADD KEY `id_etablissement` (`id_etablissement`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `achats`
--
ALTER TABLE `achats`
  MODIFY `id_achat` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT pour la table `attributions_employes`
--
ALTER TABLE `attributions_employes`
  MODIFY `id_attribution` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT pour la table `cours`
--
ALTER TABLE `cours`
  MODIFY `id_cours` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `entrees_argent`
--
ALTER TABLE `entrees_argent`
  MODIFY `id_entree` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `etablissements`
--
ALTER TABLE `etablissements`
  MODIFY `id_etablissement` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `examens`
--
ALTER TABLE `examens`
  MODIFY `id_examen` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `exercices`
--
ALTER TABLE `exercices`
  MODIFY `id_exercice` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `fournisseurs`
--
ALTER TABLE `fournisseurs`
  MODIFY `id_fournisseur` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `historique_materiels`
--
ALTER TABLE `historique_materiels`
  MODIFY `id_historique` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `imprevus`
--
ALTER TABLE `imprevus`
  MODIFY `id_imprevu` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `inscriptions_activites`
--
ALTER TABLE `inscriptions_activites`
  MODIFY `id_inscription` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `inscriptions_cours`
--
ALTER TABLE `inscriptions_cours`
  MODIFY `id_inscription` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `inscriptions_examens`
--
ALTER TABLE `inscriptions_examens`
  MODIFY `id_inscription` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `inscriptions_formations`
--
ALTER TABLE `inscriptions_formations`
  MODIFY `id_inscription` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `journal_caisse_accueil`
--
ALTER TABLE `journal_caisse_accueil`
  MODIFY `id_journal` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `journal_direction`
--
ALTER TABLE `journal_direction`
  MODIFY `id_journal` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT pour la table `locations`
--
ALTER TABLE `locations`
  MODIFY `id_location` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `locations_materiels`
--
ALTER TABLE `locations_materiels`
  MODIFY `id_location` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT pour la table `logs_activites`
--
ALTER TABLE `logs_activites`
  MODIFY `id_log` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `maintenance_materiels`
--
ALTER TABLE `maintenance_materiels`
  MODIFY `id_maintenance` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `materiels`
--
ALTER TABLE `materiels`
  MODIFY `id_materiel` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT pour la table `paiements_salaires`
--
ALTER TABLE `paiements_salaires`
  MODIFY `id_paiement` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `personnel`
--
ALTER TABLE `personnel`
  MODIFY `id_personnel` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `prestations`
--
ALTER TABLE `prestations`
  MODIFY `id_prestation` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `professeurs`
--
ALTER TABLE `professeurs`
  MODIFY `id_prof` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `rapports_materiels`
--
ALTER TABLE `rapports_materiels`
  MODIFY `id_rapport` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `salles`
--
ALTER TABLE `salles`
  MODIFY `id_salle` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `sessions`
--
ALTER TABLE `sessions`
  MODIFY `id_session` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `sorties_argent_accueil`
--
ALTER TABLE `sorties_argent_accueil`
  MODIFY `id_sortie` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `utilisateurs`
--
ALTER TABLE `utilisateurs`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT pour la table `vacations`
--
ALTER TABLE `vacations`
  MODIFY `id_vacation` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `ventes`
--
ALTER TABLE `ventes`
  MODIFY `id_vente` int(11) NOT NULL AUTO_INCREMENT;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `achats`
--
ALTER TABLE `achats`
  ADD CONSTRAINT `achats_ibfk_1` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `achats_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `attributions_employes`
--
ALTER TABLE `attributions_employes`
  ADD CONSTRAINT `attributions_employes_ibfk_1` FOREIGN KEY (`ref_materiel`) REFERENCES `materiels` (`ref_materiel`),
  ADD CONSTRAINT `attributions_employes_ibfk_2` FOREIGN KEY (`ref_personnel`) REFERENCES `personnel` (`ref_personnel`),
  ADD CONSTRAINT `attributions_employes_ibfk_3` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `attributions_employes_ibfk_4` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `cours`
--
ALTER TABLE `cours`
  ADD CONSTRAINT `cours_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `cours_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `cours_ibfk_3` FOREIGN KEY (`reference_session`) REFERENCES `sessions` (`reference`);

--
-- Contraintes pour la table `entrees_argent`
--
ALTER TABLE `entrees_argent`
  ADD CONSTRAINT `entrees_argent_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `entrees_argent_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`);

--
-- Contraintes pour la table `examens`
--
ALTER TABLE `examens`
  ADD CONSTRAINT `examens_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `examens_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`);

--
-- Contraintes pour la table `exercices`
--
ALTER TABLE `exercices`
  ADD CONSTRAINT `exercices_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `fournisseurs`
--
ALTER TABLE `fournisseurs`
  ADD CONSTRAINT `fournisseurs_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `historique_materiels`
--
ALTER TABLE `historique_materiels`
  ADD CONSTRAINT `historique_materiels_ibfk_1` FOREIGN KEY (`ref_materiel`) REFERENCES `materiels` (`ref_materiel`),
  ADD CONSTRAINT `historique_materiels_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `historique_materiels_ibfk_3` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `imprevus`
--
ALTER TABLE `imprevus`
  ADD CONSTRAINT `imprevus_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `imprevus_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`);

--
-- Contraintes pour la table `inscriptions_activites`
--
ALTER TABLE `inscriptions_activites`
  ADD CONSTRAINT `inscriptions_activites_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `inscriptions_activites_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`);

--
-- Contraintes pour la table `inscriptions_cours`
--
ALTER TABLE `inscriptions_cours`
  ADD CONSTRAINT `inscriptions_cours_ibfk_1` FOREIGN KEY (`reference_session`) REFERENCES `sessions` (`reference`),
  ADD CONSTRAINT `inscriptions_cours_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `inscriptions_cours_ibfk_3` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `inscriptions_cours_ibfk_4` FOREIGN KEY (`id_salle`) REFERENCES `salles` (`id_salle`);

--
-- Contraintes pour la table `inscriptions_examens`
--
ALTER TABLE `inscriptions_examens`
  ADD CONSTRAINT `inscriptions_examens_ibfk_1` FOREIGN KEY (`reference_session`) REFERENCES `sessions` (`reference`),
  ADD CONSTRAINT `inscriptions_examens_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `inscriptions_examens_ibfk_3` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `inscriptions_examens_ibfk_4` FOREIGN KEY (`id_salle`) REFERENCES `salles` (`id_salle`);

--
-- Contraintes pour la table `inscriptions_formations`
--
ALTER TABLE `inscriptions_formations`
  ADD CONSTRAINT `inscriptions_formations_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `inscriptions_formations_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`);

--
-- Contraintes pour la table `journal_caisse_accueil`
--
ALTER TABLE `journal_caisse_accueil`
  ADD CONSTRAINT `journal_caisse_accueil_ibfk_1` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `journal_caisse_accueil_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `journal_direction`
--
ALTER TABLE `journal_direction`
  ADD CONSTRAINT `journal_direction_ibfk_1` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `journal_direction_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `locations`
--
ALTER TABLE `locations`
  ADD CONSTRAINT `locations_ibfk_1` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `locations_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `locations_materiels`
--
ALTER TABLE `locations_materiels`
  ADD CONSTRAINT `locations_materiels_ibfk_1` FOREIGN KEY (`ref_materiel`) REFERENCES `materiels` (`ref_materiel`),
  ADD CONSTRAINT `locations_materiels_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `locations_materiels_ibfk_3` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `logs_activites`
--
ALTER TABLE `logs_activites`
  ADD CONSTRAINT `logs_activites_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `utilisateurs` (`id_user`);

--
-- Contraintes pour la table `maintenance_materiels`
--
ALTER TABLE `maintenance_materiels`
  ADD CONSTRAINT `maintenance_materiels_ibfk_1` FOREIGN KEY (`ref_materiel`) REFERENCES `materiels` (`ref_materiel`),
  ADD CONSTRAINT `maintenance_materiels_ibfk_2` FOREIGN KEY (`id_fournisseur`) REFERENCES `fournisseurs` (`id_fournisseur`),
  ADD CONSTRAINT `maintenance_materiels_ibfk_3` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `maintenance_materiels_ibfk_4` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `materiels`
--
ALTER TABLE `materiels`
  ADD CONSTRAINT `materiels_ibfk_1` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `materiels_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `paiements_salaires`
--
ALTER TABLE `paiements_salaires`
  ADD CONSTRAINT `paiements_salaires_ibfk_1` FOREIGN KEY (`ref_personnel`) REFERENCES `personnel` (`ref_personnel`),
  ADD CONSTRAINT `paiements_salaires_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `paiements_salaires_ibfk_3` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `personnel`
--
ALTER TABLE `personnel`
  ADD CONSTRAINT `personnel_ibfk_1` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `personnel_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `prestations`
--
ALTER TABLE `prestations`
  ADD CONSTRAINT `prestations_ibfk_1` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `prestations_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `rapports_materiels`
--
ALTER TABLE `rapports_materiels`
  ADD CONSTRAINT `rapports_materiels_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `salles`
--
ALTER TABLE `salles`
  ADD CONSTRAINT `salles_ibfk_1` FOREIGN KEY (`id_prof`) REFERENCES `professeurs` (`id_prof`),
  ADD CONSTRAINT `salles_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `salles_ibfk_3` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `sessions`
--
ALTER TABLE `sessions`
  ADD CONSTRAINT `sessions_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `sessions_ibfk_2` FOREIGN KEY (`id_user`) REFERENCES `utilisateurs` (`id_user`);

--
-- Contraintes pour la table `sorties_argent_accueil`
--
ALTER TABLE `sorties_argent_accueil`
  ADD CONSTRAINT `sorties_argent_accueil_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`),
  ADD CONSTRAINT `sorties_argent_accueil_ibfk_2` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`);

--
-- Contraintes pour la table `utilisateurs`
--
ALTER TABLE `utilisateurs`
  ADD CONSTRAINT `utilisateurs_ibfk_1` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `vacations`
--
ALTER TABLE `vacations`
  ADD CONSTRAINT `vacations_ibfk_1` FOREIGN KEY (`id_prof`) REFERENCES `professeurs` (`id_prof`),
  ADD CONSTRAINT `vacations_ibfk_2` FOREIGN KEY (`reference_session`) REFERENCES `sessions` (`reference`),
  ADD CONSTRAINT `vacations_ibfk_3` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `vacations_ibfk_4` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);

--
-- Contraintes pour la table `ventes`
--
ALTER TABLE `ventes`
  ADD CONSTRAINT `ventes_ibfk_1` FOREIGN KEY (`id_responsable`) REFERENCES `utilisateurs` (`id_user`),
  ADD CONSTRAINT `ventes_ibfk_2` FOREIGN KEY (`id_etablissement`) REFERENCES `etablissements` (`id_etablissement`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
