# drafts.sh <sqlite|mysql|pgsql> <server version>: drafts of Exponential published by the Platform, and content types of the Platform used by Exponential
export DB=$1 SV=$2 COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=prod APP_DEBUG=0 SERVER_ENVIRONMENT=dev EXP_SETUP_TELEMETRY=0 ADMIN_PW="Aa1-$(openssl rand -hex 12)"; T=/out/table.txt; ST=src/lib/FieldType/RichText/RichTextStorage.php DT=ezpublish_legacy/ezrichtext/datatypes/ezrichtext/ezrichtextstorage.php; : > $T; BAD=0
C="php -d error_reporting=8191 bin/console"
note(){ printf '%-5s %-5s %-62s %s\n' "$1" "$W" "$2" "$3" >> $T; [ "$1" = ok ] || BAD=1; }
pl(){ php /s/platform.php "$@" 2>&1 | grep -vi deprec; }
ex(){ \cp /s/expo.php ezpublish_legacy/var/; $C --siteaccess=legacy_admin ezpublish:legacy:script var/expo.php 2>&1 | grep -E "^LEGACY|rror|xception" | grep -v "error: none"; }
# want <what> <pattern> <output>
want(){ echo "--- $1"; echo "$3"; echo "$3" | grep -qE "$2" && note ok "$1" "$(echo "$3" | grep -oE "$2" | head -1)" || note DIFF "$1" "expected $2, got $(echo "$3" | tail -2 | tr '\n' ' ' | cut -c1-230)"; }
for W in 4 5 6; do echo "######## line $W"
sudo mkdir -p /ov/$W/u /ov/$W/w; sudo mount -t overlay overlay -o lowerdir=/sites/$W,upperdir=/ov/$W/u,workdir=/ov/$W/w /p || exit 1; sudo chown "$USER" /p; cd /p; mkdir -p /old/$W /db; mv var/cache /old/$W/cache; mkdir var/cache
mv vendor/se7enxweb/legacy-bridge /old/$W/bridge; \cp -r /src/bridge$W vendor/se7enxweb/legacy-bridge
mv vendor/se7enxweb/fieldtype-richtext /old/$W/rt; \cp -r /src/rtold$W vendor/se7enxweb/fieldtype-richtext; \cp /src/dtold$W/$DT vendor/se7enxweb/richtext-datatype-bundle/$DT
printf 'webpack_encore:\n    strict_mode: false\n' > config/packages/zz_proof.yaml; mkdir -p public/build; [ -e public/build/manifest.json ] || echo '{}' > public/build/manifest.json; touch .env.local; sed -i '/^DATABASE_/d' .env.local; N=draft$W
case $DB in sqlite) U="sqlite:////db/$N.db";; pgsql) U="postgresql://site@127.0.0.1:5432/$N?serverVersion=$SV&charset=utf8";; *) U="mysql://root@127.0.0.1:3306/$N?serverVersion=$SV&charset=utf8mb4";; esac
[ $DB = sqlite ] || php /s/ren.php create $N
printf 'APP_SECRET=0123456789abcdef0123456789abcdef\nMESSENGER_TRANSPORT_DSN=sync://\nDATABASE_URL="%s"\n' "$U" >> .env.local
php /composer.phar dump-autoload > /out/autoload-$W.txt 2>&1; $C cache:clear > /out/cc-$W.txt 2>&1 || tail -5 /out/cc-$W.txt
$C exponential:install --no-interaction exponential-oss > /out/install-$W.txt 2>&1; c=$?; [ $c = 0 ] && note ok install "exit 0" || { note DIFF install "exit $c"; tail -20 /out/install-$W.txt; }
bash /s/activate.sh
export DO OBJECT VERSION FIELD
for x in old rt dt; do V=vendor/se7enxweb
\cp /src/rtold$W/$ST $V/fieldtype-richtext/$ST; \cp /src/dtold$W/$DT $V/richtext-datatype-bundle/$DT
case $x in rt) \cp /src/rtnew$W/$ST $V/fieldtype-richtext/$ST;; dt) \cp /src/dtnew$W/$DT $V/richtext-datatype-bundle/$DT;; esac
[ $W = 4 ] && { D4=ezpublish_legacy/lib/ezdb/classes/ezpostgresqldb.php; [ -e /old/driver ] || \cp $D4 /old/driver; \cp /old/driver $D4; [ $x = rt ] && \cp /src/driver.php $D4; [ $x = dt ] && [ $DB = pgsql ] && docker exec db psql -U site -d $N -c 'CREATE EXTENSION IF NOT EXISTS pgcrypto'; }
cmp -s ezpublish_legacy/extension/ezrichtext/datatypes/ezrichtext/ezrichtextstorage.php $V/richtext-datatype-bundle/$DT || { note DIFF "R $x the extension is not the package" ""; mkdir -p /old/$W/$x; }
OBJECT=$(pl rich $x | grep -E '^[0-9]+$'); r=$OBJECT
DO=draft; o=$(ex); want "R $x: Exponential makes a draft of a rich text" "LEGACY draft 2" "$o"
VERSION=2 DO=saverich; want "R $x: its form stores a changed text" "saved through the form" "$(ex)"
DO=publish; want "R $x: Exponential publishes it" "status 1" "$(ex)"
want "R $x: the Platform reads it" "version 2, name saved by Exponential, links https://example.com/two" "$(pl text $r)"
DO=rows; ex | grep -v "database error: none" > /out/rows-$DB-$W-$x.txt; echo "[rows $x]"; cat /out/rows-$DB-$W-$x.txt
DO=newrich; o=$(ex); want "R $x: Exponential makes new content" "LEGACY new [0-9]+" "$o"; n=$(echo "$o" | sed -n 's/^LEGACY new \([0-9]*\)$/\1/p')
[ -n "$n" ] && { want "R $x: the Platform reads the new content" "version 1, name new rich, links https://example.com/three" "$(pl text $n)"; OBJECT=$n DO=rows; ex | grep -v "database error: none" > /out/rows-new-$DB-$W-$x.txt; cat /out/rows-new-$DB-$W-$x.txt; }
done; \cp /src/rtnew$W/$ST $V/fieldtype-richtext/$ST
[ $DB = pgsql ] && { echo "[errors of the server, line $W]"; docker logs db 2>&1 | grep -A3 -E "ERROR|FATAL" | tail -60; }
if [ -n "$RICH_ONLY" ]; then for f in $(find ezpublish_legacy/var -name error.log 2>/dev/null); do tail -20 $f | cut -c1-500; done; cd /; sudo umount -l /p; continue; fi
o=$(pl setup); echo "$o"; for n in expexp expplat expadmin platremoved platfull platremovedexp platsaved; do v=$(echo "$o" | sed -n "s/^$n=//p"); eval "$n=\$v"; done
export DO OBJECT VERSION FIELD
if [ -n "$platremovedexp" ]; then
for n in expexp expplat expadmin; do OBJECT=${!n} DO=draft; want "Exponential makes a draft ($n)" "LEGACY draft 2" "$(ex)"; done
for n in platremoved platremovedexp platsaved; do want "Platform makes a draft, ger-DE removed ($n)" "^2$" "$(pl draft-removed ${!n})"; done; want "Platform makes a draft (platfull)" "^2$" "$(pl draft $platfull)"
OBJECT=$platsaved VERSION=2 DO=save; want "Exponential saves the Platform draft without ger-DE" "saved through the form" "$(ex)"; DO=marks; want "  it gets no mark of a draft of Exponential" '"version":2.* assignments \[\]' "$(ex)"
echo "--- marks before publishing"; DO=marks; for n in expexp expplat expadmin platremoved platfull platremovedexp platsaved; do OBJECT=${!n}; echo "[$n]"; ex; done | tee /out/marks-$W.txt
DO=publish VERSION=2 OBJECT=$expexp; ex; want "1 reference: Exponential publishes its draft" "eng-GB,ger-DE" "$(pl show $expexp)"
want "2 A: Platform publishes the draft of Exponential, no list" "eng-GB,ger-DE" "$(pl publish $expplat 2)"
want "3 the same as the administration does it" "eng-GB,ger-DE" "$(pl publish-admin $expadmin 2)"
want "4 Platform draft without ger-DE stays without" "languages eng-GB," "$(pl publish $platremoved 2)"
want "4b the same after Exponential saved it" "languages eng-GB," "$(pl publish $platsaved 2)"
want "5 Platform draft with all languages" "eng-GB,ger-DE" "$(pl publish $platfull 2)"
DO=publish OBJECT=$platremovedexp; ex; echo "--- 6 for information: Exponential publishes the Platform draft without ger-DE"; pl show $platremovedexp | tee -a $T
echo "--- marks after publishing"; DO=marks; for n in expexp expplat expadmin platremoved platfull platremovedexp platsaved; do OBJECT=${!n}; echo "[$n]"; ex; done | tee /out/marks-after-$W.txt
fi
# B: /q is a second installation of Exponential on the same database, with files of its own
sudo mkdir -p /q; sudo chown "$USER" /q; mkdir -p /old/$W/q; for f in /q/* /q/.[a-z]*; do [ -e "$f" ] && mv "$f" /old/$W/q/; done; sudo cp -a /p/. /q/; sudo chown -R "$USER" /q; cd /q; mkdir -p /old/$W/qc; mv var/cache /old/$W/qc/; mkdir var/cache; $C cache:clear > /out/ccq-$W.txt 2>&1
DO=warm; ex; cd /p; ex; pl type; FIELD=headline DO=item
want "B with the bridge: item of the new type" 'name "By Exponential"' "$(ex)"; cd /q; want "B separate installation: item of the new type" 'name "By Exponential"' "$(ex)"
clear(){ $C --siteaccess=legacy_admin ezpublish:legacy:script bin/php/ezcache.php --clear-id=classid 2>&1 | tail -2; }; clear
want "B separate, after ezcache.php --clear-id=classid" 'name "By Exponential"' "$(ex)"
cd /p; pl rename; FIELD=title; want "B with the bridge: renamed field" 'name "By Exponential"' "$(ex)"; cd /q; want "B separate installation: renamed field" 'name "By Exponential"' "$(ex)"; clear; want "B separate, renamed field, after the command" 'name "By Exponential"' "$(ex)"
[ $DB = pgsql ] && { echo "[errors of the server at the end of line $W]"; docker logs db 2>&1 | grep -A3 -E "ERROR|FATAL" | tail -60; }
echo "[error logs of Exponential, line $W]"; for f in $(find ezpublish_legacy/var -name error.log 2>/dev/null); do tail -40 $f | cut -c1-600; done
cd /; sudo umount -l /p; done
echo; echo "SUMMARY $DB $SV"; cat $T; exit $BAD
