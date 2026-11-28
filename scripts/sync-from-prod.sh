#!/usr/bin/env bash
# Remplace la base et les médias de CET environnement (préprod ou dev) par ceux de la production.
#
#   make sync_from_prod [yes=1] [dump=<fichier.sql.gz>] [db=0] [media=0] [migrations=0]
#
# 1. Dump      : le plus récent de PROD_SYNC_DUMP_DIR (dump nocturne de vps-manager, 2 h).
# 2. Base      : copie de sécurité de la base actuelle (docker/backups/sync/), puis base
#                supprimée, recréée et réimportée (les DEFINER des vues sont retirés : le
#                compte MariaDB de la prod n'existe pas ici).
# 3. Migrations: fichiers SQL/migrations/*.sql AJOUTÉS entre le commit déployé en prod et HEAD
#                (ce que la prod n'a pas encore), puis migrations Doctrine d'api2.
# 4. Médias    : miroir de PROD_SYNC_MEDIA_PATH dans HOST_MEDIA_PATH (rsync --delete : les
#                fichiers propres à cet environnement disparaissent, comme sa base).
#
# Deux modes, selon PROD_SYNC_SSH (docker/.env) :
#   - vide   : la prod est sur cette machine (préprod sur le VPS ; lancé via `make sync-preprod`
#              de vps-manager, qui fournit les chemins) ;
#   - hôte   : la prod est lue par SSH (poste de dev, ex. PROD_SYNC_SSH=kpi-vps).
#
# Variables (environnement, sinon docker/.env, sinon défaut) :
#   PROD_SYNC_SSH          hôte SSH de la prod (vide = local)
#   PROD_SYNC_DUMP_DIR     /data/backups/kpi/daily
#   PROD_SYNC_MEDIA_PATH   /data/media/kpi
#   PROD_SYNC_REPO         /data/kpi          (checkout de prod → commit déployé)
#   SYNC_YES=1             pas de confirmation ; SYNC_DUMP, SYNC_DB, SYNC_MEDIA, SYNC_MIGRATIONS
#
# rsync est requis des DEUX côtés pour les médias (sur le VPS : sudo apt install rsync).

set -euo pipefail

log()  { printf '\033[1;34m▶\033[0m %s\n' "$*"; }
ok()   { printf '\033[1;32m✔\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m⚠\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31m✖\033[0m %s\n' "$*" >&2; exit 1; }

REPO_ROOT="$(git rev-parse --show-toplevel 2>/dev/null || pwd)"
cd "$REPO_ROOT"
[ -d sources ] && [ -f docker/.env ] || die "À lancer depuis la racine du dépôt KPI (docker/.env introuvable)."

# Lecture d'une variable : environnement d'abord, puis docker/.env (sans le sourcer).
env_get() {
  local key="$1" val=""
  if [ -n "${!key:-}" ]; then printf '%s' "${!key}"; return; fi
  val="$(grep -E "^${key}=" docker/.env | tail -1 | cut -d= -f2- | sed -e 's/^["'\'']//' -e 's/["'\'']$//')" || true
  printf '%s' "$val"
}

APPLICATION_NAME="$(env_get APPLICATION_NAME)"; APPLICATION_NAME="${APPLICATION_NAME:-kpi}"
DB_CONTAINER="$(env_get DB_CONTAINER_NAME)"; DB_CONTAINER="${DB_CONTAINER//\$\{APPLICATION_NAME\}/$APPLICATION_NAME}"
DB_CONTAINER="${DB_CONTAINER:-${APPLICATION_NAME}_db}"
DB_NAME="$(env_get DB_NAME)"
DB_ROOT_PASSWORD="$(env_get DB_ROOT_PASSWORD)"

