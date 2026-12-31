# Documentation KPI - Index Principal

## 🗂️ Organisation

```
DOC/
├── user/                    Guides utilisateurs (fonctionnels, concis)
│   └── archive/             Synthèses passées
├── specs/                   Spécifications des pages app4 (admin2)
│   └── public/              Specs du nouveau site public (app3), écrites avant le code
└── developer/
    ├── reference/           Ce qui EXISTE : architecture, API, règles métier
    │   └── features/        Documentation technique d'une fonctionnalité
    ├── guides/              Comment FAIRE : workflow git, env. de dev, tests, bonnes pratiques
    ├── infrastructure/      Comment ça TOURNE : déploiement, médias, Nginx, CORS, cron
    ├── in-progress/         Travaux EN COURS (plans, migrations non terminées)
    └── archive/             Sujets TRAITÉS, classés par thème (lecture historique)
```

### Où ranger un document ?

| Le document… | Dossier |
|---|---|
| explique une fonctionnalité à un utilisateur | `user/` |
| spécifie une page de l'admin app4 | `specs/` |
| spécifie une page ou une fonctionnalité du site public (app3) | `specs/public/` |
| décrit l'état actuel du système (architecture, API, règle métier) | `developer/reference/` |
| décrit techniquement une fonctionnalité précise | `developer/reference/features/` |
| explique comment travailler au quotidien | `developer/guides/` |
| concerne le déploiement ou l'exploitation des serveurs | `developer/infrastructure/` |
| est un plan, une migration ou un correctif **pas encore terminé** | `developer/in-progress/` |
| relate un travail **terminé** (migration, correctif, audit, plan exécuté) | `developer/archive/<thème>/` |

**Cycle de vie** : un document naît dans `in-progress/`. Quand le sujet est clos, il part dans
`archive/<thème>/` (avec `git mv`, puis mise à jour des liens) ; si une partie reste vraie
durablement, elle est extraite dans `reference/` ou `guides/`. Pas de sous-dossier de premier
niveau supplémentaire : le visualiseur de documentation ([DocViewer](../sources/admin/DocViewer.php))
ne lit que `user/` et `developer/`, et groupe par premier sous-dossier.

Convention de nommage des fichiers : [NAMING_CONVENTION.md](NAMING_CONVENTION.md).

---

## 📘 [Documentation Utilisateur](user/)

- **[NOUVEAUTES.md](user/NOUVEAUTES.md)** - Dernières nouveautés
- **[DOCVIEWER_GUIDE.md](user/DOCVIEWER_GUIDE.md)** - Visualiseur de documentation
- **[APP2_APPLICATION_WEB.md](user/APP2_APPLICATION_WEB.md)** - Application web (app2)
- **[PASSWORD_RENEWAL.md](user/PASSWORD_RENEWAL.md)** - Renouvellement du mot de passe de saison 2027 (app4)
- **[ADMIN_STATISTICS.md](user/ADMIN_STATISTICS.md)** - Statistiques - nouvelle interface (app4)
- **[PREPROD_EMAIL_TESTS.md](user/PREPROD_EMAIL_TESTS.md)** - Tester les mails en préprod sans envoi réel (Mailpit) : cumul de cartons
- **[PUBLIC_SITE_EDITORIAL.md](user/PUBLIC_SITE_EDITORIAL.md)** - Rubrique Éditorial du site public : articles, pages, médias, menu, accueil, formulaires (app4)
- **[EVENT_CACHE_MANAGER.md](user/EVENT_CACHE_MANAGER.md)** - Worker de cache pour incrustations vidéo
- **[IMAGE_UPLOAD_MANAGEMENT.md](user/IMAGE_UPLOAD_MANAGEMENT.md)** - Upload et gestion d'images
- **[TEAM_COMPOSITION_COPY.md](user/TEAM_COMPOSITION_COPY.md)** - Copie de composition d'équipe
- **[MATCH_DAY_BULK_OPERATIONS.md](user/MATCH_DAY_BULK_OPERATIONS.md)** - Opérations de masse sur les matchs
- **[BULK_COMPETITION_COPY.md](user/BULK_COMPETITION_COPY.md)** - Copie en masse de compétitions entre saisons
- **[MATCH_CONSISTENCY_STATS.md](user/MATCH_CONSISTENCY_STATS.md)** - Cohérence des plannings de matchs
- **[CONSOLIDATION_PHASES_CLASSEMENT.md](user/CONSOLIDATION_PHASES_CLASSEMENT.md)** - Consolidation des phases de classement
- **[MULTI_COMPETITION_TYPE.md](user/MULTI_COMPETITION_TYPE.md)** - Type de compétition MULTI
- Archive : [SYNTHESE_TRAVAUX_OCT_DEC_2025.md](user/archive/SYNTHESE_TRAVAUX_OCT_DEC_2025.md)

