-- Fixtures de test api2 — DONNÉES (Phase 4 du plan CI/CD).
--
-- 100 % synthétique : saisons 2999/2998, compétitions TST*, événements ≥ 9000.
-- Aucune donnée réelle (cf. SQL/fixtures/README.md).
--
-- Chaque ligne existe pour couvrir UN cas précis, indiqué en commentaire. Ne pas
-- « nettoyer » une ligne qui paraît redondante sans vérifier quel test la lit :
-- les paires publié/non publié sont ce qui prouve que les filtres marchent.
--
-- Idempotent : on vide les tables avant d'insérer.

-- Les libellés contiennent des accents : sans cela, un client en latin1 les chargerait en mojibake.
SET NAMES utf8mb4;

DELETE FROM `kp_match_detail`;
DELETE FROM `kp_match_joueur`;
DELETE FROM `kp_match`;
DELETE FROM `kp_competition_equipe_joueur`;
DELETE FROM `kp_competition_equipe_journee`;
DELETE FROM `kp_competition_equipe`;
DELETE FROM `kp_evenement_journee`;
DELETE FROM `kp_licence`;
DELETE FROM `kp_scrutineering`;
DELETE FROM `kp_journee`;
DELETE FROM `kp_competition`;
DELETE FROM `kp_groupe`;
DELETE FROM `kp_saison`;
DELETE FROM `kp_categorie`;
DELETE FROM `kp_evenement`;
DELETE FROM `kp_equipe`;
DELETE FROM `kp_club`;
DELETE FROM `kp_cd`;
DELETE FROM `kp_cr`;

-- ---------------------------------------------------------------- saisons
-- Une seule saison à l'état 'A' (active) : c'est l'invariant sur lequel
-- s'appuient getActiveSeasonCode() et le mode 'champ' (filtre s.Etat = 'A').
INSERT INTO `kp_saison` (`Code`, `Etat`, `Nat_debut`, `Nat_fin`, `Inter_debut`, `Inter_fin`) VALUES
  ('2999', 'A', '2998-09-01', '2999-08-31', '2998-09-01', '2999-08-31'),  -- saison ACTIVE
  ('2998', 'I', '2997-09-01', '2998-08-31', '2997-09-01', '2998-08-31');  -- saison passée (inactive)

-- ---------------------------------------------------------------- catégories d'âge
-- La table réelle (CATEGORIE_AGE.md story 6) : lue par AgeCategoryRule via DbalAgeCategoryTable.
INSERT INTO `kp_categorie` (`id`, `libelle`, `age_min`, `age_max`, `sexe`) VALUES
  ('POU', 'Poussin', 9, 10, 'T'), ('BEN', 'Benjamin', 11, 12, 'T'), ('MIN', 'Minime', 13, 14, 'T'),
  ('CAD', 'Cadet', 15, 16, 'T'), ('JUN', 'Junior', 17, 18, 'T'), ('SEN', 'Senior', 19, 34, 'T'),
  ('V1', 'Vétéran 1', 35, 39, 'T'), ('V2', 'Vétéran 2', 40, 44, 'T'), ('V3', 'Vétéran 3', 45, 49, 'T'),
  ('V4', 'Vétéran 4', 50, 54, 'T'), ('V5', 'Vétéran 5', 55, 59, 'T'), ('V6', 'Vétéran 6', 60, 64, 'T'),
  ('V7', 'Vétéran 7', 65, 69, 'T'), ('V8', 'Vétéran 8', 70, 74, 'T'), ('V9', 'Vétéran 9', 75, 120, 'T');

-- ---------------------------------------------------------------- groupes
-- Le mode 'champ' JOIN kp_groupe sur c.Code_ref = g.Groupe : sans la ligne
-- correspondante, la compétition DISPARAÎT du résultat (INNER JOIN).
INSERT INTO `kp_groupe` (`section`, `ordre`, `Code_niveau`, `Groupe`, `Libelle`) VALUES
  (1, 1, 'NAT', 'TSTGRP', 'Groupe de test');

-- ---------------------------------------------------------------- événements « app2 » (Id < 3000 dans la vraie base, ici 9xxx)
-- Le contrôleur distingue deux familles d'événements par leur Id (< 3000 =
-- tournoi kp_evenement, >= 3000 = journée de championnat). Nos ids 9xxx sont
-- donc TOUS vus comme « >= 3000 » par GET /event/{id} : c'est intentionnel, et
-- le test qui couvre la branche « < 3000 » utilise l'id 42 ci-dessous.
INSERT INTO `kp_evenement` (`Id`, `Libelle`, `Lieu`, `Date_debut`, `Date_fin`, `Publication`, `logo`, `app`) VALUES
  -- app='O' ET Publication='O' → visible en mode 'std' ET en mode 'all'
  (9001, 'Tournoi Test Alpha', 'Testville', '2999-06-01', '2999-06-02', 'O', 'logo/alpha.png', 'O'),
  -- app='O' mais Publication='N' → visible en 'std' (filtre app), ABSENT de 'all' (filtre Publication)
  (9002, 'Tournoi Test Beta',  'Testville', '2999-05-01', '2999-05-02', 'N', NULL, 'O'),
  -- app='N' mais Publication='O' → ABSENT de 'std', visible en 'all'
  (9003, 'Tournoi Test Gamma', 'Testville', '2999-04-01', '2999-04-02', 'O', NULL, 'N'),
  -- app='N' ET Publication='N' → invisible partout (témoin négatif)
  (9004, 'Tournoi Test Delta', 'Testville', '2999-03-01', '2999-03-02', 'N', NULL, 'N'),
  -- Id < 3000 : seul moyen de couvrir la branche « legacy » de GET /event/{id}
  (42,   'Tournoi Test Retro', 'Oldtown',   '2999-02-01', '2999-02-02', 'O', 'logo/retro.png', 'O');

-- ---------------------------------------------------------------- compétitions
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Libelle`, `Soustitre`, `Soustitre2`, `BandeauLink`, `LogoLink`, `SponsorLink`,
   `Bandeau_actif`, `Logo_actif`, `Sponsor_actif`, `Code_ref`, `Code_typeclt`, `Verrou`, `Statut`, `Publication`) VALUES
  -- CHPT publiée, saison active, BANDEAU actif → logo attendu = 'logo/bandeau-test.png'
  -- (le CASE du contrôleur privilégie le bandeau sur le logo : ce cas le prouve)
  ('TSTCH', '2999', 'Championnat Test', 'Sous-titre', 'SEN', 'bandeau-test.png', 'logo-test.png', '',
   'O', 'O', '', 'TSTGRP', 'CHPT', 'N', 'ENC', 'O'),
  -- CHPT publiée, bandeau INACTIF mais logo actif → logo attendu = 'logo/logo-seul.png'
  ('TSTLG', '2999', 'Championnat Logo', NULL, NULL, 'bandeau-ignore.png', 'logo-seul.png', '',
   'N', 'O', '', 'TSTGRP', 'CHPT', 'N', 'ENC', 'O'),
  -- CHPT publiée, AUCUN visuel actif → logo attendu = NULL (branche ELSE du CASE)
  ('TSTNO', '2999', 'Championnat Sans Logo', NULL, NULL, '', '', '',
   'N', 'N', '', 'TSTGRP', 'CHPT', 'N', 'ENC', 'O'),
  -- CHPT NON publiée → ses journées ne doivent JAMAIS sortir (filtre c.Publication)
  ('TSTNP', '2999', 'Championnat Non Publie', NULL, NULL, '', '', '',
   'N', 'N', '', 'TSTGRP', 'CHPT', 'N', 'ENC', 'N'),
  -- Publiée mais type != CHPT → hors périmètre du mode 'champ' (filtre Code_typeclt)
  ('TSTTO', '2999', 'Tournoi Non Chpt', NULL, NULL, '', '', '',
   'N', 'N', '', 'TSTGRP', 'TOUR', 'N', 'ENC', 'O'),
  -- CHPT publiée mais SAISON INACTIVE → exclue du mode 'champ' (filtre s.Etat='A')
  ('TSTOL', '2998', 'Championnat Saison Passee', NULL, NULL, '', '', '',
   'N', 'N', '', 'TSTGRP', 'CHPT', 'N', 'END', 'O'),
  -- Statut END : sert aux tests de lecture seule (CompetitionLockTrait)
  ('TSTEN', '2999', 'Championnat Termine', NULL, NULL, '', '', '',
   'N', 'N', '', 'TSTGRP', 'CHPT', 'O', 'END', 'O');

-- ---------------------------------------------------------------- journées (= événements « championnat », Id >= 3000)
INSERT INTO `kp_journee`
  (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Libelle`, `Lieu`, `Etat`, `Type`, `Publication`) VALUES
  -- journée publiée d'une CHPT publiée en saison active → SORT en mode 'champ'
  (9101, 'TSTCH', '2999', '2999-06-10', '2999-06-11', 'Journee Test 1', 'J1', 'Testville', 'O', 'C', 'O'),
  -- 2e journée publiée, date PLUS ANCIENNE → sert à vérifier l'ordre (Date_debut DESC)
  (9102, 'TSTCH', '2999', '2999-01-10', '2999-01-11', 'Journee Test 0', 'J0', 'Testville', 'O', 'C', 'O'),
  -- journée NON publiée d'une compétition publiée → exclue (filtre j.Publication)
  (9103, 'TSTCH', '2999', '2999-07-10', '2999-07-11', 'Journee Masquee', 'JM', 'Testville', 'O', 'C', 'N'),
  -- journée publiée mais COMPÉTITION non publiée → exclue (filtre c.Publication)
  (9104, 'TSTNP', '2999', '2999-06-20', '2999-06-21', 'Journee Compet Masquee', 'JCM', 'Testville', 'O', 'C', 'O'),
  -- journées des compétitions à visuels : vérifient le CASE logo du contrôleur
  (9105, 'TSTLG', '2999', '2999-06-15', '2999-06-16', 'Journee Logo', 'JL', 'Testville', 'O', 'C', 'O'),
  (9106, 'TSTNO', '2999', '2999-06-16', '2999-06-17', 'Journee Sans Logo', 'JSL', 'Testville', 'O', 'C', 'O'),
  -- journée d'une CHPT en saison INACTIVE → exclue du mode 'champ'
  (9107, 'TSTOL', '2998', '2998-06-10', '2998-06-11', 'Journee Saison Passee', 'JSP', 'Testville', 'O', 'C', 'O'),
  -- journées d'une compétition END : consommées par les tests de lecture seule
  (9108, 'TSTEN', '2999', '2999-06-01', '2999-06-02', 'Journee Terminee', 'JT', 'Testville', 'O', 'C', 'O');


-- ================================================================ RÉSULTATS PUBLICS (site public, phase 2)
-- Jeu « groupe TSTRES » consommé par les tests de caractérisation (tests/Integration/PublicResults*)
-- et les nouveaux endpoints (DOC/specs/public/API_PUBLIC_RESULTS.md). Ids 92xx (journées), 93xx (équipes),
-- 94xx (matchs), 95xx (joueurs), 99xx (arbitres). Chaque ligne couvre un cas, indiqué en commentaire.

INSERT INTO `kp_groupe` (`section`, `ordre`, `Code_niveau`, `Groupe`, `Libelle`, `Libelle_en`) VALUES
  (2, 1, 'NAT', 'TSTRES', 'Groupe Résultats', 'Results group');

INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Code_niveau`, `Libelle`, `Soustitre`, `Soustitre2`, `Web`, `BandeauLink`, `LogoLink`, `SponsorLink`,
   `Titre_actif`, `Bandeau_actif`, `Logo_actif`, `Code_ref`, `GroupOrder`, `Code_typeclt`, `Code_tour`, `Nb_equipes`,
   `Statut`, `Qualifies`, `Elimines`, `Publication`) VALUES
  -- CHPT en cours (ON), 4 équipes : 1 qualifié, 1 relégué ; titre actif → display_title = Libelle
  ('RCH', '2999', 'NAT', 'Championnat Résultats', 'Saison régulière', 'Poule A', 'https://example.test', 'bandeau-rch.png', '', '',
   'O', 'O', 'N', 'TSTRES', 1, 'CHPT', 1, 4, 'ON', 1, 1, 'O'),
  -- CP terminée (END) du tour FINAL (Code_tour = 10) : médailles ; titre inactif → display_title = Soustitre
  ('RCP', '2999', 'NAT', 'Coupe Résultats', 'Phase finale', 'Finale', NULL, '', 'logo-rcp.png', '',
   'N', 'N', 'O', 'TSTRES', 2, 'CP', 10, 4, 'END', 0, 0, 'O'),
  -- MULTI terminée du tour final, sans match (classement seul)
  ('RMU', '2999', 'NAT', 'Multi Résultats', NULL, 'Général', NULL, '', '', '',
   'O', 'N', 'N', 'TSTRES', 3, 'MULTI', 10, 3, 'END', 0, 0, 'O'),
  -- CHPT publiée mais en attente (ATT) : exclue des tableaux (c.Statut != 'ATT'), classement non affiché
  ('RAT', '2999', 'NAT', 'Championnat En Attente', NULL, 'Poule B', NULL, '', '', '',
   'O', 'N', 'N', 'TSTRES', 4, 'CHPT', 1, 2, 'ATT', 0, 0, 'O'),
  -- CHPT NON publiée du même groupe : ne doit jamais sortir
  ('RNP', '2999', 'NAT', 'Championnat Masqué', NULL, 'Masquée', NULL, '', '', '',
   'O', 'N', 'N', 'TSTRES', 5, 'CHPT', 1, 2, 'ON', 0, 0, 'N');

INSERT INTO `kp_journee`
  (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Libelle`, `Lieu`, `Departement`,
   `Organisateur`, `Responsable_insc`, `Responsable_R1`, `Delegue`, `ChefArbitre`,
   `Etat`, `Type`, `Phase`, `Niveau`, `Etape`, `Nbequipes`, `Publication`) VALUES
  -- RCH : 2 journées publiées, 1 non publiée, 1 « Pause »
  (9201, 'RCH', '2999', '2999-03-01', '2999-03-02', 'RCH J1', 'J1', 'Lacville', '33',
   'Club Organisateur', 'RESP Insc', 'RESP Rone', 'DELEGUE Del', 'CHEF Arb', 'O', 'C', 'Journée 1', 1, 1, 4, 'O'),
  (9202, 'RCH', '2999', '2999-04-01', '2999-04-02', 'RCH J2', 'J2', 'Rivecity', '64',
   NULL, NULL, NULL, NULL, NULL, 'O', 'C', 'Journée 2', 1, 1, 4, 'O'),
  (9203, 'RCH', '2999', '2999-05-01', '2999-05-02', 'RCH J3', 'J3', 'Cachéville', '33',
   NULL, NULL, NULL, NULL, NULL, 'O', 'C', 'Journée 3', 1, 1, 4, 'N'),
  (9204, 'RCH', '2999', '2999-04-01', '2999-04-01', 'RCH Pause', 'P', 'Rivecity', '64',
   NULL, NULL, NULL, NULL, NULL, 'O', 'C', 'Pause', 1, 1, 0, 'O'),
  -- RCP : poule A classée (cej), poule B SANS classement (équipes déduites des matchs), finale à élimination
  (9211, 'RCP', '2999', '2999-04-01', '2999-04-01', 'RCP Poule A', 'Poule A', 'Rivecity', '64',
   NULL, NULL, NULL, NULL, NULL, 'O', 'C', 'Poule A', 1, 1, 2, 'O'),
  (9213, 'RCP', '2999', '2999-04-01', '2999-04-01', 'RCP Poule B', 'Poule B', 'Rivecity', '64',
   NULL, NULL, NULL, NULL, NULL, 'O', 'C', 'Poule B', 1, 1, 2, 'O'),
  (9212, 'RCP', '2999', '2999-04-02', '2999-04-02', 'RCP Finale', 'Finale', 'Rivecity', '64',
   NULL, NULL, NULL, NULL, NULL, 'O', 'E', 'Finale', 2, 2, 2, 'O'),
  -- RAT et RNP : une journée chacune (filtres statut / publication)
  (9221, 'RAT', '2999', '2999-06-01', '2999-06-01', 'RAT J1', 'J1', 'Lacville', '33',
   NULL, NULL, NULL, NULL, NULL, 'O', 'C', 'Journée 1', 1, 1, 2, 'O'),
  (9231, 'RNP', '2999', '2999-06-01', '2999-06-01', 'RNP J1', 'J1', 'Lacville', '33',
   NULL, NULL, NULL, NULL, NULL, 'O', 'C', 'Journée 1', 1, 1, 2, 'O');

-- Événement 77 (publié, Id < 3000 = tournoi kp_evenement) : J2 (+ Pause) de RCH et toutes les journées de RCP,
-- toutes du groupe TSTRES → événement « d'un seul groupe » (PAGE_EVENT_GROUP.md § 2.0).
-- Événement 78 (NON publié) : J1 de RCH.
-- Événement 79 (publié) : J1 de RAT (TSTRES) et J1 de RDV (TSTDIV) → groupes différents.
INSERT INTO `kp_evenement` (`Id`, `Libelle`, `Lieu`, `Date_debut`, `Date_fin`, `Publication`, `logo`, `app`) VALUES
  (77, 'Tournoi Résultats', 'Rivecity', '2999-04-01', '2999-04-02', 'O', 'logo/resultats.png', 'O'),
  (78, 'Tournoi Résultats Masqué', 'Lacville', '2999-03-01', '2999-03-02', 'N', NULL, 'O'),
  (79, 'Finales Multi-groupes', 'Rivecity', '2999-06-01', '2999-07-10', 'O', NULL, 'O');
INSERT INTO `kp_evenement_journee` (`Id_evenement`, `Id_journee`) VALUES
  (77, 9202), (77, 9204), (77, 9211), (77, 9212), (77, 9213),
  (78, 9201),
  (79, 9221), (79, 9261);

INSERT INTO `kp_competition_equipe`
  (`Id`, `Code_compet`, `Code_saison`, `Libelle`, `Code_club`, `logo`, `Numero`, `Poule`, `Tirage`,
   `Pts_publi`, `Clt_publi`, `J_publi`, `G_publi`, `N_publi`, `P_publi`, `F_publi`, `Plus_publi`, `Moins_publi`, `Diff_publi`,
   `CltNiveau_publi`) VALUES
  -- RCH : rangs 1 à 4 publiés ; 9304 logo NULL → logo par défaut KIP/logo/empty-logo.png
  (9301, 'RCH', '2999', 'Equipe Alpha', 'C001', 'KIP/logo/alpha.png', 101, '', 0, 700, 1, 3, 2, 1, 0, 0, 9, 4, 5, 0),
  (9302, 'RCH', '2999', 'Equipe Bravo', 'C002', 'KIP/logo/bravo.png', 102, '', 0, 500, 2, 3, 1, 1, 1, 0, 6, 6, 0, 0),
  (9303, 'RCH', '2999', 'Equipe Charlie', 'C003', 'KIP/logo/charlie.png', 103, '', 0, 400, 3, 2, 1, 0, 1, 0, 4, 4, 0, 0),
  (9304, 'RCH', '2999', 'Equipe Delta', 'C004', NULL, 104, '', 0, 100, 4, 2, 0, 0, 2, 0, 1, 6, -5, 0),
  -- RCP : classement niveau 1 à 4 (médailles 1, 2, 3)
  (9311, 'RCP', '2999', 'Equipe Echo', 'C005', NULL, 111, 'A', 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1),
  (9312, 'RCP', '2999', 'Equipe Foxtrot', 'C006', NULL, 112, 'A', 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 3),
  (9313, 'RCP', '2999', 'Equipe Golf', 'C007', NULL, 113, 'B', 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2),
  (9314, 'RCP', '2999', 'Equipe Hotel', 'C008', NULL, 114, 'B', 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 4),
  -- RMU : 3 équipes classées
  (9321, 'RMU', '2999', 'Equipe India', 'C009', NULL, 121, '', 0, 3000, 1, 2, 0, 0, 0, 0, 0, 0, 0, 0),
  (9322, 'RMU', '2999', 'Equipe Juliet', 'C010', NULL, 122, '', 0, 2000, 2, 2, 0, 0, 0, 0, 0, 0, 0, 0),
  (9323, 'RMU', '2999', 'Equipe Kilo', 'C011', NULL, 123, '', 0, 1000, 3, 2, 0, 0, 0, 0, 0, 0, 0, 0),
  -- RAT : équipe non classée (rang 0)
  (9331, 'RAT', '2999', 'Equipe Lima', 'C012', NULL, 131, '', 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0);

INSERT INTO `kp_competition_equipe_journee`
  (`Id`, `Id_journee`, `Pts_publi`, `Clt_publi`, `J_publi`, `G_publi`, `N_publi`, `P_publi`, `F_publi`,
   `Plus_publi`, `Moins_publi`, `Diff_publi`, `PtsNiveau_publi`, `CltNiveau_publi`) VALUES
  (9301, 9201, 400, 1, 1, 1, 0, 0, 0, 3, 1, 2, 0, 0),
  -- rangs tous distincts : un ex aequo sur toutes les clés de tri rendrait l'ordre dépendant du moteur SQL
  (9302, 9201, 100, 4, 1, 0, 0, 1, 0, 1, 3, -2, 0, 0),
  (9303, 9201, 200, 2, 1, 0, 1, 0, 0, 2, 2, 0, 0, 0),
  (9304, 9201, 200, 3, 1, 0, 1, 0, 0, 2, 2, 0, 0, 0),
  (9311, 9211, 400, 1, 1, 1, 0, 0, 0, 4, 2, 2, 0, 0),
  (9312, 9211, 100, 2, 1, 0, 0, 1, 0, 2, 4, -2, 0, 0);

