#!/usr/bin/env bash
#
# release.sh — versions des apps Nuxt (app2, app3, app4) en préprod / prod, sans coupure.
# Spec : DOC/specs/DEPLOYMENT_ZERO_DOWNTIME.md § 4 (lot L1).
#
# Chaque build est rangé dans sources/<app>/.releases/<id>/ (même contenu que l'ancien .output/) ; la version
# servie est désignée par le lien symbolique sources/<app>/.output -> .releases/<id>, remplacé d'un seul coup
# (« bascule »). nginx et app3 continuent de lire .output. En dev, .output reste un dossier ordinaire : ce script
# n'y est pas utilisé.
#
#   release.sh build    <app> <env> <sha>  construit à côté (conteneur jetable) ; affiche l'<id> sur stdout
#   release.sh adopt    <app>              range un .output « dossier réel » dans .releases/ et crée le lien
#   release.sh activate <app> <id>         bascule .output sur <id> (garde les fichiers _nuxt de la version active)
#   release.sh current  <app>              affiche l'<id> actif (vide si .output n'est pas un lien)
#   release.sh prune    <app>              garde la version active et les 2 plus récentes autres
#
# Lot L3 (§ 6), builds faits sur GitHub :
#   release.sh package  <app> <sha> <dir>     archive sources/<app>/.output dans <dir>/<app>-<sha>.tar.gz, avec un
#                                             RELEASE (app, sha, date) ; affiche le chemin de l'archive
#   release.sh verify   <dir> <sha>           contrôle SHA256SUMS et le RELEASE des trois archives ; ne touche à rien
#   release.sh install  <app> <archive> <sha> range l'archive dans .releases/ (sans bascule) ; affiche l'<id>
#
# <id> = <AAAAMMJJHHMMSS>-<sha12> : l'ordre alphabétique est l'ordre chronologique.
# Journal sur stderr, résultat (id) sur stdout. Variables : KPI_ROOT (racine du dépôt, défaut : celle du script),
# RELEASE_KEEP (défaut 3), NODE_IMAGE (défaut node:22-alpine).

set -euo pipefail

KPI_ROOT="${KPI_ROOT:-$(cd "$(dirname "$(readlink -f "$0")")/../.." && pwd)}"
RELEASE_KEEP="${RELEASE_KEEP:-3}"
NODE_IMAGE="${NODE_IMAGE:-node:22-alpine}"
ASSETS_FILE="ASSETS"
RELEASE_FILE="RELEASE"
SUMS_FILE="SHA256SUMS"
PACKAGED_APPS=(app2 app3 app4)

log() { echo "[release] $*" >&2; }
die() { echo "[release] ❌ $*" >&2; exit 1; }

app_dir() {
  case "$1" in
    app2|app3|app4) echo "$KPI_ROOT/sources/$1" ;;
    *) die "app inconnue : '$1' (attendu : app2 | app3 | app4)" ;;
  esac
}

valid_id() {
  printf '%s' "$1" | grep -qE '^[0-9]{14}-[0-9A-Za-z]+$' || die "id de version invalide : '$1'"
}

# Liste des fichiers _nuxt produits par CETTE version (pas ceux reportés d'une version antérieure) : c'est ce que
# la version suivante reprendra à l'activation, ce qui borne le report à une seule version en arrière.
write_assets() {
  local release="$1"
  if [ -d "$release/public/_nuxt" ]; then
    (cd "$release/public" && find _nuxt -type f | LC_ALL=C sort) > "$release/$ASSETS_FILE"
  else
    : > "$release/$ASSETS_FILE"
  fi
}

# Les builds d'avant ce script tournaient en root : on reprend la propriété (sinon impossible de déplacer ou
# supprimer en tant que deploy). Passe par un conteneur jetable, seul moyen sans sudo.
ensure_owned() {
  local path="$1" uid gid
  uid="$(id -u)"; gid="$(id -g)"
  [ -e "$path" ] || return 0
  if [ -n "$(find "$path" ! -user "$uid" -print -quit 2>/dev/null)" ]; then
    log "reprise de propriété de $path (uid $uid)"
    docker run --rm -v "$(dirname "$path"):/w" alpine chown -R "$uid:$gid" "/w/$(basename "$path")" >&2
  fi
}

valid_full_sha() {
  printf '%s' "$1" | grep -qE '^[0-9a-f]{40}$' || die "SHA invalide : '$1' (attendu : 40 caractères hexadécimaux)"
}

new_id() {
  echo "$(date +%Y%m%d%H%M%S)-${1:0:12}"
}

archive_name() {
  echo "$1-$2.tar.gz"
}

# Valeur d'une clé du RELEASE contenu dans une archive (vide si absente).
archive_release_value() {
  local archive="$1" key="$2"
  tar -xzOf "$archive" "./$RELEASE_FILE" 2>/dev/null | sed -n "s/^$key=//p" | head -n 1
}

