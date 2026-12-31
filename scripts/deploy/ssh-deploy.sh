#!/usr/bin/env bash
#
# ssh-deploy.sh — lance le wrapper de déploiement du VPS depuis GitHub Actions (deploy-preprod.yml,
# deploy-prod.yml).
#
#   SSH_HOST=… SSH_USER=… SSH_PORT=… SSH_KEY=… scripts/deploy/ssh-deploy.sh <preprod|production> <sha> \
#     [--artifacts <dossier local>] [--experimental --branch <branche> --ttl <heures>]
#
# Trois temps, pour distinguer un serveur INJOIGNABLE (rien n'a été touché) d'un déploiement en ÉCHEC :
#   1. sonde : `ssh … true`, jusqu'à CONNECT_TRIES essais espacés de CONNECT_PAUSE s ;
#   2. avec --artifacts (lot L3, DEPLOYMENT_ZERO_DOWNTIME.md § 6.2) : copie des archives construites sur GitHub
#      dans $INCOMING_DIR/<sha>/ (vidé d'abord : un job relancé repart de zéro) ;
#   3. appel du wrapper, une seule fois (il n'est jamais relancé ici : c'est un autre job qui le fait), avec
#      `--artifacts $INCOMING_DIR/<sha>` et les options du mode expérimental. Le wrapper supprime ce dossier.
#
# Écrit dans $GITHUB_OUTPUT : result=ok | unreachable | failed
#   - unreachable : aucune connexion établie, ou archives non copiées : le wrapper n'a pas tourné → le workflow
#     relance dans un NOUVEAU job (autre machine, donc autre IP) et n'ouvre pas de PR de revert ;
#   - failed : le wrapper a tourné et échoué (il a déjà fait son rollback sur le VPS), ou la connexion a été
#     perdue en cours de route → comportement d'échec normal (revert en préprod).
# Code de sortie : 0 si ok, 1 si injoignable, sinon celui de ssh / du wrapper ; 2 si les entrées sont invalides.

set -euo pipefail

INCOMING_DIR="/home/deploy/incoming"
WRAPPER="/home/deploy/deploy-wrapper.sh"
# Mêmes règles que le workflow expérimental et le wrapper (défense en profondeur).
BRANCH_PATTERN='^[A-Za-z0-9._/-]{1,100}$'
TTL_PATTERN='^[0-9]{1,3}$'

refuse() { echo "::error::$*" >&2; exit 2; }

env_name="${1:-}"
sha="${2:-}"
case "$env_name" in preprod|production) ;; *) refuse "environnement invalide : '$env_name'" ;; esac
printf '%s' "$sha" | grep -qE '^[0-9a-f]{40}$' || refuse "SHA invalide : '$sha'"
shift 2

artifacts=""
experimental=0
branch=""
ttl=""
while [ $# -gt 0 ]; do
  case "$1" in
    --artifacts)    [ $# -ge 2 ] || refuse "--artifacts sans dossier"; artifacts="$2"; shift 2 ;;
    --experimental) experimental=1; shift ;;
    --branch)       [ $# -ge 2 ] || refuse "--branch sans valeur"; branch="$2"; shift 2 ;;
    --ttl)          [ $# -ge 2 ] || refuse "--ttl sans valeur"; ttl="$2"; shift 2 ;;
    *) refuse "option inconnue : '$1'" ;;
  esac
done

wrapper_args=("$env_name" "$sha")
if [ -n "$artifacts" ]; then
  [ -d "$artifacts" ] || refuse "dossier d'archives introuvable : '$artifacts'"
  shopt -s nullglob
  archives=("$artifacts"/*)
  shopt -u nullglob
  [ "${#archives[@]}" -gt 0 ] || refuse "dossier d'archives vide : '$artifacts'"
  remote_dir="$INCOMING_DIR/$sha"
  wrapper_args+=(--artifacts "$remote_dir")
fi
if [ "$experimental" = 1 ]; then
  [ "$env_name" = preprod ] || refuse "--experimental est réservé à la préprod"
  printf '%s' "$branch" | grep -qE "$BRANCH_PATTERN" || refuse "branche invalide : '$branch'"
  case "$branch" in *..*) refuse "'..' interdit dans la branche" ;; esac
  if ! printf '%s' "$ttl" | grep -qE "$TTL_PATTERN" || [ "$ttl" -lt 1 ] || [ "$ttl" -gt 168 ]; then
    refuse "TTL invalide : '$ttl' (entier 1-168)"
  fi
  wrapper_args+=(--experimental --branch "$branch" --ttl "$ttl")
elif [ -n "$branch" ] || [ -n "$ttl" ]; then
  refuse "--branch et --ttl n'ont de sens qu'avec --experimental"
fi
for var in SSH_HOST SSH_USER SSH_PORT SSH_KEY; do
  [ -n "${!var:-}" ] || { echo "::error::variable $var vide" >&2; exit 2; }
done

tries="${CONNECT_TRIES:-3}"
pause="${CONNECT_PAUSE:-15}"
output="${GITHUB_OUTPUT:-/dev/null}"

keydir="$(mktemp -d)"
trap 'rm -rf "$keydir"' EXIT
key="$keydir/id"
( umask 077; printf '%s\n' "$SSH_KEY" > "$key" )

# Pas d'empreinte de l'hôte en secret : accept-new équivaut au comportement de l'ancienne action
# (appleboy/ssh-action, sans fingerprint). ServerAlive* détecte une connexion morte pendant le wrapper.
ssh_opts=(-i "$key"
  -o BatchMode=yes -o ConnectTimeout=30 -o StrictHostKeyChecking=accept-new
  -o UserKnownHostsFile="$keydir/known_hosts" -o ServerAliveInterval=30 -o ServerAliveCountMax=6)
ssh_cmd=(ssh -p "$SSH_PORT" "${ssh_opts[@]}" "$SSH_USER@$SSH_HOST")

# IP publique de la machine GitHub : permet de la retrouver dans les journaux du VPS (fail2ban, pare-feu).
runner_ip="$(curl -s --max-time 5 https://api.ipify.org 2>/dev/null || true)"
echo "Machine GitHub : IP publique ${runner_ip:-inconnue}"

attempt=1
until "${ssh_cmd[@]}" true; do
  if [ "$attempt" -ge "$tries" ]; then
    echo "::warning::VPS injoignable en SSH après $tries essais depuis ${runner_ip:-?} : rien n'a été déployé"
    echo "result=unreachable" >> "$output"
    exit 1
  fi
  echo "Connexion SSH impossible (essai $attempt/$tries), nouvel essai dans ${pause} s…"
  sleep "$pause"
  attempt=$((attempt + 1))
done

if [ -n "$artifacts" ]; then
  echo "Copie de ${#archives[@]} fichier(s) d'archives vers $remote_dir"
  if ! "${ssh_cmd[@]}" "rm -rf $remote_dir && mkdir -p $remote_dir" \
      || ! scp -P "$SSH_PORT" "${ssh_opts[@]}" "${archives[@]}" "$SSH_USER@$SSH_HOST:$remote_dir/"; then
    echo "::warning::archives non copiées sur le VPS depuis ${runner_ip:-?} : rien n'a été déployé"
    echo "result=unreachable" >> "$output"
    exit 1
  fi
fi

echo "Connexion SSH établie, lancement du wrapper (${wrapper_args[*]})"
set +e
"${ssh_cmd[@]}" "$WRAPPER" "${wrapper_args[@]}"
code=$?
set -e
if [ "$code" -eq 0 ]; then
  echo "result=ok" >> "$output"
else
  echo "result=failed" >> "$output"
fi
exit "$code"
