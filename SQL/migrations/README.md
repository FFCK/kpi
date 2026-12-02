# SQL/migrations — historique (dossier gelé)

Ces scripts `.sql` ont créé les tables du scoring live, du site public (CMS, formulaires, médailles), du classement
des clubs, des désignations et des suspensions. Ils ont été appliqués à la main (`make db_migrate file=…`) et restent
là pour l'historique, pour `SQL/fixtures` (la CI et `make api2_test_fixtures` rejouent ceux du site public et du
classement des clubs) et pour `scripts/sync-from-prod.sh`.

## Convention actuelle : migration Doctrine

Toute nouvelle évolution de schéma est une migration Doctrine d'api2, **pas** un fichier ici :

- fichier `sources/api2/migrations/Version<AAAAMMJJHHMMSS>.php` (écrit à la main : les tables CMS n'ont pas
  d'entité, `migrations:diff` ne les voit pas) ;
- SQL **idempotent** (`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`) et un `down()` ;
- jouée automatiquement par le déploiement (preprod / prod, après le dump pré-migration), par la CI (étape
  « Migrations Doctrine sur la base de fixtures ») et par `make api2_test_fixtures` ;
- en dev : `make api2_migrations_migrate` (puis `make api2_restart` si du code api2 a changé : le worker FrankenPHP garde
  le noyau en mémoire).

**Règle de collaboration** : à chaque migration créée, l'assistant indique au propriétaire, dans son message final, la
commande à lancer en local pour tester la fonctionnalité en dev.

Les 21 scripts historiques ne sont pas dans la table `doctrine_migrations` : ne pas les rejouer via Doctrine.
