#!/usr/bin/env bash
# Formation (ticket #28) : génère les squelettes de scénarios Behat d'un ticket GitHub.
#   scripts/formation/behat-generate.sh 11              # écrit features/Formation/ticket-11.feature
#   scripts/formation/behat-generate.sh 11 --dry-run    # affiche le fichier sans l'écrire
#   make behat-generate ISSUE=11 ARGS='--dry-run'       # même chose par make
# C'est l'étape « scénarios » du process agentique, pour les tickets étiquetés « behat » (voir docs/formation/behat.md).
# Le titre et le texte du ticket viennent de la CLI GitHub (gh) : ce sont des données non fiables. Le générateur n'en retient que
# les critères d'acceptation et n'écrit que sous features/.
set -euo pipefail

# gh déduit le dépôt du dossier courant, et docker compose le projet : toujours partir de la racine du dépôt
cd "$(dirname "$0")/../.."

usage() {
    echo "Usage : scripts/formation/behat-generate.sh <numéro de l'issue> [options de formation:behat:generate]" >&2
    exit 2
}

[ "$#" -ge 1 ] || usage
ISSUE="$1"
shift
case "$ISSUE" in
    '' | *[!0-9]*) usage ;;
esac
[ "${#ISSUE}" -le 9 ] || usage
# « 0011 » et « 11 » désignent la même issue (et le même fichier ticket-11.feature)
ISSUE=$((10#$ISSUE))

GH="${GH_CLI:-gh}"
if ! command -v "$GH" > /dev/null 2>&1; then
    echo "La CLI GitHub (gh) est absente : enregistrer le texte du ticket dans un fichier, puis lancer formation:behat:generate <issue> --file=<fichier>." >&2
    exit 1
fi

# Dépôt du ticket : toujours EXPLICITE. Sans -R, gh déduit le dépôt des remotes du dossier courant et peut choisir « upstream »
# (ici Sylius/Sylius-Standard) : il lirait alors le ticket d'un AUTRE dépôt. GH_REPO=propriétaire/dépôt surcharge ; sinon le remote « origin ».
REPO="${GH_REPO:-}"
if [ -z "$REPO" ]; then
    REPO="$(git remote get-url origin 2> /dev/null || true)"
    REPO="${REPO#git@github.com:}"
    REPO="${REPO#ssh://git@github.com/}"
    REPO="${REPO#https://github.com/}"
    REPO="${REPO%/}"
    REPO="${REPO%.git}"
fi
# Propriétaire : lettres, chiffres et tirets, sans commencer par un tiret ; dépôt : lettres, chiffres, point, tiret, tiret bas, hors « . » et « .. »
if ! [[ "$REPO" =~ ^[A-Za-z0-9][A-Za-z0-9-]*/[A-Za-z0-9._-]+$ ]] || [ "${REPO#*/}" = "." ] || [ "${REPO#*/}" = ".." ]; then
    echo "Dépôt GitHub introuvable : le remote « origin » n'est pas un dépôt github.com. Définir GH_REPO=propriétaire/dépôt." >&2
    exit 1
fi
echo "Ticket #$ISSUE du dépôt $REPO" >&2

DC="${DOCKER_COMPOSE:-docker compose}"
# Un seul appel à gh : le titre (première ligne) et le corps viennent du même instantané du ticket.
DATA="$("$GH" issue view "$ISSUE" -R "$REPO" --json title,body --jq '.title, .body')"
NL=$'\n'
TITLE="${DATA%%"$NL"*}"
BODY="${DATA#*"$NL"}"
[ "$DATA" != "$TITLE" ] || BODY=''

# $DC doit se découper en mots (« docker compose ») : pas de guillemets autour. -T : pas de terminal, l'entrée standard porte le texte du ticket.
# shellcheck disable=SC2086
printf '%s\n' "$BODY" | $DC exec -T -e XDEBUG_MODE=off php php bin/console formation:behat:generate "$ISSUE" --file=- --title="$TITLE" "$@"