# Définie (même vide) dans l'environnement = prioritaire : `make sync-preprod` force le mode local
SSH_HOST="${PROD_SYNC_SSH-$(env_get PROD_SYNC_SSH)}"
PROD_DUMP_DIR="$(env_get PROD_SYNC_DUMP_DIR)"; PROD_DUMP_DIR="${PROD_DUMP_DIR:-/data/backups/kpi/daily}"
PROD_MEDIA="$(env_get PROD_SYNC_MEDIA_PATH)"; PROD_MEDIA="${PROD_MEDIA:-/data/media/kpi}"; PROD_MEDIA="${PROD_MEDIA%/}"
PROD_REPO="$(env_get PROD_SYNC_REPO)"; PROD_REPO="${PROD_REPO:-/data/kpi}"; PROD_REPO="${PROD_REPO%/}"

DO_DB="${SYNC_DB:-1}"; DO_MEDIA="${SYNC_MEDIA:-1}"; DO_MIGRATIONS="${SYNC_MIGRATIONS:-1}"
DUMP="${SYNC_DUMP:-}"

# Commande côté prod : en local ou par SSH. Les chemins de config ne contiennent pas d'espaces.
on_prod() {
  if [ -n "$SSH_HOST" ]; then ssh -n -o BatchMode=yes "$SSH_HOST" "$1"; else bash -c "$1"; fi
}
where() { [ -n "$SSH_HOST" ] && printf '%s:%s' "$SSH_HOST" "$1" || printf '%s' "$1"; }

