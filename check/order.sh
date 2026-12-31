#!/usr/bin/env bash
# order.sh tag case: the way out for a project with user v6.0.0.2, over a container built for production before it, security check of Composer on
tag=$1 case=$2; cd "$(dirname "$0")"; H=$PWD
export APP_SECRET=0123456789abcdef APP_ENV=prod APP_DEBUG=0 DATABASE_URL=sqlite:////tmp/site.db
run() { n=$((n+1)); o=/out/$n.txt; "$@" > "$o" 2>&1; rc=$?; echo "   $*: exit $rc"; [ $rc = 0 ] || grep -vE '^\s*$|Deprecat' "$o" | grep -m6 -iE 'extension able|Argument|exception|error|must|no such|does not|not found|advisor|insecure' | cut -c1-400 | sed 's/^/      /'; return $rc; }
versions() { composer show --no-ansi 2>/dev/null | grep -E '^se7enxweb/(user|post-install|exponential-platform-dxp-core|doctrine-schema|exponential-platform-dxp|doctrine-migrations) ' | awk '{print "   " $1, $2}'; }
all() { run php bin/console list; run php bin/console cache:clear; run php bin/console lint:container; }
line() { grep -q 'JMSTranslationBundle::class' config/bundles.php && echo '   the JMS line is there' && return; echo '   the JMS line is gone, put back by hand'; sed -i "s#^];#    JMS\\\\TranslationBundle\\\\JMSTranslationBundle::class => ['all' => true],\n];#" config/bundles.php; }
composer --version; env | grep ^COMPOSER_ | cut -d= -f1 | tr '\n' ' '; echo
git clone -q --depth 1 -b 6.x https://github.com/se7enxweb/user.git /sites/user && git -C /sites/user log -1 --format='user: %H'
git clone -q --depth 1 -b $tag https://github.com/se7enxweb/exponential-platform-nexus.git /sites/n && cd /sites/n || exit 1
echo "0. as published"; run composer install --no-scripts --no-progress || { tail -30 /out/$n.txt; exit 1; }; versions
run php bin/console cache:clear || exit 1; echo "   container: $(ls var/cache/prod | grep Container.php)"
up=$([ $case = partial ] && echo se7enxweb/user)
echo "1. composer update $up --no-scripts to the published packages, container from before left in place"
\cp composer.json /out/composer.json.published; run composer update $up --no-scripts --no-progress || { tail -30 /out/$n.txt; exit 1; }; versions
run php bin/console list
echo "2. the way out of the note: composer update se7enxweb/user --no-scripts, mv, cache:clear, run-script"
cp -r var/cache/prod /out/first; python3 $H/local.py /sites/user 6.0.0.3; run composer update se7enxweb/user --no-scripts --no-progress || { tail -30 /out/$n.txt; exit 1; }; versions
line; mv var/cache/prod var/cache/prod.old; run php bin/console cache:clear --env=prod; run composer run-script post-update-cmd || tail -15 /out/$n.txt | cut -c1-300
all
echo "3. container built with v6.0.0.2, then only the user package corrected, not moved"
\cp /out/composer.json.published composer.json; run composer update se7enxweb/user --no-scripts --no-progress; versions
mv var/cache/prod var/cache/prod.old2
if run php bin/console cache:clear --env=prod; then run php bin/console list; python3 $H/local.py /sites/user 6.0.0.3; run composer update se7enxweb/user --no-scripts --no-progress; versions; all; else echo "   v6.0.0.2 does not start here at all"; fi
rm -rf /out/first
exit 0
