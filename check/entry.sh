#!/usr/bin/env bash
# entry.sh line recipes: published projects before and after an update, only published packages
line=$1 recipes=$2
unset COMPOSER_NO_AUDIT; composer --version; env | grep ^COMPOSER_ | grep -v AUTH
export APP_SECRET=0123456789abcdef APP_ENV=prod APP_DEBUG=0 DATABASE_URL=sqlite:////tmp/site.db
P=exponential-platform
case $line in
6) list="$P-legacy:v6.0.0.3:all $P-legacy:v6.0.0.3:notes $P-nexus:v6.0.0.4:all $P-nexus-starter:2.0.0.3:all $P-dxp-starter:2.0.0.3:all"
   [ $recipes = branch ] && list="$P-legacy:v6.0.0.3:notes $P-legacy:v6.0.0.1:all $P-nexus:v6.0.0.3:all $P-nexus:v6.0.0.4:notes $P-nexus-starter:2.0.0.3:notes $P-dxp-starter:2.0.0.3:notes $P-dxp-starter:2.0.0.3:all";;
5) list="$P-legacy:v5.0.3.16:all $P-legacy:v5.0.3.12:all $P-legacy:v5.0.3.11:all $P-nexus-starter:1.0.0.8:all $P-nexus-starter:1.0.0.4:all $P-dxp-starter:1.0.0.5:all";;
4) list="$P-nexus:v1.2.0.17:all $P-nexus:v1.2.0.9:all $P-nexus:v1.2.0.8:all $P-legacy:v4.6.23.17:all";;
esac
con() { timeout 600 php bin/console about > "$1" 2>&1; local rc=$?; if [ $rc = 0 ]; then echo "   console $2: works"; else echo "   console $2: FAILS ($rc): $(grep -vE '^\s*$|Deprecat|^In ' "$1" | tail -60 | grep -m3 -iE 'extension able|not found|exception|error|must|no such|does not' | cut -c1-300 | tr '\n' '|')"; fi; }
for x in $list; do IFS=: read -r proj tag how <<< "$x"; n=$proj-$tag-$how; d=/sites/$n
    echo; echo "===== $proj $tag ($how, $recipes recipes)"
    git clone -q --depth 1 --branch "$tag" https://github.com/se7enxweb/$proj.git $d 2>/dev/null || { echo "   no such tag"; continue; }
    cd $d
    [ $recipes = branch ] && sed -i -E 's#(raw\.githubusercontent\.com/se7enxweb/sevenx-recipes/)master/#\1replaced-bundles-keep-their-entry/#; s#(se7enxweb/sevenx-recipes/contents/index\.json\?ref=)master#\1replaced-bundles-keep-their-entry#' composer.json
    if [ -f composer.lock ]; then what=install; else what=update; echo "   (no lock published: the newest packages, nothing to swap)"; fi
    composer $what --no-scripts --no-progress > /out/$n-1.txt 2>&1 || { echo "   first installation FAILED"; tail -15 /out/$n-1.txt; continue; }
    composer show --format=json 2>/dev/null > /out/$n-show1.json
    \cp config/bundles.php /out/$n-bundles1.php
    echo "   symfony.lock before: $(jq -c '."ibexa/jms-translation-bundle"' symfony.lock)"
    con /out/$n-con1.txt before
    if [ $how = notes ]; then set -- update se7enxweb/exponential-platform-dxp-core --with-all-dependencies; else set -- update; fi
    composer "$@" --no-scripts --no-progress > /out/$n-2.txt 2>&1 || { echo "   composer $* FAILED"; tail -15 /out/$n-2.txt; continue; }
    composer show --format=json 2>/dev/null > /out/$n-show2.json
    composer audit --locked > /out/$n-audit.txt 2>&1; echo "   composer audit: exit $?"; grep -E 'CVE|Advisory ID|Package ' /out/$n-audit.txt | cut -c1-160
    jq -rn --slurpfile a /out/$n-show1.json --slurpfile b /out/$n-show2.json '[$a[0].installed[],$b[0].installed[]]|map(select(.name|test("platform-dxp-core$|jms-translation-bundle$")))|map(.name+" "+.version)|"   "+join("; ")'
    grep -A400 'Symfony operations' /out/$n-2.txt | grep -E 'Unconfiguring' | sed 's/^/   /'
    diff /out/$n-bundles1.php config/bundles.php | grep '^[<>]' | sed 's/^/   bundles.php /'
    echo "   symfony.lock after: old $(jq -c '."ibexa/jms-translation-bundle"' symfony.lock), new $(jq -c '."se7enxweb/jms-translation-bundle"' symfony.lock)"
    rm -rf var/cache/prod
    con /out/$n-con2.txt after
    if ! grep -q 'JMSTranslationBundle::class' config/bundles.php && grep -q 'JMSTranslationBundle::class' /out/$n-bundles1.php; then
        sed -i "s#^];#    JMS\\\\TranslationBundle\\\\JMSTranslationBundle::class => ['all' => true],\n];#" config/bundles.php; grep -n JMSTr config/bundles.php | sed 's/^/   put back: /'
        con /out/$n-con3.txt "with the line put back"
    fi
    cd /; rm -rf $d/vendor
done
exit 0
