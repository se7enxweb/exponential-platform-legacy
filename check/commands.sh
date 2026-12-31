#!/usr/bin/env bash
# The commands of the bridge and of the search package before and after the change, in a whole project
cd "$(dirname "$0")"; H=$PWD; set -u
export APP_SECRET=0123456789abcdef APP_ENV=prod APP_DEBUG=0 DATABASE_URL=sqlite:////tmp/site.db
sudo mkdir -p /s /out; sudo chown "$USER" /s /out
git clone -q --depth 1 -b v6.0.0.4 https://github.com/se7enxweb/exponential-platform-nexus.git /s/n && cd /s/n || exit 1
composer install --no-scripts --no-progress > /out/install 2>&1 || { tail -30 /out/install; exit 1; }
get() { git clone -q --depth 1 -b "$2" "https://github.com/se7enxweb/$1.git" "/s/$1-$2" || exit 1; git -C "/s/$1-$2" log -1 --format="$1 $2 %H"; mv "vendor/se7enxweb/$3" "/s/$3-before-$2"; cp -r "/s/$1-$2" "vendor/se7enxweb/$3"; }
names='netgen-search-extra:index-pages exponential:legacy:script ezpublish:legacy:script exponential:legacy:install-extensions ezpublish:legacybundles:install_extensions exponential:legacy:configure ezpublish:configure exponential:legacy:init ezpublish:legacy:init exponential:legacy:symlink ezpublish:legacy:symlink exponential:legacy:assets-install ezpublish:legacy:assets_install'
look() { o=/out/$1; mkdir -p $o; rm -rf var/cache/prod; php bin/console cache:clear > $o/clear.log 2>&1 || { tail -20 $o/clear.log; exit 1; }
    php -d auto_prepend_file=$H/created.php bin/console list --raw > /dev/null 2> $o/loaded; echo "list: $(grep LOADED $o/loaded)"
    php -d auto_prepend_file=$H/created.php bin/console about > /dev/null 2> $o/loaded; echo "about: $(grep LOADED $o/loaded)"
    php bin/console list --format=json > $o/list.json 2> /dev/null
    php bin/console list --raw > $o/list.txt 2> /dev/null; php bin/console list > $o/list-human.txt 2> /dev/null; wc -l < $o/list.txt
    for c in $names; do php bin/console help $c > "$o/help-${c//:/_}" 2> /dev/null; echo "exit $?" >> "$o/help-${c//:/_}"; done
    php bin/console exponential:legacy:script bin/php/ezcache.php --list-ids --unknown-option 2>&1 > $o/run-script | sed -E "s/^[0-9:]{8} //" | grep -v "User Deprecated" > $o/run-script.err; echo "exit ${PIPESTATUS[0]}" >> $o/run-script
    php bin/console exponential:legacy:script 2>&1 > $o/run-noarg | sed -E "s/^[0-9:]{8} //" | grep -v "User Deprecated" > $o/run-noarg.err; echo "exit ${PIPESTATUS[0]}" >> $o/run-noarg; rm $o/clear.log $o/loaded; }
get LegacyBridge 6.x legacy-bridge; get ibexa-search-extra ibexa6 ibexa-search-extra
echo "== before"; look before
get LegacyBridge commands-created-on-demand legacy-bridge; get ibexa-search-extra command-created-on-demand ibexa-search-extra
echo "== after"; look after
echo "== differences"; diff -r /out/before /out/after && echo none; r=$?
jq -r '.commands[]|select(.name|test("legacy|index-pages"))|[.name,(.usage|join(" | ")),.hidden]|@tsv' /out/after/list.json
for f in run-script run-noarg help-ezpublish_legacy_script; do echo "== $f"; head -c 900 /out/after/$f; tail -1 /out/after/$f; done
exit $r