INSERT INTO `kp_match`
  (`Id`, `Id_journee`, `Libelle`, `Statut`, `Date_match`, `Heure_match`, `Terrain`, `Numero_ordre`, `Periode`,
   `Id_equipeA`, `Id_equipeB`, `ScoreA`, `ScoreB`, `CoeffA`, `CoeffB`,
   `Arbitre_principal`, `Arbitre_secondaire`, `Matric_arbitre_principal`, `Matric_arbitre_secondaire`,
   `Timeshoot`, `Publication`, `Validation`) VALUES
  -- RCH J1 : deux matchs terminés et validés (buteurs), un match NON publié
  (9401, 9201, 'M1', 'END', '2999-03-01', '10:00', '1', 1, 'M2', 9301, 9302, '3', '1', 1, 1,
   'ARBITRE Un (C001)', 'ARBITRE Deux (C002)', 9901, 9902, 'CHRONO Un', 'O', 'O'),
  (9402, 9201, 'M2', 'END', '2999-03-01', '10:00', '2', 2, 'M2', 9303, 9304, '2', '2', 1, 1,
   'ARBITRE Deux (C002)', NULL, 9902, NULL, NULL, 'O', 'O'),
  (9403, 9201, 'M3', 'END', '2999-03-01', '11:00', '1', 3, 'M2', 9301, 9303, '5', '0', 1, 1,
   NULL, NULL, NULL, NULL, NULL, 'N', 'O'),
  -- RCH J2 (dans l'événement 77) : un match en cours non validé, un match à venir (coefficient ≠ 1)
  (9404, 9202, 'M4', 'ON', '2999-04-01', '09:00', '1', 4, 'M1', 9301, 9304, '1', '0', 1, 1,
   NULL, NULL, NULL, NULL, NULL, 'O', ''),
  (9405, 9202, 'M5', 'ATT', '2999-04-01', '09:40', '2', 5, NULL, 9302, 9303, NULL, NULL, 2, 1,
   NULL, NULL, NULL, NULL, NULL, 'O', ''),
  -- RCP poule A, poule B (sans classement), finale ; 9414 : équipes non attribuées, libellé à placeholders
  (9411, 9211, 'A1', 'END', '2999-04-01', '14:00', '1', 11, 'M2', 9311, 9312, '4', '2', 1, 1,
   NULL, NULL, NULL, NULL, NULL, 'O', 'O'),
  (9413, 9213, 'B1', 'END', '2999-04-01', '14:00', '2', 12, 'M2', 9313, 9314, '3', '1', 1, 1,
   NULL, NULL, NULL, NULL, NULL, 'O', 'O'),
  (9412, 9212, 'F1', 'END', '2999-04-02', '10:00', '1', 13, 'M2', 9311, 9313, '2', '1', 1, 1,
   NULL, NULL, NULL, NULL, NULL, 'O', 'O'),
  (9414, 9212, '[V11-P12]', 'ATT', '2999-04-02', '11:00', '1', 14, NULL, NULL, NULL, NULL, NULL, 1, 1,
   NULL, NULL, NULL, NULL, NULL, 'O', ''),
  -- RAT et RNP : un match publié chacun
  (9421, 9221, 'X1', 'ATT', '2999-06-01', '10:00', '1', 21, NULL, 9331, NULL, NULL, NULL, 1, 1,
   NULL, NULL, NULL, NULL, NULL, 'O', ''),
  (9431, 9231, 'Y1', 'ATT', '2999-06-01', '10:00', '1', 31, NULL, NULL, NULL, NULL, NULL, 1, 1,
   NULL, NULL, NULL, NULL, NULL, 'O', '');

-- Arbitres : identité seule (les numéros 99xx sont fictifs)
INSERT INTO `kp_licence` (`Matric`, `Nom`, `Prenom`) VALUES
  (9901, 'ARBITRE', 'Un'),
  (9902, 'ARBITRE', 'Deux');

-- Joueurs (buteurs) : 9501 et 9504 à égalité (2 buts) → rang partagé
INSERT INTO `kp_competition_equipe_joueur` (`Id_equipe`, `Matric`, `Nom`, `Prenom`, `Sexe`, `Categ`, `Numero`, `Capitaine`) VALUES
  (9301, 9501, 'ALPHA', 'Ann', 'F', 'SEN', 7, 'C'),
  (9301, 9502, 'ALPHA', 'Bob', 'M', 'SEN', 8, '-'),
  (9302, 9503, 'BRAVO', 'Cid', 'M', 'SEN', 4, '-'),
  (9303, 9504, 'CHARLIE', 'Dan', 'M', 'SEN', 10, '-'),
  -- composition (phase 3) : entraîneur « E » (après les joueurs) et joueur « X » (exclu)
  (9301, 9505, 'ALPHA', 'Coach', 'M', 'SEN', NULL, 'E'),
  (9301, 9506, 'ALPHA', 'Inactif', 'F', 'SEN', 9, 'X');

INSERT INTO `kp_match_detail` (`Id`, `Id_match`, `Periode`, `Id_evt_match`, `Competiteur`, `Numero`, `Equipe_A_B`) VALUES
  ('fixture-goal-01', 9401, 'M1', 'B', 9501, '7', 'A'),
  ('fixture-goal-02', 9401, 'M2', 'B', 9501, '7', 'A'),
  ('fixture-goal-03', 9401, 'M2', 'B', 9503, '4', 'B'),
  ('fixture-goal-04', 9402, 'M1', 'B', 9504, '10', 'A'),
  ('fixture-goal-05', 9402, 'M2', 'B', 9504, '10', 'A'),
  -- carton vert : ne compte pas comme but
  ('fixture-card-01', 9401, 'M1', 'V', 9502, '8', 'A'),
  -- but dans un match NON VALIDÉ (9404) puis dans un match NON PUBLIÉ (9403) : exclus des buteurs
  ('fixture-goal-06', 9404, 'M1', 'B', 9502, '8', 'A'),
  ('fixture-goal-07', 9403, 'M1', 'B', 9502, '8', 'A');


-- ================================================================ SITE PUBLIC, PHASE 3 (transverse)
-- Consommé par tests/Integration/PublicSiteEndpointsTest.php (DOC/specs/public/API_PUBLIC_TRANSVERSE.md).
-- Équipes (kp_equipe) = numéros 1xx des équipes engagées ci-dessus ; clubs C0xx ; comités CDT/CRT.

INSERT INTO `kp_cr` (`Code`, `Libelle`) VALUES
  ('CRT', 'Comité Régional Test');
INSERT INTO `kp_cd` (`Code`, `Libelle`, `Code_comite_reg`) VALUES
  ('CDT33', 'Comité Départemental Test 33', 'CRT'),
  ('CDT64', 'Comité Départemental Test 64', 'CRT');

INSERT INTO `kp_club` (`Code`, `Libelle`, `Code_comite_dep`, `Coord`, `Postal`, `www`, `email`) VALUES
  -- position valide, coordonnées de la structure ; deux équipes (101, 105)
  ('C001', 'Club Alpha Lacville', 'CDT33', '44.84, -0.58', '1 quai du Lac 99001 Lacville', 'https://alpha.example.test', 'contact@alpha.example.test'),
  -- sans position
  ('C002', 'Club Bravo', 'CDT64', NULL, '', '', ''),
  -- nom avec tiret : trouvé par « saint malo » (motif à tirets, comme searchClubs.php)
  ('C003', 'Club Charlie Saint-Malo', 'CDT33', '', NULL, NULL, NULL),
  -- position illisible → null
  ('C004', 'Club Delta', 'CDT64', 'pas une position', NULL, NULL, NULL),
  ('C005', 'Club Echo', 'CDT33', NULL, NULL, NULL, NULL),
  ('C006', 'Club Foxtrot', 'CDT33', NULL, NULL, NULL, NULL),
  ('C007', 'Club Golf', 'CDT33', NULL, NULL, NULL, NULL),
  ('C008', 'Club Hotel', 'CDT33', NULL, NULL, NULL, NULL),
  ('C009', 'Club India', 'CDT64', NULL, NULL, NULL, NULL),
  ('C010', 'Club Juliet', 'CDT64', NULL, NULL, NULL, NULL),
  ('C011', 'Club Kilo', 'CDT64', NULL, NULL, NULL, NULL),
  ('C012', 'Club Lima', 'CDT64', NULL, NULL, NULL, NULL),
  -- club SANS équipe (structure hors kayak-polo) : jamais publié (liste, fiche, recherche)
  ('C099', 'Club Sans Equipe', 'CDT33', '45.00, 0.00', NULL, 'https://sans.example.test', 'sans@example.test');

INSERT INTO `kp_equipe` (`Numero`, `Libelle`, `Code_club`) VALUES
  (101, 'Equipe Alpha', 'C001'), (102, 'Equipe Bravo', 'C002'), (103, 'Equipe Charlie', 'C003'),
  (104, 'Equipe Delta', 'C004'), (105, 'Alpha Deux', 'C001'),
  (111, 'Equipe Echo', 'C005'), (112, 'Equipe Foxtrot', 'C006'), (113, 'Equipe Golf', 'C007'),
  (114, 'Equipe Hotel', 'C008'), (121, 'Equipe India', 'C009'), (122, 'Equipe Juliet', 'C010'),
  (123, 'Equipe Kilo', 'C011'), (131, 'Equipe Lima', 'C012');

-- Saison 2998 du groupe TSTRES : palmarès sur plusieurs saisons et palmarès d'équipe.
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Code_niveau`, `Libelle`, `Soustitre`, `Soustitre2`, `Web`, `BandeauLink`, `LogoLink`, `SponsorLink`,
   `Titre_actif`, `Bandeau_actif`, `Logo_actif`, `Code_ref`, `GroupOrder`, `Code_typeclt`, `Code_tour`, `Nb_equipes`,
   `Statut`, `Qualifies`, `Elimines`, `Publication`) VALUES
  -- CP terminée du tour final : dans l'historique, médailles
  ('RCP', '2998', 'NAT', 'Coupe Résultats', 'Phase finale', 'Finale', NULL, '', '', '',
   'O', 'N', 'N', 'TSTRES', 2, 'CP', 10, 3, 'END', 0, 0, 'O'),
  -- terminée mais PAS du tour final : absente de l'historique, présente au palmarès d'équipe sans médaille
  ('RQL', '2998', 'NAT', 'Qualification Résultats', NULL, 'Qualif', NULL, '', '', '',
   'O', 'N', 'N', 'TSTRES', 1, 'CHPT', 1, 2, 'END', 0, 0, 'O');

INSERT INTO `kp_journee`
  (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Libelle`, `Lieu`, `Departement`,
   `Etat`, `Type`, `Phase`, `Niveau`, `Etape`, `Nbequipes`, `Publication`) VALUES
  (9241, 'RCP', '2998', '2998-05-10', '2998-05-11', 'RCP 2998', 'Finale', 'Lacville', '33', 'O', 'E', 'Finale', 1, 1, 3, 'O');

INSERT INTO `kp_competition_equipe`
  (`Id`, `Code_compet`, `Code_saison`, `Libelle`, `Code_club`, `logo`, `Numero`, `Poule`, `Tirage`,
   `Pts_publi`, `Clt_publi`, `J_publi`, `G_publi`, `N_publi`, `P_publi`, `F_publi`, `Plus_publi`, `Moins_publi`, `Diff_publi`,
   `CltNiveau_publi`) VALUES
  -- RCP 2998 : classement de niveau 1, 2, 3 (CP → CltNiveau_publi)
  (9341, 'RCP', '2998', 'Equipe Alpha', 'C001', NULL, 101, '', 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1),
  (9342, 'RCP', '2998', 'Equipe Bravo', 'C002', NULL, 102, '', 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2),
  (9343, 'RCP', '2998', 'Equipe Charlie', 'C003', NULL, 103, '', 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 3),
  -- RQL 2998 (CHPT) : Equipe Alpha 2e (Clt_publi)
  (9351, 'RQL', '2998', 'Equipe Alpha', 'C001', NULL, 101, '', 0, 300, 2, 2, 1, 0, 1, 0, 3, 3, 0, 0),
  (9352, 'RQL', '2998', 'Equipe Delta', 'C004', NULL, 104, '', 0, 600, 1, 2, 2, 0, 0, 0, 5, 1, 4, 0);

-- Groupe « Divers » (section 100, hors sections publiques de /groups/{season}) : visible dans le calendrier.
INSERT INTO `kp_groupe` (`section`, `ordre`, `Code_niveau`, `Groupe`, `Libelle`, `Libelle_en`) VALUES
  (100, 1, 'NAT', 'TSTDIV', 'Groupe Divers', 'Misc group');
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Code_niveau`, `Libelle`, `Soustitre`, `Soustitre2`, `Web`, `BandeauLink`, `LogoLink`, `SponsorLink`,
   `Titre_actif`, `Bandeau_actif`, `Logo_actif`, `Code_ref`, `GroupOrder`, `Code_typeclt`, `Code_tour`, `Nb_equipes`,
   `Statut`, `Qualifies`, `Elimines`, `Publication`) VALUES
  ('RDV', '2999', 'NAT', 'Rencontre Divers', NULL, NULL, NULL, '', '', '',
   'O', 'N', 'N', 'TSTDIV', 1, 'CHPT', 1, 2, 'ATT', 0, 0, 'O');
INSERT INTO `kp_journee`
  (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Libelle`, `Lieu`, `Departement`, `Etat`, `Type`, `Phase`, `Niveau`, `Etape`, `Nbequipes`, `Publication`) VALUES
  (9261, 'RDV', '2999', '2999-07-10', '2999-07-11', 'Rencontre amicale', 'RDV J1', 'Lacville', NULL, 'O', 'C', 'Journée 1', 1, 1, 2, 'O');

-- Rendez-vous hors événement (GET /fixtures, PAGE_HOME.md HOME-09) : deux compétitions du groupe TSTDIV jouées aux
-- mêmes dates et lieu, rattachées à aucun événement → UN seul rendez-vous « groupe », logo de RDX (seul logo actif).
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Code_niveau`, `Libelle`, `Soustitre`, `Soustitre2`, `Web`, `BandeauLink`, `LogoLink`, `SponsorLink`,
   `Titre_actif`, `Bandeau_actif`, `Logo_actif`, `Code_ref`, `GroupOrder`, `Code_typeclt`, `Code_tour`, `Nb_equipes`,
   `Statut`, `Qualifies`, `Elimines`, `Publication`) VALUES
  ('RDX', '2999', 'NAT', 'Rencontre Libre', NULL, NULL, NULL, '', 'logo-rdx.png', '',
   'O', 'N', 'O', 'TSTDIV', 2, 'CHPT', 1, 2, 'ATT', 0, 0, 'O');
INSERT INTO `kp_journee`
  (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Libelle`, `Lieu`, `Departement`, `Etat`, `Type`, `Phase`, `Niveau`, `Etape`, `Nbequipes`, `Publication`) VALUES
  (9262, 'RDV', '2999', '2999-08-01', '2999-08-01', 'Rencontre estivale', 'RDV J2', 'Lacville', '33', 'O', 'C', 'Journée 2', 1, 1, 2, 'O'),
  (9263, 'RDX', '2999', '2999-08-01', '2999-08-01', 'Rencontre libre', 'RDX J1', 'Lacville', '33', 'O', 'C', 'Journée 1', 1, 1, 2, 'O');

-- ---------------------------------------------------------------------------------------------------------------
-- Site public, phase 4 (FEATURE_CMS.md, FEATURE_FORMS.md). Les catégories et les blocs d'accueil sont créés par la
-- migration. Mots de passe : aucun (les tests signent un JWT directement).
DELETE FROM `kp_user`;
DELETE FROM `kp_user_capability`;
DELETE FROM `kp_cms_media`;
DELETE FROM `kp_cms_article`;
DELETE FROM `kp_cms_article_category`;
DELETE FROM `kp_cms_article_link`;
DELETE FROM `kp_cms_page`;
DELETE FROM `kp_cms_menu_item`;
DELETE FROM `kp_cms_redirect`;
DELETE FROM `kp_form`;
DELETE FROM `kp_form_field`;
DELETE FROM `kp_form_entry`;
DELETE FROM `kp_mail_log`;
DELETE FROM `kp_journal`;
INSERT INTO `kp_user` (`Code`, `Pwd`, `Identite`, `Mail`, `Tel`, `Fonction`, `Niveau`, `Filtre_competition`, `Filtre_saison`, `Filtre_competition_sql`, `Filtre_journee`) VALUES
  ('TADMIN', '', 'Admin Test', 'admin@example.test', '', '', 2, '', '', '', ''),   -- profil 2 : tous droits éditoriaux
  ('TEDIT', '', 'Rédacteur Test', 'edit@example.test', '', '', 8, '', '', '', ''),  -- profil 8 + capacité editor
  ('TVIEW', '', 'Lecteur Test', 'view@example.test', '', '', 8, '', '', '', '');   -- profil 8 sans capacité : 403
