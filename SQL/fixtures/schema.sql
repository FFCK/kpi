-- Fixtures de test api2 — SCHÉMA (Phase 4 du plan CI/CD).
--
-- Sous-ensemble des tables réellement interrogées par la suite `integration`.
-- Types et valeurs par défaut recopiés de la production (SHOW CREATE TABLE) :
-- c'est ce qui garantit que le SQL des contrôleurs se comporte à l'identique
-- (char(1) pour les drapeaux O/N, char(4) pour les codes de saison, dates
-- « zéro » MySQL autorisées, collation utf8mb3…).
--
-- Les CONTRAINTES DE CLÉ ÉTRANGÈRE de la prod sont volontairement OMISES : elles
-- pointent vers des tables hors de ce périmètre (clubs, licences, users…) et il
-- faudrait recopier la moitié du schéma pour les satisfaire. Les tests n'en ont
-- pas besoin — ils valident la lecture, pas l'intégrité référentielle.
--
-- Idempotent : rejouable sur une base existante.

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `kp_evenement`;
CREATE TABLE `kp_evenement` (
  `Id` int(11) NOT NULL AUTO_INCREMENT,
  `Libelle` varchar(50) DEFAULT NULL,
  `Lieu` varchar(50) DEFAULT NULL,
  `Date_debut` date DEFAULT NULL,
  `Date_fin` date DEFAULT NULL,
  `Publication` char(1) NOT NULL DEFAULT '',
  `Date_publi` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `Code_uti_publi` varchar(8) NOT NULL DEFAULT '',
  `logo` varchar(50) DEFAULT NULL,
  `app` char(1) NOT NULL DEFAULT 'N',
  PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_saison`;
CREATE TABLE `kp_saison` (
  `Code` char(4) NOT NULL DEFAULT '',
  `Etat` char(1) NOT NULL DEFAULT '',
  `Nat_debut` date NOT NULL DEFAULT '0000-00-00',
  `Nat_fin` date NOT NULL DEFAULT '0000-00-00',
  `Inter_debut` date NOT NULL DEFAULT '0000-00-00',
  `Inter_fin` date NOT NULL DEFAULT '0000-00-00',
  PRIMARY KEY (`Code`),
  KEY `Etat` (`Etat`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_groupe`;
CREATE TABLE `kp_groupe` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `section` int(11) NOT NULL,
  `ordre` int(11) NOT NULL,
  `Code_niveau` char(3) NOT NULL DEFAULT 'NAT',
  `Groupe` varchar(10) NOT NULL DEFAULT '',
  `Libelle` mediumtext NOT NULL,
  `Libelle_en` varchar(255) DEFAULT NULL,
  `Calendar` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `Groupe` (`Groupe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Définition complète (SHOW CREATE TABLE de prod) : les endpoints publics de résultats lisent une
-- quinzaine de colonnes (GroupOrder, Code_tour, Qualifies, Elimines, Titre_actif, Web…).
DROP TABLE IF EXISTS `kp_competition`;
CREATE TABLE `kp_competition` (
  `Code` varchar(12) NOT NULL DEFAULT '',
  `Code_saison` char(4) NOT NULL DEFAULT '',
  `Code_niveau` char(3) DEFAULT NULL,
  `Libelle` varchar(80) DEFAULT NULL,
  `Soustitre` varchar(80) DEFAULT NULL,
  `Soustitre2` varchar(80) DEFAULT NULL,
  `Web` mediumtext DEFAULT NULL,
  `BandeauLink` mediumtext NOT NULL,
  `LogoLink` mediumtext NOT NULL,
  `SponsorLink` mediumtext NOT NULL,
  `En_actif` char(1) NOT NULL DEFAULT '',
  `Titre_actif` char(1) NOT NULL DEFAULT 'O',
  `Bandeau_actif` char(1) NOT NULL,
  `Logo_actif` char(1) NOT NULL DEFAULT '',
  `Sponsor_actif` char(1) NOT NULL DEFAULT '',
  `Kpi_ffck_actif` char(1) NOT NULL DEFAULT 'O',
  `ToutGroup` char(1) NOT NULL DEFAULT '',
  `TouteSaisons` char(1) NOT NULL DEFAULT '',
  `Code_ref` varchar(10) NOT NULL,
  `GroupOrder` tinyint(4) NOT NULL DEFAULT 0,
  `Code_typeclt` varchar(8) DEFAULT NULL,
  `Age_min` smallint(6) DEFAULT NULL,
  `Age_max` smallint(6) DEFAULT NULL,
  `Sexe` char(1) DEFAULT NULL,
  `Code_tour` smallint(6) DEFAULT NULL,
  `Nb_equipes` tinyint(2) DEFAULT NULL,
  `Verrou` char(1) DEFAULT NULL,
  `Statut` varchar(3) NOT NULL DEFAULT 'ATT',
  `Qualifies` int(11) NOT NULL DEFAULT 3,
  `Elimines` int(11) NOT NULL DEFAULT 0,
  `Points` varchar(7) NOT NULL DEFAULT '4-2-1-0',
  `goalaverage` varchar(4) NOT NULL DEFAULT 'gen',
  `Date_calcul` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `Mode_calcul` varchar(4) DEFAULT NULL,
  `Date_publication` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `Date_publication_calcul` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `Mode_publication_calcul` varchar(4) DEFAULT NULL,
  `Code_uti_calcul` varchar(8) NOT NULL DEFAULT '',
  `Code_uti_publication` varchar(8) NOT NULL DEFAULT '',
  `Publication` char(1) NOT NULL DEFAULT '',
  `Date_publi` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `Code_uti_publi` varchar(8) NOT NULL DEFAULT '',
  `commentairesCompet` mediumtext DEFAULT NULL,
  `points_grid` text DEFAULT NULL COMMENT 'Grille de points pour les compétitions MULTI (format JSON)',
  `multi_competitions` text DEFAULT NULL COMMENT 'Liste des codes de compétitions sources pour MULTI (format JSON array)',
  `ranking_structure_type` varchar(10) DEFAULT 'team' COMMENT 'Type de classement pour MULTI: team, club, cd, cr, nation',
  PRIMARY KEY (`Code`,`Code_saison`),
  KEY `fk_competitions_saison` (`Code_saison`),
  KEY `fk_competitions_groupes` (`Code_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_journee`;
CREATE TABLE `kp_journee` (
  `Id` int(11) NOT NULL DEFAULT 0,
  `Code_competition` varchar(12) NOT NULL DEFAULT '',
  `Code_saison` char(4) NOT NULL DEFAULT '',
  `Date_debut` date DEFAULT NULL,
  `Date_fin` date DEFAULT NULL,
  `Nom` varchar(80) DEFAULT NULL,
  `Libelle` varchar(80) DEFAULT NULL,
  `Lieu` varchar(40) DEFAULT NULL,
  `Consolidation` varchar(1) DEFAULT NULL,
  `Departement` varchar(3) DEFAULT NULL,
  `Plan_eau` varchar(80) DEFAULT NULL,
  `Responsable_insc` varchar(80) DEFAULT NULL,
  `Responsable_insc_adr` varchar(40) DEFAULT NULL,
  `Responsable_insc_cp` varchar(5) DEFAULT NULL,
  `Responsable_insc_ville` varchar(40) DEFAULT NULL,
  `Responsable_R1` varchar(80) DEFAULT NULL,
  `Etat` char(1) DEFAULT NULL,
  `Type` char(1) NOT NULL DEFAULT 'C',
  `Code_organisateur` varchar(5) DEFAULT NULL,
  `Organisateur` varchar(40) DEFAULT NULL,
  `Organisateur_adr` varchar(40) DEFAULT NULL,
  `Organisateur_cp` varchar(5) DEFAULT NULL,
  `Organisateur_ville` varchar(40) DEFAULT NULL,
  `Delegue` varchar(80) DEFAULT NULL,
  `ChefArbitre` varchar(80) DEFAULT NULL,
  `Rep_athletes` varchar(80) DEFAULT NULL,
  `Arb_nj1` varchar(80) DEFAULT NULL,
  `Arb_nj2` varchar(80) DEFAULT NULL,
  `Arb_nj3` varchar(80) DEFAULT NULL,
  `Arb_nj4` varchar(80) DEFAULT NULL,
  `Arb_nj5` varchar(80) DEFAULT NULL,
  `Validation` char(1) DEFAULT NULL,
  `Code_uti` varchar(8) DEFAULT NULL,
  `Phase` varchar(30) DEFAULT NULL,
  `Niveau` smallint(6) DEFAULT NULL,
  `Etape` smallint(6) NOT NULL DEFAULT 1,
  `Nbequipes` smallint(6) NOT NULL DEFAULT 1,
  `Publication` char(1) DEFAULT NULL,
  `Id_dupli` int(11) DEFAULT NULL,
  `Public_prin` char(1) NOT NULL DEFAULT 'O',
  `Public_sec` char(1) NOT NULL DEFAULT 'O',
  PRIMARY KEY (`Id`),
  KEY `Code_saison` (`Code_saison`),
  KEY `Code_competition` (`Code_competition`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- ------------------------------------------------------------------ résultats publics (phase 2 du site public)
-- Tables lues par les endpoints de matchs, tableaux, classements et statistiques
-- (DOC/specs/public/API_PUBLIC_RESULTS.md). Définitions de prod, clés primaires comprises.

DROP TABLE IF EXISTS `kp_evenement_journee`;
CREATE TABLE `kp_evenement_journee` (
  `Id_evenement` int(11) NOT NULL,
  `Id_journee` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`Id_evenement`,`Id_journee`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_competition_equipe`;
CREATE TABLE `kp_competition_equipe` (
  `Id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,  -- comme la prod (kpi_structure.sql)
  `Code_compet` varchar(12) NOT NULL DEFAULT '',
  `Code_saison` char(4) NOT NULL DEFAULT '',
  `Libelle` varchar(40) DEFAULT NULL,
  `Code_club` varchar(6) DEFAULT NULL,
  `logo` varchar(50) DEFAULT NULL,
  `color1` varchar(30) DEFAULT NULL,
  `color2` varchar(30) DEFAULT NULL,
  `colortext` varchar(30) DEFAULT NULL,
  `Numero` smallint(6) DEFAULT NULL,
  `Poule` varchar(3) NOT NULL DEFAULT '',
  `Tirage` tinyint(4) NOT NULL DEFAULT 0,
  `Pts` smallint(6) NOT NULL DEFAULT 0,
  `Clt` smallint(6) NOT NULL DEFAULT 0,
  `J` smallint(6) NOT NULL DEFAULT 0,
  `G` smallint(6) NOT NULL DEFAULT 0,
  `N` smallint(6) NOT NULL DEFAULT 0,
  `P` smallint(6) NOT NULL DEFAULT 0,
  `F` smallint(6) NOT NULL DEFAULT 0,
  `Plus` smallint(6) NOT NULL DEFAULT 0,
  `Moins` smallint(6) NOT NULL DEFAULT 0,
  `Diff` smallint(6) NOT NULL DEFAULT 0,
  `PtsNiveau` double NOT NULL DEFAULT 0,
  `CltNiveau` smallint(6) NOT NULL DEFAULT 0,
  `Id_dupli` int(11) DEFAULT NULL,
  `Pts_publi` smallint(6) NOT NULL DEFAULT 0,
  `Clt_publi` smallint(6) NOT NULL DEFAULT 0,
  `J_publi` smallint(6) NOT NULL DEFAULT 0,
  `G_publi` smallint(6) NOT NULL DEFAULT 0,
  `N_publi` smallint(6) NOT NULL DEFAULT 0,
  `P_publi` smallint(6) NOT NULL DEFAULT 0,
  `F_publi` smallint(6) NOT NULL DEFAULT 0,
  `Plus_publi` smallint(6) NOT NULL DEFAULT 0,
  `Moins_publi` smallint(6) NOT NULL DEFAULT 0,
  `Diff_publi` smallint(6) NOT NULL DEFAULT 0,
  `PtsNiveau_publi` double NOT NULL DEFAULT 0,
  `CltNiveau_publi` smallint(6) NOT NULL DEFAULT 0,
  PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_competition_equipe_journee`;
CREATE TABLE `kp_competition_equipe_journee` (
  `Id` int(10) UNSIGNED NOT NULL,
  `Id_journee` int(11) NOT NULL DEFAULT 0,
  `Pts` smallint(6) DEFAULT NULL,
  `Clt` smallint(6) DEFAULT NULL,
  `J` smallint(6) DEFAULT NULL,
  `G` smallint(6) DEFAULT NULL,
  `N` smallint(6) DEFAULT NULL,
  `P` smallint(6) DEFAULT NULL,
  `F` smallint(6) DEFAULT NULL,
  `Plus` smallint(6) DEFAULT NULL,
  `Moins` smallint(6) DEFAULT NULL,
  `Diff` smallint(6) DEFAULT NULL,
  `PtsNiveau` double UNSIGNED DEFAULT NULL,
  `CltNiveau` smallint(6) DEFAULT NULL,
  `Pts_publi` smallint(6) DEFAULT NULL,
  `Clt_publi` smallint(6) DEFAULT NULL,
  `J_publi` smallint(6) DEFAULT NULL,
  `G_publi` smallint(6) DEFAULT NULL,
  `N_publi` smallint(6) DEFAULT NULL,
  `P_publi` smallint(6) DEFAULT NULL,
  `F_publi` smallint(6) DEFAULT NULL,
  `Plus_publi` smallint(6) DEFAULT NULL,
  `Moins_publi` smallint(6) DEFAULT NULL,
  `Diff_publi` smallint(6) DEFAULT NULL,
  `PtsNiveau_publi` double DEFAULT NULL,
  `CltNiveau_publi` smallint(6) DEFAULT NULL,
  PRIMARY KEY (`Id`,`Id_journee`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_competition_equipe_joueur`;
CREATE TABLE `kp_competition_equipe_joueur` (
  `Id_equipe` int(10) UNSIGNED NOT NULL,
  `Matric` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `Nom` varchar(30) DEFAULT NULL,
  `Prenom` varchar(30) DEFAULT NULL,
  `Sexe` char(1) DEFAULT NULL,
  `Categ` varchar(8) DEFAULT NULL,
  `Numero` smallint(6) DEFAULT NULL,
  `Capitaine` char(1) DEFAULT '-',
  PRIMARY KEY (`Id_equipe`,`Matric`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_match`;
CREATE TABLE `kp_match` (
  `Id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,  -- comme la prod (kpi_structure.sql) : la copie de compétition insère sans Id
  `Id_journee` int(11) NOT NULL DEFAULT 0,
  `Libelle` varchar(30) DEFAULT NULL,
  `Type` char(1) NOT NULL DEFAULT 'C',
  `Statut` varchar(3) NOT NULL DEFAULT 'ATT',
  `Date_match` date DEFAULT NULL,
  `Heure_match` varchar(6) DEFAULT NULL,
  `Heure_fin` time DEFAULT NULL,
  `Terrain` varchar(30) DEFAULT NULL,
  `Numero_ordre` int(10) UNSIGNED DEFAULT NULL,
  `Periode` varchar(3) DEFAULT NULL,
  `Id_equipeA` int(10) UNSIGNED DEFAULT NULL,
  `Id_equipeB` int(10) UNSIGNED DEFAULT NULL,
  `ColorA` varchar(20) DEFAULT NULL,
  `ColorB` varchar(20) DEFAULT NULL,
  `ScoreA` varchar(4) DEFAULT NULL,
  `ScoreB` varchar(4) DEFAULT NULL,
  `ScoreDetailA` int(11) DEFAULT NULL,
  `ScoreDetailB` int(11) DEFAULT NULL,
  `CoeffA` double NOT NULL DEFAULT 1,
  `CoeffB` double NOT NULL DEFAULT 1,
  `Commentaires_officiels` mediumtext DEFAULT NULL,
  `Commentaires` mediumtext DEFAULT NULL,
  `Arbitre_principal` varchar(50) DEFAULT NULL,
  `Arbitre_secondaire` varchar(50) DEFAULT NULL,
  `Matric_arbitre_principal` int(10) DEFAULT NULL,
  `Matric_arbitre_secondaire` int(10) DEFAULT NULL,
  `Secretaire` varchar(50) DEFAULT NULL,
  `Chronometre` varchar(50) DEFAULT NULL,
  `Timeshoot` varchar(50) DEFAULT NULL,
  `Ligne1` varchar(50) DEFAULT NULL,
  `Ligne2` varchar(50) DEFAULT NULL,
  `Publication` char(1) DEFAULT NULL,
  `Code_uti` varchar(8) DEFAULT NULL,
  `Validation` char(1) NOT NULL DEFAULT '',
  `Imprime` char(1) NOT NULL DEFAULT 'N',
  PRIMARY KEY (`Id`),
  KEY `Id_journee` (`Id_journee`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_match_detail`;
CREATE TABLE `kp_match_detail` (
  `Id` varchar(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT replace(uuid(),'-',''),
  `Id_match` int(10) UNSIGNED NOT NULL,
  `Periode` char(3) DEFAULT NULL,
  `Temps` time DEFAULT NULL,
  `Id_evt_match` varchar(2) DEFAULT NULL,
  `motif` varchar(10) DEFAULT NULL,
  `Competiteur` int(11) UNSIGNED DEFAULT NULL,
  `Numero` varchar(6) DEFAULT NULL,
  `Equipe_A_B` char(1) NOT NULL DEFAULT '',
  `date_insert` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`Id`),
  KEY `Id_match` (`Id_match`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Feuille de match : purgée par l'affectation automatique quand une équipe change.
DROP TABLE IF EXISTS `kp_match_joueur`;
CREATE TABLE `kp_match_joueur` (
  `Id_match` int(10) UNSIGNED NOT NULL,
  `Matric` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `Numero` smallint(6) DEFAULT NULL,
  `Equipe` char(1) DEFAULT NULL,
  `Capitaine` char(1) DEFAULT '-',
  PRIMARY KEY (`Id_match`,`Matric`),
  KEY `fk_matchs_matric` (`Matric`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Définition de production : identité des arbitres, connexion d'app4 (Numero_club, lu par UserProvider) et feuille
-- de présence (pagaies, certificats, licence). Aucune vraie licence.
DROP TABLE IF EXISTS `kp_licence`;
CREATE TABLE `kp_licence` (
  `Matric` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `Origine` varchar(6) NOT NULL DEFAULT '',
  `Nom` varchar(30) DEFAULT NULL,
  `Prenom` varchar(30) DEFAULT NULL,
  `Sexe` char(1) DEFAULT NULL,
  `Naissance` date DEFAULT NULL,
  `Club` varchar(100) DEFAULT NULL,
  `Numero_club` varchar(6) DEFAULT NULL,
  `Comite_dept` varchar(100) DEFAULT NULL,
  `Numero_comite_dept` varchar(6) DEFAULT NULL,
  `Comite_reg` varchar(100) DEFAULT NULL,
  `Numero_comite_reg` varchar(6) DEFAULT NULL,
  `Etat` varchar(20) DEFAULT NULL,
  `Pagaie_EVI` varchar(10) DEFAULT NULL,
  `Pagaie_MER` varchar(10) DEFAULT NULL,
  `Pagaie_ECA` varchar(10) DEFAULT NULL,
  `Date_certificat_CK` date DEFAULT NULL,
  `Date_certificat_APS` date DEFAULT NULL,
  `Reserve` int(11) DEFAULT NULL,
  `Etat_certificat_APS` char(3) DEFAULT NULL,
  `Etat_certificat_CK` char(3) DEFAULT NULL,
  `Type_licence` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`Matric`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Feuille de présence (PAGE_PRESENCE.md) : arbitres, surclassements et catégories d'âge, lus avec la composition.
DROP TABLE IF EXISTS `kp_arbitre`;
CREATE TABLE `kp_arbitre` (
  `Matric` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `regional` char(1) DEFAULT NULL,
  `interregional` char(1) DEFAULT NULL,
  `national` char(1) DEFAULT NULL,
  `international` char(1) DEFAULT NULL,
  `arbitre` char(3) DEFAULT NULL,
  `livret` varchar(25) NOT NULL DEFAULT '',
  `niveau` char(1) NOT NULL DEFAULT '',
  `saison` varchar(4) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_surclassement`;
CREATE TABLE `kp_surclassement` (
  `Matric` int(11) NOT NULL,
  `Saison` varchar(6) NOT NULL,
  `Cat` varchar(5) NOT NULL,
  `Date` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_categorie`;
CREATE TABLE `kp_categorie` (
  `id` varchar(8) NOT NULL DEFAULT '',
  `libelle` varchar(30) NOT NULL DEFAULT '',
  `age_min` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `age_max` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `sexe` char(1) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Scrutineering (PAGE_SCRUTINEERING.md) : contrôle de l'équipement, une ligne par joueur d'une composition.
DROP TABLE IF EXISTS `kp_scrutineering`;
CREATE TABLE `kp_scrutineering` (
  `id_equipe` int(10) UNSIGNED NOT NULL,
  `matric` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `kayak_status` smallint(6) DEFAULT NULL,
  `kayak_print` smallint(6) DEFAULT NULL,
  `vest_status` smallint(6) DEFAULT NULL,
  `vest_print` smallint(6) DEFAULT NULL,
  `helmet_status` smallint(6) DEFAULT NULL,
  `helmet_print` smallint(6) DEFAULT NULL,
  `paddle_count` smallint(6) DEFAULT NULL,
  `paddle_print` smallint(6) DEFAULT NULL,
  `comment` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_equipe`,`matric`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Site public, phase 3 (API_PUBLIC_TRANSVERSE.md) : équipes, clubs et comités. Définitions de production.
DROP TABLE IF EXISTS `kp_cr`;
CREATE TABLE `kp_cr` (
  `Code` varchar(6) NOT NULL DEFAULT '',
  `Libelle` varchar(100) NOT NULL DEFAULT '',
  `Officiel` char(1) DEFAULT NULL,
  `Reserve` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`Code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_cd`;
CREATE TABLE `kp_cd` (
  `Code` varchar(6) NOT NULL DEFAULT '',
  `Libelle` varchar(100) NOT NULL DEFAULT '',
  `Officiel` char(1) DEFAULT 'O',
  `Reserve` varchar(20) DEFAULT NULL,
  `Code_comite_reg` varchar(6) NOT NULL,
  PRIMARY KEY (`Code`),
  KEY `fk_cd_cr` (`Code_comite_reg`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_club`;
CREATE TABLE `kp_club` (
  `Code` varchar(6) NOT NULL DEFAULT '',
  `Libelle` varchar(100) NOT NULL DEFAULT '',
  `Officiel` char(1) DEFAULT NULL,
  `Reserve` varchar(20) DEFAULT NULL,
  `Code_comite_dep` varchar(6) NOT NULL,
  `Coord` varchar(50) DEFAULT NULL,
  `Postal` varchar(100) DEFAULT NULL,
  `Coord2` varchar(60) DEFAULT NULL,
  `www` varchar(60) DEFAULT NULL,
  `email` varchar(60) DEFAULT NULL,
  PRIMARY KEY (`Code`),
  KEY `fk_club_cd` (`Code_comite_dep`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_equipe`;
CREATE TABLE `kp_equipe` (
  `Numero` smallint(6) NOT NULL AUTO_INCREMENT,
  `Libelle` varchar(30) NOT NULL DEFAULT '',
  `Code_club` varchar(6) NOT NULL DEFAULT '',
  `color1` varchar(30) DEFAULT NULL,
  `color2` varchar(30) DEFAULT NULL,
  `colortext` varchar(30) DEFAULT NULL,
  `logo` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`Numero`),
  KEY `fk_equipe_club` (`Code_club`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Site public, phase 4 (FEATURE_CMS.md, FEATURE_FORMS.md) : comptes d'administration (droits éditoriaux) et journal
-- d'administration. Les tables kp_cms_*, kp_form*, kp_user_capability viennent de
-- SQL/migrations/2026-10-11_public_site_cms_forms.sql, chargé après ce fichier.
DROP TABLE IF EXISTS `kp_user`;
CREATE TABLE `kp_user` (
  `Code` varchar(8) NOT NULL DEFAULT '',
  `Pwd` varchar(255) NOT NULL DEFAULT '',
  `Identite` varchar(80) DEFAULT NULL,
  `Mail` varchar(100) NOT NULL DEFAULT '',
  `Tel` varchar(15) NOT NULL,
  `Fonction` varchar(100) NOT NULL DEFAULT '',
  `Niveau` smallint(6) NOT NULL DEFAULT 0,
  `Type_filtre_competition` smallint(6) NOT NULL DEFAULT 0,
  `Filtre_competition` mediumtext NOT NULL,
  `Filtre_saison` mediumtext NOT NULL,
  `Filtre_competition_sql` mediumtext NOT NULL,
  `Filtre_journee` mediumtext NOT NULL,
  `Limitation_equipe_club` varchar(50) DEFAULT NULL,
  `Id_Evenement` varchar(20) NOT NULL DEFAULT '',
  `Date_debut` date DEFAULT NULL,
  `Date_fin` date DEFAULT NULL,
  PRIMARY KEY (`Code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_user_mandat`;
CREATE TABLE `kp_user_mandat` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_code` varchar(8) NOT NULL,
  `libelle` varchar(100) NOT NULL,
  `niveau` smallint(6) NOT NULL,
  `filtre_saison` mediumtext NOT NULL DEFAULT '',
  `filtre_competition` mediumtext NOT NULL DEFAULT '',
  `limitation_equipe_club` varchar(50) DEFAULT NULL,
  `filtre_journee` mediumtext NOT NULL DEFAULT '',
  `id_evenement` varchar(20) NOT NULL DEFAULT '',
  `designation_role` varchar(20) DEFAULT NULL,   -- mandat généré par les Désignations (2026-11-23_designations_mandates.sql)
  `designation_saison` char(4) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_mandat_user` (`user_code`),
  UNIQUE KEY `uniq_generated_mandate` (`user_code`, `designation_saison`, `designation_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Durcissement authentification (AUTH_HARDENING.md § 4) : lien compte KPI ↔ identifiant OAuth
-- (phase 2 : Google ; extensible à d'autres providers).
DROP TABLE IF EXISTS `kp_user_oauth`;
CREATE TABLE `kp_user_oauth` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_code` varchar(8) NOT NULL,
  `provider` varchar(20) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `email_at_link` varchar(100) NOT NULL,
  `linked_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_provider_subject` (`provider`, `subject`),
  UNIQUE KEY `uq_user_provider` (`user_code`, `provider`),
  KEY `fk_user` (`user_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Durcissement authentification (AUTH_HARDENING.md § 3) : refresh tokens et appareils connus,
-- utilisés par les tests de rotation JWT et d'alerte « nouvel appareil ».
DROP TABLE IF EXISTS `kp_user_refresh_token`;
CREATE TABLE `kp_user_refresh_token` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_code` varchar(8) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `device_fingerprint` varchar(64) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `replaced_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token_hash` (`token_hash`),
  KEY `idx_user_active` (`user_code`, `revoked_at`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `kp_user_known_device`;
CREATE TABLE `kp_user_known_device` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_code` varchar(8) NOT NULL,
  `fingerprint` char(64) NOT NULL,
  `label` varchar(100) NOT NULL,
  `revoke_token_hash` char(64) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `last_seen_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_fingerprint` (`user_code`, `fingerprint`),
  KEY `idx_revoke_token` (`revoke_token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jetons « mot de passe oublié » (AdminAuthController::forgotPassword / resetPassword).
DROP TABLE IF EXISTS `kp_user_token`;
CREATE TABLE `kp_user_token` (
  `user` varchar(8) NOT NULL,
  `token` varchar(64) NOT NULL,
  `generated_at` datetime NOT NULL,
  PRIMARY KEY (`user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Durcissement authentification (AUTH_HARDENING.md § 2bis) : mot de passe à renouveler.
DROP TABLE IF EXISTS `kp_user_password_renewal`;
CREATE TABLE `kp_user_password_renewal` (
  `user_code` varchar(8) NOT NULL,
  `required_at` datetime DEFAULT NULL,
  `renewed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`user_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Désignations (FEATURE_DESIGNATIONS.md § 8.1, SQL/migrations/2026-11-22_designations.sql).
DROP TABLE IF EXISTS `kp_designation`;
CREATE TABLE `kp_designation` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `saison` char(4) NOT NULL,
  `role` varchar(20) NOT NULL COMMENT 'Code du catalogue des rôles',
  `perimetre_type` enum('NIVEAU','COMPETITION','EQUIPE','EVENEMENT','JOURNEE') NOT NULL,
  `perimetre_id` varchar(20) NOT NULL COMMENT 'NATIONAL, code compétition, id équipe, événement ou journée',
  `matric` int(11) unsigned NOT NULL COMMENT 'Licence (kp_licence.Matric)',
  `club` varchar(6) DEFAULT NULL COMMENT 'Club fournisseur figé à la création (D22)',
  `autorite` enum('CNA','ORGANISATEUR') NOT NULL DEFAULT 'CNA' COMMENT 'D23',
  `ordre` smallint(6) NOT NULL DEFAULT 1,
  `qualite` varchar(100) DEFAULT NULL COMMENT 'Précision libre (ex. représentant FFCK au jury d''appel)',
  `created_by` varchar(8) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_designation` (`saison`, `role`, `perimetre_type`, `perimetre_id`, `matric`),
  KEY `idx_perimetre` (`perimetre_type`, `perimetre_id`),
  KEY `idx_matric` (`matric`, `saison`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rapports officiels (SQL/migrations/2026-11-23_reports.sql).
DROP TABLE IF EXISTS `kp_report_submission`;
DROP TABLE IF EXISTS `kp_report`;
CREATE TABLE `kp_report` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(30) NOT NULL,
  `version_modele` smallint(6) NOT NULL,
  `perimetre_type` enum('COMPETITION','EVENEMENT','JOURNEE','MATCH') NOT NULL,
  `perimetre_id` varchar(20) NOT NULL,
  `saison` char(4) NOT NULL,
  `auteur_matric` int(11) unsigned DEFAULT NULL COMMENT 'Licence de l''auteur (arbitre dont un officiel saisit le rapport, D17)',
  `saisi_par` varchar(8) NOT NULL COMMENT 'Compte qui a saisi le rapport',
  `etat` enum('BROUILLON','SOUMIS') NOT NULL DEFAULT 'BROUILLON',
  `soumis_le` datetime DEFAULT NULL,
  `hors_delai` tinyint(1) NOT NULL DEFAULT 0,
  `reponses` longtext NOT NULL DEFAULT '{}',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_report_perimetre` (`perimetre_type`, `perimetre_id`),
  KEY `idx_report_saison` (`saison`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kp_report_submission` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `report_id` int(11) NOT NULL,
  `numero` smallint(6) NOT NULL,
  `version_modele` smallint(6) NOT NULL,
  `reponses` longtext NOT NULL,
  `donnees_kpi` longtext NOT NULL COMMENT 'Données KPI pré-remplies au moment de la soumission (JSON)',
  `destinataires` text NOT NULL COMMENT 'Licences des destinataires (JSON)',
  `submitted_at` datetime NOT NULL,
  `submitted_by` varchar(8) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_report_numero` (`report_id`, `numero`),
  CONSTRAINT `fk_submission_report` FOREIGN KEY (`report_id`) REFERENCES `kp_report` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cumuls de cartons et suspensions (FEATURE_CARD_SUSPENSIONS.md § 4)
DROP TABLE IF EXISTS `kp_card_suspension`;
CREATE TABLE `kp_card_suspension` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `saison` char(4) NOT NULL,
  `section` int(11) NOT NULL COMMENT 'kp_groupe.section de la compétition (décompte par section, S3)',
  `matric` int(11) unsigned NOT NULL,
  `carton_id` varchar(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL COMMENT 'kp_match_detail.Id du carton déclencheur',
  `match_id` int(10) unsigned NOT NULL,
  `journee_id` int(11) NOT NULL,
  `code_competition` varchar(12) NOT NULL,
  `regle` varchar(30) NOT NULL COMMENT 'Règle retenue (App\\Discipline\\SuspensionCatalog)',
  `regles` text NOT NULL COMMENT 'Toutes les règles déclenchées par ce carton (JSON)',
  `version_regles` smallint(6) NOT NULL,
  `decompte` smallint(6) NOT NULL COMMENT 'Décompte de la règle retenue (4e carton de la saison…)',
  `matchs` smallint(6) NOT NULL COMMENT 'Matchs que ce carton ajoute à la suspension',
  `matchs_journee` smallint(6) DEFAULT NULL COMMENT 'Total de la journée sportive pour une règle qui ne s''additionne pas sur la journée (S15)',
  `jury_appel` tinyint(1) NOT NULL DEFAULT 0,
  `actif` tinyint(1) DEFAULT 1 COMMENT '1 = en vigueur, NULL = annulée',
  `detectee_le` datetime NOT NULL,
  `notifiee_le` datetime DEFAULT NULL COMMENT 'Vide si enregistrée en mode --silent',
  `annulee_le` datetime DEFAULT NULL,
  `destinataires` text DEFAULT NULL COMMENT 'Licences notifiées (JSON)',
  `rapport_id` int(11) DEFAULT NULL COMMENT 'Brouillon de rapport de jury d''appel (kp_report)',
  `equipe_id` int(10) unsigned DEFAULT NULL COMMENT 'Composition où le statut S a été posé (S16)',
  `statut_avant` char(1) DEFAULT NULL COMMENT 'Statut du joueur avant S, restauré à la levée (S19)',
  `levee_le` datetime DEFAULT NULL,
  `levee_par` varchar(8) DEFAULT NULL COMMENT 'Compte qui a levé la suspension (profil 1-2)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_card_suspension_actif` (`carton_id`, `actif`),
  KEY `idx_card_suspension_saison` (`saison`, `matric`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Durcissement authentification (AUTH_HARDENING.md § 2.3) : journal des tentatives de login,
-- utilisé par les tests de rate-limit, verrouillage et audit.
DROP TABLE IF EXISTS `kp_user_login_history`;
CREATE TABLE `kp_user_login_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_code` varchar(8) DEFAULT NULL,
  `success` tinyint(1) NOT NULL,
  `method` varchar(32) NOT NULL,
  `failure_reason` varchar(32) DEFAULT NULL,
  `legacy_hash` tinyint(1) NOT NULL DEFAULT 0,
  `ip` varchar(45) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `attempted_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_time` (`user_code`, `attempted_at`),
  KEY `idx_ip_time` (`ip`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `kp_journal`;
CREATE TABLE `kp_journal` (
  `Id` int(11) NOT NULL AUTO_INCREMENT,
  `Dates` timestamp NULL DEFAULT NULL,
  `Users` varchar(8) NOT NULL DEFAULT 'INCONNU',
  `Actions` varchar(40) NOT NULL DEFAULT 'IGNORE',
  `Saisons` varchar(4) DEFAULT NULL,
  `Competitions` varchar(8) DEFAULT NULL,
  `Evenements` int(11) DEFAULT NULL,
  `Journees` int(11) DEFAULT NULL,
  `Matchs` text DEFAULT NULL,
  `Journal` text DEFAULT NULL,
  PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Reprise WordPress (CMS-09) : sous-ensemble des tables WordPress et Ninja Forms, préfixe « wptest_ », lu par
-- app:import-wordpress --same-database --prefix=wptest_ dans les tests.
DROP TABLE IF EXISTS `wptest_posts`, `wptest_postmeta`, `wptest_options`, `wptest_nf3_forms`, `wptest_nf3_fields`, `wptest_nf3_field_meta`,
  `wptest_terms`, `wptest_term_taxonomy`, `wptest_term_relationships`;
CREATE TABLE `wptest_terms` (
  `term_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL DEFAULT '',
  `slug` varchar(200) NOT NULL DEFAULT '',
  PRIMARY KEY (`term_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `wptest_term_taxonomy` (
  `term_taxonomy_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `term_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `taxonomy` varchar(32) NOT NULL DEFAULT '',
  PRIMARY KEY (`term_taxonomy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `wptest_term_relationships` (
  `object_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `term_taxonomy_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`object_id`, `term_taxonomy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `wptest_posts` (
  `ID` bigint(20) UNSIGNED NOT NULL,
  `post_date` datetime NOT NULL,
  `post_content` longtext NOT NULL,
  `post_title` text NOT NULL,
  `post_excerpt` text NOT NULL,
  `post_status` varchar(20) NOT NULL,
  `post_name` varchar(200) NOT NULL,
  `post_modified` datetime NOT NULL,
  `post_parent` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `post_type` varchar(20) NOT NULL,
  PRIMARY KEY (`ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `wptest_postmeta` (
  `meta_id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` bigint(20) UNSIGNED NOT NULL,
  `meta_key` varchar(255) DEFAULT NULL,
  `meta_value` longtext DEFAULT NULL,
  PRIMARY KEY (`meta_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `wptest_options` (
  `option_id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `option_name` varchar(191) NOT NULL,
  `option_value` longtext NOT NULL,
  PRIMARY KEY (`option_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `wptest_nf3_forms` (
  `id` int(11) NOT NULL,
  `title` longtext DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `wptest_nf3_fields` (
  `id` int(11) NOT NULL,
  `label` longtext DEFAULT NULL,
  `key` longtext DEFAULT NULL,
  `type` longtext DEFAULT NULL,
  `parent_id` int(11) NOT NULL,
  `required` bit(1) DEFAULT NULL,
  `order` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `wptest_nf3_field_meta` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `parent_id` int(11) NOT NULL,
  `key` longtext NOT NULL,
  `value` longtext DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Event export/import (EventExportImportService, tests/Integration/EventImportAgeCategoriesTest.php).
DROP TABLE IF EXISTS `kp_competition_equipe_init`;
CREATE TABLE `kp_competition_equipe_init` (
  `Id` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `Pts` smallint(6) DEFAULT NULL,
  `Clt` smallint(6) DEFAULT NULL,
  `J` smallint(6) DEFAULT NULL,
  `G` smallint(6) DEFAULT NULL,
  `N` smallint(6) DEFAULT NULL,
  `P` smallint(6) DEFAULT NULL,
  `F` smallint(6) DEFAULT NULL,
  `Plus` smallint(6) DEFAULT NULL,
  `Moins` smallint(6) DEFAULT NULL,
  `Diff` smallint(6) DEFAULT NULL,
  PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_competition_equipe_niveau`;
CREATE TABLE `kp_competition_equipe_niveau` (
  `Id` int(10) UNSIGNED NOT NULL,
  `Niveau` smallint(6) NOT NULL DEFAULT 0,
  `Pts` smallint(6) DEFAULT NULL,
  `Clt` smallint(6) DEFAULT NULL,
  `J` smallint(6) DEFAULT NULL,
  `G` smallint(6) DEFAULT NULL,
  `N` smallint(6) DEFAULT NULL,
  `P` smallint(6) DEFAULT NULL,
  `F` smallint(6) DEFAULT NULL,
  `Plus` smallint(6) DEFAULT NULL,
  `Moins` smallint(6) DEFAULT NULL,
  `Diff` smallint(6) DEFAULT NULL,
  `PtsNiveau` double UNSIGNED DEFAULT NULL,
  `CltNiveau` smallint(6) DEFAULT NULL,
  `Pts_publi` smallint(6) DEFAULT NULL,
  `Clt_publi` smallint(6) DEFAULT NULL,
  `J_publi` smallint(6) DEFAULT NULL,
  `G_publi` smallint(6) DEFAULT NULL,
  `N_publi` smallint(6) DEFAULT NULL,
  `P_publi` smallint(6) DEFAULT NULL,
  `F_publi` smallint(6) DEFAULT NULL,
  `Plus_publi` smallint(6) DEFAULT NULL,
  `Moins_publi` smallint(6) DEFAULT NULL,
  `Diff_publi` smallint(6) DEFAULT NULL,
  `PtsNiveau_publi` double DEFAULT NULL,
  `CltNiveau_publi` smallint(6) DEFAULT NULL,
  PRIMARY KEY (`Id`,`Niveau`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_chrono`;
CREATE TABLE `kp_chrono` (
  `IdMatch` int(10) UNSIGNED NOT NULL,
  `action` varchar(5) NOT NULL,
  `start_time` varchar(20) NOT NULL,
  `start_time_server` int(11) DEFAULT NULL,
  `run_time` varchar(20) NOT NULL,
  `max_time` varchar(5) NOT NULL,
  `shotclock` text DEFAULT NULL,
  `penalties` text DEFAULT NULL,
  PRIMARY KEY (`IdMatch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Player merge (PlayerMergeService, tests/Integration/PlayerMergeAgeCategoriesTest.php).
DROP TABLE IF EXISTS `kp_recherche_licence`;
CREATE TABLE `kp_recherche_licence` (
  `Signature` varchar(20) NOT NULL DEFAULT '',
  `Matric` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `Horaire` timestamp NOT NULL DEFAULT current_timestamp(),
  `Validation` char(1) DEFAULT NULL,
  PRIMARY KEY (`Signature`,`Matric`),
  KEY `fk_recherche_matric` (`Matric`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Tables de la phase 4 recréées à chaque chargement (la migration les crée « IF NOT EXISTS »).
DROP TABLE IF EXISTS `kp_user_capability`, `kp_cms_album`, `kp_cms_media`, `kp_cms_category`, `kp_cms_article`,
  `kp_cms_article_category`, `kp_cms_article_link`, `kp_cms_page`, `kp_cms_menu_item`, `kp_cms_home_block`,
  `kp_cms_redirect`, `kp_form`, `kp_form_field`, `kp_form_entry`, `kp_mail_log`;

-- ------------------------------------------------------------------ scoring live (refonte scoring, lot 4)
-- Tables propres à la refonte du scoring. Ici, seules celles nécessaires au CONTRÔLE
-- D'ACCÈS du chemin de lecture public des incrustations : les jetons d'affichage et les
-- deux tables que le programme de terrain consulte. Les tables kp_* dont dépend le
-- scoring (kp_match, kp_evenement_journee, kp_competition_equipe) sont déjà définies
-- plus haut pour le site public — on ne les redéfinit pas.
-- Spec : DOC/specs/PAGE_INCRUSTATION.md §11bis.

DROP TABLE IF EXISTS `scoring_display_token`;
CREATE TABLE `scoring_display_token` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `token` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `id_event` int(10) UNSIGNED NOT NULL,
  `pitch` varchar(30) DEFAULT NULL,
  `label` varchar(100) DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scoring_display_token` (`token`),
  KEY `idx_scoring_display_token_event` (`id_event`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `scoring_display_settings`;
CREATE TABLE `scoring_display_settings` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_event` int(10) UNSIGNED NOT NULL,
  `pitch` varchar(30) DEFAULT NULL,
  `halftime_score_delay` int(11) DEFAULT NULL,
  `final_score_delay` int(11) DEFAULT NULL,
  `final_score_duration` int(11) DEFAULT NULL,
  `next_game_delay` int(11) DEFAULT NULL,
  `next_game_duration` int(11) DEFAULT NULL,
  `background` varchar(30) DEFAULT NULL,
  `style_id` varchar(50) DEFAULT NULL,
  `updated_at` datetime(3) NOT NULL DEFAULT current_timestamp(3) ON UPDATE current_timestamp(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scoring_display` (`id_event`,`pitch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `scoring_live_state`;
CREATE TABLE `scoring_live_state` (
  `id_match` int(10) UNSIGNED NOT NULL,
  `score_a` int(11) NOT NULL DEFAULT 0,
  `score_b` int(11) NOT NULL DEFAULT 0,
  `periode` varchar(4) NOT NULL DEFAULT 'M1',
  `statut` enum('ATT','ON','END') NOT NULL DEFAULT 'ATT',
  `heure_fin` time DEFAULT NULL,
  `active_source` enum('MANUAL','HARDWARE','SCORE_ONLY','IMPORT') NOT NULL DEFAULT 'MANUAL',
  `promoted_at` datetime(3) DEFAULT NULL,
  `tick` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` datetime(3) NOT NULL DEFAULT current_timestamp(3) ON UPDATE current_timestamp(3),
  PRIMARY KEY (`id_match`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `scoring_live_event`;
CREATE TABLE `scoring_live_event` (
  `uid` varchar(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `id_match` int(10) UNSIGNED NOT NULL,
  `kind` varchar(10) NOT NULL,
  `code` varchar(2) DEFAULT NULL,
  `periode` varchar(4) DEFAULT NULL,
  `temps` time DEFAULT NULL,
  `team` char(1) NOT NULL,
  `id_player` varchar(25) DEFAULT NULL,
  `numero` varchar(4) DEFAULT NULL,
  `motif` varchar(10) DEFAULT NULL,
  `created_at` datetime(3) NOT NULL DEFAULT current_timestamp(3),
  PRIMARY KEY (`uid`),
  KEY `idx_scoring_event_match` (`id_match`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `scoring_live_clock`;
CREATE TABLE `scoring_live_clock` (
  `id` char(36) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `id_match` int(10) UNSIGNED NOT NULL,
  `kind` enum('GAME','SHOTCLOCK','PENALTY','BREAK') NOT NULL,
  `team` char(1) NOT NULL DEFAULT '',
  `slot` tinyint(4) NOT NULL DEFAULT 0,
  `id_player` varchar(25) DEFAULT NULL,
  `card_code` char(1) DEFAULT NULL,
  `init_ms` int(11) NOT NULL,
  `elapsed_ms` int(11) NOT NULL DEFAULT 0,
  `started_at` datetime(3) DEFAULT NULL,
  `running` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` datetime(3) NOT NULL DEFAULT current_timestamp(3) ON UPDATE current_timestamp(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scoring_clock` (`id_match`,`kind`,`team`,`slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `scoring_outbox`;
CREATE TABLE `scoring_outbox` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_match` int(10) UNSIGNED NOT NULL,
  `topic` varchar(190) NOT NULL,
  `payload` longtext NOT NULL CHECK (json_valid(`payload`)),
  `tick` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` datetime(3) NOT NULL DEFAULT current_timestamp(3),
  `published_at` datetime(3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_scoring_outbox_unpublished` (`published_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Horloge de l'événement (ScoringProgramService::eventClock) : le programme de terrain lit
-- l'horloge simulée du worker de cache quand il tourne. Vide ici → horloge réelle.
DROP TABLE IF EXISTS `kp_event_worker_config`;
CREATE TABLE `kp_event_worker_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_event` int(11) NOT NULL,
  `date_event` date NOT NULL,
  `hour_event` time NOT NULL,
  `hour_event_initial` time NOT NULL,
  `offset_event` int(11) NOT NULL DEFAULT 15,
  `pitch_event` int(11) NOT NULL DEFAULT 4,
  `delay_event` int(11) NOT NULL DEFAULT 10,
  `status` enum('stopped','running','paused') NOT NULL DEFAULT 'stopped',
  `last_execution` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `error_message` text DEFAULT NULL,
  `execution_count` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_id_event` (`id_event`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------- ticket RSF-03 : changer un code compétition
-- Responsables de compétition (RC), suivis par le renommage d'un code compétition.
SET FOREIGN_KEY_CHECKS = 0;
-- kp_rc est une vue sur kp_designation (SQL/migrations/2026-11-23_designations_absorb_kp_rc.sql, ADR-0003).
DROP TABLE IF EXISTS `kp_rc`;
DROP VIEW IF EXISTS `kp_rc`;
CREATE OR REPLACE VIEW `kp_rc` AS
SELECT d.id AS Id,
       IF(d.perimetre_type = 'NIVEAU', NULL, CONVERT(d.perimetre_id USING utf8mb3) COLLATE utf8mb3_general_ci) AS Code_competition,
       CONVERT(d.saison USING utf8mb3) COLLATE utf8mb3_general_ci AS Code_saison,
       d.ordre AS Ordre,
       d.matric AS Matric
FROM kp_designation d
WHERE d.role = 'RC';
-- Échec provoqué (test d'atomicité) : renommer en TSTFAIL viole cette contrainte au DERNIER UPDATE du renommage
-- (filtres de mandat), après les compétitions, engagements, journées et RC. Absente de la prod.
ALTER TABLE `kp_user_mandat` ADD CONSTRAINT `chk_fixture_rename_failure` CHECK (`filtre_competition` NOT LIKE '%|TSTFAIL|%');
SET FOREIGN_KEY_CHECKS = 1;
-- ---------------------------------------------------------------- fin ticket RSF-03

-- ---------------------------------------------------------------- pupitre TV (PAGE_TV_CONTROL_PANEL.md)
-- Consommé par tests/Integration/AdminTvTest.php. kp_tv : SQL/kpi_structure.sql ; kp_tv_label :
-- SQL/20260304_create_kp_tv_label.sql.
DROP TABLE IF EXISTS `kp_tv`;
CREATE TABLE `kp_tv` (
  `Voie` int(11) NOT NULL,
  `Url` varchar(1024) NOT NULL,
  `intervalle` int(11) NOT NULL DEFAULT 10000,
  PRIMARY KEY (`Voie`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

DROP TABLE IF EXISTS `kp_tv_label`;
CREATE TABLE `kp_tv_label` (
  `id`     int(11)                    NOT NULL AUTO_INCREMENT,
  `type`   enum('channel','scenario') NOT NULL,
  `number` int(11)                    NOT NULL,
  `label`  varchar(100)               NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `type_number` (`type`, `number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
