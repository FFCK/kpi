# Spécification - Carton noir et carton rouge simple (hors legacy)

## Statut : ✅ IMPLÉMENTÉE (2026-12-01) — à déployer

**Tickets** : `.scratch/carton-noir/`
**Origine** : règlement 2027-2030. Le carton rouge pour cumul devient un **carton rouge simple** ; le carton rouge
définitif devient le **carton noir**.
**Déjà fait** : console de scoring app4 (`pages/games/[id]/scoring.vue`, `components/scoring/*`, `utils/scoringRules.ts`,
`src/Scoring/ScoringRules.php`), cumuls de cartons (`src/Discipline/SuspensionCatalog.php`, qui nomme déjà `D` « noir »).
**Décision d'architecture** : [ADR-0002](../developer/reference/adr/0002-plus-d-evolution-du-legacy.md) (pas d'évolution du legacy).
**Vocabulaire** : [GLOSSARY.md](../../GLOSSARY.md)

---

## 1. Objectif

Toutes les surfaces **non legacy** de KPI affichent les cartons avec les appellations et apparences du règlement 2027 :

| Code BDD `kp_match_detail.Id_evt_match` | Avant (affichage actuel) | Après |
|---|---|---|
| `V` | vert | vert (inchangé) |
| `J` | jaune | jaune (inchangé) |
| `R` | rouge posé sur un jaune (« rouge pour cumul ») | **rouge simple** |
| `D` | rouge marqué « D » / « E », « Rouge définitif », « RD » / « RE » | **noir**, « Carton noir » / « Black card » |

## 2. Décisions de cadrage

| Sujet | Décision |
|---|---|
| Saison | **Aucune distinction de saison** (décision du 01/12/2026) : le nouvel affichage s'applique aussi aux matchs déjà joués. Un `D` de 2024 s'affiche en carton noir. |
| Données | **Aucune migration** : les codes `V`, `J`, `R`, `D` restent stockés tels quels ; `D` = noir. Les requêtes de comptage ne changent pas. |
| Clés d'API | Les clés JSON existantes (`red_cards`, `exclusions`, `red_final`, `rougesDefinitifs`, `rougeDefinitif`…) sont **conservées** pour ne casser aucun client ; seuls les libellés et les visuels changent. Un renommage éventuel fera l'objet d'un ticket séparé. |
| Abréviations | **FR : V, J, R, N** · **EN : G, Y, R, B** (Green, Yellow, Red, Black). |
| Legacy | **Hors périmètre** : pages publiques `kp*.php`, admin `admin/*.php`, PDF `admin/Feuille*.php`, overlays `sources/live/`. Ils gardent l'ancien affichage (ADR-0002). |
| Incrustations | Les incrustations du **nouveau système de scoring** (app4 `pages/live/overlay.vue`, `pages/games/[id]/scoreboard.vue`, `shotclock.vue`) **sont dans le périmètre**. |
| Fair-play | Barème **inchangé** (V = 1, J = 2, R = D = 4), sorti dans le catalogue `FairPlayRules` (§ 6.2). Un barème 2027 est envisagé, non décidé. |

## 3. Visuels

Un pictogramme de carton par application, utilisé partout dans cette application :

- **app2** : `components/GameEventIcon.vue` (déjà paramétré par code), réutilisé par `GameSheet.vue` et `TeamPlayerStats.vue`
  à la place des `div` en dur dans les en-têtes de colonnes.
- **app3** : un composant de pictogramme de carton (kpi-layer si app2 doit le partager plus tard, sinon app3).
- **app4** : `components/scoring/EventIcon.vue` (déjà conforme) réutilisé hors scoring.
- **PDF** : variables CSS de `api2/assets/pdf/pdf.css`.

Règles de rendu :