INSERT INTO `kp_user_capability` (`user_code`, `capability`) VALUES ('TEDIT', 'editor');

-- Entrées de journal utilisées par AdminJournalTest : la 1re pointe sur TADMIN (existe) et la 2e sur
-- TGHOST (compte supprimé) pour valider le LEFT JOIN et le flag isDeleted (AUTH-HARDENING fix journal) ;
-- les suivantes alimentent le filtre par catégorie.
INSERT INTO `kp_journal` (`Dates`, `Users`, `Actions`, `Journal`) VALUES
  ('2026-10-01 10:00:00', 'TADMIN', 'Connexion Admin', 'Admin Test'),
  ('2026-10-02 10:00:00', 'TGHOST', 'Connexion Admin', 'Compte supprimé en 2026 — Dupont Jean'),
  -- Catégories (PAGE_GESTION_JOURNAL.md § 5.2) : une action de scoring et une de PDF pour le filtre categories.
  ('2026-10-03 10:00:00', 'TADMIN', 'Scoring score', 'Fixture catégorie scoring'),
  ('2026-10-04 10:00:00', 'TADMIN', 'PDF presence', 'Fixture catégorie pdf');

INSERT INTO `kp_cms_media` (`id`, `path`, `mime`, `width`, `height`, `size`, `alt_fr`, `alt_en`, `credit`, `created_at`, `updated_at`) VALUES
  (9501, '2999/01/finale.jpg', 'image/jpeg', 1600, 900, 120000, 'La finale', 'The final', 'CNA', '2020-01-01 10:00:00', '2020-01-01 10:00:00'),
  (9502, '2999/01/reglement.pdf', 'application/pdf', NULL, NULL, 250000, '', '', '', '2020-01-01 10:00:00', '2020-01-01 10:00:00');

INSERT INTO `kp_cms_article` (`id`, `slug`, `title_fr`, `title_en`, `lead_fr`, `lead_en`, `body_fr`, `body_en`, `cover_media_id`, `status`, `published_at`, `signature`, `author_code`, `seo_description_fr`, `created_at`, `updated_at`) VALUES
  -- publié, anglais renseigné, lié à une compétition, un événement et un club ; 2 catégories
  (9601, 'finale-resultats', 'Finale des résultats', 'Results final', 'Le chapô.', 'The lead.', '<p>Corps <strong>gras</strong>.</p>', '<p>Body.</p>', 9501, 'published', '2020-06-01 12:00:00', 'La CNA Kayak-Polo', 'TEDIT', 'Description SEO', '2020-05-30 10:00:00', '2020-06-01 12:00:00'),
  -- publié, sans anglais (repli FR), plus ancien, catégorie 4
  (9602, 'nouveau-reglement', 'Nouveau règlement', '', 'Règlement 2999.', '', '<p>Texte.</p>', '', NULL, 'published', '2020-03-01 12:00:00', 'Commission sportive', 'TADMIN', '', '2020-03-01 10:00:00', '2020-03-01 12:00:00'),
  -- brouillon : jamais public
  (9603, 'brouillon', 'Brouillon', '', '', '', '<p>…</p>', '', NULL, 'draft', NULL, '', 'TEDIT', '', '2020-01-01 10:00:00', '2020-01-01 10:00:00'),
  -- programmé dans le futur : pas encore public
  (9604, 'programme', 'Programmé', '', '', '', '<p>…</p>', '', NULL, 'published', '9999-01-01 00:00:00', '', 'TEDIT', '', '2020-01-01 10:00:00', '2020-01-01 10:00:00'),
  -- archivé : plus public
  (9605, 'archive', 'Archivé', '', '', '', '<p>…</p>', '', NULL, 'archived', '2019-01-01 00:00:00', '', 'TEDIT', '', '2019-01-01 10:00:00', '2019-01-01 10:00:00');
INSERT INTO `kp_cms_article_category` (`article_id`, `category_id`) VALUES (9601, 1), (9601, 2), (9602, 4), (9603, 2);
INSERT INTO `kp_cms_article_link` (`article_id`, `kind`, `ref`) VALUES
  (9601, 'competition', '2999/RCH'), (9601, 'event', '77'), (9601, 'club', 'C001'), (9603, 'competition', '2999/RCH');

INSERT INTO `kp_cms_page` (`id`, `slug`, `parent_id`, `title_fr`, `title_en`, `body_fr`, `body_en`, `status`, `created_at`, `updated_at`) VALUES
  (9701, 'le-kayak-polo', NULL, 'Le kayak-polo', 'Canoe polo', '<h2>Histoire</h2><p>a</p><h2>Règles</h2><p>b</p><h2>Pratiquer</h2><p>c</p>', '<p>EN</p>', 'published', '2020-01-01 10:00:00', '2020-01-01 10:00:00'),
  (9702, 'arbitrage', 9701, 'Arbitrage', '', '<p>Arbitrer.</p><img src="/media/content/2999/01/finale.jpg" alt="ancien">', '', 'published', '2020-01-01 10:00:00', '2020-01-01 10:00:00'),
  (9703, 'page-brouillon', NULL, 'Page brouillon', '', '<p>…</p>', '', 'draft', '2020-01-01 10:00:00', '2020-01-01 10:00:00');
INSERT INTO `kp_cms_menu_item` (`id`, `parent_id`, `position`, `label_fr`, `label_en`, `target_kind`, `target_ref`) VALUES
  (9801, NULL, 1, 'Le kayak-polo', 'Canoe polo', 'page', '9701'),
  (9802, NULL, 2, 'Arbitrage', '', 'page', '9702'),
  (9803, NULL, 3, 'Page brouillon', '', 'page', '9703'),   -- cible non publiée : masquée
  (9804, NULL, 4, 'FFCK', 'FFCK', 'url', 'https://www.ffck.org');
UPDATE `kp_cms_home_block` SET `config` = '{"articles":[9601]}' WHERE `kind` = 'featured';
INSERT INTO `kp_cms_redirect` (`from_path`, `to_path`, `code`) VALUES ('/2020/06/finale/', '/news/finale-resultats', 301);

