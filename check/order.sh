#!/usr/bin/env bash
# order.sh tag case: a complete update over a container built for production before it, security check of Composer on
tag=$1 case=$2; cd "$(dirname "$0")"; H=$PWD
export APP_SECRET=0123456789abcdef APP_ENV=prod APP_DEBUG=0 DATABASE_URL=sqlite:////tmp/site.db
run() { n=$((n+1)); o=/out/$n.txt; "$@" > "$o" 2>&1; rc=$?; echo "   $*: exit $rc"; [ $rc = 0 ] || grep -vE '^\s*$|Deprecat' "$o" | grep -m6 -iE 'extension able|Argument|exception|error|must|no such|does not|not found|advisor|insecure' | cut -c1-400 | sed 's/^/      /'; return $rc; }
versions() { composer show --no-ansi 2>/dev/null | grep -E '^se7enxweb/(user|post-install|exponential-platform-dxp-core|doctrine-schema|exponential-platform-dxp|doctrine-migrations) ' | awk '{print "   " $1, $2}'; }
all() { run php bin/console list; run php bin/console cache:clear; run php bin/console lint:container; }
line() { grep -q 'JMSTranslationBundle::class' config/bundles.php && echo '   the JMS line is there' && return; echo '   the JMS line is gone, put back by hand'; sed -i "s#^];#    JMS\\\\TranslationBundle\\\\JMSTranslationBundle::class => ['all' => true],\n];#" config/bundles.php; }
composer --version; env | grep ^COMPOSER_ | cut -d= -f1 | tr '\n' ' '; echo
git clone -q --depth 1 -b 6.x https://github.com/se7enxweb/user.git /sites/user && git -C /sites/user log -1 --format='user: %H'
git clone -q --depth 1 -b move-old-container-away https://github.com/se7enxweb/post-install.git /sites/pi && git -C /sites/pi log -1 --format='post-install: %H'
git clone -q --depth 1 -b $tag https://github.com/se7enxweb/exponential-platform-nexus.git /sites/n && cd /sites/n || exit 1
echo "0. as published"; run composer install --no-scripts --no-progress || { tail -30 /out/$n.txt; exit 1; }; versions
run php bin/console cache:clear || exit 1; echo "   container: $(ls var/cache/prod | grep Container.php)"
python3 $H/local.py /sites/user 6.0.0.3
if [ $case = by-hand ]; then
    echo "1. composer update --no-scripts, recipes as published"; run composer update --no-scripts --no-progress || { tail -30 /out/$n.txt; exit 1; }; versions
    grep -E 'Unconfiguring|Configuring' /out/$n.txt | cut -c1-160
    echo "2. mv var/cache/prod, cache:clear"; mv var/cache/prod var/cache/prod.old
    run php bin/console cache:clear || { line; run php bin/console cache:clear; }
    echo "3. composer run-script post-update-cmd"; run composer run-script post-update-cmd || tail -15 /out/$n.txt | cut -c1-300
    echo "4. afterwards"; all
else
    python3 $H/local.py /sites/pi 6.0.0.5
    echo "1. composer update --no-scripts: only the plugin can move the container; the published plugin is in the lock, the new one comes with the update"; cp -r var/cache/prod /tmp/old; run composer update --no-scripts --no-progress; versions
    grep -E 'var/cache|could not be moved|returned with error' /out/$n.txt | cut -c1-300; tail -4 /out/$n.txt | cut -c1-300; ls -d var/cache/*; line
    echo "2. afterwards"; all
    echo "2b. the same update with the plugin switched off: the old container in place"; mv var/cache/prod /tmp/new; cp -rp /tmp/old var/cache/prod; run php bin/console list; mv var/cache/prod /tmp/old2; mv /tmp/new var/cache/prod
    echo "3. composer install without changes: the container stays"; run composer install --no-scripts --no-progress; grep -c 'was built before this update' /out/$n.txt; ls -d var/cache/*
fi
exit 0
