#!/usr/bin/env bash
# wayout.sh project tag next: an old project takes over the composer.json of the next version, updates, and puts back its own files
p=$1 t=$2 n=$3 here=$(cd "$(dirname "$0")" && pwd)
unset COMPOSER_NO_AUDIT; composer --version; env | grep ^COMPOSER_ | grep -v AUTH
export APP_SECRET=0123456789abcdef APP_ENV=prod APP_DEBUG=0 DATABASE_URL='mysql://root:root@127.0.0.1:3306/site?serverVersion=8.0.36&charset=utf8mb4'
con() { rm -rf var/cache/prod; for c in list cache:clear lint:container "debug:container --parameter=own_site.marker"; do o=/out/$1-$(echo $c | tr -c 'a-z\n' _).txt; timeout 900 php bin/console $c > $o 2>&1; rc=$?; echo "   $1, $c: exit $rc"; [ $rc = 0 ] || grep -vE '^\s*$|Deprecat' $o | tail -60 | grep -vE '^ +(\./|›|arguments)' | head -8 | cut -c1-400; done; }
[ $p = exponential-platform-nexus ] && adm=/adminui/login k5=s5n k6=s6n || adm=/admin/login k5=s5l k6=s6l
[ $p = exponential-platform-nexus ] || export DATABASE_URL='sqlite:///%kernel.project_dir%/var/data_prod.db'
build() { yarn install > /out/yarn-$1.txt 2>&1 && if [ $k5 = s5n ]; then yarn build:prod; else yarn build && yarn ibexa:build; fi >> /out/yarn-$1.txt 2>&1; echo "   $1, front end: exit $?"; }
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
pages() { port=$((port+1)); php -S 127.0.0.1:$port -t public /tmp/router.php > /out/server-$1.txt 2>&1 & sleep 3; for a in / $adm /legacy_admin/user/login; do c=$(curl -sL -o /out/$1-page$(echo $a | tr / _).html -w '%{http_code}' http://127.0.0.1:$port$a); echo "   $1, page $a: $c, $(grep -o '<title>[^<]*' /out/$1-page$(echo $a | tr / _).html | head -1)" | tee -a /out/pages.txt; [ $c = 200 ] || tail -2 var/log/prod.log | cut -c1-500; done; }
setup() { for c in "assets:install --symlink --relative public" "ezpublish:legacy:assets_install --symlink --relative --force public" "ezpublish:legacybundles:install_extensions --relative" "ezpublish:legacy:script bin/php/ezpgenerateautoloads.php" "lexik:jwt:generate-keypair --skip-if-exists"; do php bin/console $c > /out/setup.txt 2>&1 || { echo "   $c: failed"; tail -5 /out/setup.txt | cut -c1-300; }; done; [ $p = exponential-platform-nexus ] && { php bin/console ngsite:symlink:project; php bin/console ngsite:symlink:legacy; } > /dev/null 2>&1; }
printf '%s\n' APP_ENV=prod APP_DEBUG=0 "DATABASE_URL=\"$DATABASE_URL\"" MESSENGER_TRANSPORT_DSN=sync:// SEARCH_ENGINE=legacy > .env.local
[ $p = exponential-platform-legacy ] && echo SERVER_ENVIRONMENT=dev >> .env.local
git check-ignore .env.local || { echo "   .env.local is not ignored"; exit 1; }
git add -A; git commit -qm "Before the update"; echo "1. $t with a bundle, a secret and a database of its own"
sudo systemctl start mysql; mysql -uroot -proot -h127.0.0.1 -e 'CREATE DATABASE site CHARACTER SET utf8mb4' 2>/dev/null
[ $p = exponential-platform-nexus ] && type=exponential-media || type=exponential-oss
php bin/console exponential:install --no-interaction $type > /out/dbinstall.txt 2>&1; echo "   database: exit $?"; tail -3 /out/dbinstall.txt | cut -c1-300; setup
build before; con before; pages before; git add -A; git commit -qm "The site in use"; k=/tmp/steps
cp -r "$here/steps" $k
step() { echo "   step $1"; sed 's/^/   > /' $k/$1.sh; . $k/$1.sh > /out/step-$1${2:-}.txt 2>&1; }
# data: a database and a stored file that Git knows and that change, new uploads below var, and a database outside var
data() { mkdir -p var/own public/var/own ezpublish_legacy/var/own data; for f in var/own/site.sqlite public/var/own/old.jpg data/site.sqlite; do echo first > $f; git add -f $f; done; git commit -qm "Data in Git"; }
use() { for f in var/own/site.sqlite public/var/own/old.jpg data/site.sqlite; do echo "changed since, $1" > $f; done; for f in var/own/upload.jpg public/var/own/upload.jpg ezpublish_legacy/var/own/upload.jpg data/upload.jpg; do echo "new, $1" > $f; done; }
stay() { local b=0 f; for f in var/own/site.sqlite public/var/own/old.jpg data/site.sqlite; do [ "$(cat $f)" = "changed since, $1" ] || { echo "   LOST: $f"; b=1; }; done; for f in var/own/upload.jpg public/var/own/upload.jpg ezpublish_legacy/var/own/upload.jpg data/upload.jpg; do [ "$(cat $f)" = "new, $1" ] || { echo "   LOST: $f"; b=1; }; done; [ $b = 0 ] && echo "   data of $1: all 7 files stay" | tee -a /out/stay.txt; }
data; cp -a /sites/p /sites/live; git -C /sites/live remote set-url origin /sites/p; b=$(git branch --show-current); [ -n "$b" ] || { git switch -qc work; git -C /sites/live switch -qc work; b=work; }
git -C /sites/live fetch -q origin; git -C /sites/live branch -q -u origin/$b
use copy; (cd /sites/live; use live)
# steps 1 and 2
curl -sf -o composer.json.new $url/$n/composer.json
git add .env .env.dev .gitignore composer.json composer.lock symfony.lock config src templates assets translations; echo "   git add: exit $?"; mv -f composer.json.new composer.json; git commit -m "composer.json of the new version" composer.json > /dev/null
step s2; [ "$(git status --short composer.lock)" ] || { tail -30 /out/step-s2.txt; exit 1; }
composer audit --locked > /out/audit.txt 2>&1; grep -E 'CVE|Advisory ID|Package |No sec' /out/audit.txt | cut -c1-160
echo "2. changed:"; git status --short; secret
step s3; echo "3. exit $?"; step s4a; cat /out/step-s4a.txt; step s4b; cat /out/step-s4b.txt; echo "   moved:"; (cd ../added-by-the-update && find . -type f | sort)
[ -z "$(git ls-files --others --exclude-standard -- $new)" ] && echo "4. nothing new left" || echo "4. STILL THERE"
if [ $p = exponential-platform-nexus ]; then
  step s4n; sed -i 's/^\( *\)$container->addCompilerPass(new CompilerPass\\ExponentialInstallerTagPass());/&\n\1$container->addCompilerPass(new CompilerPass\\ExponentialMediaInstallerArgumentsPass());/' src/Kernel.php; git diff src/Kernel.php | grep '^[-+] '
fi
secret; stay copy; echo "   changed against the project:"; git status --short
step $k5; echo "5. exit $?"; grep -E 'Executing|rror' /out/step-$k5.txt | cut -c1-200 | tail -12
stay copy; setup; con last; pages last; step s5b; echo "   committed: exit $?"; git show --stat --format=%s HEAD | tail -15; git status --short
echo "   the next update:"; composer update --no-scripts --no-progress > /out/next.txt 2>&1; echo "   exit $?"; git status --short; stay copy
git show --name-only --format= HEAD | grep -E '^(var|public/var|ezpublish_legacy|data)/' && echo "   DATA COMMITTED"
echo "6. the live server"; cd /sites/live; port=8100; git pull > /out/pull.txt 2>&1; echo "   git pull: exit $?"; tail -3 /out/pull.txt
composer install --no-scripts > /out/live1.txt 2>&1; echo "   first install: exit $?"; git status --short; secret
step $k6; echo "   exit $?"; grep -E 'rror|Aborting' /out/step-$k6.txt | cut -c1-200 | head; secret; stay live; git status --short; setup; con live; pages live
git diff --stat HEAD -- .env .env.dev .gitignore config src symfony.lock
ok=0; for a in $(grep '^   before, page .*: 200,' /out/pages.txt | sed 's/.*page \(.*\): 200,.*/\1/'); do ok=1; for w in last live; do grep -q "^   $w, page $a: 200," /out/pages.txt || { echo "   $a worked before and not any more: $w"; ok=2; }; done; done
[ $ok = 1 ] && echo "   every page that worked before works afterwards"
(
  [ $k5 = s5l ] || exit 0
  # the old version without any update, on MySQL, with a database of its own installer
  sudo cp -a /sites/p /sites/fresh; cd /sites/fresh; git -C /sites/p log --format='%h %s' | head -8; git checkout -qf "$t" || git reset -q --hard "$t"; composer install --no-scripts > /out/fresh.txt 2>&1; git checkout -qf "$t"; git reset -q --hard
  export DATABASE_URL='mysql://root:root@127.0.0.1:3306/site?serverVersion=8.0.36&charset=utf8mb4'
  sed -i "s#^DATABASE_URL=.*#DATABASE_URL=\"mysql://root:root@127.0.0.1:3306/site?serverVersion=8.0.36\&charset=utf8mb4\"#" .env.local; grep -c mysql .env.local
  mv var/cache/prod var/cache/away; php bin/console exponential:install --no-interaction exponential-oss > /out/fresh-install.txt 2>&1; echo "$t on MySQL without an update: installer exit $?"; setup; php bin/console cache:clear > /dev/null 2>&1
  mysql -uroot -proot -h127.0.0.1 -e "SELECT VERSION(), @@sql_mode; SET GLOBAL general_log_file='/tmp/general.log'; SET GLOBAL general_log=1" 2>/dev/null
  php -S 127.0.0.1:8300 -t public /tmp/router.php > /out/server-fresh.txt 2>&1 & sleep 3; curl -sL -o /out/fresh-page.html -w '   legacy administration: %{http_code}\n' http://127.0.0.1:8300/legacy_admin/user/login
  sudo cat /tmp/general.log > /out/general.log; echo "   the last statements:"; tail -8 /out/general.log | cut -c1-700
)
cd /sites/p; php bin/console debug:container --parameter=own_site.marker | grep -q 'line of the project works' && secret | grep -q 'in place' && [ "$(grep -c 'all 7' /out/stay.txt)" = 4 ] && [ $ok = 1 ]