-- Formulaires : ouvert (capacité 2, liste d'attente), confirmation manuelle, clos, brouillon.
INSERT INTO `kp_form` (`id`, `slug`, `title_fr`, `title_en`, `intro_fr`, `intro_en`, `status`, `opens_at`, `closes_at`, `capacity`, `waiting_list`, `confirmation_mode`, `payment_url`, `notify_emails`, `confirmation_text_fr`, `confirmation_text_en`, `public_list`, `public_columns`, `purpose_fr`, `purpose_en`, `retention_days`, `event_id`, `created_at`, `updated_at`) VALUES
  (9901, 'tournoi-test', 'Tournoi test', 'Test tournament', '<p>Inscrivez votre équipe.</p>', '', 'published', '2020-01-01 00:00:00', '9999-01-01 00:00:00', 2, 1, 'auto', '', 'orga@example.test', 'Merci !', '', 1, '["club","team"]', 'Organisation du tournoi.', '', 90, 77, '2020-01-01 00:00:00', '2020-01-01 00:00:00'),
  (9902, 'stage-paiement', 'Stage (paiement)', '', '', '', 'published', '2020-01-01 00:00:00', '9999-01-01 00:00:00', NULL, 1, 'manual', 'https://www.helloasso.com/test', '', '', '', 1, '["team"]', '', '', 90, NULL, '2020-01-01 00:00:00', '2020-01-01 00:00:00'),
  (9903, 'clos', 'Formulaire clos', '', '', '', 'published', '2020-01-01 00:00:00', '2020-02-01 00:00:00', NULL, 0, 'auto', '', '', '', '', 0, '[]', '', '', 30, NULL, '2020-01-01 00:00:00', '2020-01-01 00:00:00'),
  (9904, 'brouillon-form', 'Brouillon', '', '', '', 'draft', NULL, NULL, NULL, 0, 'auto', '', '', '', '', 0, '[]', '', '', 90, NULL, '2020-01-01 00:00:00', '2020-01-01 00:00:00');
INSERT INTO `kp_form_field` (`form_id`, `field_key`, `type`, `label_fr`, `label_en`, `required`, `options`, `min_value`, `max_value`, `position`) VALUES
  (9901, 'email', 'email', 'E-mail', 'E-mail', 1, '[]', NULL, NULL, 1),
  (9901, 'phone', 'phone', 'Téléphone', 'Phone', 0, '[]', NULL, NULL, 2),
  (9901, 'club', 'club', 'Club', 'Club', 1, '[]', NULL, NULL, 3),
  (9901, 'team', 'text', 'Équipe', 'Team', 1, '[]', NULL, NULL, 4),
  (9901, 'players', 'number', 'Joueurs', 'Players', 1, '[]', 5, 10, 5),
  (9901, 'category', 'select', 'Catégorie', 'Category', 1, '[{"value":"U18","label_fr":"U18","label_en":"U18"},{"value":"SEN","label_fr":"Senior","label_en":"Senior"}]', NULL, NULL, 6),
  (9901, 'competition', 'competition', 'Compétition visée', 'Competition', 0, '[]', NULL, NULL, 7),
  (9902, 'email', 'email', 'E-mail', '', 1, '[]', NULL, NULL, 1),
  (9902, 'team', 'text', 'Équipe', '', 1, '[]', NULL, NULL, 2),
  (9903, 'email', 'email', 'E-mail', '', 1, '[]', NULL, NULL, 1);
INSERT INTO `kp_form_entry` (`id`, `form_id`, `status`, `reason`, `answers`, `email`, `created_at`, `updated_at`) VALUES
  (9951, 9901, 'confirmed', NULL, '{"email":"a@example.test","phone":"0600000000","club":"C001","team":"Alpha","players":6,"category":"SEN"}', 'a@example.test', '2020-01-02 00:00:00', '2020-01-02 00:00:00'),
  (9952, 9901, 'cancelled', NULL, '{"email":"c@example.test","club":"C002","team":"Annulée","players":6,"category":"SEN"}', 'c@example.test', '2020-01-03 00:00:00', '2020-01-03 00:00:00'),
  (9953, 9902, 'waiting', 'manual', '{"email":"b@example.test","team":"Bravo"}', 'b@example.test', '2020-01-04 00:00:00', '2020-01-04 00:00:00'),
  -- formulaire clos depuis 2020 (rétention 30 jours) : purgeable
  (9954, 9903, 'confirmed', NULL, '{"email":"old@example.test"}', 'old@example.test', '2020-01-05 00:00:00', '2020-01-05 00:00:00');

-- Reprise WordPress (CMS-09) : articles 101 (repris, image, liens), 102 (non repris → /news), 103 (brouillon WP),
-- pièce jointe 201, pages 301 / 302 (enfant) / 313 (reprise en brouillon), formulaire Ninja Forms 19.
DELETE FROM `wptest_posts`;
DELETE FROM `wptest_postmeta`;
DELETE FROM `wptest_options`;
DELETE FROM `wptest_nf3_forms`;
DELETE FROM `wptest_nf3_fields`;
DELETE FROM `wptest_nf3_field_meta`;
DELETE FROM `wptest_terms`;
DELETE FROM `wptest_term_taxonomy`;
DELETE FROM `wptest_term_relationships`;
-- WordPress installé sous /wordpress (comme kayak-polo.info) : les médias sont sous /wordpress/wp-content/uploads.
INSERT INTO `wptest_options` (`option_name`, `option_value`) VALUES
  ('permalink_structure', '/%year%/%monthnum%/%postname%/'),
  ('siteurl', 'https://www.kayak-polo.info/wordpress');
-- Catégories : 2 et 3 correspondent aux catégories du site, 1 (« Non classé ») est ignorée, 4 n'a pas d'équivalent.
INSERT INTO `wptest_terms` (`term_id`, `name`, `slug`) VALUES
  (1, 'Non classé', 'non-classe'), (2, 'Equipes de France', 'equipes-de-france'),
  (3, 'Compétitions Nationales', 'nationales'), (4, 'Divers', 'divers');
INSERT INTO `wptest_term_taxonomy` (`term_taxonomy_id`, `term_id`, `taxonomy`) VALUES
  (11, 1, 'category'), (12, 2, 'category'), (13, 3, 'category'), (14, 4, 'category'), (15, 2, 'post_tag');
INSERT INTO `wptest_term_relationships` (`object_id`, `term_taxonomy_id`) VALUES
  (101, 11), (101, 12), (101, 13), (101, 14), (101, 15);
INSERT INTO `wptest_posts` (`ID`, `post_date`, `post_content`, `post_title`, `post_excerpt`, `post_status`, `post_name`, `post_modified`, `post_parent`, `post_type`) VALUES
  (101, '2024-06-02 10:00:00', '[:fr]Premier paragraphe\n\n<img src="https://www.kayak-polo.info/wordpress/wp-content/uploads/2024/06/photo-300x200.jpg" alt="Podium"> <a href="https://www.kayak-polo.info/?p=102">ancien</a> [ninja_form id=19][:en]First paragraph\n\n<img src="https://www.kayak-polo.info/wordpress/wp-content/uploads/2024/06/photo-300x200.jpg" alt="Podium">[:]', '[:fr]Finale N1[:en]N1 final[:]', '[:fr]Le résumé[:]', 'publish', 'finale-n1', '2024-06-03 08:00:00', 0, 'post'),
  (102, '2024-05-01 10:00:00', 'Ancien', 'Ancien article', '', 'publish', 'ancien', '2024-05-01 10:00:00', 0, 'post'),
  (103, '2024-07-01 10:00:00', 'Brouillon', 'Brouillon WP', '', 'draft', 'brouillon-wp', '2024-07-01 10:00:00', 0, 'post'),
  (201, '2024-06-02 09:00:00', '', 'photo', '', 'inherit', 'photo', '2024-06-02 09:00:00', 101, 'attachment'),
  (301, '2020-01-01 10:00:00', '<h2>Règlement</h2>\nTexte du règlement <a href="/wordpress/wp-content/uploads/2024/06/reglement.pdf">PDF</a>', 'Règlement', '', 'publish', 'reglement', '2023-01-01 10:00:00', 0, 'page'),
  (302, '2020-01-01 10:00:00', 'Les arbitres', 'Arbitres', '', 'publish', 'arbitres', '2023-01-01 10:00:00', 301, 'page'),
  (313, '2015-01-01 10:00:00', 'Vieux texte', 'Historique', '', 'publish', 'historique', '2015-01-01 10:00:00', 0, 'page');
INSERT INTO `wptest_postmeta` (`post_id`, `meta_key`, `meta_value`) VALUES
  (101, '_thumbnail_id', '201'),
  (102, '_thumbnail_id', '201'),
  (101, 'rank_math_description', '[:fr]Description SEO[:]'),
  (101, 'rank_math_title', '%title% %sep% %sitename%'),
  (201, '_wp_attached_file', '2024/06/photo.jpg');
INSERT INTO `wptest_nf3_forms` (`id`, `title`) VALUES (19, 'Inscription tournoi');
INSERT INTO `wptest_nf3_fields` (`id`, `label`, `key`, `type`, `parent_id`, `required`, `order`) VALUES
  (1, 'Nom de l''équipe', 'nom_equipe', 'textbox', 19, b'1', 1),
  (2, 'Email', 'email', 'email', 19, b'1', 2),
  (3, 'Catégorie', 'categorie', 'listselect', 19, b'0', 3),
  (4, 'Envoyer', 'submit', 'submit', 19, b'0', 4);
INSERT INTO `wptest_nf3_field_meta` (`parent_id`, `key`, `value`) VALUES
  (3, 'options', 'a:2:{i:0;a:2:{s:5:"label";s:3:"U18";s:5:"value";s:3:"u18";}i:1;a:2:{s:5:"label";s:6:"Senior";s:5:"value";s:3:"sen";}}');

-- ================================================================ SCORING LIVE (refonte scoring, lot 4)
-- Jetons d'affichage des incrustations. Chaque ligne = un motif de refus (ou
-- d'acceptation) distinct, consommé par ScoringPublicEndpointsTest : un test qui échoue
-- doit se diagnostiquer en lisant le jeton, pas en déroulant une requête.
--
-- On RÉUTILISE les données existantes du site public plutôt que d'en créer :
--   * événement 77, journée 9202, match 9404 (en cours, terrain « 1 ») → portée du jeton ;
--   * événement 78 → sert de « autre événement » pour l'isolation.
-- Aucune ligne scoring_live_state n'est insérée : les tests d'accès doivent échouer AVANT
-- toute lecture de données de match, et /state doit répondre 404 sur un match sans état live.

INSERT INTO `scoring_display_token`
  (`token`, `id_event`, `pitch`, `label`, `expires_at`, `revoked_at`) VALUES
  -- valide, portée événement (tous les terrains)
  ('tsttok-valid-event-77', 77, NULL, 'Test valide evenement', '2999-12-31 23:59:59', NULL),
  -- valide mais restreint au terrain 1 : doit être refusé sur un autre terrain
  ('tsttok-valid-pitch1', 77, '1', 'Test valide terrain 1', '2999-12-31 23:59:59', NULL),
  -- expiré
  ('tsttok-expired', 77, NULL, 'Test expire', '2000-01-01 00:00:00', NULL),
  -- révoqué (expiration lointaine : c'est bien la révocation qui doit trancher)
  ('tsttok-revoked', 77, NULL, 'Test revoque', '2999-12-31 23:59:59', '2999-01-01 00:00:00'),
  -- valide, mais pour un AUTRE événement
  ('tsttok-other-event', 78, NULL, 'Test autre evenement', '2999-12-31 23:59:59', NULL);

-- ---------------------------------------------------------------------------------------------------------------
-- Scrutineering et profil 10 (PAGE_SCRUTINEERING.md, tests/Integration/StaffScrutineeringTest.php). Saison 2997 et
-- événement 80 NON publiés et hors app2 : invisibles du site public.
--   SCA (non verrouillée) : 9381 Alpha (C001), 9382 Bravo (C002), 9383 Germany (GER) ; SCB (verrouillée) : 9384
--   Alpha Deux (C001, même club que 9381), 9385 Germany Women (GER-W, même nation que 9383) ; SCC (hors événement) :
--   9386 Charlie (C001).
-- Groupe national : la feuille de présence y montre pagaies et certificats (PDF_GOTENBERG.md § 7.2).
INSERT INTO `kp_groupe` (`section`, `ordre`, `Code_niveau`, `Groupe`, `Libelle`, `Libelle_en`) VALUES
  (2, 2, 'NAT', 'TSTSCR', 'Groupe Scrutineering', 'Scrutineering group');
INSERT INTO `kp_evenement` (`Id`, `Libelle`, `Lieu`, `Date_debut`, `Date_fin`, `Publication`, `logo`, `app`) VALUES
  (80, 'Tournoi Scrutineering', 'Lacville', '2997-05-01', '2997-05-02', 'N', NULL, 'N');
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Code_niveau`, `Libelle`, `Soustitre`, `Soustitre2`, `Web`, `BandeauLink`, `LogoLink`, `SponsorLink`,
   `Titre_actif`, `Bandeau_actif`, `Logo_actif`, `Code_ref`, `GroupOrder`, `Code_typeclt`, `Code_tour`, `Nb_equipes`,
   `Statut`, `Qualifies`, `Elimines`, `Publication`, `Verrou`) VALUES
  ('SCA', '2997', 'INT', 'Scrutineering Hommes', NULL, 'U21 H', NULL, '', '', '',
   'O', 'N', 'N', 'TSTSCR', 1, 'CHPT', 1, 3, 'ON', 0, 0, 'N', 'N'),
  ('SCB', '2997', 'INT', 'Scrutineering Dames', NULL, 'U21 F', NULL, '', '', '',
   'O', 'N', 'N', 'TSTSCR', 2, 'CHPT', 1, 2, 'ON', 0, 0, 'N', 'O'),
  ('SCC', '2997', 'REG', 'Scrutineering Régional', NULL, 'U18 H', NULL, '', '', '',
   'O', 'N', 'N', 'TSTSCR', 3, 'CHPT', 1, 1, 'ON', 0, 0, 'N', 'N');
INSERT INTO `kp_journee`
  (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Libelle`, `Lieu`, `Departement`, `Etat`, `Type`, `Phase`, `Niveau`, `Etape`, `Nbequipes`, `Publication`) VALUES
  (9271, 'SCA', '2997', '2997-05-01', '2997-05-01', 'Scrutineering', 'SCA J1', 'Lacville', '33', 'O', 'C', 'Journée 1', 1, 1, 3, 'N'),
  (9272, 'SCB', '2997', '2997-05-02', '2997-05-02', 'Scrutineering', 'SCB J1', 'Lacville', '33', 'O', 'C', 'Journée 1', 1, 1, 2, 'N'),
  (9273, 'SCC', '2997', '2997-06-01', '2997-06-01', 'Scrutineering', 'SCC J1', 'Lacville', '33', 'O', 'C', 'Journée 1', 1, 1, 1, 'N');
-- 9273 (SCC) n'est rattachée à aucun événement
INSERT INTO `kp_evenement_journee` (`Id_evenement`, `Id_journee`) VALUES (80, 9271), (80, 9272);
INSERT INTO `kp_competition_equipe` (`Id`, `Code_compet`, `Code_saison`, `Libelle`, `Code_club`, `logo`, `Numero`, `Poule`, `Tirage`) VALUES
  (9381, 'SCA', '2997', 'Scrut Alpha', 'C001', NULL, 101, '', 0),
  (9382, 'SCA', '2997', 'Scrut Bravo', 'C002', NULL, 102, '', 0),
  (9383, 'SCA', '2997', 'Germany Men', 'GER', NULL, 141, '', 0),
  (9384, 'SCB', '2997', 'Scrut Alpha Deux', 'C001', NULL, 101, '', 0),  -- même équipe de club que 9381 (copie)
  (9385, 'SCB', '2997', 'Germany Women', 'GER-W', NULL, 142, '', 0),
  (9386, 'SCC', '2997', 'Scrut Charlie', 'C001', NULL, 103, '', 0);
INSERT INTO `kp_licence` (`Matric`, `Origine`, `Nom`, `Prenom`, `Sexe`, `Numero_club`, `Etat`) VALUES
  (9511, '2997', 'SCRUT', 'Capitaine', 'M', 'C001', 'Actif'), (9512, '2997', 'SCRUT', 'Joueur', 'M', 'C001', 'Actif'),
  (9513, '2997', 'SCRUT', 'Coach', 'M', 'C001', 'Actif'), (9514, '2997', 'SCRUT', 'Arbitre', 'M', 'C001', 'Actif'),
  (9515, '2997', 'SCRUT', 'Dame', 'F', 'C001', 'Actif'), (9516, '2997', 'SCRUT', 'Remplaçant', 'M', 'C002', 'Actif'),
  (9517, '2997', 'SCRUT', 'Régional', 'M', 'C001', 'Actif');
-- 9381 : capitaine et joueur contrôlés, entraîneur (E, sans contrôle) et arbitre (A, masqué)
INSERT INTO `kp_competition_equipe_joueur` (`Id_equipe`, `Matric`, `Nom`, `Prenom`, `Sexe`, `Categ`, `Numero`, `Capitaine`) VALUES
  (9381, 9511, 'SCRUT', 'Capitaine', 'M', 'U21', 1, 'C'),
  (9381, 9512, 'SCRUT', 'Joueur', 'M', 'U21', 2, '-'),
  (9381, 9513, 'SCRUT', 'Coach', 'M', 'SEN', NULL, 'E'),
  (9381, 9514, 'SCRUT', 'Arbitre', 'M', 'SEN', NULL, 'A'),
  (9384, 9515, 'SCRUT', 'Dame', 'F', 'U21', 3, '-'),
  (9386, 9517, 'SCRUT', 'Régional', 'M', 'U18', 4, '-');
-- 9381 : capitaine complet, joueur partiel → équipe « partielle » ; 9382 : ligne remise à 0 → « aucun »
INSERT INTO `kp_scrutineering` (`id_equipe`, `matric`, `kayak_status`, `vest_status`, `helmet_status`, `paddle_count`, `comment`) VALUES
  (9381, 9511, 1, 1, 1, 2, 'RAS'),
  (9381, 9512, 3, NULL, NULL, NULL, NULL),
  (9382, 9599, 0, 0, 0, 0, NULL);
INSERT INTO `kp_user` (`Code`, `Pwd`, `Identite`, `Mail`, `Tel`, `Fonction`, `Niveau`, `Filtre_competition`, `Filtre_saison`, `Filtre_competition_sql`, `Filtre_journee`, `Limitation_equipe_club`, `Id_Evenement`) VALUES
  ('TSCRUT', '', 'Contrôleur Test', 'scrut@example.test', '', '', 10, '|SCA|SCB|SCC|', '|2997|', '', '', 'C002', '|80|'),  -- profil 10 limité à l'événement 80 (pas SCC), club ignoré
  ('TSCRUTA', '', 'Contrôleur SCA', 'scruta@example.test', '', '', 10, '|SCA|SCC|', '|2997|', '', '', NULL, ''),    -- profil 10, SCA + SCC, sans limite d'événement
  ('TDIV', '', 'Division Test', 'div@example.test', '', '', 3, '|SCA|SCB|', '|2997|', '', '', NULL, ''),            -- profil 3 : pas de scrutineering
  ('TCLUB', '', 'Club Test', 'club@example.test', '', '', 7, '|SCA|SCB|', '|2997|', '', '', 'C002', ''),            -- profil 7 limité au club C002
  ('TCLUBA', '', 'Club Alpha Test', 'cluba@example.test', '', '', 7, '|SCA|SCB|', '|2997|', '', '', 'C001', '');    -- profil 7 limité au club C001 (copie de composition, #399)

-- ---------------------------------------------------------------- documents PDF (PDF_GOTENBERG.md)
-- Consommé par tests/Integration/PdfEndpointsTest.php : rôle minimum (§ 7), périmètre du mandat (PDF-AUTH-03).
INSERT INTO `kp_user` (`Code`, `Pwd`, `Identite`, `Mail`, `Tel`, `Fonction`, `Niveau`, `Filtre_competition`, `Filtre_saison`, `Filtre_competition_sql`, `Filtre_journee`, `Limitation_equipe_club`, `Id_Evenement`) VALUES
  ('TSCORE', '', 'Table de marque Test', 'score@example.test', '', '', 9, '', '', '', '', NULL, '');      -- profil 9 : feuille de marque, pas les équipes
-- Mandat de TDIV limité à SCC : avec l'en-tête X-Active-Mandate, SCC est permis et SCA ne l'est plus
INSERT INTO `kp_user_mandat` (`id`, `user_code`, `libelle`, `niveau`, `filtre_saison`, `filtre_competition`, `limitation_equipe_club`, `filtre_journee`, `id_evenement`) VALUES
  (9701, 'TDIV', 'Mandat SCC', 3, '|2997|', '|SCC|', NULL, '', '');

-- ---------------------------------------------------------------- ticket RSF-03 : changer un code compétition
-- Consommé par tests/Integration/AdminChangeCompetitionCodeTest.php : le code TSTRN (saisons 2999 active et
-- 2998 passée) est renommé ; chaque référence au code existe dans les deux saisons pour distinguer les deux modes.
INSERT INTO `kp_user` (`Code`, `Pwd`, `Identite`, `Mail`, `Tel`, `Fonction`, `Niveau`, `Filtre_competition`, `Filtre_saison`, `Filtre_competition_sql`, `Filtre_journee`) VALUES
  ('TSUPER', '', 'Super Admin Test', 'super@example.test', '', '', 1, '', '', '', ''),   -- profil 1 : opérations d'administration
  ('TRSFA', '', 'Filtre complet actif', 'rsfa@example.test', '', '', 4, '|TSTRN|TSTRB|', '|2999|', '\'TSTRN\',\'TSTRB\'', ''),
  ('TRSFP', '', 'Filtre complet passé', 'rsfp@example.test', '', '', 4, '|TSTRN|TSTRB|', '|2998|', '\'TSTRN\',\'TSTRB\'', ''),
  ('TRSFS', '', 'Filtre SQL seul', 'rsfs@example.test', '', '', 4, '', '|2999|', '\'TSTRN\'', '');   -- liste « | » vide
INSERT INTO `kp_groupe` (`section`, `ordre`, `Code_niveau`, `Groupe`, `Libelle`, `Libelle_en`) VALUES
  (3, 1, 'REG', 'TSTRN', 'Groupe régional à renommer', 'Regional group to rename');  -- cible de Code_ref (clé étrangère)
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Libelle`, `BandeauLink`, `LogoLink`, `SponsorLink`, `Bandeau_actif`, `Code_ref`, `Code_typeclt`, `Statut`, `multi_competitions`) VALUES
  ('TSTRN', '2999', 'Régionale à renommer', '', '', '', 'N', 'TSTRN', 'CHPT', 'ATT', NULL),  -- code de référence = son propre code
  ('TSTRN', '2998', 'Régionale à renommer', '', '', '', 'N', 'TSTRN', 'CHPT', 'END', NULL),
  ('TSTRB', '2999', 'Régionale B', '', '', '', 'N', 'TSTRN', 'CHPT', 'ATT', NULL),           -- regroupée sous TSTRN
  ('TSTRB', '2998', 'Régionale B', '', '', '', 'N', 'TSTRN', 'CHPT', 'END', NULL),
  ('TSTMU', '2999', 'Multi régionale', '', '', '', 'N', 'TSTMU', 'MULTI', 'ATT', '["TSTRN","TSTRB"]'),
  ('TSTMU', '2998', 'Multi régionale', '', '', '', 'N', 'TSTMU', 'MULTI', 'END', '["TSTRN","TSTRB"]');
-- RC (vue kp_rc sur kp_designation, ADR-0003)
INSERT INTO `kp_designation` (`id`, `saison`, `role`, `perimetre_type`, `perimetre_id`, `matric`, `club`, `autorite`, `ordre`) VALUES
  (9821, '2999', 'RC', 'COMPETITION', 'TSTRN', 9511, 'C001', 'CNA', 1),
  (9822, '2998', 'RC', 'COMPETITION', 'TSTRN', 9511, 'C001', 'CNA', 1);
INSERT INTO `kp_user_mandat` (`id`, `user_code`, `libelle`, `niveau`, `filtre_saison`, `filtre_competition`, `limitation_equipe_club`, `filtre_journee`, `id_evenement`) VALUES
  (9801, 'TDIV', 'Mandat régional actif', 4, '|2999|', '|TSTRN|TSTRB|', NULL, '', ''),
  (9802, 'TDIV', 'Mandat régional passé', 4, '|2998|', '|TSTRN|TSTRB|', NULL, '', '');
INSERT INTO `kp_form` (`id`, `slug`, `title_fr`, `intro_fr`, `intro_en`, `confirmation_text_fr`, `confirmation_text_en`, `purpose_fr`, `purpose_en`, `competition_season`, `competition_code`, `created_at`, `updated_at`) VALUES
  (9801, 'rsf-actif', 'Inscription régionale active', '', '', '', '', '', '', '2999', 'TSTRN', '2999-01-01 00:00:00', '2999-01-01 00:00:00'),
  (9802, 'rsf-passe', 'Inscription régionale passée', '', '', '', '', '', '', '2998', 'TSTRN', '2998-01-01 00:00:00', '2998-01-01 00:00:00');
-- ---------------------------------------------------------------- fin ticket RSF-03
-- Feuilles de présence, contrôle, pool arbitres (PDF_GOTENBERG.md § 7.2, phase 2) : un joueur né en 2980 (U21 en
-- 2997) dans 9382 (C002, club de TCLUB), un pool d'arbitres permanent (POOL, saison technique 1000).
INSERT INTO `kp_licence` (`Matric`, `Origine`, `Nom`, `Prenom`, `Sexe`, `Numero_club`, `Etat`, `Naissance`) VALUES
  (9518, '2997', 'SCRUT', 'Bravo', 'M', 'C002', 'Actif', '2980-03-15');
INSERT INTO `kp_competition_equipe_joueur` (`Id_equipe`, `Matric`, `Nom`, `Prenom`, `Sexe`, `Categ`, `Numero`, `Capitaine`) VALUES
  (9382, 9518, 'SCRUT', 'Bravo', 'M', 'U21', 7, '-');
INSERT INTO `kp_competition_equipe` (`Id`, `Code_compet`, `Code_saison`, `Libelle`, `Code_club`, `logo`, `Numero`, `Poule`, `Tirage`) VALUES
  (9391, 'POOL', '1000', 'France', 'FRA', NULL, 0, '', 0);
INSERT INTO `kp_competition_equipe_joueur` (`Id_equipe`, `Matric`, `Nom`, `Prenom`, `Sexe`, `Categ`, `Numero`, `Capitaine`) VALUES
  (9391, 9514, 'SCRUT', 'Arbitre', 'M', 'SEN', NULL, 'A');
DELETE FROM `kp_arbitre` WHERE `Matric` BETWEEN 9500 AND 9599;
INSERT INTO `kp_arbitre` (`Matric`, `arbitre`, `niveau`, `saison`, `livret`) VALUES (9514, 'Nat', 'B', '2997', '');
-- Instances (officiels) de la journée 9271 ; mandat 9702 de TDIV limité à la journée 9272 : 9271 lui est refusée.
UPDATE `kp_journee` SET `Responsable_insc` = 'RESPONSABLE Test (9513)', `Responsable_R1` = 'ORGA Test',
  `Delegue` = 'DELEGUE Test (9514)', `ChefArbitre` = 'CHEF Arbitre' WHERE `Id` = 9271;
INSERT INTO `kp_user_mandat` (`id`, `user_code`, `libelle`, `niveau`, `filtre_saison`, `filtre_competition`, `limitation_equipe_club`, `filtre_journee`, `id_evenement`) VALUES
  (9702, 'TDIV', 'Mandat journée SCB', 3, '|2997|', '|SCA|SCB|', NULL, '9272', '');
-- Classement CALCULÉ de RCH (PDF admin « Provisoire », PDF_GOTENBERG.md § 7.4), différent du publié : Delta en tête,
-- Bravo et Charlie à égalité de points (justification du départage).
UPDATE `kp_competition_equipe` SET `Clt` = 1, `Pts` = 900, `J` = 3, `G` = 3, `Plus` = 6, `Moins` = 1, `Diff` = 5 WHERE `Id` = 9304;
UPDATE `kp_competition_equipe` SET `Clt` = 2, `Pts` = 600, `J` = 3, `G` = 2, `P` = 1, `Plus` = 5, `Moins` = 3, `Diff` = 2 WHERE `Id` = 9301;
UPDATE `kp_competition_equipe` SET `Clt` = 3, `Pts` = 300, `J` = 3, `G` = 1, `P` = 2, `Plus` = 4, `Moins` = 3, `Diff` = 1 WHERE `Id` = 9302;
UPDATE `kp_competition_equipe` SET `Clt` = 4, `Pts` = 300, `J` = 3, `G` = 1, `P` = 2, `Plus` = 2, `Moins` = 3, `Diff` = -1 WHERE `Id` = 9303;
-- Profil 7 limité à RCH (PDF_GOTENBERG.md PDF-AUTH-10) : liste des matchs = matchs publiés seulement, comme sa page Matchs.
INSERT INTO `kp_user` (`Code`, `Pwd`, `Identite`, `Mail`, `Tel`, `Fonction`, `Niveau`, `Filtre_competition`, `Filtre_saison`, `Filtre_competition_sql`, `Filtre_journee`, `Limitation_equipe_club`, `Id_Evenement`) VALUES
  ('TTEAM', '', 'Equipe Test', 'team@example.test', '', '', 7, '|RCH|', '|2999|', '', '', NULL, '');

-- ---------------------------------------------------------------- médailles de match (FEATURE_MATCH_MEDALS.md)
-- Consommé par tests/Integration/MatchMedals*Test.php. Saison 2998 (passée), groupe TSTMED, compétition MED publiée.
-- Équipes 9361 (Medal Oscar) et 9362 (Medal Papa) ; joueurs 9531-9534, entraîneur 9535 ; arbitres 9921 et 9922.
--   9461 : timeline complète, 4-3, Suspense (3 changements d'équipe en tête), but en supériorité (carton jaune de B),
--          arbitres 9921 (principal) et 9922 (secondaire)
--   9462 : match à élimination (E) gagné en prolongation P1 (but en or de 9532), arbitre 9921 seul
--   9463 : feuille sans temps (00:00:00 = non saisi) : médailles liées au score seulement (triplé de 9531, cage
--          inviolée) ; arbitres saisis en texte seulement → aucune statistique d'arbitrage
--   9464 : terminé mais NON validé → aucune médaille
--   9465 : validé, but de l'entraîneur 9535 → médaille d'équipe seulement
INSERT INTO `kp_groupe` (`section`, `ordre`, `Code_niveau`, `Groupe`, `Libelle`, `Libelle_en`) VALUES
  (2, 9, 'NAT', 'TSTMED', 'Groupe Médailles', 'Medals group');
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Libelle`, `BandeauLink`, `LogoLink`, `SponsorLink`, `Bandeau_actif`, `Code_ref`, `Code_typeclt`, `Statut`, `Publication`) VALUES
  ('MED', '2998', 'Médailles Test', '', '', '', 'N', 'TSTMED', 'CP', 'ON', 'O');
INSERT INTO `kp_journee`
  (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Libelle`, `Lieu`, `Etat`, `Type`, `Phase`, `Publication`) VALUES
  (9291, 'MED', '2998', '2998-05-01', '2998-05-02', 'Médailles', 'MED J1', 'Testville', 'O', 'C', 'Poule A', 'O');
INSERT INTO `kp_evenement` (`Id`, `Libelle`, `Lieu`, `Date_debut`, `Date_fin`, `Publication`, `logo`, `app`) VALUES
  (81, 'Tournoi Médailles', 'Testville', '2998-05-01', '2998-05-02', 'N', NULL, 'N');
INSERT INTO `kp_evenement_journee` (`Id_evenement`, `Id_journee`) VALUES (81, 9291);
INSERT INTO `kp_equipe` (`Numero`, `Libelle`, `Code_club`) VALUES
  (161, 'Medal Oscar', 'C005'), (162, 'Medal Papa', 'C006');
INSERT INTO `kp_competition_equipe` (`Id`, `Code_compet`, `Code_saison`, `Libelle`, `Code_club`, `logo`, `Numero`, `Poule`, `Tirage`) VALUES
  (9361, 'MED', '2998', 'Medal Oscar', 'C005', NULL, 161, '', 0),
  (9362, 'MED', '2998', 'Medal Papa', 'C006', NULL, 162, '', 0);
INSERT INTO `kp_licence` (`Matric`, `Nom`, `Prenom`) VALUES
  (9531, 'MEDAL', 'Ana'), (9532, 'MEDAL', 'Ben'), (9533, 'MEDAL', 'Cleo'), (9534, 'MEDAL', 'Dio'), (9535, 'MEDAL', 'Coach'),
  (9921, 'REFEREE', 'One'), (9922, 'REFEREE', 'Two');
INSERT INTO `kp_competition_equipe_joueur` (`Id_equipe`, `Matric`, `Nom`, `Prenom`, `Sexe`, `Categ`, `Numero`, `Capitaine`) VALUES
  (9361, 9531, 'MEDAL', 'Ana', 'F', 'SEN', 1, 'C'), (9361, 9532, 'MEDAL', 'Ben', 'M', 'SEN', 2, '-'),
  (9361, 9535, 'MEDAL', 'Coach', 'M', 'SEN', NULL, 'E'),
  (9362, 9533, 'MEDAL', 'Cleo', 'F', 'SEN', 3, 'C'), (9362, 9534, 'MEDAL', 'Dio', 'M', 'SEN', 4, '-');
INSERT INTO `kp_match`
  (`Id`, `Id_journee`, `Libelle`, `Type`, `Statut`, `Date_match`, `Heure_match`, `Terrain`, `Numero_ordre`, `Periode`,
   `Id_equipeA`, `Id_equipeB`, `ScoreA`, `ScoreB`, `CoeffA`, `CoeffB`,
   `Arbitre_principal`, `Arbitre_secondaire`, `Matric_arbitre_principal`, `Matric_arbitre_secondaire`, `Publication`, `Validation`) VALUES
  (9461, 9291, 'MD1', 'C', 'END', '2998-05-01', '10:00', '1', 61, 'M2', 9361, 9362, '4', '3', 1, 1,
   'REFEREE One (9921)', 'REFEREE Two (9922)', 9921, 9922, 'O', 'O'),
  (9462, 9291, 'MD2', 'E', 'END', '2998-05-01', '11:00', '1', 62, 'P1', 9361, 9362, '2', '1', 1, 1,
   'REFEREE One (9921)', NULL, 9921, 0, 'O', 'O'),
  (9463, 9291, 'MD3', 'C', 'END', '2998-05-02', '10:00', '1', 63, 'M2', 9361, 9362, '3', '0', 1, 1,
   'Arbitre en texte', 'Autre arbitre', NULL, 0, 'O', 'O'),
  (9464, 9291, 'MD4', 'C', 'END', '2998-05-02', '11:00', '1', 64, 'M2', 9361, 9362, '1', '0', 1, 1,
   'REFEREE One (9921)', NULL, 9921, NULL, 'O', 'N'),
  (9465, 9291, 'MD5', 'C', 'END', '2998-05-02', '12:00', '1', 65, 'M2', 9361, 9362, '1', '0', 1, 1,
   NULL, NULL, NULL, NULL, 'O', 'O');
INSERT INTO `kp_match_joueur` (`Id_match`, `Matric`, `Numero`, `Equipe`, `Capitaine`) VALUES
  (9465, 9535, NULL, 'A', 'E');
-- Temps = temps RESTANT au chrono (« 00:mm:ss »). 9461 : B, A, A, B, B, A, A → 0-1, 2-1, 2-3, 4-3 ; carton jaune de B
-- à 06:00 en M2, but de A à 05:30 → supériorité.
INSERT INTO `kp_match_detail` (`Id`, `Id_match`, `Periode`, `Temps`, `Id_evt_match`, `motif`, `Competiteur`, `Numero`, `Equipe_A_B`, `date_insert`) VALUES
  ('med-9461-01', 9461, 'M1', '00:09:00', 'B', NULL, 9533, '3', 'B', '2998-05-01 10:01:00'),
  ('med-9461-02', 9461, 'M1', '00:07:00', 'B', NULL, 9531, '1', 'A', '2998-05-01 10:03:00'),
  ('med-9461-03', 9461, 'M1', '00:05:00', 'B', NULL, 9532, '2', 'A', '2998-05-01 10:05:00'),
  ('med-9461-04', 9461, 'M1', '00:02:00', 'B', NULL, 9534, '4', 'B', '2998-05-01 10:08:00'),
  ('med-9461-05', 9461, 'M2', '00:09:00', 'B', NULL, 9533, '3', 'B', '2998-05-01 10:14:00'),
  ('med-9461-06', 9461, 'M2', '00:06:00', 'J', 'r_ht', 9534, '4', 'B', '2998-05-01 10:16:00'),
  ('med-9461-07', 9461, 'M2', '00:05:30', 'B', NULL, 9531, '1', 'A', '2998-05-01 10:17:00'),
  ('med-9461-08', 9461, 'M2', '00:02:00', 'B', NULL, 9532, '2', 'A', '2998-05-01 10:20:00'),
  ('med-9462-01', 9462, 'M1', '00:06:00', 'B', NULL, 9531, '1', 'A', '2998-05-01 11:04:00'),
  ('med-9462-02', 9462, 'M2', '00:03:00', 'B', NULL, 9533, '3', 'B', '2998-05-01 11:17:00'),
  ('med-9462-03', 9462, 'P1', '00:02:30', 'B', NULL, 9532, '2', 'A', '2998-05-01 11:25:00'),
  ('med-9463-01', 9463, 'M1', '00:00:00', 'B', NULL, 9531, '1', 'A', '2998-05-02 10:30:00'),
  ('med-9463-02', 9463, 'M1', '00:00:00', 'B', NULL, 9531, '1', 'A', '2998-05-02 10:30:01'),
  ('med-9463-03', 9463, 'M2', '00:00:00', 'B', NULL, 9531, '1', 'A', '2998-05-02 10:30:02'),
  ('med-9464-01', 9464, 'M1', '00:04:00', 'B', NULL, 9531, '1', 'A', '2998-05-02 11:05:00'),
  ('med-9465-01', 9465, 'M1', '00:04:00', 'B', NULL, 9535, NULL, 'A', '2998-05-02 12:05:00');


-- ---------------------------------------------------------------- copie de composition de match (PAGE_PRESENCE.md § 1.2)
-- Consommé par tests/Integration/PresenceMatchCopyTest.php : copie vers les matchs de la journée (≤ 6) et de la
-- compétition (≤ 4), feuille de match du profil 9, ajout limité à la feuille de présence. Compétition PCM (saison
-- 2997, non publiée, hors événement), équipes 9395 (C001) et 9396 (C002) ; 9471 (J1, source, 9395 en A avec 9511 et
-- 9512), 9472 (J1) et 9473 (J2) non validés, 9474 (J2) validé.
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Code_niveau`, `Libelle`, `Soustitre`, `Soustitre2`, `Web`, `BandeauLink`, `LogoLink`, `SponsorLink`,
   `Titre_actif`, `Bandeau_actif`, `Logo_actif`, `Code_ref`, `GroupOrder`, `Code_typeclt`, `Code_tour`, `Nb_equipes`,
   `Statut`, `Qualifies`, `Elimines`, `Publication`, `Verrou`) VALUES
  ('PCM', '2997', 'REG', 'Copie de composition', NULL, NULL, NULL, '', '', '',
   'O', 'N', 'N', 'TSTSCR', 4, 'CHPT', 1, 2, 'ON', 0, 0, 'N', 'N');
INSERT INTO `kp_journee`
  (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Libelle`, `Lieu`, `Departement`, `Etat`, `Type`, `Phase`, `Niveau`, `Etape`, `Nbequipes`, `Publication`) VALUES
  (9275, 'PCM', '2997', '2997-07-01', '2997-07-01', 'Copie', 'PCM J1', 'Lacville', '33', 'O', 'C', 'Journée 1', 1, 1, 2, 'N'),
  (9276, 'PCM', '2997', '2997-07-08', '2997-07-08', 'Copie', 'PCM J2', 'Lacville', '33', 'O', 'C', 'Journée 2', 1, 2, 2, 'N');
INSERT INTO `kp_competition_equipe` (`Id`, `Code_compet`, `Code_saison`, `Libelle`, `Code_club`, `logo`, `Numero`, `Poule`, `Tirage`) VALUES
  (9395, 'PCM', '2997', 'Copie Alpha', 'C001', NULL, 101, '', 0),
  (9396, 'PCM', '2997', 'Copie Bravo', 'C002', NULL, 102, '', 0);
INSERT INTO `kp_match`
  (`Id`, `Id_journee`, `Libelle`, `Statut`, `Date_match`, `Heure_match`, `Terrain`, `Numero_ordre`,
   `Id_equipeA`, `Id_equipeB`, `Publication`, `Validation`) VALUES
  (9471, 9275, 'C1', 'ATT', '2997-07-01', '10:00', '1', 1, 9395, 9396, 'N', 'N'),
  (9472, 9275, 'C2', 'ATT', '2997-07-01', '11:00', '1', 2, 9396, 9395, 'N', 'N'),
  (9473, 9276, 'C3', 'ATT', '2997-07-08', '10:00', '1', 3, 9395, 9396, 'N', 'N'),
  (9474, 9276, 'C4', 'END', '2997-07-08', '11:00', '1', 4, 9395, 9396, 'N', 'O');
-- Feuille de présence de 9396 : entraîneur 9513 (E), capitaine 9516 et joueur 9518 ajoutables, arbitre 9514 (A) et
-- inactif 9517 (X) non ajoutables à un match.
INSERT INTO `kp_competition_equipe_joueur` (`Id_equipe`, `Matric`, `Nom`, `Prenom`, `Sexe`, `Categ`, `Numero`, `Capitaine`) VALUES
  (9396, 9516, 'SCRUT', 'Remplaçant', 'M', 'U21', 5, 'C'),
  (9396, 9518, 'SCRUT', 'Bravo', 'M', 'U21', 6, '-'),
  (9396, 9513, 'SCRUT', 'Coach', 'M', 'SEN', NULL, 'E'),
  (9396, 9514, 'SCRUT', 'Arbitre', 'M', 'SEN', NULL, 'A'),
  (9396, 9517, 'SCRUT', 'Régional', 'M', 'U18', 9, 'X');
INSERT INTO `kp_match_joueur` (`Id_match`, `Matric`, `Numero`, `Equipe`, `Capitaine`) VALUES
  (9471, 9511, 1, 'A', 'C'), (9471, 9512, 2, 'A', '-');
INSERT INTO `kp_user` (`Code`, `Pwd`, `Identite`, `Mail`, `Tel`, `Fonction`, `Niveau`, `Filtre_competition`, `Filtre_saison`, `Filtre_competition_sql`, `Filtre_journee`, `Limitation_equipe_club`, `Id_Evenement`) VALUES
  ('TORGA', '', 'Organisateur Test', 'orga@example.test', '', '', 6, '|PCM|', '|2997|', '', '', NULL, ''),   -- profil 6 : copie journée, pas compétition
  ('TCOMP', '', 'Compétition Test', 'comp@example.test', '', '', 4, '|PCM|', '|2997|', '', '', NULL, ''),  -- profil 4 : les deux copies
  ('TTEAMP', '', 'Equipe PCM Test', 'teamp@example.test', '', '', 7, '|PCM|', '|2997|', '', '', NULL, ''), -- profil 7 : aucune copie
  ('TSCOREP', '', 'Table PCM Test', 'scorep@example.test', '', '', 9, '|PCM|', '|2997|', '', '', NULL, ''),  -- profil 9 : feuille de match, aucune copie
  ('TVIEWP', '', 'Lecteur PCM Test', 'viewp@example.test', '', '', 8, '|PCM|', '|2997|', '', '', NULL, '');  -- profil 8 : lecture seule
-- ---------------------------------------------------------------- fin copie de composition de match

-- ---------------------------------------------------------------- désignations (FEATURE_DESIGNATIONS.md, ticket 03)
-- Saison 2998 : NDES nationale (journées 9801, 9802 dans l'événement 9801), REGDES régionale (journée 9803),
-- équipe 9801 (NDES, club C001). Licenciés 9811 (C001, délégué CNA de l'événement 9801 et compte « 9811 » de
-- profil 5), 9812 (C002), 9813 (sans club). Compte TSUPER (profil 1), TADMIN (profil 2), TDIV (profil 3).
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Code_niveau`, `Libelle`, `BandeauLink`, `LogoLink`, `SponsorLink`, `Bandeau_actif`, `Code_ref`) VALUES
  ('NDES', '2998', 'NAT', 'Nationale Désignations', '', '', '', 'N', 'NDES'),
  ('REGDES', '2998', 'REG', 'Régionale Désignations', '', '', '', 'N', 'REGDES');
INSERT INTO `kp_journee` (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Lieu`) VALUES
  (9801, 'NDES', '2998', '2998-03-07', '2998-03-08', 'Étape 1', 'Désiville'),
  (9802, 'NDES', '2998', '2998-03-07', '2998-03-08', 'Étape 1 bis', 'Désiville'),
  (9803, 'REGDES', '2998', '2998-04-04', '2998-04-04', 'Régionale', 'Régiville');
INSERT INTO `kp_evenement` (`Id`, `Libelle`, `Lieu`, `Date_debut`, `Date_fin`, `Publication`, `app`) VALUES
  (9801, 'Étape Désignations', 'Désiville', '2998-03-07', '2998-03-08', 'N', 'N');
INSERT INTO `kp_evenement_journee` (`Id_evenement`, `Id_journee`) VALUES (9801, 9801), (9801, 9802);
INSERT INTO `kp_competition_equipe` (`Id`, `Code_compet`, `Code_saison`, `Libelle`, `Code_club`) VALUES
  (9801, 'NDES', '2998', 'Désignés Un', 'C001'),
  (9802, 'NDES', '2998', 'Désignés Deux', 'C002');
-- Match 9801 de la journée 9801 : arbitre principal 9813 (désigné par sa licence, sans compte), rapports officiels
INSERT INTO `kp_match` (`Id`, `Id_journee`, `Numero_ordre`, `Date_match`, `Id_equipeA`, `Id_equipeB`, `ScoreA`, `ScoreB`, `Arbitre_principal`, `Matric_arbitre_principal`) VALUES
  (9801, 9801, 1, '2998-03-07', 9801, 9802, '3', '2', 'DESIGNE Sansclub (9813)', 9813);
INSERT INTO `kp_licence` (`Matric`, `Origine`, `Nom`, `Prenom`, `Sexe`, `Numero_club`, `Etat`) VALUES
  (9811, '2998', 'DESIGNE', 'Délégué', 'M', 'C001', 'Actif'),
  (9812, '2998', 'DESIGNE', 'Arbitre', 'F', 'C002', 'Actif'),
  (9813, '2998', 'DESIGNE', 'Sansclub', 'M', NULL, 'Actif'),
  (9814, '2998', 'DESIGNE', 'Profilsept', 'F', 'C003', 'Actif'),   -- compte « 9814 » de profil 7 (mandats générés)
  (9815, '2998', 'DESIGNE', 'Bureau', 'M', 'C003', 'Actif');        -- compte « 9815 » de profil 2 (bureau CNA)
INSERT INTO `kp_user` (`Code`, `Pwd`, `Identite`, `Mail`, `Tel`, `Fonction`, `Niveau`, `Filtre_competition`, `Filtre_saison`, `Filtre_competition_sql`, `Filtre_journee`) VALUES
  ('9811', '', 'Délégué Désigné', 'delegue@example.test', '', '', 5, '|NDES|', '|2998|', '', ''),
  ('9814', '', 'Profil Sept', 'sept@example.test', '', '', 7, '|NDES|', '|2998|', '', ''),
  ('9815', '', 'Bureau CNA', 'bureau@example.test', '', '', 2, '', '', '', '');
INSERT INTO `kp_designation` (`id`, `saison`, `role`, `perimetre_type`, `perimetre_id`, `matric`, `club`, `autorite`, `ordre`) VALUES
  (9801, '2998', 'DELEGUE_CNA', 'EVENEMENT', '9801', 9811, 'C001', 'CNA', 1);
-- ---------------------------------------------------------------- fin désignations

-- ---------------------------------------------------------------- cumuls de cartons (FEATURE_CARD_SUSPENSIONS.md)
-- Consommé par tests/Integration/CardSuspensionsSyncTest.php. Saison 2996, utilisée par ce seul jeu (aucun autre
-- carton) : NSUS nationale (section 2 ; journée 9961 dans l'événement 9961, journée 9962 hors événement), TSUS en
-- section Tournoi (4, non couverte). Joueur 9961 : jaune au match 9961, jaune puis noir au match 9962 (même journée),
-- deux jaunes au match 9964 NON validé, noir au match 9965 (TSUS). Destinataires : RC 9962, bureau CNA 9963 ;
-- délégué CNA 9964 sur l'événement.
INSERT INTO `kp_groupe` (`section`, `ordre`, `Code_niveau`, `Groupe`, `Libelle`, `Libelle_en`) VALUES
  (2, 10, 'NAT', 'TSTSUS', 'Groupe Suspensions', 'Suspensions group'),
  (4, 10, 'INT', 'TSTSUT', 'Groupe Tournoi Suspensions', 'Suspensions tournament group');
INSERT INTO `kp_competition`
  (`Code`, `Code_saison`, `Code_niveau`, `Libelle`, `BandeauLink`, `LogoLink`, `SponsorLink`, `Bandeau_actif`, `Code_ref`, `Code_typeclt`) VALUES
  ('NSUS', '2996', 'NAT', 'Nationale Suspensions', '', '', '', 'N', 'TSTSUS', 'CHPT'),
  ('TSUS', '2996', 'INT', 'Tournoi Suspensions', '', '', '', 'N', 'TSTSUT', 'CP');
INSERT INTO `kp_journee` (`Id`, `Code_competition`, `Code_saison`, `Date_debut`, `Date_fin`, `Nom`, `Lieu`) VALUES
  (9961, 'NSUS', '2996', '2996-03-07', '2996-03-08', 'Étape 1', 'Susville'),
  (9962, 'NSUS', '2996', '2996-04-04', '2996-04-04', 'Étape 2', 'Susville'),
  (9963, 'TSUS', '2996', '2996-05-01', '2996-05-02', 'Tournoi', 'Tourville');
INSERT INTO `kp_evenement` (`Id`, `Libelle`, `Lieu`, `Date_debut`, `Date_fin`, `Publication`, `app`) VALUES
  (9961, 'Étape Suspensions', 'Susville', '2996-03-07', '2996-03-08', 'N', 'N');
INSERT INTO `kp_evenement_journee` (`Id_evenement`, `Id_journee`) VALUES (9961, 9961);
INSERT INTO `kp_competition_equipe` (`Id`, `Code_compet`, `Code_saison`, `Libelle`, `Code_club`) VALUES
  (9961, 'NSUS', '2996', 'Suspensions Un', 'C001'),
  (9962, 'NSUS', '2996', 'Suspensions Deux', 'C002'),
  (9963, 'TSUS', '2996', 'Tournoi Un', 'C001'),
  (9964, 'TSUS', '2996', 'Tournoi Deux', 'C002');
INSERT INTO `kp_match` (`Id`, `Id_journee`, `Numero_ordre`, `Date_match`, `Heure_match`, `Id_equipeA`, `Id_equipeB`, `ScoreA`, `ScoreB`, `Validation`) VALUES
  (9961, 9961, 1, '2996-03-07', '10:00', 9961, 9962, '2', '1', 'O'),
  (9962, 9961, 2, '2996-03-07', '14:00', 9962, 9961, '0', '3', 'O'),
  (9963, 9962, 1, '2996-04-04', '10:00', 9961, 9962, '1', '1', 'O'),
  (9964, 9962, 2, '2996-04-04', '11:00', 9962, 9961, '0', '0', ''),
  (9965, 9963, 1, '2996-05-01', '10:00', 9963, 9964, '4', '0', 'O');
INSERT INTO `kp_match_detail` (`Id`, `Id_match`, `Periode`, `Temps`, `Id_evt_match`, `Competiteur`, `Numero`, `Equipe_A_B`, `date_insert`) VALUES
  ('sus-9961-01', 9961, 'M1', '00:05:00', 'J', 9961, '5', 'A', '2996-03-07 10:05:00'),
  ('sus-9962-01', 9962, 'M1', '00:08:00', 'J', 9961, '5', 'B', '2996-03-07 14:02:00'),
  ('sus-9962-02', 9962, 'M2', '00:04:00', 'D', 9961, '5', 'B', '2996-03-07 14:20:00'),
  ('sus-9964-01', 9964, 'M1', '00:06:00', 'J', 9961, '5', 'B', '2996-04-04 11:04:00'),
  ('sus-9964-02', 9964, 'M2', '00:03:00', 'J', 9961, '5', 'B', '2996-04-04 11:18:00'),
  ('sus-9965-01', 9965, 'M1', '00:07:00', 'D', 9961, '5', 'A', '2996-05-01 10:03:00');
INSERT INTO `kp_licence` (`Matric`, `Origine`, `Nom`, `Prenom`, `Sexe`, `Numero_club`, `Etat`) VALUES
  (9961, '2996', 'SUSPENDU', 'Joueur', 'M', 'C001', 'Actif'),
  (9962, '2996', 'SUSPENSIONS', 'Rc', 'F', 'C002', 'Actif'),
  (9963, '2996', 'SUSPENSIONS', 'Bureau', 'M', 'C003', 'Actif'),
  (9964, '2996', 'SUSPENSIONS', 'Délégué', 'F', 'C003', 'Actif');
INSERT INTO `kp_user` (`Code`, `Pwd`, `Identite`, `Mail`, `Tel`, `Fonction`, `Niveau`, `Filtre_competition`, `Filtre_saison`, `Filtre_competition_sql`, `Filtre_journee`) VALUES
  ('9962', '', 'RC Suspensions', 'rc-sus@example.test', '', '', 4, '|NSUS|', '|2996|', '', ''),
  ('9963', '', 'Bureau Suspensions', 'bureau-sus@example.test', '', '', 2, '', '', '', ''),
  ('9964', '', 'Délégué Suspensions', 'delegue-sus@example.test', '', '', 5, '|NSUS|', '|2996|', '', '');
INSERT INTO `kp_designation` (`id`, `saison`, `role`, `perimetre_type`, `perimetre_id`, `matric`, `club`, `autorite`, `ordre`) VALUES
  (9961, '2996', 'RC', 'COMPETITION', 'NSUS', 9962, 'C002', 'CNA', 1),
  (9962, '2996', 'BUREAU_CNA', 'NIVEAU', 'NATIONAL', 9963, 'C003', 'CNA', 1),
  (9963, '2996', 'DELEGUE_CNA', 'EVENEMENT', '9961', 9964, 'C003', 'CNA', 1);
-- Compositions (S16, S17) : le joueur 9961 est capitaine de l'équipe 9961 (A au match 9961, B au match 9962) ;
-- 9965 joue avec lui.
INSERT INTO `kp_licence` (`Matric`, `Origine`, `Nom`, `Prenom`, `Sexe`, `Numero_club`, `Etat`) VALUES
  (9965, '2996', 'COEQUIPIER', 'Joueur', 'M', 'C001', 'Actif');
INSERT INTO `kp_competition_equipe_joueur` (`Id_equipe`, `Matric`, `Nom`, `Prenom`, `Sexe`, `Categ`, `Numero`, `Capitaine`) VALUES
  (9961, 9961, 'SUSPENDU', 'Joueur', 'M', 'SEN', 5, 'C'),
  (9961, 9965, 'COEQUIPIER', 'Joueur', 'M', 'SEN', 7, '-');
INSERT INTO `kp_match_joueur` (`Id_match`, `Matric`, `Numero`, `Equipe`, `Capitaine`) VALUES
  (9961, 9961, 5, 'A', 'C'),
  (9962, 9961, 5, 'B', 'C');
-- ---------------------------------------------------------------- fin cumuls de cartons
