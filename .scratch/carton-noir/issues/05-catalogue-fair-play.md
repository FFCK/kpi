# 05: Catalogue des pondérations fair-play

**Status:** resolved

**Blocked by:** None

**What to build:** sortir le barème fair-play (V = 1, J = 2, R = D = 4), aujourd'hui en dur dans deux requêtes de
`AdminStatsController` (`getFairplay`, variante équipe), vers un catalogue `FairPlayRules` versionné par saison
(ADR-0004), testé, avec son descripteur pour le PDF du catalogue des règles. Spec § 6.2.

Décision du 01/12/2026 : le nouveau barème s'appliquera à partir de 2027 mais n'est pas confirmé ; on garde le barème
actuel pour toutes les saisons, il sera ajouté au catalogue (version 2 dès 2027) une fois décidé.

- [x] Barème lu depuis le catalogue ; résultats 2026 inchangés
- [x] Barème décrit dans le PDF du catalogue des règles
- [x] Spec `PAGE_STATISTIQUES.md` et guide `ADMIN_STATISTICS.md` à jour

## Comments
