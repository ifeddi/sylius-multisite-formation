#!/usr/bin/env bash
# Formation (ticket #28) : test de scripts/formation/behat-generate.sh avec une fausse CLI « gh » et un faux « docker compose » (aucun réseau, aucun Docker).
#   bash tests/Formation/Scripts/behat-generate-test.sh
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
SCRIPT="$ROOT/scripts/formation/behat-generate.sh"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
mkdir "$WORK/bin"

# Fausse CLI gh (placée en tête du PATH) : « issue view N --json title,body --jq ... » rend FAKE_TITLE sur la première ligne puis FAKE_BODY ; FAKE_GH_RC fait échouer l'appel.
cat > "$WORK/bin/gh" <<'EOF'
#!/usr/bin/env bash
printf '%s\n' "$*" >> "$FAKE_GH_LOG"
[ "${FAKE_GH_RC:-0}" = "0" ] || exit "$FAKE_GH_RC"
case "$*" in
    *"--json title,body"*) printf '%s\n%s\n' "$FAKE_TITLE" "$FAKE_BODY" ;;
    *) exit 99 ;;
esac
EOF
chmod +x "$WORK/bin/gh"

# Faux « docker compose » : journalise un argument par ligne (FAKE_LOG) et recopie l'entrée standard (FAKE_STDIN).
cat > "$WORK/fake-compose" <<'EOF'
#!/usr/bin/env bash
printf '%s\n' "$@" > "$FAKE_LOG"
cat > "$FAKE_STDIN"
EOF
chmod +x "$WORK/fake-compose"

FAILURES=0
check() { # $1 = description, $2 = attendu, $3 = obtenu
    if [ "$2" = "$3" ]; then
        echo "ok   - $1"
    else
        echo "FAIL - $1"
        echo "       attendu : $2"
        echo "       obtenu  : $3"
        FAILURES=$((FAILURES + 1))
    fi
}

run() { # exécute le script avec la fausse gh en tête du PATH
    rm -f "$WORK/exec.log" "$WORK/stdin.txt" "$WORK/gh.log"
    PATH="$WORK/bin:$PATH" GH_REPO="${GH_REPO-acme/widgets}" DOCKER_COMPOSE="$WORK/fake-compose" FAKE_LOG="$WORK/exec.log" FAKE_STDIN="$WORK/stdin.txt" FAKE_GH_LOG="$WORK/gh.log" \
        FAKE_TITLE="${FAKE_TITLE-Titre du ticket}" FAKE_BODY="${FAKE_BODY-Corps du ticket}" bash "$SCRIPT" "$@" > "$WORK/stdout" 2> "$WORK/stderr"
}
exec_called() { [ -f "$WORK/exec.log" ] && echo présent || echo absent; }
joined() { tr '\n' ' ' < "$WORK/exec.log" | sed 's/ $//'; }

# 1. Cas nominal : le titre et le corps du ticket viennent de gh, le corps passe par l'entrée standard
run 11
check "code de retour 0" "0" "$?"
check "commande du générateur lancée dans le conteneur" "exec -T -e XDEBUG_MODE=off php php bin/console formation:behat:generate 11 --file=- --title=Titre du ticket" "$(joined)"
check "le titre est un seul argument" "1" "$(grep -c '^--title=Titre du ticket$' "$WORK/exec.log")"
check "le corps du ticket est transmis par l'entrée standard" "Corps du ticket" "$(cat "$WORK/stdin.txt")"
check "gh est appelé UNE seule fois, sur un dépôt EXPLICITE (titre et corps du même instantané)" "issue view 11 -R acme/widgets --json title,body --jq .title, .body" "$(cat "$WORK/gh.log")"
check "le dépôt utilisé est annoncé" "Ticket #11 du dépôt acme/widgets" "$(cat "$WORK/stderr")"

# 1b. Corps multiligne, ticket sans corps, zéros de tête, numéro trop long
FAKE_BODY=$'ligne 1\n\nligne 3 avec "guillemets" et $HOME' run 11
check "corps multiligne transmis intact" $'ligne 1\n\nligne 3 avec "guillemets" et $HOME' "$(cat "$WORK/stdin.txt")"
FAKE_BODY='' run 11
check "ticket sans corps : code de retour 0" "0" "$?"
run 0011
check "zéros de tête : « 0011 » devient l'issue 11" "exec -T -e XDEBUG_MODE=off php php bin/console formation:behat:generate 11 --file=- --title=Titre du ticket" "$(joined)"
run 1234567890
check "numéro de plus de 9 chiffres refusé (code 2)" "2" "$?"

# 2. Les options sont transmises au générateur
run 11 --dry-run --force
check "options transmises" "--dry-run --force" "$(joined | sed 's/.*--title=Titre du ticket //')"

# 3. Un titre qui ressemble à du shell n'est jamais interprété
FAKE_TITLE='$(touch '"$WORK"'/PWNED) ; `id` "x" $HOME' run 11
check "titre hostile : code de retour 0" "0" "$?"
check "titre hostile transmis tel quel, sans exécution" "--title=\$(touch $WORK/PWNED) ; \`id\` \"x\" \$HOME" "$(grep '^--title=' "$WORK/exec.log")"
check "titre hostile : aucune commande exécutée" "absent" "$([ -e "$WORK/PWNED" ] && echo présent || echo absent)"

# 4. Numéro d'issue invalide : erreur d'usage (2), ni gh ni compose appelés
for bad in abc 1.5 '11;touch' '-1' ''; do
    run "$bad"
    check "numéro invalide « $bad » : code de retour 2" "2" "$?"
    check "numéro invalide « $bad » : aucun appel" "absent|absent" "$(exec_called)|$([ -f "$WORK/gh.log" ] && echo présent || echo absent)"
