# api2 : PHPStan niveau 3 → 5

Status: resolved
Blocked by: —

Spec : [TEST_COVERAGE_STRATEGY.md](../../../DOC/developer/in-progress/TEST_COVERAGE_STRATEGY.md)

Palier par palier (`phpstan.dist.neon`) : figer un baseline (`composer phpstan-baseline`), monter d'un niveau, vider le baseline. Un commit par palier.

## Comments

Livré sur `claude/api2-phpstan-niveau-5` : un commit par palier (3 → 4 : 35 findings, dont un vrai bug de barème
par défaut en confrontation directe, extrait dans `App\Competition\PointsScale` ; 4 → 5 : 5 findings). Aucun
baseline résiduel. Level 6 donne ~240 findings (types de tableaux manquants surtout) : hors périmètre.
Couverture api2 mesurée en local à 58,6 % : plancher relevé de 50,9 à 58 (ticket 08).
