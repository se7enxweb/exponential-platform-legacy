# oldest.sh <line>: a published project with the oldest companions the packages allow, rich text drafts before and after the change
export DB=mysql SV=8.4.0 W=$1 COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=prod APP_DEBUG=0 SERVER_ENVIRONMENT=dev EXP_SETUP_TELEMETRY=0 ADMIN_PW="Aa1-$(openssl rand -hex 12)"; T=/out/table.txt; BAD=0; : > $T
eval "$(sed -n '3,8p' /s/drafts.sh)"
DT=ezpublish_legacy/ezrichtext/datatypes/ezrichtext/ezrichtextstorage.php; N=draft$W; V=vendor/se7enxweb
cd /p; printf 'webpack_encore:\n    strict_mode: false\n' > config/packages/zz_proof.yaml; mkdir -p public/build; [ -e public/build/manifest.json ] || echo '{}' > public/build/manifest.json; touch .env.local; sed -i '/^DATABASE_/d' .env.local
php /s/ren.php create $N
printf 'APP_SECRET=0123456789abcdef0123456789abcdef\nMESSENGER_TRANSPORT_DSN=sync://\nDATABASE_URL="mysql://root@127.0.0.1:3306/%s?serverVersion=%s&charset=utf8mb4"\n' $N $SV >> .env.local
$C cache:clear > /out/cc.txt 2>&1; c=$?; [ $c = 0 ] && note ok "the project starts" "exit 0" || { note DIFF "the project starts" "exit $c"; tail -20 /out/cc.txt; }
$C exponential:install --no-interaction exponential-oss > /out/install.txt 2>&1; c=$?; [ $c = 0 ] && note ok install "exit 0" || { note DIFF install "exit $c"; tail -20 /out/install.txt; }
bash /s/activate.sh; export DO OBJECT VERSION FIELD
for x in old dt; do
[ $x = dt ] && \cp /src/dt/$DT $V/richtext-datatype-bundle/$DT
OBJECT=$(pl rich $x | grep -E '^[0-9]+$'); r=$OBJECT
DO=draft; want "R $x: Exponential makes a draft of a rich text" "LEGACY draft 2" "$(ex)"
VERSION=2 DO=saverich; want "R $x: its form stores a changed text" "saved through the form" "$(ex)"
DO=publish; want "R $x: Exponential publishes it" "status 1" "$(ex)"
want "R $x: the Platform reads it" "version 2, name saved by Exponential, links https://example.com/two" "$(pl text $r)"
DO=newrich; o=$(ex); want "R $x: Exponential makes new content" "LEGACY new [0-9]+" "$o"; n=$(echo "$o" | sed -n 's/^LEGACY new \([0-9]*\)$/\1/p')
[ -n "$n" ] && want "R $x: the Platform reads the new content" "version 1, name new rich, links https://example.com/three" "$(pl text $n)"
done
echo; echo "SUMMARY line $W"; cat $T; ! grep -E "R dt|starts|install" $T | grep -q DIFF
