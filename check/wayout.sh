#!/usr/bin/env bash
# wayout.sh project tag next: an old project takes over the composer.json of the next version, updates, and puts back its own files
p=$1 t=$2 n=$3
unset COMPOSER_NO_AUDIT; composer --version; env | grep ^COMPOSER_ | grep -v AUTH
export APP_SECRET=0123456789abcdef APP_ENV=prod APP_DEBUG=0 DATABASE_URL='mysql://root:root@127.0.0.1:3306/site?serverVersion=8.0.36&charset=utf8mb4'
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
url=https://raw.githubusercontent.com/se7enxweb/$p; port=8000
git config user.name t; git config user.email t@example.org
echo 'APP_SECRET=secretoftheproject' >> .env
secret() { [ "$(grep '^APP_SECRET=' .env | tail -1)" = APP_SECRET=secretoftheproject ] && echo "   the project's own secret is in place" || echo "   THE SECRET OF THE PROJECT IS NOT THE LAST ONE ANY MORE"; }
curl -sf -o /tmp/router.php https://raw.githubusercontent.com/se7enxweb/gh-workflows/main/actions/exponential-browser-tests/router.php
pages() { port=$((port+1)); php -S 127.0.0.1:$port -t public /tmp/router.php > /out/server-$1.txt 2>&1 & sleep 3; for a in / /admin/login /legacy_admin/user/login; do c=$(curl -sL -o /out/$1-page$(echo $a | tr / _).html -w '%{http_code}' http://127.0.0.1:$port$a); echo "   $1, page $a: $c, $(grep -o '<title>[^<]*' /out/$1-page$(echo $a | tr / _).html | head -1)" | tee -a /out/pages.txt; [ $c = 200 ] || tail -2 var/log/prod.log | cut -c1-500; done; }
setup() { for c in "assets:install --symlink --relative public" "ezpublish:legacy:assets_install --symlink --relative --force public" "ezpublish:legacybundles:install_extensions --relative" "ezpublish:legacy:script bin/php/ezpgenerateautoloads.php" "lexik:jwt:generate-keypair --skip-if-exists"; do php bin/console $c > /out/setup.txt 2>&1 || { echo "   $c: failed"; tail -5 /out/setup.txt | cut -c1-300; }; done; [ $p = exponential-platform-nexus ] && { php bin/console ngsite:symlink:project; php bin/console ngsite:symlink:legacy; } > /dev/null 2>&1; }
printf '%s\n' APP_ENV=prod APP_DEBUG=0 "DATABASE_URL=\"$DATABASE_URL\"" MESSENGER_TRANSPORT_DSN=sync:// SEARCH_ENGINE=legacy > .env.local
[ $p = exponential-platform-legacy ] && echo SERVER_ENVIRONMENT=dev >> .env.local
git check-ignore .env.local || { echo "   .env.local is not ignored"; exit 1; }
git add -A; git commit -qm "Before the update"; echo "1. $t with a bundle, a secret and a database of its own"
sudo systemctl start mysql; mysql -uroot -proot -h127.0.0.1 -e 'CREATE DATABASE site CHARACTER SET utf8mb4' 2>/dev/null
[ $p = exponential-platform-nexus ] && type=exponential-media || type=exponential-oss
php bin/console exponential:install --no-interaction $type > /out/dbinstall.txt 2>&1; echo "   database: exit $?"; tail -3 /out/dbinstall.txt | cut -c1-300; setup
con before; pages before; git status --short | head; git add -A; git commit -qm "Before the update, installed"
curl -sf -o composer.json $url/$n/composer.json; git add composer.json; git commit -qm "composer.json of the new version"
composer update --no-scripts --no-progress > /out/update.txt 2>&1; rc=$?; echo "2. composer update to $n: exit $rc"; [ $rc = 0 ] || { tail -30 /out/update.txt; exit 1; }
composer audit --locked > /out/audit.txt 2>&1; grep -E 'CVE|Advisory ID|Package |No sec' /out/audit.txt | cut -c1-160
echo "   changed files:"; git status --short | grep -v '^??'; echo "   new files:"; git status --short | grep '^??' | head -40; secret
git checkout HEAD -- . ':!composer.json' ':!composer.lock' ':!symfony.lock'
git clean -fd -e config/packages/synergy.yaml > /out/clean.txt; echo "3. files back, $(wc -l < /out/clean.txt) new ones away"; cat /out/clean.txt
con ready
if [ $p = exponential-platform-nexus ]; then
  echo "   the new class of $n and its line in src/Kernel.php"; c=src/DependencyInjection/CompilerPass/ExponentialMediaInstallerArgumentsPass.php; curl -sf -o $c $url/$n/$c
  sed -i 's/^\( *\)$container->addCompilerPass(new CompilerPass\\ExponentialInstallerTagPass());/&\n\1$container->addCompilerPass(new CompilerPass\\ExponentialMediaInstallerArgumentsPass());/' src/Kernel.php; git diff src/Kernel.php | grep '^[-+] '
  con ready
fi
secret; echo "   changed against the project:"; git status --short
echo "4. composer install with its scripts"
composer install --no-progress > /out/install2.txt 2>&1; echo "   exit $?"; grep -E 'Executing|rror' /out/install2.txt | cut -c1-200 | tail -12
setup; con last; pages last; git status --short | head -20
echo "5. nothing more to do"; composer update --no-scripts --no-progress 2>&1 | grep -E 'Nothing|onfiguring' | sort | uniq -c | head
git diff --no-index --name-status /out/before-list.txt /out/last-list.txt > /dev/null
php bin/console list > /dev/null && php bin/console debug:container --parameter=own_site.marker | grep -q 'line of the project works' && secret | grep -q 'in place' && ! grep -v ': 200,' /out/pages.txt