# L'archive est bien celle de <app> au commit <sha> : sinon arrêt, rien n'est modifié.
check_archive() {
  local app="$1" archive="$2" sha="$3" found
  [ -f "$archive" ] || die "$app : archive introuvable : $archive"
  found="$(archive_release_value "$archive" app)"
  [ "$found" = "$app" ] || die "$app : l'archive $(basename "$archive") est celle de '${found:-?}'"
  found="$(archive_release_value "$archive" sha)"
  [ "$found" = "$sha" ] || die "$app : l'archive $(basename "$archive") porte le SHA '${found:-?}', pas $sha"
}

current_id() {
  local dir; dir="$(app_dir "$1")"
  if [ -L "$dir/.output" ]; then
    basename "$(readlink "$dir/.output")"
  fi
}

# Remplace le lien .output de façon atomique : à aucun instant il n'est absent.
swap_link() {
  local dir="$1" id="$2"
  ln -sfn ".releases/$id" "$dir/.output.next"
  mv -Tf "$dir/.output.next" "$dir/.output"
}

cmd_adopt() {
  local app="$1" dir id
  dir="$(app_dir "$app")"
  mkdir -p "$dir/.releases"
  if [ -L "$dir/.output" ] || [ ! -e "$dir/.output" ]; then
    return 0
  fi
  ensure_owned "$dir/.output"
  id="$(date +%Y%m%d%H%M%S)-initial"
  mv "$dir/.output" "$dir/.releases/$id"
  swap_link "$dir" "$id"
  write_assets "$dir/.releases/$id"
  log "$app : .output existant rangé dans .releases/$id"
}

cmd_activate() {
  local app="$1" id="$2" dir target active f
  valid_id "$id"
  dir="$(app_dir "$app")"
  target="$dir/.releases/$id"
  [ -d "$target/public" ] || die "$app : version introuvable ou incomplète : $target"
  cmd_adopt "$app"
  active="$(current_id "$app")"
  if [ "$active" = "$id" ]; then
    log "$app : $id déjà active"
    return 0
  fi
  if [ -n "$active" ] && [ -f "$dir/.releases/$active/$ASSETS_FILE" ]; then
    # Un onglet resté sur la version active doit encore trouver ses fichiers JS après la bascule.
    while IFS= read -r f; do
      [ -n "$f" ] || continue
      [ -e "$target/public/$f" ] && continue
      mkdir -p "$(dirname "$target/public/$f")"
      ln "$dir/.releases/$active/public/$f" "$target/public/$f" 2>/dev/null \
        || cp -p "$dir/.releases/$active/public/$f" "$target/public/$f"
    done < "$dir/.releases/$active/$ASSETS_FILE"
  fi
  swap_link "$dir" "$id"
  log "$app : bascule ${active:-∅} → $id"
}

cmd_prune() {
  local app="$1" dir active kept=1 id
  dir="$(app_dir "$app")"
  [ -d "$dir/.releases" ] || return 0
  active="$(current_id "$app")"
  # Builds interrompus.
  find "$dir/.releases" -mindepth 1 -maxdepth 1 -name '.build-*' -exec rm -rf {} +
  while IFS= read -r id; do
    [ "$id" = "$active" ] && continue
    if [ "$kept" -lt "$RELEASE_KEEP" ]; then
      kept=$((kept + 1))
      continue
    fi
    ensure_owned "$dir/.releases/$id"
    rm -rf "${dir:?}/.releases/$id"
    log "$app : version $id supprimée"
  done < <(find "$dir/.releases" -mindepth 1 -maxdepth 1 -type d ! -name '.*' -printf '%f\n' | LC_ALL=C sort -r)
}

cmd_package() {
  local app="$1" sha="$2" out="$3" dir archive stage
  dir="$(app_dir "$app")"
  valid_full_sha "$sha"
  [ -d "$dir/.output/public" ] || die "$app : pas de build dans $dir/.output (lancer nuxt generate / build)"
  mkdir -p "$out"
  archive="$(cd "$out" && pwd)/$(archive_name "$app" "$sha")"
  stage="$(mktemp -d)"
  # shellcheck disable=SC2064 # le chemin est figé maintenant, c'est voulu
  trap "rm -rf '$stage'" EXIT
  printf 'app=%s\nsha=%s\nbuilt_at=%s\n' "$app" "$sha" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > "$stage/$RELEASE_FILE"
  # -h : .output peut être un lien (préprod/prod) ; l'archive contient toujours de vrais fichiers.
  tar -czf "$archive" -h -C "$dir/.output" . -C "$stage" "./$RELEASE_FILE"
  log "$app : archive $(basename "$archive") prête"
  echo "$archive"
}

cmd_verify() {
  local dir="$1" sha="$2" app
  valid_full_sha "$sha"
  [ -f "$dir/$SUMS_FILE" ] || die "$SUMS_FILE absent de $dir"
  (cd "$dir" && sha256sum --check --strict --quiet "$SUMS_FILE" >&2) \
    || die "$SUMS_FILE ne correspond pas aux archives de $dir"
  for app in "${PACKAGED_APPS[@]}"; do
    grep -qE "^[0-9a-f]{64} [ *]$(archive_name "$app" "$sha")\$" "$dir/$SUMS_FILE" \
      || die "$app : $(archive_name "$app" "$sha") absente de $SUMS_FILE"
    check_archive "$app" "$dir/$(archive_name "$app" "$sha")" "$sha"
  done
  log "archives de ${sha:0:12} vérifiées (${PACKAGED_APPS[*]})"
}