| Code | Rendu |
|---|---|
| `R` | Un seul rectangle rouge, sans jaune derrière, sans lettre. |
| `D` | Un rectangle **noir**, sans lettre, avec un liseré clair pour rester visible sur fond sombre (thème sombre, overlays). |
| Accessibilité | Le pictogramme est `aria-hidden` ; le libellé texte (« Carton noir », « Black card ») est porté par `aria-label`, `sr-only` ou `title`, comme aujourd'hui. |

## 4. Surfaces et changements attendus

### 4.1 app2 (résultats publics)

| Fichier | Changement |
|---|---|
| `components/GameEventIcon.vue` | `R` rouge simple ; `D` noir sans « E » ; commentaire « D = black card ». |
| `components/GameSheet.vue` | En-têtes de colonnes des deux équipes (rouge simple, noir), via `GameEventIcon`. |
| `components/TeamPlayerStats.vue` | Idem. |
| `i18n/locales/*.json` | Libellés éventuels de carton rouge définitif → carton noir. |

### 4.2 app3 (site public)

| Fichier | Changement |
|---|---|
| `components/team/TeamRoster.vue` | Colonne `red_final` : pictogramme noir (au lieu de `bg-kpi-red-900`). |
| `i18n/locales/fr.json` / `en.json` | `teams.col.redFinal` : « Cartons noirs » / « Black cards ». |

### 4.3 app4 (hors console de scoring, déjà faite)

| Fichier | Changement |
|---|---|
| `pages/stats/index.vue` + i18n `stats.columns.rouge_definitif` | « Noir » / « Black ». |
| `pages/athletes/index.vue` + i18n `athletes.participations.matchs.rouge_def` | « N » ou « Noir » / « B » ou « Black » ; fond de colonne neutre foncé au lieu du fond « danger ». |
| `utils/medals.ts`, pages médailles | Libellés et couleurs du code `D`, s'il y en a. |
| Incrustations `pages/live/overlay.vue`, `pages/games/[id]/scoreboard.vue`, `shotclock.vue` | **Rien à changer** : elles n'affichent un carton que sous forme de pénalité en cours, et le carton noir ne crée pas de pénalité (`ScoringRules::cardCreatesPenaltyClock`) ; les faits de match (derniers buts et cartons) n'y sont pas encore affichés (PAGE_INCRUSTATION § 8). Quand ils le seront, `D` suivra le § 3. |
| `pages/medals/index.vue` | Les cartons des seuils (`permanentCards`) sont montrés avec leur pictogramme (`ScoringEventIcon`). |

### 4.4 PDF Gotenberg (api2)

| Fichier | Changement |
|---|---|
| `config/pdf/labels.yaml` | `scoresheet.card_black` et `cards.black` (ex-`definitive`) : **`N` / `B`** ; `scoresheet.card_green` / `cards.green` restent `V` / `G`, `card_yellow` / `yellow` `J` / `Y`, `card_red` / `red` `R` / `R`. |
| `assets/pdf/pdf.css` | `--pdf-card-black` = encre du thème, lettre couleur papier, dans les deux palettes ; en-têtes `pdf-card--black` et `pdf-sheet__card--black` en noir. |
| `src/Pdf/Scoresheet/ScoresheetSheet.php`, `src/Pdf/Document/CardsDocument.php` | Clés internes `definitive` renommées `black` (colonnes `a_black` / `b_black`). |
| `src/Scoring/ScoringRulesDescriber.php`, catalogue PDF des règles | Vérifier que le libellé du code `D` est « carton noir ». |

### 4.5 api2 (données)

Aucun changement de calcul. Libellés et commentaires seulement : `AdminStatsController`, `AdminAthletesController`
(commentaires « rouge définitif »).

### 4.6 Documentation

`DOC/specs/PAGE_ATHLETES.md`, `DOC/developer/reference/API2_ENDPOINTS.md`, `GLOSSARY.md` (entrée « Pénalité » :
« rouge définitif » → « carton noir »), guides utilisateur concernés.

## 5. Critères d'acceptation

