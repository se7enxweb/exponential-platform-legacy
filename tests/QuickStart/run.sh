#!/usr/bin/env bash
# Runs the commands of "Quick Start" in README.md, as they stand there, with the template of this checkout and in the
# environment that .env sets, and opens the pages of both kernels. Left out: what the test machine does in its own way
# (nvm, the server of the Symfony CLI) and the lines for the other kind of database.
# tests/QuickStart/run.sh <new folder for the project> [<DATABASE_URL>]
#
# Without DATABASE_URL the project uses the SQLite address of the README. With one (MySQL or MariaDB), the database
# has to exist.
set -u
source=$(cd "$(dirname "$0")/../.." && pwd)
mkdir -p "$1" && cd "$1" || exit 1
url=${2:-}
work=$(mktemp -d)
error_text='\([45][0-9][0-9] [A-Z][A-Za-z ]+\)|(Fatal|Parse) error|Allowed memory size of'
fail=0
error() { echo "::error::$1"; fail=1; }
# Nothing of the test machine's environment reaches the project: its settings come from .env and .env.local only.
clean() { env -i HOME="$HOME" PATH="$PATH" USER="${USER:-runner}" LANG=C.UTF-8 COREPACK_ENABLE_DOWNLOAD_PROMPT=0 "$@" < /dev/null; }

# The template comes from this checkout, with a version that fits the one in the README.
name=$(jq -r .name "$source/composer.json")
repository=$(jq -nc --arg url "$source" --arg n "$name" '{type: "path", url: $url, options: {symlink: false, versions: {($n): "5.0.3.9999"}}}')

# The README names the install command once for MySQL/MariaDB and once for SQLite: only one of them is taken.
if [ -z "$url" ]; then other='^# MySQL/MariaDB:$'; else other='^# SQLite .no separate server'; fi
awk '/^## Quick Start$/ { found = 1 } found && /^```bash$/ { block = 1; next } block && /^```$/ { exit } block' "$source/README.md" \
    | awk -v other="$other" '$0 ~ other { skip = 1; next } /^$/ || /^# / { skip = 0 } !skip' \
    | sed -e ':join' -e '/\\$/{N;s/[[:space:]]*\\\n[[:space:]]*/ /;b join' -e '}' \
    | sed -e 's/[[:space:]][[:space:]]*#.*$//' | grep -vE '^(#|$)' > "$work/commands"
[ "$(wc -l < "$work/commands")" -gt 10 ] || { error 'The quick start was not found in README.md'; exit 1; }
sqlite=$(grep -oE 'DATABASE_URL="sqlite:[^"]*"' "$source/README.md" | head -1)

while IFS= read -r command <&3; do
    run=$command
    case $command in
        'cd '*) cd "${command#cd }" || exit 1; echo "== $command"; continue ;;
        'source '*nvm* | 'mysql '* | 'symfony server:start') echo "-- left out: $command"; continue ;;
        'composer create-project '*) run="$command --repository='$repository'" ;;
        'setfacl '*) run="sudo $command" ;;
    esac
    if clean bash -c "$run" > "$work/output" 2>&1; then
        echo "== $command"
    else
        error "The quick start stops at: $command"
        tail -n 30 "$work/output" | cut -c1-300
        exit 1
    fi
    case $command in
        'composer create-project '*) grep -iE 'advisor|from lock file' "$work/output" | sort -u ;;
        *' .env.local')
            sed -i -e "s/^APP_SECRET=.*/APP_SECRET=$(openssl rand -hex 32)/" -e '/^DATABASE_URL=/d' .env.local
            if [ -n "$url" ]; then
                echo "DATABASE_URL=\"$url\"" >> .env.local
            else
                sed -i 's#^MESSENGER_TRANSPORT_DSN=.*#MESSENGER_TRANSPORT_DSN=sync://#' .env.local
                echo "$sqlite" >> .env.local
            fi
            ;;
    esac
done 3< "$work/commands"

clean php bin/console about | grep -E 'Environment +dev' || error 'The project does not run in the environment dev'
if [ -n "$url" ]; then
    echo "database: ${url%%:*}, ${url##*serverVersion=}"
elif [ -s var/data_dev.db ]; then
    echo "database: SQLite, var/data_dev.db, $(stat -c %s var/data_dev.db) bytes"
else
    error 'var/data_dev.db is missing'
fi

clean php -S 127.0.0.1:8090 -t public > "$work/server" 2>&1 &
server=$!
for _ in $(seq 60); do (exec 3<> /dev/tcp/127.0.0.1/8090) 2> /dev/null && break; sleep 1; done
for path in / / /admin/login /legacy_site/ /legacy_site/user/login /legacy_admin/user/login; do
    code=$(curl -s -L -o "$work/page" -w '%{http_code}' "http://127.0.0.1:8090$path") || true
    if [ "$code" = 200 ] && tail -c 300 "$work/page" | grep -q '</html>' && ! grep -qE "$error_text" "$work/page"; then
        echo "PASS $path $code, $(stat -c %s "$work/page") bytes"
    else
        error "$path answers $code, or the page is not complete"
        grep -oE "$error_text" "$work/page" | head -n 3
        head -c 800 "$work/page"
        echo
    fi
done
[ "$fail" = 0 ] || tail -n 15 var/log/dev.log ezpublish_legacy/var/log/error.log ezpublish_legacy/var/*/log/error.log 2> /dev/null | cut -c1-500
kill "$server"
exit "$fail"
