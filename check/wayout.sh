#!/usr/bin/env bash
# wayout.sh project tag next: an old project takes over the composer.json of the next version, updates, and puts back its own files
p=$1 t=$2 n=$3
unset COMPOSER_NO_AUDIT; composer --version; env | grep ^COMPOSER_ | grep -v AUTH
export APP_SECRET=0123456789abcdef APP_ENV=prod APP_DEBUG=0 DATABASE_URL=sqlite:////tmp/site.db
con() { rm -rf var/cache/prod; for c in list cache:clear lint:container "debug:container --parameter=own_site.marker"; do o=/out/$1-$(echo $c | tr -c 'a-z\n' _).txt; timeout 900 php bin/console $c > $o 2>&1; rc=$?; echo "   $1, $c: exit $rc"; [ $rc = 0 ] || grep -vE '^\s*$|Deprecat' $o | tail -60 | grep -vE '^ +(\./|›|arguments)' | head -8 | cut -c1-400; done; }
git clone -q https://github.com/se7enxweb/$p.git /sites/p && cd /sites/p && git checkout -q $t || exit 1
composer install --no-scripts --no-progress > /out/install.txt 2>&1 || { tail -20 /out/install.txt; exit 1; }
if [ -z "$n" ]; then echo "$t as published"; con newest; exit 0; fi
mkdir -p src/OwnSite
cat > src/OwnSite/OwnSiteBundle.php <<'P'
<?php

namespace App\OwnSite;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class OwnSiteBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        $container->setParameter('own_site.marker', 'the line of the project works');
    }
}
P
sed -i 's#^\];#    App\\OwnSite\\OwnSiteBundle::class => ['"'all'"' => true],\n];#' config/bundles.php; php -l config/bundles.php; tail -3 config/bundles.php
mode=$4 last=$5; url=https://raw.githubusercontent.com/se7enxweb/$p
git config user.name t; git config user.email t@example.org
echo 'APP_SECRET=secretoftheproject' >> .env
secret() { [ "$(grep '^APP_SECRET=' .env | tail -1)" = APP_SECRET=secretoftheproject ] && echo "   the project's own secret is in place" || echo "   THE SECRET OF THE PROJECT IS NOT THE LAST ONE ANY MORE"; }
git add -A; git commit -qm "Before the update"; echo "1. $t with a bundle and a secret of its own, way: $mode"; con before
curl -sf -o composer.json $url/$n/composer.json; git add composer.json; git commit -qm "composer.json of the next version"
if [ $mode = without-flex ]; then composer config allow-plugins.symfony/flex false; git diff composer.json | grep '^[-+] '; fi
composer update --no-scripts --no-progress > /out/update.txt 2>&1; rc=$?; echo "2. composer update: exit $rc"; [ $rc = 0 ] || { tail -30 /out/update.txt; exit 1; }
grep -ciE 'Configuring|Symfony operations' /out/update.txt
[ $mode = without-flex ] && composer config allow-plugins.symfony/flex true
composer audit --locked > /out/audit.txt 2>&1; echo "   composer audit: exit $?"; grep -E 'CVE|Advisory ID|Package |No sec' /out/audit.txt | cut -c1-160
echo "   changed files:"; git status --short | grep -v '^??'; echo "   new files:"; git status --short | grep '^??' | head -40; secret
if [ $mode = put-back ]; then
  git checkout HEAD -- . ':!composer.json' ':!composer.lock' ':!symfony.lock'
  git clean -fd -e config/packages/synergy.yaml > /out/clean.txt; echo "3. files back, $(wc -l < /out/clean.txt) new ones away"
else curl -sf -o config/packages/synergy.yaml $url/$n/config/packages/synergy.yaml; echo "3. synergy.yaml of $n"; fi
if [ $p = exponential-platform-nexus ]; then
  con own; echo "   the new class of $n and its line in src/Kernel.php"; c=src/DependencyInjection/CompilerPass/ExponentialMediaInstallerArgumentsPass.php; curl -sf -o $c $url/$n/$c
  sed -i 's/^\( *\)$container->addCompilerPass(new CompilerPass\\ExponentialInstallerTagPass());/&\n\1$container->addCompilerPass(new CompilerPass\\ExponentialMediaInstallerArgumentsPass());/' src/Kernel.php; git diff src/Kernel.php | grep '^[-+] '
fi
con ready; secret; echo "   changed against the project:"; git status --short
ok=1; php bin/console list > /dev/null || ok=0; php bin/console debug:container --parameter=own_site.marker | grep -q 'line of the project works' || ok=0
echo "4. composer install with its scripts"; git add -A; git commit -qm "After the update"
composer install --no-progress > /out/install2.txt 2>&1; echo "   exit $?"; tail -4 /out/install2.txt | cut -c1-300; git status --short | head -20; git add -A; git commit -qm x > /dev/null
echo "5. a page, with an empty database"
timeout 300 php bin/console doctrine:database:create > /dev/null 2>&1; php -S 127.0.0.1:8000 -t public > /out/server.txt 2>&1 & sleep 3
curl -s -o /out/page.html -w '   /: %{http_code}\n' http://127.0.0.1:8000/; sed 's/<[^>]*>//g' /out/page.html | grep -v '^ *$' | head -5 | cut -c1-200; tail -3 var/log/prod.log 2>/dev/null | cut -c1-400
echo "6. the next update, with Flex on and the composer.json of $last"
curl -sf -o composer.json $url/$last/composer.json; git add -A; git commit -qm y > /dev/null; composer update --no-scripts --no-progress > /out/update2.txt 2>&1; echo "   exit $?"; grep -E 'Nothing to|Unconfiguring|Configuring|Upgrading|Installing|Removing' /out/update2.txt | sort -u | head -20; git status --short | head -30; secret; con second
[ $ok = 1 ]