## 📐 [Spécifications app4](specs/)

Une spec par page de l'admin app4 (`PAGE_*.md`) + specs transverses :
[COMMON_ADMIN_SPECS.md](specs/COMMON_ADMIN_SPECS.md), [DROITS_PAR_PROFIL.md](specs/DROITS_PAR_PROFIL.md), [FEATURE_ACCESS_RIGHTS_DISPLAY.md](specs/FEATURE_ACCESS_RIGHTS_DISPLAY.md),
[MENU_REORGANIZATION.md](specs/MENU_REORGANIZATION.md), [DARK_MODE.md](specs/DARK_MODE.md),
[PWA_AUTO_UPDATE.md](specs/PWA_AUTO_UPDATE.md), [TUTORIEL_ADMIN2.md](specs/TUTORIEL_ADMIN2.md),
[PDF_GOTENBERG.md](specs/PDF_GOTENBERG.md) (génération PDF modernisée, api2 + Gotenberg),
[PREPROD_MAIL_CAPTURE.md](specs/PREPROD_MAIL_CAPTURE.md) (aucun mail ne sort de la préprod, Mailpit),
[DEPLOYMENT_ZERO_DOWNTIME.md](specs/DEPLOYMENT_ZERO_DOWNTIME.md) (déploiements sans coupure, config d'exécution
app2/app4, builds sur GitHub).
App2 (application bord de terrain) : [APP2_RATING.md](specs/APP2_RATING.md) (note de l'application, page « À propos »).
État PDF des valeurs des catalogues de règles métier (profil 1, validation bureau CNA) :
[FEATURE_RULES_CATALOG_PDF.md](specs/FEATURE_RULES_CATALOG_PDF.md).
Calcul annuel du classement national des clubs (barème par saison, annexes art. 7) :
[PAGE_CLASSEMENT_NATIONAL_CLUBS.md](specs/PAGE_CLASSEMENT_NATIONAL_CLUBS.md) (brouillon).
Carton noir et carton rouge simple (règlement 2027) sur toutes les surfaces non legacy :
[FEATURE_CARTON_NOIR.md](specs/FEATURE_CARTON_NOIR.md).
Statistiques de jeu étendues (possession, tirs, arrêts), calculées après le match à partir de la console Scoring :
[FEATURE_EXTENDED_STATS.md](specs/FEATURE_EXTENDED_STATS.md).

Scoring live (chantier en cours, cf. [le plan](developer/in-progress/LIVE_MATCH_SCORING_REFACTORING_PROPOSALS.md)) :
[PAGE_SCORING.md](specs/PAGE_SCORING.md) (console de saisie) et
[PAGE_INCRUSTATION.md](specs/PAGE_INCRUSTATION.md) (page d'incrustation unique).

## 🌐 [Specs du site public](specs/public/README.md)

Specs écrites **avant** l'implémentation (socle, template, navigation, pages, API publiques, CMS, formulaires) du
nouveau site public app3, avec leurs critères d'acceptation. Index et statut par phase :
[specs/public/README.md](specs/public/README.md).

## 💻 [Documentation Développeur](developer/)

### [Référence](developer/reference/) — l'existant
- **[FRANKENPHP_MIGRATION_ANALYSIS.md](developer/reference/FRANKENPHP_MIGRATION_ANALYSIS.md)** - ⭐ Architecture web actuelle : `/api2` sur FrankenPHP (worker + Mercure), Apache pour le legacy
- **[API2_ENDPOINTS.md](developer/reference/API2_ENDPOINTS.md)** - Référence complète des endpoints API2
- **[APP4_STRUCTURE.md](developer/reference/APP4_STRUCTURE.md)** - Architecture app4 (stores, composants, patterns)
- **[APP2_TECHNICAL_ARCHITECTURE.md](developer/reference/APP2_TECHNICAL_ARCHITECTURE.md)** - Architecture app2 (PWA, erreurs, API)
- **[LEGACY_ARCHIVED_ENDPOINTS.md](developer/reference/LEGACY_ARCHIVED_ENDPOINTS.md)** - `connector/` et `live/` legacy fermés en HTTP (410), conservés pour archive
- **[PROFILE_ROLES.md](developer/reference/PROFILE_ROLES.md)** - Profils ↔ rôles Symfony, mandats, piège `#[IsGranted]`
- **[PLAYER_ELIGIBILITY_RULES.md](developer/reference/PLAYER_ELIGIBILITY_RULES.md)** - Règles « joueur en règle »
- **[LIVE_MATCH_WEBSOCKET_ARCHITECTURE.md](developer/reference/LIVE_MATCH_WEBSOCKET_ARCHITECTURE.md)** - Chaîne temps réel d'un match (existant)
- **[KPI_FUNCTIONALITY_INVENTORY.md](developer/reference/KPI_FUNCTIONALITY_INVENTORY.md)** - Inventaire des fonctionnalités
- **[EXTRACTION_STRUCTURES_FFCK.md](developer/reference/EXTRACTION_STRUCTURES_FFCK.md)** - Extraction des structures FFCK
- **[features/](developer/reference/features/)** - Fonctionnalités :
  [COMPETITION_TYPE_MULTI_TECHNICAL](developer/reference/features/COMPETITION_TYPE_MULTI_TECHNICAL.md),
  [CONSOLIDATION_PHASES_CLASSEMENT](developer/reference/features/CONSOLIDATION_PHASES_CLASSEMENT.md),
  [RANKING_STATUS_RESTRICTIONS](developer/reference/features/RANKING_STATUS_RESTRICTIONS.md),
  [STAT_LICENCIES_CATEGORIE](developer/reference/features/STAT_LICENCIES_CATEGORIE.md)

### [Guides](developer/guides/) — le quotidien
- **[CLEAN_CODE.md](developer/guides/CLEAN_CODE.md)** - ⭐ Principes (DRY, KISS, SOLID, YAGNI, TDD) et *Definition of Done*, pour tout changement
- **[ENVIRONNEMENT_DEV.md](developer/guides/ENVIRONNEMENT_DEV.md)** - ⭐ `make dev`, où lire les logs de chaque service
- **[GIT_WORKFLOW.md](developer/guides/GIT_WORKFLOW.md)** - ⭐ Branches, PR, worktrees, versions
- **[MAKEFILE_MULTI_ENVIRONMENT.md](developer/guides/MAKEFILE_MULTI_ENVIRONMENT.md)** - Plusieurs instances sur un même serveur
- **[NPM_BACKEND_PRODUCTION_GUIDE.md](developer/guides/NPM_BACKEND_PRODUCTION_GUIDE.md)** - Bibliothèques JS du backend PHP
- **[QA_APP4_PROFILES.md](developer/guides/QA_APP4_PROFILES.md)** - Checklist de test app4 par profil
- **[BEST_PRACTICES_JAVASCRIPT_SMARTY.md](developer/guides/BEST_PRACTICES_JAVASCRIPT_SMARTY.md)** - Bonnes pratiques JS & Smarty
- **[JS_TRANSLATIONS_GUIDE.md](developer/guides/JS_TRANSLATIONS_GUIDE.md)** - Traductions côté JS legacy
- **[PATTERN_8_IMAGES_ARRIERE_PLAN.md](developer/guides/PATTERN_8_IMAGES_ARRIERE_PLAN.md)** - mPDF : images décoratives en arrière-plan
- **[GUIDE_EXTRACTION_STRUCTURES.md](developer/guides/GUIDE_EXTRACTION_STRUCTURES.md)** - Lancer l'extraction des structures
- **[PROMPTS.md](developer/guides/PROMPTS.md)** - Exemples de prompts pour Claude Code

### [Infrastructure](developer/infrastructure/) — l'exploitation
- **[DEPLOYMENT_RUNBOOK.md](developer/infrastructure/DEPLOYMENT_RUNBOOK.md)** - ⭐ Déployer, diagnostiquer, rollback
- **[MEDIA_STORAGE.md](developer/infrastructure/MEDIA_STORAGE.md)** - Médias hors Git, montages, sauvegarde restic
- **[NGINX_STATIC_APP_DEPLOYMENT.md](developer/infrastructure/NGINX_STATIC_APP_DEPLOYMENT.md)** - app2/app4 servies par Nginx (SSG)
- **[CORS_CONFIGURATION.md](developer/infrastructure/CORS_CONFIGURATION.md)** - CORS du legacy (auto-prepend)
- **[CACHE_BUSTING_STRATEGY.md](developer/infrastructure/CACHE_BUSTING_STRATEGY.md)** - Cache busting app2
- **[CRON_DOCUMENTATION.md](developer/infrastructure/CRON_DOCUMENTATION.md)** - Tâches planifiées
- **[MATOMO_CONFIG.md](developer/infrastructure/MATOMO_CONFIG.md)** - Configuration Matomo (legacy, app2, app3, app4 ; sites et variables)
- **[WORDPRESS_DOCKER_DECISION.md](developer/infrastructure/WORDPRESS_DOCKER_DECISION.md)** - WordPress dans le conteneur PHP (décision)
- Index détaillé : [infrastructure/README.md](developer/infrastructure/README.md)

### [Travaux en cours](developer/in-progress/)
- **[ACCESS_RIGHTS_USER_TESTS.md](developer/in-progress/ACCESS_RIGHTS_USER_TESTS.md)** - Affichage des droits admin2 : tests utilisateurs à passer
- **[TARGET_ARCHITECTURE.md](developer/in-progress/TARGET_ARCHITECTURE.md)** - ⭐ Architecture cible et schéma fonctionnel de tous les chantiers (app2, app3, app4, scoring, incrustations, PDF, auth, infra) sur une page
- **[PUBLIC_SITE_REDESIGN_STRATEGY.md](developer/in-progress/PUBLIC_SITE_REDESIGN_STRATEGY.md)** - Refonte du site public (WordPress + kp*.php → app3) : phases 1 à 4 livrées sur `beta.*` (17/10/2026), prochaine étape la bascule de `www`
- **[PUBLIC_SITE_ROLLOUT_CHECKLIST.md](developer/in-progress/PUBLIC_SITE_ROLLOUT_CHECKLIST.md)** - Site public : tests et déploiement de chaque phase (commandes, résultats attendus)
- **[LIVE_MATCH_SCORING_REFACTORING_PROPOSALS.md](developer/in-progress/LIVE_MATCH_SCORING_REFACTORING_PROPOSALS.md)** - Refonte du scoring live : stratégie, décisions actées et plan en 9 lots (point de situation en §0)
- **[SCORING_ROLLOUT_CHECKLIST.md](developer/in-progress/SCORING_ROLLOUT_CHECKLIST.md)** - Scoring live : checklist de déploiement — remise à niveau dev, porte de validation, tests fonctionnels par lot, preprod/prod
- **[SCORING_SHOTCLOCK_REMOTE_DISPLAYS_STUDY.md](developer/in-progress/SCORING_SHOTCLOCK_REMOTE_DISPLAYS_STUDY.md)** - Étude : afficheurs de chronomètre de tir déportés (aide à la décision)
- **[SCORING_EXTENDED_STATS_STUDY.md](developer/in-progress/SCORING_EXTENDED_STATS_STUDY.md)** - Étude : statistiques de jeu étendues (possession, passes, tirs, arrêts, interceptions) sans impacter la table de marque
- **[MATCH_MEDALS_CALIBRATION_STUDY.md](developer/in-progress/MATCH_MEDALS_CALIBRATION_STUDY.md)** - Étude : rareté de chaque médaille de match sur les compétitions nationales 2024–2026, seuils proposés pour 2027, points ou niveaux de rareté
- **[MATCH_MEDALS_SHARING_STUDY.md](developer/in-progress/MATCH_MEDALS_SHARING_STUDY.md)** - Étude : partager les médailles sur les réseaux sociaux (carte image, QR code, page d'atterrissage app3) et mesurer les partages dans Matomo
- **[SCORING_MULTI_DEVICE_STUDY.md](developer/in-progress/SCORING_MULTI_DEVICE_STUDY.md)** - Étude : saisie d'un match à plusieurs postes (secrétaire, chronométreurs, statisticien), à l'étude avant R1/R2
- **[AUTH_HARDENING.md](developer/in-progress/AUTH_HARDENING.md)** - Durcissement de l'authentification : plan par phases (1a, 1b, 2 livrées ; appareils et TOTP à venir)
- **[AUTH_HARDENING_ROLLOUT_CHECKLIST.md](developer/in-progress/AUTH_HARDENING_ROLLOUT_CHECKLIST.md)** - Durcissement de l'authentification : checklist de déploiement par phase
- **[DEPLOYMENT_DOWNTIME_STUDY.md](developer/in-progress/DEPLOYMENT_DOWNTIME_STUDY.md)** - Étude : supprimer la coupure de service des déploiements (ordre des opérations, build sur GitHub, images GHCR, blue/green) et retrait de WordPress
- **[DEPLOYMENT_ZERO_DOWNTIME_L3_ROLLOUT_CHECKLIST.md](developer/in-progress/DEPLOYMENT_ZERO_DOWNTIME_L3_ROLLOUT_CHECKLIST.md)** - Déploiement sans coupure, lot L3 : builds faits sur GitHub, vérifiés et installés par le VPS (préprod, promotion en prod, clôture)
- **[WORDPRESS_RETIREMENT_ROLLOUT_CHECKLIST.md](developer/in-progress/WORDPRESS_RETIREMENT_ROLLOUT_CHECKLIST.md)** - Retrait de WordPress : checklist de mise en service (versement des médias en préprod puis en prod, archive, coupure, nettoyage)
- **[ROADMAP_KPI.md](developer/in-progress/ROADMAP_KPI.md)** - Feuille de route
- **[GAMEDAY_ID_GENERATOR.md](developer/in-progress/GAMEDAY_ID_GENERATOR.md)** - Diagnostic : Id de journée générés dans la plage réservée aux Id fédéraux (≥ 19000001) par la copie de saison api2, correctif et options de renumérotation, en attente de décision
- **[MATCH_ID_RENUMBERING.md](developer/in-progress/MATCH_ID_RENUMBERING.md)** - Spec : renumérotation de `kp_match.Id` de 1 à N (option A), références réécrites, anciens Id de 2026+ redirigés (feuilles imprimées), migration `Version20261219130000`
- **[PLAN_COMMUNICATION_SAISON_2027.md](developer/in-progress/PLAN_COMMUNICATION_SAISON_2027.md)** - Plan de communication Facebook / Instagram de la saison 2027 (plénières, formation arbitre, J1, championnats d'Europe de Thury-Harcourt) : nouveautés app2, app3, app4 et règlement 2027-2030, chantiers et échéances

### [Archives](developer/archive/) — sujets traités
Index détaillé : [archive/README.md](developer/archive/README.md)
- **[php8/](developer/archive/php8/)** - Migration PHP 8.4, Smarty v4, correctifs associés
- **[pdf-exports/](developer/archive/pdf-exports/)** - FPDF → mPDF, OpenTBS → OpenSpout, QR codes, déploiement des PDF Gotenberg
- **[legacy-frontend/](developer/archive/legacy-frontend/)** - Bootstrap, Flatpickr, autocomplete, Axios, jQuery, tooltips, traductions
- **[ci-cd/](developer/archive/ci-cd/)** - Stratégie CI/CD et simplification du workflow git
- **[infrastructure/](developer/archive/infrastructure/)** - Correctifs Docker, migration VPS WordPress, médias hors Git, Matomo sans cookie
- **[features/](developer/archive/features/)** - Plan de création d'app4, audits de recette, correctifs fonctionnels, déploiements clos (catégorie d'âge, médailles de match, structures FFCK)
- **[audits/](developer/archive/audits/)** - Audit initial (phase 0), revue du scoring live

---

## 🔗 Liens Rapides

- [README.md principal](../README.md) - Documentation générale du projet
- [CLAUDE.md](../CLAUDE.md) - Guide pour Claude Code
- [GEMINI.md](../GEMINI.md) - Guide pour Gemini
- [Makefile](../Makefile) - Commandes de développement

**Dernière réorganisation** : 2026-10-16 (documents de main intégrés)