| Id | Critère |
|---|---|
| **CN-01** | Sur la feuille de match app2, un `R` s'affiche en rectangle rouge simple (pas de jaune) et un `D` en rectangle noir sans lettre, quelle que soit la saison du match. |
| **CN-02** | Les en-têtes de colonnes des cartons d'app2 (feuille de match, stats d'équipe) montrent rouge simple et noir. |
| **CN-03** | Sur app3, la colonne `D` de l'effectif d'une équipe a un pictogramme noir et le libellé accessible « Cartons noirs » (fr) / « Black cards » (en). |
| **CN-04** | Dans app4 Statistiques et Athlètes, la colonne du code `D` est titrée « Noir » / « Black » (ou abrégée « N » / « B ») ; plus aucun « Rouge déf. », « Rouge D. », « Excl. Red » ni « Red D. ». |
| **CN-05** | Sur la feuille de match PDF et le PDF de suivi des cartons, les colonnes sont titrées **V J R N** en français et **G Y R B** en anglais ; la colonne N/B est noire. |
| **CN-06** | Les incrustations du nouveau scoring n'affichent jamais de carton rouge sur jaune ni de rouge définitif (sans objet aujourd'hui : `D` ne crée pas de pénalité, § 4.3). |
| **CN-07** | Les nombres affichés (cartons par joueur, par équipe, stats) sont identiques avant et après le changement pour un même jeu de données. |
| **CN-08** | Les réponses JSON de l'API gardent les mêmes clés qu'avant. |
| **CN-09** | Aucune page legacy (`kp*.php`, `admin/*.php`, `admin/Feuille*.php`, `sources/live/`) n'est modifiée. |
| **CN-10** | Aucun texte non legacy (code, i18n, PDF, doc) ne mentionne plus « rouge définitif » / « definitive red » pour le code `D`, hors historique (archives, journal). |
| **CN-11** | Suites de tests api2 (PHPUnit + PHPStan), app2, app3, app4 vertes ; les tests de rendu couvrent CN-01, CN-03, CN-05 et CN-06. |

## 6. Hors périmètre et points liés

### 6.1 Classement national des clubs 2026

Le moteur du classement des clubs (`src/ClubRanking/`, [PAGE_CLASSEMENT_NATIONAL_CLUBS.md](PAGE_CLASSEMENT_NATIONAL_CLUBS.md))
**ne lit aucun carton** : barème de l'annexe 7 (participation, organisation, implication, résultats). Ce changement
ne touche ni les données ni aucun calcul : **aucun impact** sur le classement 2026, publié ou non.

### 6.2 Fair-play

Le score fair-play des statistiques app4 (`AdminStatsController::getFairplay` et sa variante par équipe) pondérait
**V = 1, J = 2, R = 4, D = 4** en dur dans deux requêtes SQL, sans règle métier documentée. Il est désormais lu dans le
catalogue **`App\Discipline\FairPlayRules`** ([ADR-0004](../developer/reference/adr/0004-regles-metier-en-catalogues-api2.md)),
versionné par saison et décrit dans le PDF du catalogue des règles (`catalog=fair-play`).

| Décision (01/12/2026) | |
|---|---|
| Barème en vigueur | Version 1 (barème historique), **toutes les saisons**, 2027 compris : V = 1, J = 2, R = 4, N = 4. |
| Barème 2027 | Envisagé mais **non confirmé**. S'il est décidé, il s'ajoute comme **version 2 commençant en 2027** dans `FairPlayRules::versions()` (les saisons antérieures gardent la version 1), avec son test. |
| Résultats | Inchangés : l'expression SQL générée donne les mêmes points que l'ancienne requête. |

La médaille de match `fair_play` (aucun carton dans le match) n'est pas concernée.

### 6.3 Coexistence avec le legacy

Tant que les pages legacy restent en ligne, un même `D` s'y affiche encore en « rouge définitif » et un `R` en rouge
sur jaune. C'est accepté (ADR-0002) ; ces pages disparaissent avec la bascule d'app3 et la console de scoring.