cmd_install() {
  local app="$1" archive="$2" sha="$3" dir id work
  dir="$(app_dir "$app")"
  valid_full_sha "$sha"
  check_archive "$app" "$archive" "$sha"
  id="$(new_id "$sha")"
  work="$dir/.releases/.build-$id"
  mkdir -p "$work"
  # shellcheck disable=SC2064 # le chemin est figé maintenant, c'est voulu
  trap "rm -rf '$work'" EXIT
  tar -xzf "$archive" -C "$work" --no-same-owner
  [ -d "$work/public" ] || die "$app : l'archive ne contient pas public/"
  printf 'installed_at=%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" >> "$work/$RELEASE_FILE"
  write_assets "$work"
  mv "$work" "$dir/.releases/$id"
  log "$app : version $id installée depuis $(basename "$archive")"
  echo "$id"
}

# Commande de build, identique à celle des anciennes cibles app*_generate_<env>.
build_command() {
  local app="$1" env="$2"
  case "$app" in
    app2) echo "npm ci && npx dotenv-cli -e .env.$env -- nuxt generate" ;;
    app4) echo "npm ci && npx nuxt generate" ;;
    app3) echo "npm ci && npx nuxt build" ;;
  esac
}

cmd_build() {
  local app="$1" env="$2" sha="$3" dir id work src
  dir="$(app_dir "$app")"
  case "$env" in preprod|production) ;; *) die "environnement inconnu : '$env' (preprod | production)" ;; esac
  printf '%s' "$sha" | grep -qE '^[0-9a-f]{7,40}$' || die "SHA invalide : '$sha'"
  id="$(new_id "$sha")"
  work="$dir/.releases/.build-$id"
  mkdir -p "$work"
  # shellcheck disable=SC2064 # le chemin est figé maintenant, c'est voulu
  trap "rm -rf '$work'" EXIT

  # Copie de travail : le dossier servi n'est jamais touché par le build.
  for src in "$app" $([ "$app" = app3 ] && echo kpi-layer); do
    mkdir -p "$work/$src"
    tar -C "$KPI_ROOT/sources/$src" \
      --exclude=./node_modules --exclude=./.output --exclude=./.output.next \
      --exclude=./.releases --exclude=./.nuxt -cf - . | tar -C "$work/$src" -xf -
  done
  # Annule une dérive locale du lock (même garde-fou que les anciennes cibles app3/app4).
  git -C "$KPI_ROOT" show "HEAD:sources/$app/package-lock.json" > "$work/$app/package-lock.json" 2>/dev/null || true

  log "$app : build $env de ${sha:0:12} (conteneur $NODE_IMAGE)…"
  # Pas de root : les fichiers produits appartiennent à l'utilisateur du déploiement (prune possible ensuite).
  docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -e npm_config_cache=/tmp/.npm \
    -e APP_ENV="$env" -v "$work:/src" -w "/src/$app" "$NODE_IMAGE" \
    sh -c "$(build_command "$app" "$env")" >&2

  [ -d "$work/$app/.output/public" ] || die "$app : le build n'a pas produit .output/public"
  mv "$work/$app/.output" "$dir/.releases/$id"
  printf 'app=%s\nsha=%s\nenv=%s\nbuilt_at=%s\n' "$app" "$sha" "$env" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
    > "$dir/.releases/$id/RELEASE"
  write_assets "$dir/.releases/$id"
  log "$app : version $id prête"
  echo "$id"
}

main() {
  local cmd="${1:-}"
  shift || true
  case "$cmd" in
    build)    [ $# -eq 3 ] || die "usage : release.sh build <app> <env> <sha>"; cmd_build "$@" ;;
    adopt)    [ $# -eq 1 ] || die "usage : release.sh adopt <app>"; cmd_adopt "$@" ;;
    activate) [ $# -eq 2 ] || die "usage : release.sh activate <app> <id>"; cmd_activate "$@" ;;
    current)  [ $# -eq 1 ] || die "usage : release.sh current <app>"; current_id "$@" ;;
    prune)    [ $# -eq 1 ] || die "usage : release.sh prune <app>"; cmd_prune "$@" ;;
    package)  [ $# -eq 3 ] || die "usage : release.sh package <app> <sha> <dir>"; cmd_package "$@" ;;
    verify)   [ $# -eq 2 ] || die "usage : release.sh verify <dir> <sha>"; cmd_verify "$@" ;;
    install)  [ $# -eq 3 ] || die "usage : release.sh install <app> <archive> <sha>"; cmd_install "$@" ;;
    *) die "commande inconnue : '$cmd' (build | adopt | activate | current | prune | package | verify | install)" ;;
  esac
}

main "$@"