done
rm -f "$WORK/exec.log" "$WORK/gh.log"
PATH="$WORK/bin:$PATH" bash "$SCRIPT" > /dev/null 2> "$WORK/stderr"
check "sans argument : code de retour 2 et message d'usage" "2:oui" "$?:$(grep -q 'Usage' "$WORK/stderr" && echo oui || echo non)"

# 4b. Dépôt du ticket : jamais déduit par gh (un remote « upstream » ferait lire l'issue d'un AUTRE dépôt). Le script est copié dans un faux dépôt
#     (il se place à la racine de son dépôt) avec un remote « origin » et un remote « upstream ».
FAKE_REPO="$WORK/repo"
mkdir -p "$FAKE_REPO/scripts/formation"
cp "$SCRIPT" "$FAKE_REPO/scripts/formation/behat-generate.sh"
git init -q "$FAKE_REPO"
git -C "$FAKE_REPO" remote add upstream git@github.com:Sylius/Sylius-Standard.git
run_in_fake_repo() { # $1 = URL du remote origin
    git -C "$FAKE_REPO" remote remove origin 2> /dev/null
    git -C "$FAKE_REPO" remote add origin "$1"
    rm -f "$WORK/exec.log" "$WORK/gh.log"
    PATH="$WORK/bin:$PATH" DOCKER_COMPOSE="$WORK/fake-compose" FAKE_LOG="$WORK/exec.log" FAKE_STDIN="$WORK/stdin.txt" FAKE_GH_LOG="$WORK/gh.log"         FAKE_TITLE="Titre" FAKE_BODY="Corps" bash "$FAKE_REPO/scripts/formation/behat-generate.sh" 11 > "$WORK/stdout" 2> "$WORK/stderr"
}
for url in git@github.com:ifeddi/sylius-multisite-formation.git https://github.com/ifeddi/sylius-multisite-formation.git ssh://git@github.com/ifeddi/sylius-multisite-formation ; do
    run_in_fake_repo "$url"
    check "remote origin $url : dépôt déduit de origin, jamais d'upstream" "issue view 11 -R ifeddi/sylius-multisite-formation --json title,body --jq .title, .body" "$(cat "$WORK/gh.log")"
done
run_in_fake_repo "https://gitlab.com/acme/widgets.git"
check "remote origin hors github.com : code de retour 1" "1" "$?"
check "remote origin hors github.com : gh n'est jamais appelé" "absent" "$([ -f "$WORK/gh.log" ] && echo présent || echo absent)"
check "remote origin hors github.com : message explicite (GH_REPO)" "oui" "$(grep -q 'GH_REPO' "$WORK/stderr" && echo oui || echo non)"
git -C "$FAKE_REPO" remote remove origin
rm -f "$WORK/gh.log"
PATH="$WORK/bin:$PATH" DOCKER_COMPOSE="$WORK/fake-compose" FAKE_LOG="$WORK/exec.log" FAKE_STDIN="$WORK/stdin.txt" FAKE_GH_LOG="$WORK/gh.log" bash "$FAKE_REPO/scripts/formation/behat-generate.sh" 11 > /dev/null 2> "$WORK/stderr"
check "aucun remote origin : code de retour 1, gh jamais appelé" "1:absent" "$?:$([ -f "$WORK/gh.log" ] && echo présent || echo absent)"
for bad in 'a b' 'x;y' 'sansbarre' 'a/b/c' '../x' '$(id)/x'; do
    GH_REPO="$bad" run 11
    check "GH_REPO invalide « $bad » : code de retour 1" "1" "$?"
    check "GH_REPO invalide « $bad » : gh jamais appelé" "absent" "$([ -f "$WORK/gh.log" ] && echo présent || echo absent)"
done
GH_REPO="acme/widgets" run 11
check "GH_REPO explicite : utilisé tel quel" "issue view 11 -R acme/widgets --json title,body --jq .title, .body" "$(cat "$WORK/gh.log")"

# 5. gh absent : message clair, code 1, rien n'est lancé (GH_CLI désigne une commande qui n'existe pas)
rm -f "$WORK/exec.log"
GH_CLI="gh-inexistant-$$" DOCKER_COMPOSE="$WORK/fake-compose" FAKE_LOG="$WORK/exec.log" FAKE_STDIN="$WORK/stdin.txt" bash "$SCRIPT" 11 > /dev/null 2> "$WORK/stderr"
check "gh absent : code de retour 1" "1" "$?"
check "gh absent : message explicite" "oui" "$(grep -q 'CLI GitHub (gh) est absente' "$WORK/stderr" && echo oui || echo non)"
check "gh absent : le conteneur n'est pas appelé" "absent" "$(exec_called)"

# 6. gh échoue (issue introuvable, pas de réseau) : le script s'arrête, rien n'est lancé
FAKE_GH_RC=1 run 11
check "gh en échec : code de retour non nul" "non nul" "$([ "$?" -ne 0 ] && echo 'non nul' || echo 'nul')"
check "gh en échec : le conteneur n'est pas appelé" "absent" "$(exec_called)"

# 7. Le code de retour du générateur est propagé
cat > "$WORK/fake-compose" <<'EOF'
#!/usr/bin/env bash
cat > /dev/null
exit 3
EOF
run 11
check "code de retour du générateur propagé" "3" "$?"

if [ "$FAILURES" -gt 0 ]; then
    echo "$FAILURES test(s) en échec"
    exit 1
fi
echo "Tous les tests passent."
