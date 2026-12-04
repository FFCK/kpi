# api2 : contrôleurs sans test d'intégration

Status: ready-for-agent
Blocked by: —

Spec : [TEST_COVERAGE_STRATEGY.md](../../../DOC/developer/in-progress/TEST_COVERAGE_STRATEGY.md)

Lister les contrôleurs de `src/Controller/` absents de `tests/Integration/` (48 contrôleurs, ~50 fichiers d'intégration) et les couvrir par ordre de risque : auth, écritures `Admin*`, exports. Cible : ≥ 60 % sur `src/Controller/`.

## Comments

### 02/12/2026 — premier passage (branche `claude/api2-tests-controleurs`)

Couverture mesurée en local (PHP 8.3 + PCOV, fixtures CI) : api2 58,6 % → **70,0 %** (plancher relevé à 69,5),
`src/Controller/` 30,6 % → **54,9 %**. Les 11 contrôleurs à 0 % sont couverts, plus deux à faible couverture :

| Groupe | Contrôleurs | Fichier de test |
|---|---|---|
| Auth | AdminAuthMandate, AdminUsers (9,9 % → couvert) | `AdminAuthMandateTest`, `AdminUsersTest` |
| Écritures Admin* | AdminGroups, AdminEvent, AdminEventWorker, AdminClubs, AdminCompetitionCopy | `Admin{Groups,Event,EventWorker,Clubs,CompetitionCopy}Test` |
| Direct | AdminScoringDisplay, AdminTv, AdminMercure | `Admin{ScoringDisplay,Tv,Mercure}Test` |
| Lectures | AdminFilters, AdminSchema | `Admin{Filters,Schema}Test` |
| Exports | AdminStats (20,7 % → 80,6 %) | `AdminStatsTest` |

Bugs trouvés et corrigés : id du jeton d'incrustation (renvoyait celui de `kp_journal`), `null` passé à
`mb_strtoupper` dans les listes de joueurs. Fixtures : `kp_match.Id` en AUTO_INCREMENT comme la prod, tables `kp_tv`.

Reste pour atteindre 60 % sur `src/Controller/` (couverture actuelle) : AdminGames (8 %), GroupController (10 %),
AdminRefereesPool (10 %), AdminGamedays (11 %), AdminRankings (15 %), AdminCompetitions (17 %), AdminOperations (18 %),
AdminTeams (25 %), ScoringController (36 %).

Écart relevé, non corrigé : `AdminCompetitionCopyController::updateComments` autorise le profil 3 dans son code, mais
le `#[IsGranted('ROLE_ADMIN')]` de la classe le bloque avant (code mort ou droit perdu, à trancher).