resolve_media_path() {
  local p; p="$(env_get HOST_MEDIA_PATH)"
  [ -n "$p" ] || die "HOST_MEDIA_PATH absent de docker/.env."
  case "$p" in /*) ;; *) p="$REPO_ROOT/docker/${p#./}" ;; esac
  printf '%s' "${p%/}"
}

# mysql_q : requête -e (sans -i : docker exec -i avalerait l'entrée du terminal) ; mysql_in : import par stdin.
mysql_q()  { docker exec    -e MYSQL_PWD="$DB_ROOT_PASSWORD" "$DB_CONTAINER" mariadb -uroot "$@" </dev/null; }
mysql_in() { docker exec -i -e MYSQL_PWD="$DB_ROOT_PASSWORD" "$DB_CONTAINER" mariadb -uroot "$@"; }

# ------------------------------------------------------------------ garde-fous (jamais la prod)
[ "$(pwd -P)" != "$PROD_REPO" ] || die "Ce dépôt EST la production ($PROD_REPO) : synchronisation refusée."
if [ -z "$SSH_HOST" ] && [ -f "$PROD_REPO/docker/.env" ]; then
  prod_app="$(grep -E '^APPLICATION_NAME=' "$PROD_REPO/docker/.env" | tail -1 | cut -d= -f2- | tr -d '"'\''')"
  [ "${prod_app:-kpi}" != "$APPLICATION_NAME" ] \
    || die "APPLICATION_NAME=$APPLICATION_NAME est celui de la prod : les conteneurs seraient ceux de la prod."
fi
MEDIA=""
if [ "$DO_MEDIA" = 1 ]; then
  MEDIA="$(resolve_media_path)"
  if [ -z "$SSH_HOST" ] && [ -d "$MEDIA" ] && [ -d "$PROD_MEDIA" ]; then
    [ "$(cd "$MEDIA" && pwd -P)" != "$(cd "$PROD_MEDIA" && pwd -P)" ] || die "HOST_MEDIA_PATH est le stockage de la prod."
  fi
fi

# ------------------------------------------------------------------ préparation (rien n'est modifié)
if [ -n "$SSH_HOST" ]; then
  on_prod true || die "Connexion SSH à '$SSH_HOST' impossible (clé, ~/.ssh/config ?)."
fi

PENDING=()
if [ "$DO_DB" = 1 ]; then
  [ -n "$DB_NAME" ] && [ -n "$DB_ROOT_PASSWORD" ] || die "DB_NAME ou DB_ROOT_PASSWORD absent de docker/.env."
  [ "$(docker inspect -f '{{.State.Running}}' "$DB_CONTAINER" 2>/dev/null)" = true ] \
    || die "Conteneur $DB_CONTAINER arrêté : lancer d'abord make docker_<env>_up."
  mysql_q -e 'SELECT 1' >/dev/null || die "Connexion root à $DB_CONTAINER refusée (DB_ROOT_PASSWORD ?)."

  if [ -z "$DUMP" ]; then
    DUMP="$(on_prod "ls -1 '$PROD_DUMP_DIR'/*.sql.gz 2>/dev/null | sort | tail -1")"
    [ -n "$DUMP" ] || die "Aucun dump dans $(where "$PROD_DUMP_DIR")."
  fi

  if [ "$DO_MIGRATIONS" = 1 ]; then
    prod_commit="$(on_prod "git -C '$PROD_REPO' rev-parse HEAD" 2>/dev/null)" || prod_commit=""
    # Fetch seulement en dev : le clone préprod appartient au déploiement (deploy-wrapper.sh)
    if [ -n "$SSH_HOST" ] && [ -n "$prod_commit" ] && ! git cat-file -e "${prod_commit}^{commit}" 2>/dev/null; then
      git fetch --quiet --tags origin 2>/dev/null || true
    fi
    if [ -n "$prod_commit" ] && git cat-file -e "${prod_commit}^{commit}" 2>/dev/null; then
      mapfile -t PENDING < <(git diff --name-only --diff-filter=A "$prod_commit" HEAD -- 'SQL/migrations/*.sql' | sort)
    else
      warn "Commit de prod introuvable (${prod_commit:-$(where "$PROD_REPO") illisible}) : migrations SQL à appliquer à la main."
      prod_commit=""
    fi
  fi
fi

if [ "$DO_MEDIA" = 1 ]; then
  command -v rsync >/dev/null 2>&1 || die "rsync requis sur cette machine."
  if [ -n "$SSH_HOST" ]; then
    on_prod 'command -v rsync >/dev/null' || die "rsync absent sur $SSH_HOST : sudo apt install rsync (sur le VPS)."
  fi
  on_prod "test -d '$PROD_MEDIA/img'" || die "$(where "$PROD_MEDIA/img") introuvable."
fi

# ------------------------------------------------------------------ récapitulatif + confirmation
echo
echo "Synchronisation depuis la production → ${APPLICATION_NAME} ($REPO_ROOT)"
if [ "$DO_DB" = 1 ]; then
  echo "  Base      : $DB_NAME ($DB_CONTAINER) ÉCRASÉE par $(where "$DUMP")"
  if [ "$DO_MIGRATIONS" = 1 ]; then
    [ -n "${prod_commit:-}" ] && echo "  Prod      : $(git log -1 --format='%h %s' "$prod_commit" | cut -c1-70)"
    if [ -z "${prod_commit:-}" ]; then
      echo "  Migrations: SQL NON détectées (commit de prod inconnu) ; Doctrine ensuite"
    elif [ ${#PENDING[@]} -gt 0 ]; then
      echo "  Migrations: ${#PENDING[@]} fichier(s) SQL absents de la prod, puis Doctrine :"
      printf '              %s\n' "${PENDING[@]}"
    else
      echo "  Migrations: aucune migration SQL en attente ; Doctrine ensuite"
    fi
  fi
fi
[ "$DO_MEDIA" = 1 ] && echo "  Médias    : $MEDIA ← miroir de $(where "$PROD_MEDIA") (fichiers en trop SUPPRIMÉS)"
echo
if [ "${SYNC_YES:-}" != 1 ]; then
  read -r -p "Tapez YES pour continuer : " answer
  [ "$answer" = YES ] || { echo "Annulé."; exit 1; }
fi

# ------------------------------------------------------------------ base
if [ "$DO_DB" = 1 ]; then
  if [ -n "$SSH_HOST" ]; then
    local_dump="docker/backups/prod/$(basename "$DUMP")"
    mkdir -p "$(dirname "$local_dump")"
    if [ ! -s "$local_dump" ]; then
      log "Téléchargement de $(basename "$DUMP")..."
      scp -q -o BatchMode=yes "$SSH_HOST:$DUMP" "$local_dump.part" && mv "$local_dump.part" "$local_dump"
    fi
    # On ne garde que les 3 derniers dumps téléchargés
    ls -1 docker/backups/prod/*.sql.gz | sort | head -n -3 | xargs -r rm -f
    DUMP="$local_dump"
  fi
  [ -f "$DUMP" ] || die "Dump introuvable : $DUMP"
  gzip -t "$DUMP" || die "Dump corrompu : $DUMP"

  safety="(aucune : la base n'existait pas)"
  if [ -n "$(mysql_q -N -e "SHOW DATABASES LIKE '$DB_NAME'")" ]; then
    mkdir -p docker/backups/sync
    safety="docker/backups/sync/${DB_NAME}_avant-sync_$(date +%Y%m%d-%H%M%S).sql.gz"
    log "Copie de sécurité de la base actuelle → $safety"
    docker exec -e MYSQL_PWD="$DB_ROOT_PASSWORD" "$DB_CONTAINER" mariadb-dump -uroot "$DB_NAME" </dev/null | gzip > "$safety" \
      || { rm -f "$safety"; die "Copie de sécurité en échec : rien n'a été modifié."; }
    ls -1 docker/backups/sync/"${DB_NAME}"_avant-sync_*.sql.gz | sort | head -n -3 | xargs -r rm -f
  fi

  read -r cs coll < <(mysql_q -N -e "SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$DB_NAME'") || true
  log "Recréation de $DB_NAME (${cs:-utf8mb4} / ${coll:-utf8mb4_unicode_ci}) et import du dump..."
  mysql_q -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET ${cs:-utf8mb4} COLLATE ${coll:-utf8mb4_unicode_ci}"
  zcat "$DUMP" | sed -E 's/DEFINER=`[^`]*`@`[^`]*`//g' | mysql_in "$DB_NAME" \
    || die "Import en échec. Base précédente : zcat $safety | docker exec -i -e MYSQL_PWD=<DB_ROOT_PASSWORD> $DB_CONTAINER mariadb -uroot $DB_NAME"
  ok "Base importée ($(mysql_q -N -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB_NAME'") tables)."

  if [ "$DO_MIGRATIONS" = 1 ]; then
    for f in "${PENDING[@]}"; do
      log "Migration $f"
      mysql_in "$DB_NAME" < "$f" || die "Migration $f en échec (les suivantes n'ont pas été appliquées)."
    done
    if [ "${SYNC_DOCTRINE:-1}" = 1 ]; then
      if [ "$(docker inspect -f '{{.State.Running}}' "${APPLICATION_NAME}_api2" 2>/dev/null)" = true ]; then
        docker exec "${APPLICATION_NAME}_api2" php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration \
          || die "Migrations Doctrine en échec."
      else
        warn "${APPLICATION_NAME}_api2 arrêté : lancer ensuite make api2_migrations_migrate."
      fi
    fi
    ok "Migrations appliquées."
  fi
fi

# ------------------------------------------------------------------ médias
if [ "$DO_MEDIA" = 1 ]; then
  mkdir -p "$MEDIA"
  log "Médias : $(where "$PROD_MEDIA") → $MEDIA"
  # En dev, ni propriétaire ni groupe (www-data) : ceux du poste suffisent
  rsync -a --delete ${SSH_HOST:+-z --no-owner --no-group} --info=stats1 "$(where "$PROD_MEDIA")/" "$MEDIA/"
  ok "Médias synchronisés."
  scripts/media/media.sh status || warn "Montages incomplets : voir ci-dessus."
fi

echo
ok "Synchronisation terminée."
