#!/usr/bin/env bash
# wayout.sh project tag next: an old project takes over the composer.json lines of the next version, then a complete update
p=$1 t=$2 n=$3
unset COMPOSER_NO_AUDIT; composer --version; env | grep ^COMPOSER_ | grep -v AUTH
export APP_SECRET=0123456789abcdef APP_ENV=prod APP_DEBUG=0 DATABASE_URL=sqlite:////tmp/site.db
con() { rm -rf var/cache/prod; for c in list cache:clear lint:container; do o=/out/$1-${c//:/_}.txt; timeout 900 php bin/console $c > $o 2>&1; rc=$?; echo "   $1, $c: exit $rc"; [ $rc = 0 ] || grep -vE '^\s*$|Deprecat' $o | tail -60 | head -8 | cut -c1-400; done; }
git clone -q https://github.com/se7enxweb/$p.git /sites/p && cd /sites/p && git checkout -q $t || exit 1
composer install --no-scripts --no-progress > /out/install.txt 2>&1 || { tail -20 /out/install.txt; exit 1; }
echo "1. $t as published"; con before; \cp config/bundles.php /out/bundles1.php
git checkout -q $n -- composer.json; git diff --cached --stat
composer update --no-scripts --no-progress > /out/update.txt 2>&1; rc=$?; echo "2. composer update with the composer.json of $n: exit $rc"
if [ $rc != 0 ]; then grep -A25 'Problem 1' /out/update.txt | cut -c1-300; composer update --with-all-dependencies --no-scripts --no-progress > /out/update-W.txt 2>&1; echo "   with --with-all-dependencies: exit $?"; exit 1; fi
composer audit --locked > /out/audit.txt 2>&1; echo "   composer audit: exit $?"; grep -E 'CVE|Advisory ID|Package ' /out/audit.txt | cut -c1-160
grep -E 'Unconfiguring' /out/update.txt; echo "--- bundles.php"; diff /out/bundles1.php config/bundles.php
composer show 2>/dev/null | grep -E '^(se7enxweb/(exponential-platform-dxp-core|exponential-platform-dxp|synergy|site-bundle|jms-translation-bundle)|ibexa/jms|netgen/layouts-core) ' | awk '{print "   "$1,$2}'
con after
f=$(git diff --name-only --diff-filter=AM $t $n -- config src templates | grep -v bundles.php); f="$f config/bundles.php"; echo "--- bundles.php of the next version, and the other files it changed:" $f
\cp -r var /tmp/var-after; git checkout -q $n -- $f; echo "3. with these files too"; con files
[ "$(tail -1 /out/files-list.txt)" ] && grep -q 'cache:clear' /out/files-list.txt || exit 1
