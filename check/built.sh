#!/usr/bin/env bash
# built.sh tag: a complete update with Flex over a prod container that was built before it
tag=$1
export APP_SECRET=0123456789abcdef APP_ENV=prod APP_DEBUG=0 DATABASE_URL=sqlite:////tmp/site.db
say() { for c in list cache:clear lint:container; do o="/out/$1-${c//:/_}.txt"; timeout 900 php bin/console $c > "$o" 2>&1; rc=$?; echo "   $1, $c: exit $rc"; [ $rc = 0 ] || grep -vE '^\s*$|Deprecat' "$o" | tail -60 | grep -m4 -iE 'extension able|Argument|exception|error|must|no such|does not|not found' | cut -c1-400 | sed 's/^/      /'; done; }
git clone -q --depth 1 --branch $tag https://github.com/se7enxweb/exponential-platform-nexus.git /sites/n && cd /sites/n || exit 1
composer install --no-scripts --no-progress > /out/install.txt 2>&1 || { tail -30 /out/install.txt; exit 1; }
composer show --no-ansi 2>/dev/null > /out/show1.txt
php bin/console cache:clear > /out/build.txt 2>&1; echo "container built before the update: exit $?"; ls var/cache/prod | head -3
\cp config/bundles.php /out/bundles1.php
# the recipes of the branch, as a site gets them once they are merged
sed -i -E 's#(raw\.githubusercontent\.com/se7enxweb/sevenx-recipes/)master/#\1replaced-bundles-keep-their-entry/#; s#(se7enxweb/sevenx-recipes/contents/index\.json\?ref=)master#\1replaced-bundles-keep-their-entry#' composer.json
grep -n sevenx-recipes composer.json
composer update --no-scripts --no-progress > /out/update.txt 2>&1 || { tail -30 /out/update.txt; exit 1; }
composer show --no-ansi 2>/dev/null > /out/show2.txt
diff <(grep se7enxweb/ /out/show1.txt | awk '{print $1,$2}') <(grep se7enxweb/ /out/show2.txt | awk '{print $1,$2}')
grep -E 'Unconfiguring' /out/update.txt
echo "--- bundles.php"; diff /out/bundles1.php config/bundles.php
git clone -q https://github.com/se7enxweb/user.git /tmp/user && git -C /tmp/user checkout -q 424de238739dea93a82c13843b65c7cabff3af9c || exit 1
echo "--- published files of the user package that differ from the corrected ones"; diff -rq vendor/se7enxweb/user/src /tmp/user/src
rm -rf vendor/se7enxweb/user/src; cp -r /tmp/user/src vendor/se7enxweb/user/src
cp -r var/cache/prod /out/prod-old
echo "1. As it is after the update, with the recipes of the branch and the corrected user package"; say 1-as-is
grep -n JMSTranslationBundle config/bundles.php || echo '   the line of the JMS bundle is gone'
if ! grep -q 'JMSTranslationBundle::class' config/bundles.php; then sed -i "s#^];#    JMS\\\\TranslationBundle\\\\JMSTranslationBundle::class => ['all' => true],\n];#" config/bundles.php; fi
rm -rf var/cache/prod; cp -r /out/prod-old var/cache/prod
echo "2. With the bundle line, container from before the update"; say 2-line-old-container
rm -rf var/cache/prod
echo "3. With the bundle line, container moved away"; say 3-line-no-container
rm -rf var/cache/prod; cp -r /out/prod-old var/cache/prod; sed -i '/JMSTranslationBundle::class/d' config/bundles.php
echo "4. The line taken out by hand, container from before the update"; say 4-no-line-old-container
rm -rf /out/prod-old
exit 0
