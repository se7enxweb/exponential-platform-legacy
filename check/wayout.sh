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
git add src config; git -c user.name=t -c user.email=t@example.org commit -qm own; own=$(git rev-parse HEAD)
echo "1. $t with a bundle of its own"; con before; \cp config/bundles.php /out/bundles-before.php
git checkout -q $n -- composer.json; composer update --no-scripts --no-progress > /out/update.txt 2>&1; rc=$?; echo "2. composer update with the composer.json of $n: exit $rc"; [ $rc = 0 ] || { grep -A25 'Problem 1' /out/update.txt | cut -c1-300; exit 1; }
composer audit --locked > /out/audit.txt 2>&1; echo "   composer audit: exit $?"; grep -E 'CVE|Advisory ID|Package ' /out/audit.txt | cut -c1-160
\cp config/bundles.php /out/bundles-after.php; git add -A; git diff --cached --no-renames --name-status $own | grep -vE 'vendor/' | tee /out/changed.txt; git diff --cached $own -- . ':!composer.lock' ':!symfony.lock' > /out/changed.diff
echo "--- bundles.php"; diff /out/bundles-before.php config/bundles.php; con after
echo "3. every removed line of bundles.php put back, nothing else"
php -r '[$a,$b]=[file("/out/bundles-before.php"),file("config/bundles.php")]; $m=array_filter($a,fn($l)=>str_contains($l,"::class")&&!in_array($l,$b,true)); $e=array_search("];\n",$b,true); if($e===false)$e=count($b)-1; array_splice($b,$e,0,$m); file_put_contents("config/bundles.php",implode("",$b)); echo count($m)," lines put back\n";'
con lines
echo "4. every file of the project that Flex changed or removed put back (all but composer.json, composer.lock, symfony.lock)"
git checkout -q $own -- . ':!composer.json' ':!composer.lock' ':!symfony.lock'; git diff --cached --no-renames --name-status $own | grep -v vendor/; con files
echo "5. and the files Flex added taken away again"
for f in $(git diff --cached --no-renames --name-only --diff-filter=A $own | grep -v ^vendor/); do mkdir -p /tmp/added/$(dirname $f); mv $f /tmp/added/$f; echo "   $f"; done; con clean
[ "$(grep -c 'the line of the project works' /out/files-debug*.txt /out/clean-debug*.txt | grep -c ':1')" -ge 1 ]
